<?php
declare(strict_types=1);

require_once __DIR__ . '/php/bootstrap.php';

require_login(true);

json_response([
    'success'       => true,
    'last_activity' => time(),
    'remaining'     => session_remaining_seconds(),
    'timeout_seconds' => (int) seed_param('idle_timeout_seconds'),
]);
