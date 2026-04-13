<?php
declare(strict_types=1);

if (!defined('APP_NAME')) {
    define('APP_NAME', 'Peryom Pro');
}

if (!defined('PROJECT_FOLDER')) {
    define('PROJECT_FOLDER', '/peryom');
}

if (!defined('BASE_URL')) {
    define('BASE_URL', 'http://localhost/peryom/');
}

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => PROJECT_FOLDER . '/',
        'secure'   => false,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'peryom_db';

$conn = mysqli_connect($db_host, $db_user, $db_pass, $db_name);

if (!$conn) {
    die('Database connection failed: ' . mysqli_connect_error());
}

mysqli_set_charset($conn, 'utf8mb4');
date_default_timezone_set('Africa/Dar_es_Salaam');

require_once __DIR__ . '/functions.php';