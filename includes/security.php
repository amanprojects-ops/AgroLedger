<?php
/**
 * AgroLedger - Security, CSRF Protection, Flash Messages & Audit Logging
 */

declare(strict_types=1);

/**
 * Generate or return the current session CSRF token.
 */
function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['_csrf_token'];
}

/**
 * Render a hidden HTML CSRF input field.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Verify submitted CSRF token using constant-time comparison.
 */
function verify_csrf(?string $submitted): bool
{
    if (!is_string($submitted) || $submitted === '' || empty($_SESSION['_csrf_token'])) {
        return false;
    }
    return hash_equals((string) $_SESSION['_csrf_token'], $submitted);
}

/**
 * Store a one-time flash message in session.
 */
function flash_set(string $type, string $message): void
{
    $_SESSION['_flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

/**
 * Retrieve and clear the one-time flash message.
 *
 * @return array{type:string,message:string}|null
 */
function flash_get(): ?array
{
    if (empty($_SESSION['_flash']) || !is_array($_SESSION['_flash'])) {
        return null;
    }
    $flash = $_SESSION['_flash'];
    unset($_SESSION['_flash']);
    return $flash;
}

/**
 * Normalize mobile number to digits only (keeps last 10 digits if prefixed with +91/0).
 */
function sanitize_phone(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if (strlen($digits) > 10 && str_starts_with($digits, '91')) {
        $digits = substr($digits, 2);
    } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
        $digits = substr($digits, 1);
    }
    return $digits;
}

/**
 * Record an audit log entry safely without breaking primary requests.
 */
function record_audit_log(?PDO $pdo, ?int $businessId, ?int $userId, string $action, string $details = ''): void
{
    if ($pdo === null) {
        return;
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs (business_id, user_id, action, details, ip_address) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $businessId,
            $userId,
            substr($action, 0, 80),
            substr($details, 0, 255),
            $_SERVER['REMOTE_ADDR'] ?? 'cli',
        ]);
    } catch (Throwable $e) {
        // Do not fail auth/user flow if audit table is missing or unavailable.
    }
}

/**
 * Load optional API client secret from environment or gitignored config/secrets.php.
 */
function agro_api_secret(): string
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $envSecret = trim((string) (getenv('AGRO_API_SECRET') ?: ''));
    if ($envSecret !== '' && $envSecret !== 'replace-with-64-char-hex-secret') {
        $cached = $envSecret;
        return $cached;
    }

    $secretFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'secrets.php';
    if (is_file($secretFile)) {
        $loaded = require $secretFile;
        if (is_array($loaded) && !empty($loaded['api_secret']) && is_string($loaded['api_secret'])) {
            $val = trim($loaded['api_secret']);
            if ($val !== '' && $val !== 'replace-with-64-char-hex-secret') {
                $cached = $val;
                return $cached;
            }
        }
    }

    $cached = '';
    return $cached;
}

/**
 * Extract X-Agro-Client-Token header portably across Apache, CGI/FastCGI, and CLI tests.
 */
function api_get_client_secret_header(?string $headerVal = null): string
{
    if ($headerVal !== null && trim($headerVal) !== '') {
        return trim($headerVal);
    }

    if (!empty($_SERVER['HTTP_X_AGRO_CLIENT_TOKEN']) && is_string($_SERVER['HTTP_X_AGRO_CLIENT_TOKEN'])) {
        return trim($_SERVER['HTTP_X_AGRO_CLIENT_TOKEN']);
    }

    if (function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        if (is_array($headers)) {
            foreach ($headers as $k => $v) {
                if (strtolower((string) $k) === 'x-agro-client-token' && is_string($v) && trim($v) !== '') {
                    return trim($v);
                }
            }
        }
    }

    return '';
}

/**
 * Verify hidden client secret token when configured on the server.
 */
function api_verify_client_secret(?string $headerVal = null): bool
{
    $expected = agro_api_secret();
    if ($expected === '') {
        return true;
    }
    $provided = api_get_client_secret_header($headerVal);
    if ($provided === '') {
        return false;
    }
    return hash_equals($expected, $provided);
}

/**
 * Enforce hidden client secret header on API requests when configured.
 */
function api_require_client_secret(): void
{
    if (!api_verify_client_secret()) {
        json_response(['status' => 'error', 'message' => 'Forbidden'], 403);
    }
}
