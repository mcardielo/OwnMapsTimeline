<?php
/** @var array $devices @var array $years @var int $defaultYear @var string $username */
$title = 'Travel Timeline';
$headExtra = '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />' . "\n"
    . '    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>';
?>


<style>
    #map { position: fixed; inset: 0; background: #0b1220; }

    .yr-overlay {
        position: fixed; inset: 0; pointer-events: none;
        display: flex; flex-direction: column;
        justify-content: space-between;
        font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
    }
    .yr-top {
        padding: 32px 40px;
        display: flex; align-items: flex-start; justify-content: space-between;
        gap: 24px;
    }
    .yr-title {
        color: #fff; font-size: 30px; font-weight: 800; letter-spacing: -0.02em;
        text-shadow: 0 2px 24px rgba(0,0,0,.85), 0 0 2px rgba(0,0,0,.9);
        line-height: 1.1;
    }
    .yr-title small {
        display: block; font-size: 13px; font-weight: 600; opacity: .7;
        letter-spacing: .18em; text-transform: uppercase; margin-bottom: 6px;
    }
    .yr-km {
        color: #fff; font-size: 64px; font-weight: 800; letter-spacing: -0.03em;
        text-align: right; line-height: 1; font-variant-numeric: tabular-nums;
        text-shadow: 0 2px 32px rgba(0,0,0,.85), 0 0 2px rgba(0,0,0,.9);
    }
    .yr-km span { font-size: 26px; font-weight: 700; opacity: .75; margin-left: 4px; }
    .yr-month {
        color: #fff; font-size: 14px; font-weight: 700; letter-spacing: .2em;
        text-transform: uppercase; opacity: .85; text-align: right; margin-top: 8px;
        text-shadow: 0 2px 16px rgba(0,0,0,.9);
        transition: opacity .3s;
    }

    .yr-bottom { padding: 32px 40px 44px; }
    .yr-stats {
        display: flex; gap: 48px; align-items: flex-end;
        opacity: 0; transform: translateY(12px);
        transition: opacity .8s ease, transform .8s ease;
    }
    .yr-stats.show { opacity: 1; transform: none; }
    .yr-stat-label {
        color: rgba(255,255,255,.6); font-size: 11px; font-weight: 700;
        letter-spacing: .22em; text-transform: uppercase; margin-bottom: 4px;
        text-shadow: 0 1px 8px rgba(0,0,0,.9);
    }
    .yr-stat-value {
        color: #fff; font-size: 34px; font-weight: 800; line-height: 1;
        font-variant-numeric: tabular-nums;
        text-shadow: 0 2px 24px rgba(0,0,0,.9);
    }

    /* ── Controls ── */
    .yr-controls {
        position: fixed; left: 50%; transform: translateX(-50%); bottom: 24px;
        display: flex; gap: 10px; align-items: center; z-index: 900;
        background: rgba(15,23,42,.82); backdrop-filter: blur(14px);
        border: 1px solid rgba(255,255,255,.12);
        padding: 10px 14px; border-radius: 999px;
        box-shadow: 0 12px 40px rgba(0,0,0,.5);
    }
    .yr-controls select, .yr-controls button {
        font-family: inherit; font-size: 13px; font-weight: 600;
        border-radius: 999px; border: 1px solid rgba(255,255,255,.14);
        background: rgba(255,255,255,.07); color: #e2e8f0;
        padding: 7px 14px; cursor: pointer; transition: background .15s;
        outline: none;
    }
    .yr-controls select:hover, .yr-controls button:hover { background: rgba(255,255,255,.16); }
    .yr-controls select:focus-visible, .yr-controls button:focus-visible,
    .yr-controls a:focus-visible {
        outline: 2px solid #60a5fa; outline-offset: 2px;
    }
    .yr-controls button.primary {
        background: #2563eb; border-color: #3b82f6; color: #fff; padding: 7px 22px;
    }
    .yr-controls button.primary:hover { background: #1d4ed8; }
    .yr-controls button.on {
        background: rgba(37,99,235,.35); border-color: rgba(59,130,246,.7); color: #dbeafe;
    }
    .yr-controls select option { background: #0f172a; color: #e2e8f0; }

    .yr-loading {
        position: fixed; inset: 0; display: flex; align-items: center; justify-content: center;
        background: rgba(11,18,32,.9); color: #fff; z-index: 1000;
        font-family: ui-sans-serif, system-ui, sans-serif; font-size: 15px; font-weight: 600;
    }
    .yr-loading.hidden { display: none; }
    .yr-controls .hidden { display: none; }
    .yr-empty {
        position: fixed; inset: 0; display: flex; align-items: center; justify-content: center;
        color: #94a3b8; font-family: ui-sans-serif, system-ui, sans-serif;
        font-size: 15px; z-index: 800; text-align: center; padding: 24px;
    }
    .yr-empty.hidden { display: none; }
    @media (max-width: 720px) {
        .yr-km { font-size: 42px; }
        .yr-title { font-size: 20px; }
        .yr-top { padding: 20px; }
        .yr-bottom { padding: 20px 20px 96px; }
        .yr-stats { gap: 24px; }
        .yr-stat-value { font-size: 22px; }
    }

    /* ── Controls: keep them usable on a phone ── */
    .yr-controls {
        flex-wrap: wrap;
        justify-content: center;
        max-width: calc(100vw - 24px);
        box-sizing: border-box;
    }
    /* Hidden during playback but revealed on pointer movement, so the animation
       stays clean while Stop remains reachable. `visibility` (not `display`)
       keeps the buttons focusable for keyboard users and avoids a layout jump. */
    .yr-controls.is-hidden {
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transition: opacity .25s ease, visibility .25s;
    }
    .yr-controls {
        transition: opacity .25s ease, visibility .25s;
    }
    @media (max-width: 720px) {
        .yr-controls {
            left: 12px; right: 12px; bottom: 12px;
            transform: none;
            padding: 8px 10px;
            gap: 6px;
            border-radius: 18px;
        }
        .yr-controls select,
        .yr-controls button {
            font-size: 12px;
            padding: 6px 10px;
            flex: 1 1 auto;
            min-width: 0;
        }
        /* Four selects (year, device, zoom, line) wrap two-up; the device select
           keeps the full width and Start keeps the primary weight. */
        .yr-controls select { flex: 1 1 calc(50% - 3px); }
        .yr-controls select#yrDevice { flex: 1 1 100%; }
        .yr-controls button.primary { flex: 1 1 100%; }
        .yr-controls button#yrStop { flex: 1 1 100%; }
        .yr-controls button.primary { flex: 2 1 auto; padding: 8px 12px; }
        .yr-controls .yr-back { flex: 0 0 auto; display: flex; }
        .yr-controls .yr-back button { padding: 6px 10px; }
        .yr-bottom { padding-bottom: 140px; }
    }
    @media (max-width: 420px) {
        .yr-controls button { font-size: 11px; padding: 6px 8px; }
        .yr-km { font-size: 34px; }
        .yr-stats { gap: 16px; flex-wrap: wrap; }
    }
</style>

<div id="map"></div>

<div class="yr-overlay">
    <div class="yr-top">
        <div>
            <div class="yr-title">
                <small>My Travel Timeline</small>
                <span id="yrYearLabel"><?= (int) $defaultYear ?></span>
            </div>
        </div>
        <div>
            <div class="yr-km"><span id="yrKmValue">0</span><span>km</span></div>
            <div class="yr-month" id="yrMonthLabel">&nbsp;</div>
        </div>
    </div>

    <div class="yr-bottom">
        <div class="yr-stats" id="yrStats">
            <div>
                <div class="yr-stat-label">Total distance</div>
                <div class="yr-stat-value"><span id="yrTotalKm">0</span> <span style="font-size:16px;opacity:.6">km</span></div>
            </div>
            <div>
                <div class="yr-stat-label">Trips</div>
                <div class="yr-stat-value" id="yrTotalTrips">0</div>
            </div>
            <div>
                <div class="yr-stat-label">Months active</div>
                <div class="yr-stat-value" id="yrMonthsActive">0</div>
            </div>
            <div>
                <div class="yr-stat-label">Days tracked</div>
                <div class="yr-stat-value" id="yrDaysCovered">0</div>
            </div>
        </div>
    </div>
</div>

<div class="yr-controls" id="yrControls">
    <select id="yrYear" onchange="window._yrDeviceChanged()">
        <?php foreach ($years as $y): ?>
            <option value="<?= (int) $y ?>" <?= $y === $defaultYear ? 'selected' : '' ?>><?= (int) $y ?></option>
        <?php endforeach; ?>
    </select>
    <?php if (count($devices) > 0): ?>
    <select id="yrDevice" onchange="window._yrDeviceChanged()">
        <?php if (count($devices) > 1): ?>
            <option value="">Select a device…</option>
        <?php endif; ?>
        <?php foreach ($devices as $d): ?>
            <option value="<?= (int) $d['id'] ?>"><?= View::esc($d['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <?php endif; ?>
    <button class="primary" id="yrStart" onclick="window._yrStart()">▶ Start</button>
    <button id="yrStop" class="hidden" onclick="window._yrStop()">■ Stop</button>
    <select id="yrZoom" onchange="window._yrZoomChanged()" title="How closely the camera frames each journey">
        <option value="11" selected>Zoom · wide</option>
        <option value="12">Zoom · normal</option>
        <option value="13">Zoom · close</option>
        <option value="14">Zoom · closer</option>
        <option value="15">Zoom · max</option>
    </select>
    <select id="yrWeight" onchange="window._yrWeightChanged()" title="How thick the drawn path is">
        <option value="3.5">Line · thin</option>
        <option value="5" selected>Line · normal</option>
        <option value="7">Line · thick</option>
        <option value="9">Line · bold</option>
    </select>
    <button id="yrCam" class="on" aria-pressed="true" onclick="window._yrToggleCamera()" title="Follow the path with the camera">🎥 Follow</button>
    <a href="/" class="yr-back"><button type="button">← Map</button></a>
</div>

<div class="yr-loading hidden" id="yrLoading">Loading your timeline…</div>
<div class="yr-empty hidden" id="yrEmpty">No location data for this year.</div>
<div class="yr-empty" id="yrPrompt">Pick a device and press Start to play your year.</div>

<script>
(function () {
    'use strict';

    // ── Map setup ───────────────────────────────────────────────────────────
    var map = L.map('map', { zoomControl: false, attributionControl: false }).setView([20, 0], 2);
    L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
        maxZoom: 17
    }).addTo(map);
    L.control.zoom({ position: 'bottomright' }).addTo(map);

    // ── State ───────────────────────────────────────────────────────────────
    var data = null;
    var drawnLayers = [];   // accumulated polylines
    var activeLine = null;  // polyline currently being animated
    var rafId = null;
    var playing = false;
    var animId = 0;         // increments on every cancel; stale frames bail out
    var animStep = 0;       // index of month currently animating
    var fetchCtrl = null;   // aborts the in-flight request on year/device change

    var PAUSE_BETWEEN = 120;        // ms pause between journeys

    // ── Journey animation ───────────────────────────────────────────────────
    // Per-journey pacing. Shorter than the previous 1500/1800 ms because a full
    // year is ~143 journeys: 5 minutes was too slow to sit through.
    var TRACE_DURATION = 700;       // ms to draw one recorded journey
    var RELOC_DURATION = 1200;      // ms for a flight (camera carries the motion)
    /**
     * Journeys shorter than this are drawn in place instead of moving the camera.
     * Lowered from 50: with tighter framing a 25 km hop is worth a camera move,
     * and the zoom ceiling keeps it from diving to street level.
     */
    var SHORT_TRIP_KM = 25;
    var timeline = null;            // built from data.trips + data.relocations
    var sequence = null;            // timeline with short hops merged into bursts
    var BURST_DURATION = 900;       // ms to draw a whole run of short journeys

    // Stroke widths. Wide framing made 3.5 px paths read as hairlines, so the
    // defaults are heavier and the value is exposed in the control bar.
    var LINE_WEIGHT = 5;            // recorded journey
    var LINE_WEIGHT_BURST = 3.5;    // inside a run of short hops
    var LINE_WEIGHT_RELOC = 2.5;    // dashed flight line (secondary by design)

    // ── Opening / closing choreography ──────────────────────────────────────
    var START_HIDE_MS = 2000;       // let the controls fade before the camera moves
    var PRIME_SETTLE_MS = 900;      // let the opening fit finish before drawing
    var END_HOLD_MS = 3000;         // hold the finished map before the bar returns
    /**
     * Run token. Separate from animId because Stop must also cancel the opening
     * and closing waits, which are not animation frames.
     */
    var runId = 0;

    var MONTH_NAMES = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun',
                       'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    function monthLabelOf(m) { return MONTH_NAMES[m] || '?'; }

    // ── Camera ──────────────────────────────────────────────────────────────
    // With trips spread across continents, a fixed world view makes every path
    // a few pixels wide. The camera follows the month being traced and flies to
    // the next one when it starts.
    var cameraEnabled = true;
    // Tighter framing: 11 left medium journeys looking half-empty, so the cap is
    // higher (closer) and the padding smaller (the path fills more of the screen).
    var CAMERA_MAX_ZOOM = 13;       // never closer than this, even for a tiny hop
    var CAMERA_PADDING = [40, 40];  // breathing room around a journey's bounds
    var CAMERA_FLY_SECONDS = 0.9;   // duration of the jump between months
    var camRafId = null;            // independent RAF loop for the camera

    // ── Helpers ─────────────────────────────────────────────────────────────
    function easeOutCubic(t) { return 1 - Math.pow(1 - t, 3); }

    function lerp(a, b, t) { return a + (b - a) * t; }

    function cancelAnim() {
        animId++;           // invalidate every in-flight frame and pending timeout
        playing = false;
        if (rafId) { cancelAnimationFrame(rafId); rafId = null; }
        if (camRafId) { cancelAnimationFrame(camRafId); camRafId = null; }
        if (activeLine) { map.removeLayer(activeLine); activeLine = null; }
    }

    // ── Camera helpers ──────────────────────────────────────────────────────

    /**
     * Bounding box of a month's points, or null if degenerate.
     *
     * A month whose points are all in the same spot (a stay, not a trip) yields
     * a zero-size box: flyToBounds would then target infinite zoom and snap to
     * maxZoom for no reason. Such months are left to the static frame instead.
     */
    function boundsOf(points) {
        if (!points || points.length < 2) return null;
        var b = L.latLngBounds(points[0], points[0]);
        for (var i = 1; i < points.length; i++) b.extend(points[i]);
        if (!b.isValid()) return null;
        var sw = b.getSouthWest(), ne = b.getNorthEast();
        if (sw.lat === ne.lat && sw.lng === ne.lng) return null; // zero-area
        return b;
    }

    /** Fit the map to a month's extent. */
    function flyToMonth(bounds) {
        if (!bounds || !cameraEnabled) return;
        map.flyToBounds(bounds, {
            padding: CAMERA_PADDING,
            maxZoom: CAMERA_MAX_ZOOM,
            duration: CAMERA_FLY_SECONDS,
            animate: true
        });
    }

    /**
     * Keep the camera framing the path as it grows.
     *
     * The traced line expands during the month, so a one-shot fitBounds at the
     * start would leave the tail running off-screen (a common case for long
     * international legs). This polls the rendered polyline's own bounds and
     * re-fits only when the visible area no longer contains it.
     *
     * Only one loop may exist at a time: it is cancelled here on entry, and it
     * also stops when the camera is switched off. Leaflet cancels an in-flight
     * flyTo when a new one starts, so re-fitting before the previous flight has
     * landed would make the view creep asynchronously and never settle — hence
     * the `flying` guard, released on the map's own moveend.
     */
    function startCameraFollow(myAnim) {
        if (camRafId) { cancelAnimationFrame(camRafId); camRafId = null; }
        if (!cameraEnabled) return;

        var lastFit = 0;
        // Block re-fitting while the opening flyTo is still in the air.
        var flying = true;
        var flyingSince = performance.now();

        function tick(now) {
            if (myAnim !== animId) {
                camRafId = null;   // stale: leave no dangling handle behind
                return;
            }
            if (!cameraEnabled) {
                camRafId = null;
                return;
            }

            // Safety net: moveend is not guaranteed (a fly can be cancelled by
            // another interaction), so clear the guard after the flight window.
            if (flying && now - flyingSince > (CAMERA_FLY_SECONDS * 1000) + 250) {
                flying = false;
            }

            if (!flying && activeLine && now - lastFit > 320) {
                var b = activeLine.getBounds();
                if (b && b.isValid() && !map.getBounds().contains(b)) {
                    lastFit = now;
                    flying = true;
                    flyingSince = now;
                    map.flyToBounds(b, {
                        padding: CAMERA_PADDING,
                        maxZoom: CAMERA_MAX_ZOOM,
                        duration: 0.6,
                        animate: true
                    });
                }
            }
            camRafId = requestAnimationFrame(tick);
        }

        camRafId = requestAnimationFrame(tick);
    }

    function clearAll() {
        cancelAnim();
        drawnLayers.forEach(function (l) { map.removeLayer(l); });
        drawnLayers = [];
    }

    function setKm(value) {
        document.getElementById('yrKmValue').textContent =
            Math.round(value).toLocaleString('en-US');
    }

    function setMonth(label) {
        document.getElementById('yrMonthLabel').textContent = label || '\u00a0';
    }

    // ── Interpolate along a polyline at fraction t (0..1) ────────────────────
    function partialPolyline(points, t) {
        if (points.length < 2) return points.slice();
        if (t <= 0) return [points[0]];
        if (t >= 1) return points.slice();

        // Cumulative segment lengths in degrees (close enough for visual tracing)
        var seg = [];
        var total = 0;
        for (var i = 1; i < points.length; i++) {
            var dx = points[i][1] - points[i - 1][1];
            var dy = points[i][0] - points[i - 1][0];
            var d = Math.sqrt(dx * dx + dy * dy);
            seg.push(d);
            total += d;
        }
        if (total === 0) return points.slice();

        var target = total * t;
        var out = [points[0]];
        var acc = 0;
        for (var j = 0; j < seg.length; j++) {
            if (acc + seg[j] <= target) {
                out.push(points[j + 1]);
                acc += seg[j];
            } else {
                var local = seg[j] === 0 ? 0 : (target - acc) / seg[j];
                out.push([
                    lerp(points[j][0], points[j + 1][0], local),
                    lerp(points[j][1], points[j + 1][1], local)
                ]);
                break;
            }
        }
        return out;
    }

    // ── Animate one month ───────────────────────────────────────────────────
    // ── Journey timeline ────────────────────────────────────────────────────
    // Animation is driven by individual journeys, not by months. A month is a
    // calendar bucket; a journey is what actually happened ("Mexico to Tokyo"),
    // and it lets the camera move first and only then draw — so the line is
    // never rendered while the projection is changing, which was what made
    // paths look like they landed in the wrong place.
    //
    // Two kinds exist:
    //   track      — a recorded path, drawn progressively point by point
    //   relocation — a long gap with no GPS in between (a flight); no path to
    //                draw, so the camera flies origin -> destination and the
    //                kilometre counter climbs during the flight.
    function buildTimeline() {
        var items = [];
        (data.trips || []).forEach(function (t) {
            items.push({
                kind: 'track',
                at: t.from,
                month: t.month,
                color: t.color,
                km: t.km,
                points: t.points,
                bounds: t.bounds
            });
        });
        (data.relocations || []).forEach(function (r) {
            items.push({
                kind: 'relocation',
                at: r.from,
                month: r.month,
                color: r.color,
                km: r.km,
                line: r.line,
                bounds: r.bounds
            });
        });
        items.sort(function (a, b) { return a.at - b.at; });

        // Running total so the counter climbs monotonically across journeys.
        var running = 0;
        items.forEach(function (it) {
            it.startKm = running;
            running += it.km || 0;
            it.endKm = running;
        });
        return items;
    }

    /**
     * Collapse consecutive short journeys of the same month into one burst.
     *
     * A year holds ~143 journeys. Playing each one individually takes minutes,
     * and most of them are local hops that add nothing to the story. Long
     * journeys and flights stay individual — those are the moments worth
     * watching — while runs of short hops merge into a single quick flash that
     * still draws every path, just faster.
     */
    function groupShortTrips(items) {
        var out = [];
        var burst = null;

        function flush() {
            if (burst) { out.push(burst); burst = null; }
        }

        items.forEach(function (it) {
            var isShort = it.kind === 'track' && (it.km || 0) < SHORT_TRIP_KM;

            if (!isShort) {
                flush();
                out.push(it);
                return;
            }

            // Extend the current burst only while the month does not change, so
            // the colour and the month label stay coherent.
            if (burst && burst.month === it.month) {
                burst.parts.push(it);
                burst.endKm = it.endKm;
                burst.km += it.km || 0;
                burst.to = it.at;
            } else {
                flush();
                burst = {
                    kind: 'burst',
                    at: it.at,
                    to: it.at,
                    month: it.month,
                    color: it.color,
                    km: it.km || 0,
                    startKm: it.startKm,
                    endKm: it.endKm,
                    parts: [it]
                };
            }
        });
        flush();
        return out;
    }

    /**
     * Camera target for a journey.
     *
     * Journeys under RELOCATION_MIN_KM (50 km) are drawn inside the current
     * frame instead of pushing the camera to street level: with ~143 journeys a
     * year, zooming to every short hop would be a strobe. Long journeys own the
     * camera, which is exactly the story the year is telling.
     */
    function journeyBounds(it) {
        var b = boundsOf(it.kind === 'relocation' ? it.line : it.points);
        if (!b) return null;
        if ((it.km || 0) < SHORT_TRIP_KM) return null;
        return b;
    }

    function drawJourney(it, myAnim, onDone) {
        if (it.kind === 'burst') { drawBurst(it, myAnim, onDone); return; }

        var isReloc = it.kind === 'relocation';
        var pts = isReloc ? it.line : it.points;

        if (!pts || pts.length < 2) { onDone(); return; }

        setMonth(monthLabelOf(it.month) + ' ' + data.year);

        var target = journeyBounds(it);

        if (target) {
            // Move first, draw after: wait for the camera to settle so the path
            // is projected in its final position from the very first frame.
            flyToMonth(target);
            map.once('moveend', function () {
                if (myAnim !== animId) return;
                beginTrace(it, pts, isReloc, myAnim, onDone);
            });
            // Safety net: moveend never fires if the fly is interrupted.
            setTimeout(function () {
                if (myAnim !== animId) return;
                if (!activeLine) beginTrace(it, pts, isReloc, myAnim, onDone);
            }, (CAMERA_FLY_SECONDS * 1000) + 400);
        } else {
            beginTrace(it, pts, isReloc, myAnim, onDone);
        }
    }

    /**
     * Draw a run of short journeys in one go.
     *
     * The camera is deliberately left alone here — hopping between local trips
     * would strobe — and every path in the run is drawn as the shared progress
     * advances, so nothing is skipped, just compressed.
     */
    function drawBurst(burst, myAnim, onDone) {
        if (myAnim !== animId) return;

        setMonth(monthLabelOf(burst.month) + ' ' + data.year);

        var lines = [];
        burst.parts.forEach(function (p) {
            if (!p.points || p.points.length < 2) return;
            var line = L.polyline([], {
                color: p.color,
                weight: LINE_WEIGHT_BURST,
                opacity: 0.75,
                smoothFactor: 1,
                lineJoin: 'round',
                lineCap: 'round'
            }).addTo(map);
            lines.push({ line: line, pts: p.points });
        });

        if (!lines.length) { onDone(); return; }

        var startedAt = performance.now();

        function frame(now) {
            if (myAnim !== animId) return;
            var t = Math.min(1, (now - startedAt) / BURST_DURATION);
            var eased = easeOutCubic(t);

            for (var i = 0; i < lines.length; i++) {
                // Stagger the start of each path so the run reads as a sequence
                // rather than every line growing at once.
                var share = 1 / lines.length;
                var localT = (eased - i * share * 0.6) / (share + 0.4);
                localT = Math.max(0, Math.min(1, localT));
                lines[i].line.setLatLngs(partialPolyline(lines[i].pts, localT));
            }
            setKm(lerp(burst.startKm, burst.endKm, eased));

            if (t < 1) {
                rafId = requestAnimationFrame(frame);
            } else {
                for (var j = 0; j < lines.length; j++) {
                    lines[j].line.setLatLngs(lines[j].pts);
                    drawnLayers.push(lines[j].line);
                }
                setKm(burst.endKm);
                rafId = null;
                setTimeout(function () {
                    if (myAnim === animId) onDone();
                }, PAUSE_BETWEEN);
            }
        }

        rafId = requestAnimationFrame(frame);
    }

    function beginTrace(it, pts, isReloc, myAnim, onDone) {
        if (myAnim !== animId) return;

        activeLine = L.polyline([], {
            color: it.color,
            weight: isReloc ? LINE_WEIGHT_RELOC : LINE_WEIGHT,
            opacity: isReloc ? 0.65 : 0.92,
            dashArray: isReloc ? '6 8' : null,
            smoothFactor: 1,
            lineJoin: 'round',
            lineCap: 'round'
        }).addTo(map);

        var startedAt = performance.now();
        var duration = isReloc ? RELOC_DURATION : TRACE_DURATION;

        function frame(now) {
            if (myAnim !== animId) return;
            var t = Math.min(1, (now - startedAt) / duration);
            var eased = easeOutCubic(t);

            activeLine.setLatLngs(partialPolyline(pts, eased));
            setKm(lerp(it.startKm, it.endKm, eased));

            if (t < 1) {
                rafId = requestAnimationFrame(frame);
            } else {
                activeLine.setLatLngs(pts);
                drawnLayers.push(activeLine);
                activeLine = null;
                setKm(it.endKm);
                rafId = null;
                setTimeout(function () {
                    if (myAnim === animId) onDone();
                }, PAUSE_BETWEEN);
            }
        }

        rafId = requestAnimationFrame(frame);
    }

    function playAll() {
        if (!timeline || !timeline.length) return;
        sequence = groupShortTrips(timeline);
        playing = true;
        document.getElementById('yrStats').classList.remove('show');

        step(animStep);
    }

    function step(idx) {
        if (idx >= sequence.length) {
            finish();
            return;
        }
        animStep = idx;
        var myAnim = animId;
        drawJourney(sequence[idx], myAnim, function () { step(idx + 1); });
    }

    function finish() {
        playing = false;
        setKm(data.totalKm);
        setMonth(data.year + ' · ' + data.monthsActive + ' months');

        if (camRafId) { cancelAnimationFrame(camRafId); camRafId = null; }

        // Pull back to show the whole journey — flying rather than snapping, so
        // the zoom-out reads as the payoff after following the camera all year.
        // Skipped in Free mode: the user has placed the map themselves.
        if (cameraEnabled && timeline) {
            var all = [];
            timeline.forEach(function (it) {
                var pts = it.kind === 'relocation' ? it.line : it.points;
                if (pts) all = all.concat(pts);
            });
            if (all.length > 1) {
                map.flyToBounds(L.latLngBounds(all), {
                    padding: [80, 80],
                    maxZoom: 9,
                    duration: 1.4,
                    animate: true
                });
            }
        }

        document.getElementById('yrTotalKm').textContent = data.totalKm.toLocaleString('en-US');
        document.getElementById('yrTotalTrips').textContent = data.totalTrips.toLocaleString('en-US');
        document.getElementById('yrMonthsActive').textContent = data.monthsActive;
        document.getElementById('yrDaysCovered').textContent = data.daysCovered.toLocaleString('en-US');
        document.getElementById('yrStats').classList.add('show');

        document.getElementById('yrStart').textContent = '▶ Replay';
        setPlaybackButtons(false);

        // Hold the finished map for a moment before the bar returns, so the
        // closing zoom-out is not covered by the UI. Guarded by runId: pressing
        // Stop (or starting another run) must not resurrect the bar later.
        var myRun = runId;
        setControlsVisible(false);
        setTimeout(function () {
            if (myRun !== runId) return;
            setControlsVisible(true);
        }, END_HOLD_MS);
    }

    // ── Load ────────────────────────────────────────────────────────────────
    /** Abort any request still in flight. */
    function abortFetch() {
        if (fetchCtrl) fetchCtrl.abort();
        fetchCtrl = (typeof AbortController !== 'undefined') ? new AbortController() : null;
    }

    /**
     * Fetch the payload for one year + device.
     * Aborts the previous request so a slow response cannot overwrite a newer
     * selection and paint the wrong year's data.
     */
    function fetchYearReview(year, deviceId) {
        abortFetch();
        var url = '/api/year-review?year=' + encodeURIComponent(year);
        if (deviceId) url += '&device_id=' + encodeURIComponent(deviceId);

        return fetch(url, {
            credentials: 'same-origin',
            signal: fetchCtrl ? fetchCtrl.signal : undefined
        }).then(function (r) { return r.json(); })
          .then(function (json) {
              if (json.error) throw new Error(json.error);
              return json;
          });
    }

    /** Toggle camera following. When off, the map stays put and can be panned freely. */
    function toggleCamera() {
        cameraEnabled = !cameraEnabled;
        var btn = document.getElementById('yrCam');
        if (cameraEnabled) {
            btn.classList.add('on');
            btn.textContent = '🎥 Follow';
            btn.setAttribute('aria-pressed', 'true');
            // Re-arm the follow loop: switching on mid-month must resume tracking
            // instead of waiting for the next month to start.
            if (playing && activeLine) startCameraFollow(animId);
        } else {
            btn.classList.remove('on');
            btn.textContent = '🎥 Free';
            btn.setAttribute('aria-pressed', 'false');
            if (camRafId) { cancelAnimationFrame(camRafId); camRafId = null; }
        }
    }

    window._yrToggleCamera = toggleCamera;

    // ── Session state ───────────────────────────────────────────────────────
    // Nothing plays until the user picks a device and presses Start: mixing
    // devices produces a timeline that jumps between people's trips.

    function currentDevice() {
        var sel = document.getElementById('yrDevice');
        return sel ? sel.value : '';
    }

    /** Show/hide the floating control bar. */
    function setControlsVisible(visible) {
        var bar = document.getElementById('yrControls');
        if (!bar) return;
        if (visible) bar.classList.remove('is-hidden');
        else bar.classList.add('is-hidden');
    }

    /**
     * Reveal the bar while the animation runs.
     *
     * Without this the controls are unreachable mid-playback: they are hidden so
     * the map is clean, but that also hid the only way to stop. Any pointer
     * movement (or a tap on touch) brings them back for a few seconds.
     */
    var revealTimer = null;
    var REVEAL_HOLD_MS = 2600;

    function revealControlsTemporarily() {
        if (!playing) return;
        setControlsVisible(true);
        if (revealTimer) clearTimeout(revealTimer);
        revealTimer = setTimeout(function () {
            if (playing) setControlsVisible(false);
        }, REVEAL_HOLD_MS);
    }

    function installControlsReveal() {
        var onMove = function () { revealControlsTemporarily(); };
        // mousemove for pointer devices, touchstart for phones and tablets.
        document.addEventListener('mousemove', onMove, { passive: true });
        document.addEventListener('touchstart', onMove, { passive: true });
    }

    /** Frame the camera on the opening journeys before anything is drawn. */
    function primeCamera() {
        if (!cameraEnabled || !timeline || !timeline.length) return;

        // Union of the first few journeys so the opening shot includes the
        // early trips instead of landing on just the first one.
        var seed = [];
        for (var i = 0; i < Math.min(3, timeline.length); i++) {
            var it = timeline[i];
            var pts = it.kind === 'relocation' ? it.line : it.points;
            if (pts) seed = seed.concat(pts);
        }
        if (seed.length > 1) {
            // Fly rather than snap: the opening is now the first thing the
            // viewer sees, so a hard cut reads as a glitch.
            map.flyToBounds(L.latLngBounds(seed), {
                padding: CAMERA_PADDING,
                maxZoom: CAMERA_MAX_ZOOM,
                duration: 0.85,
                animate: true
            });
        }
    }

    function deviceChanged() {
        cancelAnim();
        clearAll();
        data = null;
        timeline = null;
        animStep = 0;
        setKm(0);
        setMonth('');
        document.getElementById('yrStats').classList.remove('show');
        document.getElementById('yrStart').textContent = '▶ Start';
        document.getElementById('yrPrompt').classList.remove('hidden');
        setControlsVisible(true);
    }

    function start() {
        var dev = currentDevice();
        if (!dev) {
            document.getElementById('yrPrompt').classList.remove('hidden');
            document.getElementById('yrPrompt').textContent = 'Select a device first.';
            return;
        }

        abortFetch();
        cancelAnim();
        clearAll();
        animStep = 0;
        setKm(0);
        setMonth('');
        document.getElementById('yrStats').classList.remove('show');
        document.getElementById('yrPrompt').classList.add('hidden');
        document.getElementById('yrEmpty').classList.add('hidden');
        document.getElementById('yrLoading').classList.remove('hidden');

        var year = document.getElementById('yrYear').value;
        document.getElementById('yrYearLabel').textContent = year;

        fetchYearReview(year, dev)
            .then(function (json) {
                document.getElementById('yrLoading').classList.add('hidden');
                data = json;
                timeline = buildTimeline();
                if (!timeline.length) {
                    document.getElementById('yrEmpty').classList.remove('hidden');
                    return;
                }
                // Opening sequence: clear the UI, let the eye settle, then move
                // the camera and only then start drawing.
                runId++;
                var myRun = runId;
                // Mark as playing now, not when the tracing starts: the reveal
                // listener keys off `playing`, and during the two-second intro
                // the bar must stay down rather than pop back on mouse movement.
                playing = true;
                setPlaybackButtons(true);
                setControlsVisible(false);

                setTimeout(function () {
                    if (myRun !== runId) return;
                    primeCamera();
                    // Give the camera flight time to land before the first line.
                    setTimeout(function () {
                        if (myRun !== runId) return;
                        playAll();
                    }, PRIME_SETTLE_MS);
                }, START_HIDE_MS);
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') return;
                document.getElementById('yrLoading').classList.add('hidden');
                var el = document.getElementById('yrEmpty');
                el.classList.remove('hidden');
                el.textContent = 'Error: ' + err.message;
                setControlsVisible(true);
            });
    }

    window._yrStart = start;
    window._yrDeviceChanged = deviceChanged;

    /** Swap Start <-> Stop so only the relevant action is offered. */
    function setPlaybackButtons(playingNow) {
        var startBtn = document.getElementById('yrStart');
        var stopBtn = document.getElementById('yrStop');
        if (!startBtn || !stopBtn) return;
        if (playingNow) {
            startBtn.classList.add('hidden');
            stopBtn.classList.remove('hidden');
        } else {
            startBtn.classList.remove('hidden');
            stopBtn.classList.add('hidden');
        }
    }

    /** Stop playback and leave the map as it stands, ready to Start again. */
    function stop() {
        runId++;   // cancels any pending opening/closing timeout
        cancelAnim();
        if (revealTimer) { clearTimeout(revealTimer); revealTimer = null; }
        playing = false;
        setPlaybackButtons(false);
        setControlsVisible(true);
        document.getElementById('yrStart').textContent = '▶ Replay';
        setMonth('Stopped');
    }

    window._yrStop = stop;

    /** Live zoom control: applies to the next journey without a reload. */
    function zoomChanged() {
        var sel = document.getElementById('yrZoom');
        if (!sel) return;
        var z = parseInt(sel.value, 10);
        if (!isNaN(z)) CAMERA_MAX_ZOOM = z;
    }
    window._yrZoomChanged = zoomChanged;

    /** Live stroke width. Applies to the next journey; already-drawn lines keep
     *  the weight they were created with, which is fine — the point is to find
     *  the right value before replaying. */
    function weightChanged() {
        var sel = document.getElementById('yrWeight');
        if (!sel) return;
        var w = parseFloat(sel.value);
        if (isNaN(w)) return;
        LINE_WEIGHT = w;
        // Keep the secondary scales proportional so bursts and flights do not
        // end up looking heavier than the main path.
        LINE_WEIGHT_BURST = Math.max(1, w * 0.7);
        LINE_WEIGHT_RELOC = Math.max(1, w * 0.5);
    }
    window._yrWeightChanged = weightChanged;

    // Honour the value marked `selected` in the markup.
    (function initZoom() {
        var sel = document.getElementById('yrZoom');
        if (sel) {
            var z = parseInt(sel.value, 10);
            if (!isNaN(z)) CAMERA_MAX_ZOOM = z;
        }
        var wsel = document.getElementById('yrWeight');
        if (wsel) {
            var w = parseFloat(wsel.value);
            if (!isNaN(w)) {
                LINE_WEIGHT = w;
                LINE_WEIGHT_BURST = Math.max(1, w * 0.7);
                LINE_WEIGHT_RELOC = Math.max(1, w * 0.5);
            }
        }
    })();

    // No data until a device is chosen.
    (function boot() {
        var dev = currentDevice();
        if (dev) {
            // Single device: pre-select it but still wait for Start.
            document.getElementById('yrPrompt').classList.remove('hidden');
        }
        installControlsReveal();
        setPlaybackButtons(false);
    })();
})();
</script>
