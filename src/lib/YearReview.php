<?php
/**
 * YearReview — Aggregates a full year of location history into an animated
 * "travel timeline" payload (monthly cumulative kilometres + trip count).
 *
 * Trip definition (configurable via query params):
 *   - A trip is a continuous displacement between two stays.
 *   - A new trip starts when the time gap between consecutive points exceeds
 *     `gap` minutes, or when the jump between them exceeds 5 km.
 *   - Segments shorter than `minMinutes` or `minKm` are discarded as noise.
 *   - Points with accuracy worse than `maxAcc` metres are dropped up front.
 *
 * Kilometres are the SUM of consecutive-point distances inside a trip, not the
 * straight line from first to last point — a detour must count as a detour.
 */

declare(strict_types=1);

class YearReview
{
    /** A jump is only suspicious if it implies an impossible speed (km/h). */
    private const MAX_IMPLIED_KMH = 250.0;
    /** Floor so two points 1 s apart can't trigger on GPS jitter. */
    private const MIN_JUMP_METERS = 5000.0;

    /**
     * A long time gap over a long distance is a relocation (a flight, a coach),
     * not missing data: the phone simply had no signal in between. OwnTracks
     * records nothing in the air, so a CDMX -> Tokyo flight looks like the last
     * point in Mexico followed by the first point in Japan 22 h later.
     *
     * Such gaps are emitted as travel with an empty `points` array and a
     * straight `line` from origin to destination, so the frontend can fly the
     * camera instead of drawing a route that was never recorded.
     */
    private const RELOCATION_MIN_GAP_SECONDS = 3600;      // 1 h
    private const RELOCATION_MIN_METERS      = 50000;     // 50 km
    /** Beyond this a "gap" is more likely two unrelated stays than one journey. */
    private const RELOCATION_MAX_GAP_SECONDS = 72 * 3600;
    /** Implied speed ceiling for a relocation to be plausible (a plane is ~900). */
    private const RELOCATION_MAX_KMH = 1200.0;

    private const DEFAULT_GAP_MINUTES  = 45;
    private const DEFAULT_MIN_MINUTES  = 5;
    private const DEFAULT_MIN_KM       = 1.0;
    private const DEFAULT_MAX_ACC      = 100;
    /** Points used for the drawn polyline per month (keeps the payload light). */
    private const MAX_POINTS_PER_MONTH = 800;

    /** Points per individual trip. A long haul keeps its shape; a hop stays cheap. */
    private const MAX_POINTS_PER_TRIP = 400;

    /**
     * Month number for a timestamp in the given timezone.
     * Using gmdate() here would bucket by UTC while the year window is built in
     * local time, so a point at 23:30 local on 31 Mar would land in April (and
     * one at 23:30 on 31 Dec would fall outside the requested year entirely).
     */
    private static function monthOf(int $tst, DateTimeZone $tz): int
    {
        return (int) (new DateTimeImmutable('@' . $tst))->setTimezone($tz)->format('n');
    }

    /** Calendar date (Y-m-d) for a timestamp in the given timezone. */
    private static function dateOf(int $tst, DateTimeZone $tz): string
    {
        return (new DateTimeImmutable('@' . $tst))->setTimezone($tz)->format('Y-m-d');
    }

    /** One distinct hue per month, ordered Jan → Dec. */
    private const MONTH_COLORS = [
        1  => '#a855f7', // purple
        2  => '#ec4899', // pink
        3  => '#f43f5e', // rose
        4  => '#f97316', // orange
        5  => '#f59e0b', // amber
        6  => '#84cc16', // lime
        7  => '#22c55e', // green
        8  => '#14b8a6', // teal
        9  => '#06b6d4', // cyan
        10 => '#3b82f6', // blue
        11 => '#6366f1', // indigo
        12 => '#8b5cf6', // violet
    ];

    /**
     * Build the year-review payload for a user.
     *
     * NOTE ON $opts KEYS: this method takes camelCase keys (minMinutes, minKm,
     * maxAcc, deviceId). The HTTP query string uses snake_case (min_minutes,
     * min_km, max_acc, device_id); YearReviewController::api() is the only place
     * that translates between the two. Passing snake_case here silently falls
     * back to the defaults — which reads exactly like "the maths is broken", so
     * two independent code reviews were misled by it.
     *
     * @param int   $userId   Owner of the devices to include
     * @param int   $year     Calendar year
     * @param array $opts     gap, minMinutes, minKm, maxAcc, deviceId
     * @return array{year:int,totalKm:float,totalTrips:int,months:array,monthsActive:int,daysCovered:int}
     */
    public static function build(int $userId, int $year, array $opts = []): array
    {
        $gapMinutes = self::intOpt($opts, 'gap', self::DEFAULT_GAP_MINUTES, 5, 720);
        $minMinutes = self::intOpt($opts, 'minMinutes', self::DEFAULT_MIN_MINUTES, 0, 1440);
        $minKm      = self::floatOpt($opts, 'minKm', self::DEFAULT_MIN_KM, 0.0, 1000.0);
        $maxAcc     = self::intOpt($opts, 'maxAcc', self::DEFAULT_MAX_ACC, 1, 10000);
        $deviceId   = isset($opts['deviceId']) && $opts['deviceId'] !== 'all'
            ? (int) $opts['deviceId']
            : null;

        // ── Year bounds (local timezone) ────────────────────────────────────
        $tz = new DateTimeZone(getenv('TZ') ?: 'UTC');
        $start = (new DateTimeImmutable("{$year}-01-01 00:00:00", $tz))->getTimestamp();
        $end   = (new DateTimeImmutable(($year + 1) . "-01-01 00:00:00", $tz))->getTimestamp();

        // ── Fetch points ────────────────────────────────────────────────────
        $sql = 'SELECT l.device_id, l.lat, l.lon, l.tst, l.acc
                  FROM locations l
                 WHERE l.device_id IN (SELECT id FROM devices WHERE user_id = ?)
                   AND l.tst >= ? AND l.tst < ?
                   AND l.lat IS NOT NULL AND l.lon IS NOT NULL';
        $params = [$userId, $start, $end];

        if ($deviceId !== null) {
            $sql .= ' AND l.device_id = ?';
            $params[] = $deviceId;
        }

        // Accuracy filter: keep rows with no accuracy reported, drop the rest.
        $sql .= ' ORDER BY l.device_id, l.tst';
        $rows = Database::query($sql, $params);

        // Defensive: the aggregation below assumes chronological order per
        // device. ORDER BY should guarantee it, but a misbehaving driver or a
        // driver-level result shuffle would silently corrupt the trip math.
        usort($rows, static function (array $a, array $b): int {
            return [$a['device_id'], $a['tst']] <=> [$b['device_id'], $b['tst']];
        });

        if (empty($rows)) {
            return [
                'year'         => $year,
                'totalKm'      => 0.0,
                'totalTrips'   => 0,
                'monthsActive' => 0,
                'daysCovered'  => 0,
                'months'       => [],
            ];
        }

        // ── Clean + split per device, then detect trips ─────────────────────
        $byDevice = [];
        $daysSeen = [];
        foreach ($rows as $r) {
            $acc = $r['acc'] !== null ? (float) $r['acc'] : null;
            if ($acc !== null && $acc > $maxAcc) {
                continue;
            }
            $dev = (int) $r['device_id'];
            $byDevice[$dev][] = [
                'lat' => (float) $r['lat'],
                'lon' => (float) $r['lon'],
                'tst' => (int) $r['tst'],
            ];
            $daysSeen[self::dateOf((int) $r['tst'], $tz)] = true;
        }

        $gapSeconds = $gapMinutes * 60;
        $minSeconds = $minMinutes * 60;
        $minMeters  = $minKm * 1000.0;

        // Accumulators keyed by month number (1..12)
        $monthKm     = [];
        $monthPoints = [];
        $totalKm     = 0.0;
        $totalTrips  = 0;
        // Individual trips, in chronological order. The frontend animates these
        // one by one (camera first, then the line) so the map is never moving
        // while a path is being drawn.
        $trips       = [];
        $tripSeq     = 0;
        $relocations = [];

        foreach ($byDevice as $points) {
            $segmentStart = 0;
            $count = count($points);

            // Cache leg distances computed during break detection so scoreTrip()
            // does not pay for the same haversine() calls a second time.
            $legCache = [];

            for ($i = 1; $i <= $count; $i++) {
                $break = ($i === $count); // flush the final segment
                if (!$break) {
                    $prev = $points[$i - 1];
                    $curr = $points[$i];
                    $timeGap = $curr['tst'] - $prev['tst'];
                    $jump = PlaceDetector::haversine($prev['lat'], $prev['lon'], $curr['lat'], $curr['lon']);
                    $legCache[$i - 1] = $jump;

                    // A jump only signals a data gap when it implies a speed no
                    // road vehicle reaches. A 7 km hop over 5 minutes is normal
                    // highway driving; 7 km in 10 seconds is a missing chunk.
                    $jumpIsImplausible = false;
                    if ($jump > self::MIN_JUMP_METERS && $timeGap > 0) {
                        $impliedKmh = ($jump / 1000) / ($timeGap / 3600);
                        $jumpIsImplausible = $impliedKmh > self::MAX_IMPLIED_KMH;
                    }

                    $break = ($timeGap > $gapSeconds) || $jumpIsImplausible;

                    // Before cutting, decide whether this gap is a relocation we
                    // should animate rather than a hole we should drop. Note this
                    // fires precisely when jumpIsImplausible is true: a flight is
                    // "impossible" for a car (>250 km/h) yet perfectly normal for
                    // a plane, which is why asRelocation has its own, higher cap.
                    if ($timeGap > $gapSeconds) {
                        $relocation = self::asRelocation($prev, $curr, $timeGap);
                        if ($relocation !== null) {
                            $relocations[] = $relocation;
                        }
                    }
                }

                if ($break) {
                    $segment = array_slice($points, $segmentStart, $i - $segmentStart);
                    // Re-index from 0: legCache keys are absolute point offsets, but
                    // scoreTrip() looks them up relative to the segment. Slicing with
                    // preserve_keys left keys like [3,4] where [0,1] was expected, so
                    // every segment after the first silently fell back to
                    // recalculating haversine.
                    $segmentLegs = array_slice($legCache, $segmentStart, $i - $segmentStart - 1);
                    $segmentStart = $i;
                    $trip = self::scoreTrip($segment, $segmentLegs, $minSeconds, $minMeters);
                    if ($trip === null) {
                        continue;
                    }
                    $totalTrips++;
                    $totalKm += $trip['meters'];

                    // Attribute every leg AND its points to the month of the leg's
                    // starting timestamp, using one timezone throughout. Both the
                    // monthly km and the drawn polyline must agree, otherwise a trip
                    // crossing a month boundary shows km in a month that has no
                    // points (and therefore never renders) while drawing those points
                    // in the previous month's colour.
                    foreach ($trip['legs'] as $leg) {
                        $m = self::monthOf($leg['tst'], $tz);
                        $monthKm[$m] = ($monthKm[$m] ?? 0.0) + $leg['meters'];
                        $monthPoints[$m][] = [
                            'lat' => $leg['fromLat'],
                            'lon' => $leg['fromLon'],
                            'tst' => $leg['tst'],
                        ];
                    }
                    // Close the trip with its final point so the last leg is drawn.
                    // $count is the device-wide point count, not the segment's, so
                    // index the segment itself rather than relying on a fallback.
                    $last = $segment[count($segment) - 1];
                    $lastMonth = self::monthOf((int) $last['tst'], $tz);
                    $monthPoints[$lastMonth][] = $last;

                    $trips[] = self::tripPayload(
                        $segment,
                        $trip['meters'],
                        ++$tripSeq,
                        $tz
                    );
                }
            }
        }

        // ── Fold relocations into the monthly totals ────────────────────────
        // They carry real kilometres (you did travel that far) but no recorded
        // track. Count the distance and register both endpoints so the month
        // renders and the counter stays in step with `totalKm`.
        foreach ($relocations as $idx => $rel) {
            $month = self::monthOf((int) $rel['from']['tst'], $tz);
            $monthKm[$month] = ($monthKm[$month] ?? 0.0) + $rel['meters'];
            $monthPoints[$month][] = [
                'lat' => $rel['from']['lat'],
                'lon' => $rel['from']['lon'],
                'tst' => (int) $rel['from']['tst'],
            ];
            $monthPoints[$month][] = [
                'lat' => $rel['to']['lat'],
                'lon' => $rel['to']['lon'],
                'tst' => (int) $rel['to']['tst'],
            ];
            $totalKm += $rel['meters'];

            $relocations[$idx] = [
                'id'         => 'r' . ($idx + 1),
                'kind'       => 'relocation',
                'month'      => $month,
                'color'      => self::MONTH_COLORS[$month] ?? '#9ca3af',
                'km'         => round($rel['meters'] / 1000, 1),
                'minutes'    => (int) round($rel['seconds'] / 60),
                'from'       => (int) $rel['from']['tst'],
                'to'         => (int) $rel['to']['tst'],
                'bounds'     => [
                    [round(min($rel['from']['lat'], $rel['to']['lat']), 6), round(min($rel['from']['lon'], $rel['to']['lon']), 6)],
                    [round(max($rel['from']['lat'], $rel['to']['lat']), 6), round(max($rel['from']['lon'], $rel['to']['lon']), 6)],
                ],
                'line'       => [
                    [round($rel['from']['lat'], 6), round($rel['from']['lon'], 6)],
                    [round($rel['to']['lat'], 6), round($rel['to']['lon'], 6)],
                ],
                'points'     => [],
                'pointCount' => 0,
            ];
        }

        // ── Assemble months (cumulative, in chronological order) ────────────
        // Union of both keys: a month can hold kilometres without rendered
        // points (the trip's tail crossed into it), or points without km.
        $activeMonths = array_keys($monthPoints + $monthKm);
        sort($activeMonths);

        $cumulative = 0.0;
        $months = [];

        foreach ($activeMonths as $month) {
            $pts = $monthPoints[$month] ?? [];
            $cumulative += $monthKm[$month] ?? 0.0;
            $months[] = [
                'month'        => $month,
                'label'        => self::monthLabel($month),
                'color'        => self::MONTH_COLORS[$month] ?? '#9ca3af',
                'kmMonth'      => round(($monthKm[$month] ?? 0.0) / 1000, 1),
                'kmCumulative' => round($cumulative / 1000, 1),
                'points'       => self::thinPoints($pts, self::MAX_POINTS_PER_MONTH),
                'pointCount'   => count($pts),
            ];
        }

        return [
            'year'         => $year,
            'totalKm'      => round($totalKm / 1000, 1),
            'totalTrips'   => $totalTrips,
            'monthsActive' => count($months),
            'daysCovered'  => count($daysSeen),
            'months'       => $months,
            'trips'        => $trips,
            'relocations'  => $relocations,
            'params'       => [
                'gapMinutes' => $gapMinutes,
                'minMinutes' => $minMinutes,
                'minKm'      => $minKm,
                'maxAcc'     => $maxAcc,
            ],
        ];
    }

    /**
     * Score one candidate segment as a trip.
     *
     * @param array<int,array{lat:float,lon:float,tst:int}> $segment
     * @param array<int,float> $legDistances Pre-computed haversine metres keyed
     *        by the index of the leg's starting point inside $segment
     * @return array{meters:float,legs:array<int,array{meters:float,tst:int,fromLat:float,fromLon:float}>}|null
     */
    private static function scoreTrip(array $segment, array $legDistances, int $minSeconds, float $minMeters): ?array
    {
        $count = count($segment);
        if ($count < 2) {
            return null;
        }

        $duration = $segment[$count - 1]['tst'] - $segment[0]['tst'];
        if ($duration < $minSeconds) {
            return null;
        }

        $meters = 0.0;
        $legs   = [];
        for ($i = 1; $i < $count; $i++) {
            $legMeters = $legDistances[$i - 1] ?? null;
            if ($legMeters === null) {
                $legMeters = PlaceDetector::haversine(
                    $segment[$i - 1]['lat'],
                    $segment[$i - 1]['lon'],
                    $segment[$i]['lat'],
                    $segment[$i]['lon']
                );
            }
            $meters += $legMeters;
            $legs[] = [
                'meters'  => $legMeters,
                'tst'     => $segment[$i - 1]['tst'],
                'fromLat' => $segment[$i - 1]['lat'],
                'fromLon' => $segment[$i - 1]['lon'],
            ];
        }

        if ($meters < $minMeters) {
            return null;
        }

        return ['meters' => $meters, 'legs' => $legs];
    }

    /**
     * Decide whether a long gap between two points is a relocation worth
     * animating, and build its payload.
     *
     * Conditions: the gap is long enough that no continuous track exists, the
     * distance is worth showing (>50 km), and the implied speed is plausible for
     * a flight or a coach — not so slow that it is really two stays, and not so
     * fast that the coordinates must be wrong.
     *
     * @param array{lat:float,lon:float,tst:int} $prev
     * @param array{lat:float,lon:float,tst:int} $curr
     * @return array|null Payload with an empty `points` and a `line` of two ends
     */
    private static function asRelocation(array $prev, array $curr, int $gapSeconds): ?array
    {
        if ($gapSeconds < self::RELOCATION_MIN_GAP_SECONDS
            || $gapSeconds > self::RELOCATION_MAX_GAP_SECONDS) {
            return null;
        }

        $meters = PlaceDetector::haversine($prev['lat'], $prev['lon'], $curr['lat'], $curr['lon']);
        if ($meters < self::RELOCATION_MIN_METERS) {
            return null;
        }

        $kmh = ($meters / 1000) / ($gapSeconds / 3600);
        if ($kmh > self::RELOCATION_MAX_KMH) {
            return null;
        }

        return [
            'from'    => $prev,
            'to'      => $curr,
            'meters'  => $meters,
            'seconds' => $gapSeconds,
        ];
    }

    /**
     * Build one trip's animation payload.
     *
     * Points are thinned per trip (not per month) so a long haul keeps its shape
     * while a short hop stays cheap. `bounds` is precomputed server-side so the
     * frontend can frame the camera without walking the points itself.
     *
     * @param array<int,array{lat:float,lon:float,tst:int}> $segment
     * @return array{id:int,month:int,color:string,km:float,minutes:int,from:int,to:int,bounds:array,points:array,pointCount:int}
     */
    private static function tripPayload(array $segment, float $meters, int $id, DateTimeZone $tz): array
    {
        $first = $segment[0];
        $last  = $segment[count($segment) - 1];
        $month = self::monthOf((int) $first['tst'], $tz);

        $minLat = $minLon = INF;
        $maxLat = $maxLon = -INF;
        foreach ($segment as $p) {
            if ($p['lat'] < $minLat) $minLat = $p['lat'];
            if ($p['lat'] > $maxLat) $maxLat = $p['lat'];
            if ($p['lon'] < $minLon) $minLon = $p['lon'];
            if ($p['lon'] > $maxLon) $maxLon = $p['lon'];
        }

        return [
            'id'         => $id,
            'month'      => $month,
            'color'      => self::MONTH_COLORS[$month] ?? '#9ca3af',
            'km'         => round($meters / 1000, 1),
            'minutes'    => (int) round(((int) $last['tst'] - (int) $first['tst']) / 60),
            'from'       => (int) $first['tst'],
            'to'         => (int) $last['tst'],
            'bounds'     => [
                [round($minLat, 6), round($minLon, 6)],
                [round($maxLat, 6), round($maxLon, 6)],
            ],
            'points'     => self::thinPoints($segment, self::MAX_POINTS_PER_TRIP),
            'pointCount' => count($segment),
        ];
    }

    /**
     * Reduce a month's points to at most $max by even sampling, while always
     * keeping the first and last point so the drawn path stays closed.
     *
     * @param array<int,array{lat:float,lon:float,tst:int}> $points
     * @return array<int,array{0:float,1:float}> [lat, lon] pairs for Leaflet
     */
    private static function thinPoints(array $points, int $max): array
    {
        $count = count($points);
        if ($count <= $max) {
            $slice = $points;
        } else {
            $slice = [];
            $step = ($count - 1) / ($max - 1);
            for ($i = 0; $i < $max; $i++) {
                $slice[] = $points[(int) round($i * $step)];
            }
        }

        return array_map(
            static fn(array $p): array => [round($p['lat'], 6), round($p['lon'], 6)],
            $slice
        );
    }

    private static function monthLabel(int $month): string
    {
        static $labels = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Aug',
            9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec',
        ];
        return $labels[$month] ?? '?';
    }

    private static function intOpt(array $opts, string $key, int $default, int $min, int $max): int
    {
        if (!isset($opts[$key]) || !is_numeric($opts[$key])) {
            return $default;
        }
        return max($min, min($max, (int) $opts[$key]));
    }

    private static function floatOpt(array $opts, string $key, float $default, float $min, float $max): float
    {
        if (!isset($opts[$key]) || !is_numeric($opts[$key])) {
            return $default;
        }
        return max($min, min($max, (float) $opts[$key]));
    }
}
