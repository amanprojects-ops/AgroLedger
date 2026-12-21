<?php
/**
 * AgroLedger - Android APK Release Management & Public Business Download Service
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once __DIR__ . '/settings_service.php';
require_once __DIR__ . '/payment_link_service.php';

/**
 * Return (and auto-create) private APK upload directory under storage/uploads/apk/.
 */
function app_release_storage_dir(?string $baseDir = null): string
{
    $root = $baseDir ?? (AGRO_ROOT . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'apk');
    if (!is_dir($root)) {
        mkdir($root, 0775, true);
    }
    $ht = $root . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Require all denied\n");
    }
    return $root;
}

/**
 * Path to release metadata JSON file.
 */
function app_release_metadata_path(?string $baseDir = null): string
{
    return app_release_storage_dir($baseDir) . DIRECTORY_SEPARATOR . 'release.json';
}

/**
 * Locate a locally compiled APK inside android/app/build/ if available on the server.
 *
 * @return array{path:string,variant:string,size:int}|null
 */
function app_release_local_build_candidate(): ?array
{
    $candidates = [
        'release' => AGRO_ROOT . DIRECTORY_SEPARATOR . 'android' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'build' . DIRECTORY_SEPARATOR . 'outputs' . DIRECTORY_SEPARATOR . 'apk' . DIRECTORY_SEPARATOR . 'release' . DIRECTORY_SEPARATOR . 'app-release.apk',
        'debug' => AGRO_ROOT . DIRECTORY_SEPARATOR . 'android' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'build' . DIRECTORY_SEPARATOR . 'outputs' . DIRECTORY_SEPARATOR . 'apk' . DIRECTORY_SEPARATOR . 'debug' . DIRECTORY_SEPARATOR . 'app-debug.apk',
        'debug-intermediate' => AGRO_ROOT . DIRECTORY_SEPARATOR . 'android' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'build' . DIRECTORY_SEPARATOR . 'intermediates' . DIRECTORY_SEPARATOR . 'apk' . DIRECTORY_SEPARATOR . 'debug' . DIRECTORY_SEPARATOR . 'app-debug.apk',
    ];

    foreach ($candidates as $variant => $path) {
        if (is_file($path) && filesize($path) > 100000) {
            return [
                'path' => $path,
                'variant' => $variant,
                'size' => (int) filesize($path),
            ];
        }
    }
    return null;
}

/**
 * Validate APK magic bytes (ZIP signature PK\x03\x04).
 */
function _app_release_is_valid_apk_file(string $filePath): bool
{
    if (!is_file($filePath) || filesize($filePath) < 1024) {
        return false;
    }
    $fp = fopen($filePath, 'rb');
    if ($fp === false) {
        return false;
    }
    $magic = fread($fp, 4);
    fclose($fp);
    return $magic === "PK\x03\x04";
}

/**
 * Read current published APK release metadata if the APK file exists on disk.
 *
 * @return array<string, mixed>|null
 */
function app_release_get_current(?string $baseDir = null): ?array
{
    $metaPath = app_release_metadata_path($baseDir);
    if (!is_file($metaPath)) {
        return null;
    }
    $raw = file_get_contents($metaPath);
    $meta = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($meta) || empty($meta['filename'])) {
        return null;
    }

    $safeName = basename((string) $meta['filename']);
    $apkPath = app_release_storage_dir($baseDir) . DIRECTORY_SEPARATOR . $safeName;
    if (!is_file($apkPath)) {
        return null;
    }

    $size = (int) filesize($apkPath);
    return [
        'version_name' => (string) ($meta['version_name'] ?? agro_version()),
        'version_code' => max(1, (int) ($meta['version_code'] ?? 1)),
        'filename' => $safeName,
        'file_path' => $apkPath,
        'file_size' => $size,
        'size_human' => settings_format_bytes($size),
        'sha256' => (string) ($meta['sha256'] ?? hash_file('sha256', $apkPath)),
        'release_notes' => (string) ($meta['release_notes'] ?? ''),
        'uploaded_at' => (string) ($meta['uploaded_at'] ?? date('Y-m-d H:i:s', (int) filemtime($apkPath))),
        'download_count' => max(0, (int) ($meta['download_count'] ?? 0)),
        'source' => (string) ($meta['source'] ?? 'uploaded'),
    ];
}

/**
 * Persist a published APK file from an upload or local file path.
 *
 * @return array{ok:bool,error:?string,release?:array<string,mixed>}
 */
function _app_release_store_file(
    string $sourcePath,
    string $versionName,
    int $versionCode,
    string $releaseNotes,
    string $sourceTag,
    bool $isUploadedFile,
    ?string $baseDir = null
): array {
    if (!_app_release_is_valid_apk_file($sourcePath)) {
        return ['ok' => false, 'error' => 'अमान्य .apk फ़ाइल। कृपया सही Android APK पैकेज चुनें।'];
    }

    $cleanVer = preg_replace('/[^0-9A-Za-z._\-]/', '', trim($versionName)) ?: agro_version();
    $cleanCode = max(1, $versionCode);
    $dir = app_release_storage_dir($baseDir);
    $destFilename = 'agroledger-v' . $cleanVer . '-' . date('Ymd_His') . '.apk';
    $destPath = $dir . DIRECTORY_SEPARATOR . $destFilename;

    $prev = app_release_get_current($baseDir);
    $prevDownloads = $prev ? (int) $prev['download_count'] : 0;

    $moved = $isUploadedFile
        ? @move_uploaded_file($sourcePath, $destPath)
        : @copy($sourcePath, $destPath);

    if (!$moved && $isUploadedFile) {
        $moved = @rename($sourcePath, $destPath) || @copy($sourcePath, $destPath);
    }

    if (!$moved || !is_file($destPath)) {
        return ['ok' => false, 'error' => 'APK फ़ाइल storage में सहेजी नहीं जा सकी।'];
    }

    if ($prev !== null && !empty($prev['file_path']) && is_file((string) $prev['file_path']) && $prev['file_path'] !== $destPath) {
        @unlink((string) $prev['file_path']);
    }

    $meta = [
        'version_name' => $cleanVer,
        'version_code' => $cleanCode,
        'filename' => $destFilename,
        'file_size' => (int) filesize($destPath),
        'sha256' => (string) hash_file('sha256', $destPath),
        'release_notes' => trim($releaseNotes),
        'uploaded_at' => date('Y-m-d H:i:s'),
        'download_count' => $prevDownloads,
        'source' => $sourceTag,
    ];

    file_put_contents(
        app_release_metadata_path($baseDir),
        json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
    );

    return ['ok' => true, 'error' => null, 'release' => app_release_get_current($baseDir)];
}

/**
 * Upload an APK from PHP $_FILES array.
 *
 * @param array<string, mixed> $file
 * @return array{ok:bool,error:?string,release?:array<string,mixed>}
 */
function app_release_upload_apk(
    array $file,
    string $versionName = '',
    int $versionCode = 10,
    string $releaseNotes = '',
    ?string $baseDir = null
): array {
    if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'कृपया एक मान्य .apk फ़ाइल चुनें।'];
    }
    $origName = (string) ($file['name'] ?? '');
    if (strtolower(pathinfo($origName, PATHINFO_EXTENSION)) !== 'apk') {
        return ['ok' => false, 'error' => 'केवल .apk फ़ाइलें ही upload की जा सकती हैं।'];
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > 157286400) {
        return ['ok' => false, 'error' => 'APK फ़ाइल का आकार 150 MB से कम होना चाहिए।'];
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    $ver = trim($versionName) !== '' ? trim($versionName) : agro_version();
    return _app_release_store_file($tmpPath, $ver, $versionCode, $releaseNotes, 'uploaded', is_uploaded_file($tmpPath), $baseDir);
}

/**
 * Publish the latest locally compiled Android APK into storage/uploads/apk/.
 *
 * @return array{ok:bool,error:?string,release?:array<string,mixed>}
 */
function app_release_publish_local_build(
    string $versionName = '',
    int $versionCode = 10,
    string $releaseNotes = '',
    ?string $baseDir = null
): array {
    $candidate = app_release_local_build_candidate();
    if ($candidate === null) {
        return ['ok' => false, 'error' => 'कोई compiled APK build नहीं मिला। कृपया .apk फ़ाइल upload करें।'];
    }
    $ver = trim($versionName) !== '' ? trim($versionName) : agro_version();
    $notes = trim($releaseNotes) !== '' ? trim($releaseNotes) : ('Published from ' . $candidate['variant'] . ' build');
    return _app_release_store_file($candidate['path'], $ver, $versionCode, $notes, 'local_' . $candidate['variant'], false, $baseDir);
}

/**
 * Remove the currently published APK release.
 *
 * @return array{ok:bool,error:?string}
 */
function app_release_delete(?string $baseDir = null): array
{
    $cur = app_release_get_current($baseDir);
    if ($cur !== null && is_file((string) $cur['file_path'])) {
        @unlink((string) $cur['file_path']);
    }
    $metaPath = app_release_metadata_path($baseDir);
    if (is_file($metaPath)) {
        @unlink($metaPath);
    }
    return ['ok' => true, 'error' => null];
}

/**
 * Increment APK download count safely.
 */
function app_release_increment_downloads(?string $baseDir = null): void
{
    $metaPath = app_release_metadata_path($baseDir);
    if (!is_file($metaPath)) {
        return;
    }
    $raw = file_get_contents($metaPath);
    $meta = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($meta)) {
        return;
    }
    $meta['download_count'] = max(0, (int) ($meta['download_count'] ?? 0)) + 1;
    $meta['last_downloaded_at'] = date('Y-m-d H:i:s');
    @file_put_contents($metaPath, json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

/**
 * Build public shareable app download URL (app.php?code=...&ref=...).
 */
function app_release_public_url(string $businessCode = '', string $referralCode = '', string $configuredBaseUrl = ''): string
{
    $base = payment_link_resolve_base_url($configuredBaseUrl) . '/app.php';
    $params = [];
    if (trim($businessCode) !== '') {
        $params['code'] = strtoupper(trim($businessCode));
    }
    if (trim($referralCode) !== '') {
        $params['ref'] = strtoupper(trim($referralCode));
    }
    return empty($params) ? $base : ($base . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
}

/**
 * Build direct binary APK download URL.
 */
function app_release_direct_apk_url(string $businessCode = '', string $configuredBaseUrl = ''): string
{
    $base = payment_link_resolve_base_url($configuredBaseUrl) . '/app.php';
    $params = ['download' => '1'];
    if (trim($businessCode) !== '') {
        $params['code'] = strtoupper(trim($businessCode));
    }
    return $base . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

/**
 * Build WhatsApp share URL for a business's Android APK download page.
 */
function app_release_whatsapp_url(string $businessName, string $businessCode, string $publicUrl, string $versionName = ''): string
{
    $verText = $versionName !== '' ? " (v{$versionName})" : '';
    $msg = "नमस्ते!\n"
        . "{$businessName} का AgroLedger Android App{$verText} डाउनलोड और इंस्टॉल करने के लिए नीचे दिए लिंक पर क्लिक करें:\n"
        . "{$publicUrl}\n\n"
        . "Login Workspace Code: {$businessCode}";
    return 'https://wa.me/?text=' . rawurlencode($msg);
}

/**
 * Parse PHP ini size shorthand (e.g. 2M, 8M, 512K) into bytes.
 */
function app_release_parse_ini_bytes(string $value): int
{
    $raw = trim($value);
    if ($raw === '' || $raw === '0' || $raw === '-1') {
        return 0;
    }
    $unit = strtolower(substr($raw, -1));
    $num = (float) $raw;
    return match ($unit) {
        'g' => (int) ($num * 1024 * 1024 * 1024),
        'm' => (int) ($num * 1024 * 1024),
        'k' => (int) ($num * 1024),
        default => (int) $num,
    };
}

/**
 * Return a safe chunk size in bytes that stays well below server upload/post limits.
 */
function app_release_effective_chunk_bytes(): int
{
    $postMax = app_release_parse_ini_bytes((string) ini_get('post_max_size'));
    $uploadMax = app_release_parse_ini_bytes((string) ini_get('upload_max_filesize'));

    $limits = array_filter([$postMax, $uploadMax], static fn(int $v): bool => $v > 0);
    $ceiling = empty($limits) ? (2 * 1024 * 1024) : min($limits);
    $safeCap = (int) floor($ceiling * 0.6);

    return max(65536, min(524288, $safeCap));
}

/**
 * Resolve & guard a chunk upload directory under storage/uploads/apk/chunks/.
 */
function _app_release_chunk_dir(string $uploadId, ?string $baseDir = null): ?string
{
    if (!preg_match('/^[A-Za-z0-9_\-]{8,64}$/', $uploadId)) {
        return null;
    }
    $root = app_release_storage_dir($baseDir) . DIRECTORY_SEPARATOR . 'chunks';
    if (!is_dir($root)) {
        @mkdir($root, 0775, true);
    }
    $ht = $root . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Require all denied\n");
    }
    return $root . DIRECTORY_SEPARATOR . $uploadId;
}

/**
 * Remove a temporary chunk upload directory safely.
 */
function _app_release_cleanup_chunk_dir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (@scandir($dir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $p = $dir . DIRECTORY_SEPARATOR . $entry;
        if (is_file($p)) {
            @unlink($p);
        }
    }
    @rmdir($dir);
}

/**
 * Save a single uploaded APK chunk into private storage.
 *
 * @return array{ok:bool,error:?string,chunk_index:int}
 */
function app_release_store_chunk(
    string $uploadId,
    int $chunkIndex,
    int $totalChunks,
    string $sourcePath,
    bool $isUploadedFile = false,
    ?string $baseDir = null
): array {
    $dir = _app_release_chunk_dir($uploadId, $baseDir);
    if ($dir === null) {
        return ['ok' => false, 'error' => 'अमान्य upload ID.', 'chunk_index' => $chunkIndex];
    }
    if ($totalChunks < 1 || $totalChunks > 500 || $chunkIndex < 0 || $chunkIndex >= $totalChunks) {
        return ['ok' => false, 'error' => 'अमान्य APK chunk अनुक्रम।', 'chunk_index' => $chunkIndex];
    }
    if (!is_file($sourcePath)) {
        return ['ok' => false, 'error' => 'APK chunk फ़ाइल प्राप्त नहीं हुई।', 'chunk_index' => $chunkIndex];
    }
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        return ['ok' => false, 'error' => 'Chunk storage फ़ोल्डर बनाया नहीं जा सका।', 'chunk_index' => $chunkIndex];
    }

    $destPath = $dir . DIRECTORY_SEPARATOR . sprintf('%05d.part', $chunkIndex);
    $saved = $isUploadedFile
        ? (@move_uploaded_file($sourcePath, $destPath) || @rename($sourcePath, $destPath) || @copy($sourcePath, $destPath))
        : (@copy($sourcePath, $destPath));

    if (!$saved || !is_file($destPath)) {
        return ['ok' => false, 'error' => 'APK chunk सहेजा नहीं जा सका।', 'chunk_index' => $chunkIndex];
    }

    return ['ok' => true, 'error' => null, 'chunk_index' => $chunkIndex];
}

/**
 * Assemble all uploaded APK chunks, validate APK magic bytes, and publish release.
 *
 * @return array{ok:bool,error:?string,release?:array<string,mixed>}
 */
function app_release_finalize_chunks(
    string $uploadId,
    int $totalChunks,
    string $origFilename,
    string $versionName = '',
    int $versionCode = 10,
    string $releaseNotes = '',
    ?string $baseDir = null
): array {
    $dir = _app_release_chunk_dir($uploadId, $baseDir);
    if ($dir === null || !is_dir($dir)) {
        return ['ok' => false, 'error' => 'APK upload सत्र नहीं मिला। कृपया दोबारा upload करें।'];
    }
    if (strtolower(pathinfo($origFilename, PATHINFO_EXTENSION)) !== 'apk') {
        _app_release_cleanup_chunk_dir($dir);
        return ['ok' => false, 'error' => 'केवल .apk फ़ाइलें ही upload की जा सकती हैं।'];
    }
    if ($totalChunks < 1 || $totalChunks > 500) {
        _app_release_cleanup_chunk_dir($dir);
        return ['ok' => false, 'error' => 'अमान्य chunk संख्या।'];
    }

    $mergedPath = app_release_storage_dir($baseDir) . DIRECTORY_SEPARATOR . 'tmp_' . $uploadId . '.apk';
    $out = @fopen($mergedPath, 'wb');
    if ($out === false) {
        _app_release_cleanup_chunk_dir($dir);
        return ['ok' => false, 'error' => 'अस्थायी APK फ़ाइल बनाई नहीं जा सकी।'];
    }

    $totalBytes = 0;
    for ($i = 0; $i < $totalChunks; $i++) {
        $partPath = $dir . DIRECTORY_SEPARATOR . sprintf('%05d.part', $i);
        if (!is_file($partPath)) {
            fclose($out);
            @unlink($mergedPath);
            _app_release_cleanup_chunk_dir($dir);
            return ['ok' => false, 'error' => "APK का भाग #{$i} अधूरा है। कृपया दोबारा प्रयास करें।"];
        }
        $in = @fopen($partPath, 'rb');
        if ($in === false) {
            fclose($out);
            @unlink($mergedPath);
            _app_release_cleanup_chunk_dir($dir);
            return ['ok' => false, 'error' => "APK भाग #{$i} पढ़ा नहीं जा सका।"];
        }
        while (!feof($in)) {
            $buf = fread($in, 65536);
            if ($buf === false) {
                break;
            }
            $totalBytes += strlen($buf);
            if ($totalBytes > 157286400) {
                fclose($in);
                fclose($out);
                @unlink($mergedPath);
                _app_release_cleanup_chunk_dir($dir);
                return ['ok' => false, 'error' => 'APK फ़ाइल का आकार 150 MB से कम होना चाहिए।'];
            }
            fwrite($out, $buf);
        }
        fclose($in);
    }
    fclose($out);

    _app_release_cleanup_chunk_dir($dir);

    $ver = trim($versionName) !== '' ? trim($versionName) : agro_version();
    $res = _app_release_store_file($mergedPath, $ver, $versionCode, $releaseNotes, 'uploaded', false, $baseDir);
    if (is_file($mergedPath)) {
        @unlink($mergedPath);
    }
    return $res;
}
