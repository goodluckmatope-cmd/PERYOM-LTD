<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(url('index.php'));
}

$email    = trim((string)($_POST['email'] ?? ''));
$password = (string)($_POST['password'] ?? '');

if ($email === '' || $password === '') {
    set_flash('danger', 'Tafadhali jaza email na password.');
    redirect(url('index.php'));
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    set_flash('danger', 'Email si sahihi.');
    redirect(url('index.php'));
}

$user = find_user_by_email($conn, $email);

if (!$user) {
    set_flash('danger', 'Email au password si sahihi.');
    redirect(url('index.php'));
}

$storedPassword = (string)($user['password'] ?? '');
$isValid = false;

if ($storedPassword !== '') {
    if (password_verify($password, $storedPassword)) {
        $isValid = true;
    } elseif ($password === $storedPassword) {
        // support ya mfumo wa zamani wenye plain text password
        $isValid = true;
    }
}

if (!$isValid) {
    set_flash('danger', 'Email au password si sahihi.');
    redirect(url('index.php'));
}

session_regenerate_id(true);

$_SESSION['user_id']   = (int)$user['id'];
$_SESSION['full_name'] = (string)$user['full_name'];
$_SESSION['email']     = (string)$user['email'];
$_SESSION['role']      = strtolower(trim((string)$user['role']));
$_SESSION['logged_in'] = true;

set_flash('success', 'Umefanikiwa kuingia.');
redirect(url('dashboard.php'));