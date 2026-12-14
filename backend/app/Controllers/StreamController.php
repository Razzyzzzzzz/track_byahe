<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\{Request, Database};
use App\Services\LiveService;

/**
 * Server-Sent Events: GET /api/stream/vehicles
 *
 * Tradeoff / why this works on XAMPP & shared hosting:
 *  - SSE is plain HTTP, no extra daemon (WebSockets/Ratchet would need a long-running process and an open port).
 *  - Each connection holds a PHP worker, so the stream is TIME-BOXED (sse_window_seconds, default 25 s) then ends.
 *    The browser's EventSource reconnects automatically after `retry:` ms, which frees workers regularly and survives
 *    host timeouts. We also release the session lock (session_write_close) so other requests aren't blocked.
 *  - We re-query MySQL every sse_tick_seconds and only emit when the payload hash changes (plus keep-alive comments).
 *  - If SSE is blocked (proxy buffering, host limits) the Vue client falls back to polling /api/vehicles/live every 3 s.
 */
final class StreamController extends Controller
{
    public function vehicles(Request $r, array $p): void
    {
        $cfg = require BASE_PATH . '/config/app.php';
        $filters = [
            'type' => $r->input('type'), 'route_id' => $r->input('route_id'),
            'only_available' => filter_var($r->input('only_available', false), FILTER_VALIDATE_BOOLEAN),
        ];
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        @set_time_limit($cfg['sse_window_seconds'] + 10);
        ignore_user_abort(false);
        while (ob_get_level() > 0) @ob_end_clean();
        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-transform');
        header('X-Accel-Buffering: no');
        header('Connection: keep-alive');
        @ini_set('zlib.output_compression', '0');
        @ini_set('implicit_flush', '1');

        echo "retry: 3000\n\n";
        $end = time() + (int) $cfg['sse_window_seconds'];
        $last = '';
        $id = 0;
        while (time() < $end && !connection_aborted()) {
            $payload = json_encode(LiveService::vehicles($filters), JSON_UNESCAPED_UNICODE);
            $hash = md5($payload);
            if ($hash !== $last) {
                $last = $hash;
                echo 'id: ' . (++$id) . "\nevent: vehicles\ndata: $payload\n\n";
            } else {
                echo ": keep-alive\n\n";
            }
            @flush();
            sleep((int) $cfg['sse_tick_seconds']);
        }
        exit;
    }
}
