<?php
require_once 'config.php';

if (isLoggedIn()) {
    logAudit((int)$_SESSION['user_id'], 'LOGOUT', 'users', (int)$_SESSION['user_id']);
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();

redirect('login.php');