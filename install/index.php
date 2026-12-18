<?php
/**
 * AgroLedger - 6-Step Light Professional Web Installation Wizard
 * Steps: Welcome -> Requirements -> Database -> Saharsa Config -> SaaS Business & Owner -> Finish
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/db_installer.php';
require_once dirname(__DIR__) . '/includes/services/settings_service.php';

$lockFile = __DIR__ . '/install.lock';
if (is_file($lockFile)) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Already Installed · <?= e(AGRO_APP_NAME) ?></title>
        <?= agro_favicon_tags('../') ?>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
        <link href="<?= e(agro_asset_url('assets/css/app.css', '../')) ?>" rel="stylesheet">
    </head>
    <body>
    <div class="agro-login-wrap">
        <div class="agro-login-card p-4 p-md-5 text-center">
            <div class="agro-brand-icon mx-auto mb-3"><i class="bi bi-check-lg"></i></div>
            <h1 class="h4 fw-bold mb-2">AgroLedger Already Installed</h1>
            <p class="small text-muted mb-4">
                Setup lock active है। Re-run करने के लिए <code>install/install.lock</code> हटाएं।
            </p>
            <div class="d-flex gap-2 justify-content-center">
                <a href="../index.php" class="btn btn-success btn-sm px-3">Open Dashboard</a>
                <a href="../login.php" class="btn btn-outline-secondary btn-sm px-3">Login</a>
            </div>
        </div>
    </div>
    </body>
    </html>
    <?php
    exit;
}

$steps = [
    1 => ['title' => 'Welcome', 'icon' => 'bi-hand-thumbs-up'],
    2 => ['title' => 'Requirements', 'icon' => 'bi-list-check'],
    3 => ['title' => 'Database', 'icon' => 'bi-database'],
    4 => ['title' => 'Saharsa Units', 'icon' => 'bi-rulers'],
    5 => ['title' => 'SaaS Account', 'icon' => 'bi-person-badge'],
    6 => ['title' => 'Finish', 'icon' => 'bi-check2-circle'],
];

$currentStep = max(1, min(6, (int) ($_GET['step'] ?? 1)));
$error = '';
$cfg = isset($_SESSION['install_db']) && is_array($_SESSION['install_db'])
    ? array_merge(agro_db_config(), $_SESSION['install_db'])
    : agro_db_config();
$unitsCfg = isset($_SESSION['install_units']) && is_array($_SESSION['install_units'])
    ? $_SESSION['install_units']
    : ['bigha_to_katha' => '20', 'katha_to_dhur' => '20', 'katha_to_decimal' => '5'];

// Step 2 requirements evaluation
$requirements = [
    ['label' => 'PHP Version >= 8.1 (' . PHP_VERSION . ')', 'ok' => version_compare(PHP_VERSION, '8.1.0', '>=')],
    ['label' => 'PDO & MySQL Extension (pdo_mysql)', 'ok' => extension_loaded('pdo') && extension_loaded('pdo_mysql')],
    ['label' => 'Mbstring & OpenSSL Extensions', 'ok' => extension_loaded('mbstring') && extension_loaded('openssl')],
    ['label' => 'JSON Extension', 'ok' => extension_loaded('json')],
    ['label' => 'Writable config/ Directory', 'ok' => is_writable(AGRO_ROOT . '/config')],
    ['label' => 'Writable install/ & storage/ Directories', 'ok' => is_writable(__DIR__) && is_writable(AGRO_ROOT . '/storage')],
];
$allRequirementsOk = !in_array(false, array_column($requirements, 'ok'), true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['_csrf_token'] ?? null)) {
        $error = 'Security token expired. कृपया पेज refresh करें।';
    } elseif ($currentStep === 3) {
        $dbCfg = [
            'host' => trim((string) ($_POST['db_host'] ?? '127.0.0.1')),
            'port' => trim((string) ($_POST['db_port'] ?? '3306')),
            'dbname' => agro_sanitize_db_name((string) ($_POST['db_name'] ?? 'agroledger')),
            'username' => trim((string) ($_POST['db_user'] ?? 'root')),
            'password' => (string) ($_POST['db_pass'] ?? ''),
        ];
        $cfg = array_merge($cfg, $dbCfg);
        $importSchema = isset($_POST['import_schema']);
        $importSeed = isset($_POST['import_seed']);

        try {
            agro_install_database($dbCfg, $importSchema, $importSeed);
            agro_write_local_config($dbCfg);
            $_SESSION['install_db'] = $dbCfg;
            header('Location: ?step=4');
            exit;
        } catch (Throwable $e) {
            $error = 'MySQL Error: ' . $e->getMessage();
        }
    } elseif ($currentStep === 4) {
        $unitsCfg = [
            'bigha_to_katha' => (string) max(1, (int) ($_POST['bigha_to_katha'] ?? 20)),
            'katha_to_dhur' => (string) max(1, (int) ($_POST['katha_to_dhur'] ?? 20)),
            'katha_to_decimal' => (string) max(1.0, (float) ($_POST['katha_to_decimal'] ?? 5)),
        ];
        $_SESSION['install_units'] = $unitsCfg;
        header('Location: ?step=5');
        exit;
    } elseif ($currentStep === 5) {
        $pdo = agro_db();
        if ($pdo === null) {
            $error = 'Database connection उपलब्ध नहीं है। Step 3 पर जाकर MySQL setup करें।';
        } elseif (!agro_table_exists($pdo, 'businesses')) {
            $error = 'चुने गए database में tables नहीं मिलीं। Step 3 पर जाकर "Create tables from database/schema.sql" चुनें।';
        } else {
            $password = (string) ($_POST['password'] ?? '');
            $confirm = (string) ($_POST['confirm_password'] ?? '');
            if ($password !== $confirm) {
                $error = 'Password और Confirm Password मेल नहीं खा रहे हैं।';
            } else {
                $res = auth_register_business($pdo, [
                    'business_name' => (string) ($_POST['business_name'] ?? ''),
                    'owner_name' => (string) ($_POST['owner_name'] ?? ''),
                    'phone' => (string) ($_POST['phone'] ?? ''),
                    'district' => (string) ($_POST['district'] ?? 'Saharsa, Bihar'),
                    'business_code' => (string) ($_POST['business_code'] ?? ''),
                    'password' => $password,
                ]);
                if ($res['ok'] && $res['user']) {
                    $newBizId = (int) $res['user']['business_id'];
                    settings_save_map($pdo, $newBizId, [
                        'land_bigha_to_katha' => (string) ($unitsCfg['bigha_to_katha'] ?? '20'),
                        'land_katha_to_dhur' => (string) ($unitsCfg['katha_to_dhur'] ?? '20'),
                        'land_katha_to_decimal' => (string) ($unitsCfg['katha_to_decimal'] ?? '5'),
                    ]);
                    $_SESSION['installed_business_code'] = $res['user']['business_code'];
                    file_put_contents($lockFile, 'Installed at ' . date(DATE_ATOM) . PHP_EOL);
                    header('Location: ?step=6');
                    exit;
                }
                $error = $res['error'] ?? 'Could not create SaaS business.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup Wizard · <?= e(AGRO_APP_NAME) ?></title>
    <?= agro_favicon_tags('../') ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(agro_asset_url('assets/css/app.css', '../')) ?>" rel="stylesheet">
</head>
<body>
<div class="agro-login-wrap">
    <div class="agro-login-card p-4 p-md-5" style="max-width: 720px;">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-3 mb-4 border-bottom">
            <div class="d-flex align-items-center gap-3">
                <?= agro_logo_img('../', 'agro-brand-logo', 42) ?>
                <div>
                    <h1 class="h5 fw-bold mb-0"><?= e(AGRO_APP_NAME) ?> Installation Wizard</h1>
                    <div class="small text-muted">Multi-Business SaaS · Core PHP + MySQL · v<?= e(agro_version()) ?></div>
                </div>
            </div>
            <span class="badge bg-success-subtle text-success border border-success-subtle">Step <?= $currentStep ?> of 6</span>
        </div>

        <div class="row g-2 mb-4">
            <?php foreach ($steps as $num => $stepInfo): ?>
                <?php
                $badgeClass = $num < $currentStep
                    ? 'bg-success text-white'
                    : ($num === $currentStep ? 'bg-success-subtle text-success border border-success' : 'bg-light text-muted border');
                ?>
                <div class="col-4 col-md-2">
                    <div class="rounded-3 p-2 text-center small <?= $badgeClass ?>">
                        <i class="bi <?= e($stepInfo['icon']) ?> d-block mb-1"></i>
                        <span class="d-block text-truncate" style="font-size: 0.72rem;"><?= e($stepInfo['title']) ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($error !== ''): ?>
            <div id="agroPageAlert" data-type="error" data-title="Setup Error" data-message="<?= e($error) ?>" hidden></div>
        <?php endif; ?>

        <?php if ($currentStep === 1): ?>
            <h2 class="h5 fw-bold mb-2">Welcome to AgroLedger Setup</h2>
            <p class="text-muted small mb-4">
                यह wizard आपके XAMPP / MySQL सर्वर पर <strong>AgroLedger Multi-Business SaaS</strong> database तैयार करेगा और Saharsa माप प्रणाली (Bigha, Katha, Dhur, Decimal) के साथ आपका पहला business workspace बनाएगा।
            </p>
            <div class="p-3 rounded-3 bg-light border small mb-4">
                <div class="fw-semibold mb-1">Included in Setup:</div>
                <ul class="mb-0 ps-3">
                    <li>13 MySQL tables (`businesses`, `users`, `customers`, `work_records`, `expenses`, `payments`, `advances`, `api_tokens`, etc.)</li>
                    <li>Saharsa Land Measurement &amp; Rate Master defaults</li>
                    <li>Bcrypt password security &amp; CSRF protection</li>
                </ul>
            </div>
            <div class="text-end">
                <a href="?step=2" class="btn btn-success px-4">Start Setup <i class="bi bi-arrow-right ms-1"></i></a>
            </div>

        <?php elseif ($currentStep === 2): ?>
            <h2 class="h5 fw-bold mb-3">Server Requirements Check</h2>
            <div class="list-group mb-4 small">
                <?php foreach ($requirements as $req): ?>
                    <div class="list-group-item d-flex justify-content-between align-items-center">
                        <span><?= e($req['label']) ?></span>
                        <?php if ($req['ok']): ?>
                            <span class="badge bg-success-subtle text-success">Ready</span>
                        <?php else: ?>
                            <span class="badge bg-danger-subtle text-danger">Missing</span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="d-flex justify-content-between">
                <a href="?step=1" class="btn btn-outline-secondary">Back</a>
                <a href="?step=3" class="btn btn-success px-4 <?= $allRequirementsOk ? '' : 'disabled' ?>">Continue <i class="bi bi-arrow-right ms-1"></i></a>
            </div>

        <?php elseif ($currentStep === 3): ?>
            <h2 class="h5 fw-bold mb-3">MySQL Database Configuration</h2>
            <form method="post" action="?step=3">
                <?= csrf_field() ?>
                <div class="row g-3 mb-3">
                    <div class="col-sm-8">
                        <label class="form-label small fw-semibold">MySQL Host</label>
                        <input type="text" name="db_host" class="form-control" value="<?= e($cfg['host']) ?>" required>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold">Port</label>
                        <input type="text" name="db_port" class="form-control" value="<?= e($cfg['port']) ?>" required>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold">Database Name</label>
                        <input type="text" name="db_name" class="form-control" value="<?= e($cfg['dbname']) ?>" required>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold">Username</label>
                        <input type="text" name="db_user" class="form-control" value="<?= e($cfg['username']) ?>" required>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold">Password</label>
                        <input type="password" name="db_pass" class="form-control" value="<?= e($cfg['password']) ?>">
                    </div>
                </div>
                <div class="form-check mb-2 small">
                    <input class="form-check-input" type="checkbox" name="import_schema" id="impSchema" checked>
                    <label class="form-check-label" for="impSchema">Create tables from <code>database/schema.sql</code></label>
                </div>
                <div class="form-check mb-4 small">
                    <input class="form-check-input" type="checkbox" name="import_seed" id="impSeed" checked>
                    <label class="form-check-label" for="impSeed">Import demo SaaS businesses &amp; sample rates (uncheck for clean database)</label>
                </div>
                <div class="d-flex justify-content-between">
                    <a href="?step=2" class="btn btn-outline-secondary">Back</a>
                    <button type="submit" class="btn btn-success px-4">Connect &amp; Import <i class="bi bi-arrow-right ms-1"></i></button>
                </div>
            </form>

        <?php elseif ($currentStep === 4): ?>
            <h2 class="h5 fw-bold mb-3">Saharsa Measurement Standards</h2>
            <form method="post" action="?step=4">
                <?= csrf_field() ?>
                <div class="row g-3 mb-4">
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold">1 Bigha = ? Katha</label>
                        <input type="number" min="1" name="bigha_to_katha" class="form-control" value="<?= e((string) ($unitsCfg['bigha_to_katha'] ?? '20')) ?>" required>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold">1 Katha = ? Dhur</label>
                        <input type="number" min="1" name="katha_to_dhur" class="form-control" value="<?= e((string) ($unitsCfg['katha_to_dhur'] ?? '20')) ?>" required>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold">1 Katha = ? Decimal</label>
                        <input type="number" step="0.5" min="1" name="katha_to_decimal" class="form-control" value="<?= e((string) ($unitsCfg['katha_to_decimal'] ?? '5')) ?>" required>
                    </div>
                </div>
                <div class="d-flex justify-content-between">
                    <a href="?step=3" class="btn btn-outline-secondary">Back</a>
                    <button type="submit" class="btn btn-success px-4">Continue <i class="bi bi-arrow-right ms-1"></i></button>
                </div>
            </form>

        <?php elseif ($currentStep === 5): ?>
            <h2 class="h5 fw-bold mb-3">Create Primary SaaS Business &amp; Owner</h2>
            <form method="post" action="?step=5">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Business Name</label>
                    <input type="text" name="business_name" class="form-control" placeholder="e.g. Maa Kali Tractor Services" required>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Owner Name</label>
                        <input type="text" name="owner_name" class="form-control" required>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Mobile Number</label>
                        <input type="text" name="phone" class="form-control" placeholder="10-digit mobile" required>
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">District</label>
                        <input type="text" name="district" class="form-control" value="Saharsa, Bihar">
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Workspace Code (Optional)</label>
                        <input type="text" name="business_code" class="form-control text-uppercase" placeholder="Auto-generated if blank">
                    </div>
                </div>
                <div class="row g-2 mb-4">
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Password (min 6 chars)</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Confirm Password</label>
                        <input type="password" name="confirm_password" class="form-control" required>
                    </div>
                </div>
                <div class="d-flex justify-content-between">
                    <a href="?step=4" class="btn btn-outline-secondary">Back</a>
                    <button type="submit" class="btn btn-success px-4">Complete Setup <i class="bi bi-check2-circle ms-1"></i></button>
                </div>
            </form>

        <?php else: ?>
            <div class="text-center py-3">
                <div class="agro-brand-icon mx-auto mb-3"><i class="bi bi-check-lg"></i></div>
                <h2 class="h4 fw-bold mb-2">AgroLedger Installation Complete!</h2>
                <p class="text-muted small mb-3">
                    आपका workspace code: <strong><?= e((string) ($_SESSION['installed_business_code'] ?? 'SHS-AGRO-01')) ?></strong>
                </p>
                <div class="d-flex gap-2 justify-content-center">
                    <a href="../index.php" class="btn btn-success px-4">Open Dashboard</a>
                    <a href="../login.php" class="btn btn-outline-secondary px-4">Go to Login</a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
<script src="<?= e(agro_asset_url('assets/js/lib/sweetalert2.all.min.js', '../')) ?>"></script>
<script src="<?= e(agro_asset_url('assets/js/app.js', '../')) ?>"></script>
</body>
</html>
