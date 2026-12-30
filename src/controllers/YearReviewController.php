<?php
/**
 * YearReviewController — "Year in review" travel timeline.
 * Renders the animated page and serves its aggregated JSON payload.
 */

declare(strict_types=1);

require_once __DIR__ . '/../lib/PlaceDetector.php';
require_once __DIR__ . '/../lib/YearReview.php';

class YearReviewController
{
    // ── GET /year-review ────────────────────────────────────────────────────
    public static function page(array $query = [], array $body = []): void
    {
        $username = $_SESSION['username'];
        $authMode = getenv('AUTH_MODE') ?: 'local';
        $isAdmin  = ($_SESSION['role'] ?? 'user') === 'admin';

        if ($authMode === 'authelia') {
            $dbUser  = Database::queryOne('SELECT id FROM users WHERE username = ?', [$username]);
            $devices = $dbUser
                ? Database::query('SELECT * FROM devices WHERE user_id = ? ORDER BY name', [$dbUser['id']])
                : [];
        } else {
            $devices = Database::query('SELECT * FROM devices WHERE user_id = ? ORDER BY name', [$_SESSION['user_id']]);
        }

        // Available years: earliest and latest location timestamps for this user.
        $bounds = Database::queryOne(
            'SELECT MIN(l.tst) AS min_tst, MAX(l.tst) AS max_tst
               FROM locations l
              WHERE l.device_id IN (SELECT id FROM devices WHERE user_id = ?)',
            [$authMode === 'authelia' ? ($dbUser['id'] ?? -1) : $_SESSION['user_id']]
        );

        $tz = new DateTimeZone(getenv('TZ') ?: 'UTC');
        $currentYear = (int) (new DateTimeImmutable('now', $tz))->format('Y');
        $firstYear = $bounds && $bounds['min_tst']
            ? (int) (new DateTimeImmutable('@' . (int) $bounds['min_tst']))->setTimezone($tz)->format('Y')
            : $currentYear;
        $lastYear = $bounds && $bounds['max_tst']
            ? (int) (new DateTimeImmutable('@' . (int) $bounds['max_tst']))->setTimezone($tz)->format('Y')
            : $currentYear;

        $years = [];
        for ($y = $lastYear; $y >= $firstYear; $y--) {
            $years[] = $y;
        }
        if (empty($years)) {
            $years = [$currentYear];
        }

        View::render('year_review', [
            'username'   => $username,
            'devices'    => $devices,
            'isAdmin'    => $isAdmin,
            'years'      => $years,
            'defaultYear' => $years[0],
            'fullScreen' => true,
        ], 'layout');
    }

    // ── GET /api/year-review ────────────────────────────────────────────────
    public static function api(array $query = [], array $body = []): void
    {
        header('Content-Type: application/json');

        $authMode = getenv('AUTH_MODE') ?: 'local';
        $username = $_SESSION['username'] ?? null;

        if ($authMode === 'authelia') {
            $dbUser = $username ? Database::queryOne('SELECT id FROM users WHERE username = ?', [$username]) : null;
            $userId = $dbUser['id'] ?? null;
        } else {
            $userId = $_SESSION['user_id'] ?? null;
        }

        if (!$userId) {
            http_response_code(403);
            echo json_encode(['error' => 'User not found']);
            exit;
        }

        $tz = new DateTimeZone(getenv('TZ') ?: 'UTC');
        $year = isset($query['year']) && is_numeric($query['year'])
            ? (int) $query['year']
            : (int) (new DateTimeImmutable('now', $tz))->format('Y');

        if ($year < 1970 || $year > 2100) {
            http_response_code(400);
            echo json_encode(['error' => 'year out of range']);
            exit;
        }

        $opts = [
            'gap'        => $query['gap'] ?? null,
            'minMinutes' => $query['min_minutes'] ?? null,
            'minKm'      => $query['min_km'] ?? null,
            'maxAcc'     => $query['max_acc'] ?? null,
            'deviceId'   => $query['device_id'] ?? null,
        ];

        try {
            $payload = YearReview::build((int) $userId, $year, array_filter(
                $opts,
                static fn($v): bool => $v !== null && $v !== ''
            ));
            echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $e) {
            // Log the detail, return a generic message: PDO exception text leaks
            // schema details, file paths and driver internals to the client.
            error_log('[year-review] ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['error' => 'Could not build the year review']);
        }
        exit;
    }
}
