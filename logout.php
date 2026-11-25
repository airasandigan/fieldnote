<?php
declare(strict_types=1);

require_once __DIR__ . '/php/bootstrap.php';

destroy_session();

if (query('timeout') === '1') {
    redirect('login.php?timeout=1');
}

redirect('login.php?logged_out=1');
