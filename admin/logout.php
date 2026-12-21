<?php
/**
 * AgroLedger - Platform Super Admin Logout
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/includes/services/platform_admin_service.php';

platform_admin_logout();
flash_set('info', 'Platform Admin से सफलतापूर्वक logout हो गए हैं।');
header('Location: login.php');
exit;
