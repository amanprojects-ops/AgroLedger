<?php
/**
 * AgroLedger REST API - Revoke Bearer Token (Logout)
 * Method: POST | Header: Authorization: Bearer <token>
 */

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/api_bootstrap.php';

['pdo' => $pdo] = api_require_auth();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['status' => 'error', 'message' => 'Method Not Allowed'], 405);
}

api_revoke_token($pdo);
json_response(['status' => 'ok', 'message' => 'Token revoked']);
