<?php
/**
 * AgroLedger REST API - Android APK Release Metadata & Admin Publish Endpoint
 * Note: Never exposes server filesystem paths or API client secrets.
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/api_bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/services/app_release_service.php';

['pdo' => $pdo, 'auth' => $auth] = api_require_auth();
$businessId = (int) $auth['business_id'];
$userId = (int) ($auth['user_id'] ?? 0);
$method = $_SERVER['REQUEST_METHOD'];

$business = settings_get_business_profile($pdo, $businessId);
$settings = settings_get_map($pdo, $businessId);
$bizCode = (string) ($business['business_code'] ?? '');
$bizName = (string) ($business['business_name'] ?? 'AgroLedger');
$baseUrl = (string) ($settings['public_base_url'] ?? '');

$formatRelease = static function (?array $rel) use ($bizCode, $bizName, $baseUrl): array {
    $publicUrl = app_release_public_url($bizCode, '', $baseUrl);
    $directUrl = app_release_direct_apk_url($bizCode, $baseUrl);
    $verName = (string) ($rel['version_name'] ?? agro_version());
    return [
        'available' => $rel !== null,
        'version_name' => $verName,
        'version_code' => (int) ($rel['version_code'] ?? 10),
        'filename' => (string) ($rel['filename'] ?? ''),
        'file_size' => (int) ($rel['file_size'] ?? 0),
        'size_human' => (string) ($rel['size_human'] ?? ''),
        'sha256' => (string) ($rel['sha256'] ?? ''),
        'release_notes' => (string) ($rel['release_notes'] ?? ''),
        'uploaded_at' => (string) ($rel['uploaded_at'] ?? ''),
        'download_count' => (int) ($rel['download_count'] ?? 0),
        'business_code' => $bizCode,
        'public_url' => $publicUrl,
        'download_url' => $directUrl,
        'whatsapp_url' => app_release_whatsapp_url($bizName, $bizCode, $publicUrl, $verName),
    ];
};

if ($method === 'GET') {
    $rel = app_release_get_current();
    $candidate = app_release_local_build_candidate();
    json_response([
        'status' => 'ok',
        'release' => $formatRelease($rel),
        'local_candidate' => [
            'available' => $candidate !== null,
            'variant' => (string) ($candidate['variant'] ?? ''),
            'size_human' => $candidate !== null ? settings_format_bytes((int) $candidate['size']) : '',
        ],
    ]);
}

if ($method === 'POST') {
    if (!empty($_FILES['apk_file']) && is_array($_FILES['apk_file'])) {
        $ver = trim((string) ($_POST['version_name'] ?? agro_version()));
        $code = max(1, (int) ($_POST['version_code'] ?? 10));
        $notes = trim((string) ($_POST['release_notes'] ?? ''));
        $res = app_release_upload_apk($_FILES['apk_file'], $ver, $code, $notes);
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'api_apk_uploaded', 'v' . $ver);
        json_response(['status' => 'ok', 'release' => $formatRelease($res['release'] ?? null)]);
    }

    $input = api_json_input();
    $action = (string) ($input['action'] ?? 'publish_local');

    if ($action === 'publish_local') {
        $ver = trim((string) ($input['version_name'] ?? agro_version()));
        $code = max(1, (int) ($input['version_code'] ?? 10));
        $notes = trim((string) ($input['release_notes'] ?? ''));
        $res = app_release_publish_local_build($ver, $code, $notes);
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'api_apk_published_local', 'v' . $ver);
        json_response(['status' => 'ok', 'release' => $formatRelease($res['release'] ?? null)]);
    }

    if ($action === 'delete') {
        app_release_delete();
        record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'api_apk_deleted', 'Published APK removed');
        json_response(['status' => 'ok', 'release' => $formatRelease(null)]);
    }

    json_response(['status' => 'error', 'message' => 'Unsupported app release action'], 422);
}

json_response(['status' => 'error', 'message' => 'Method Not Allowed'], 405);
