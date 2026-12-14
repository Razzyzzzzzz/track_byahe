<?php
// Static defaults. Runtime-tunable values live in the `settings` table (admin > System settings).
return [
    'upload_max_bytes' => 3 * 1024 * 1024,
    'upload_mime' => ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'],
    'sse_window_seconds' => 25,
    'sse_tick_seconds' => 2,
    'share_ttl_seconds' => 7200,
    'max_speed_kmh' => 120,        // GPS sanity ceiling
    'max_jump_kmh' => 150,         // "teleport" detection: implied speed between two fixes
    'max_accuracy_m' => 200,       // ignore fixes worse than this
];
