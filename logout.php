<?php
/**
 * AgroLedger - Session Logout Endpoint
 */

declare(strict_types=1);

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['_csrf_token'] ?? null)) {
    auth_logout();
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    flash_set('success', 'आप सफलतापूर्वक logout हो चुके हैं।');
}

header('Location: login.php');
exit;
