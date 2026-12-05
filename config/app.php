<?php
/**
 * AgroLedger - Core Application Configuration
 * Stack: Core PHP 8.2+ | MySQL | Multi-Business SaaS | Light Professional UI
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Kolkata');

if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
    ]);
}

define('AGRO_ROOT', dirname(__DIR__));
define('AGRO_APP_NAME', 'AgroLedger');
define('AGRO_TAGLINE', 'Smart Agriculture & Machinery Business Management');
define('AGRO_THEME', 'light-professional');
define('AGRO_MODE', 'multi-business-saas');

/**
 * Read semantic version from the repository VERSION file.
 */
function agro_version(): string
{
    static $version = null;
    if ($version !== null) {
        return $version;
    }

    $versionFile = AGRO_ROOT . DIRECTORY_SEPARATOR . 'VERSION';
    if (is_file($versionFile)) {
        $raw = trim((string) file_get_contents($versionFile));
        if ($raw !== '') {
            $version = ltrim($raw, 'vV');
            return $version;
        }
    }

    $version = '0.1.0';
    return $version;
}
