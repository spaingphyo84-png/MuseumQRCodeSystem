<?php declare(strict_types=1);

require __DIR__ . '/lib/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

csrf_check();
logout();

header('Location: login.php');
exit;
