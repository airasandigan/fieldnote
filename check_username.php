<?php
declare(strict_types=1);

require_once __DIR__ . '/php/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_response(['success' => false, 'available' => false, 'message' => 'Method not allowed.'], 405);
}

$username = trim(query('username'));

$formatError = username_format_error($username);

if ($formatError !== '') {
    json_response([
        'success'   => true,
        'available' => false,
        'message'   => $formatError,
    ]);
}

$available = find_user_by_username($username) === null;

json_response([
    'success'   => true,
    'available' => $available,
    'message'   => $available
        ? 'Username is available.'
        : 'This username is already taken.',
]);
