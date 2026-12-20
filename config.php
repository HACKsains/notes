<?php
// ==============================================================================
// GUARDIAN DOME — LAYER PERLINDUNGAN TERDEPAN EKOSISTEM ILMUNA
// Target: notes.ilmuna.my.id (Subdomain Notulensi Suara Otomatis)
// ==============================================================================
if (!defined('ILMUNA_SKIP_GD_WAF_INTERSTITIAL') || !ILMUNA_SKIP_GD_WAF_INTERSTITIAL) {
    $gd_waf_candidates = [
        '/home/uofruaju/guardian-dome/guardian-dome-waf.php',
        'C:/laragon/Guardian Dome/guardian-dome-waf.php',
        'C:/laragon/guardian-dome/guardian-dome-waf.php',
        dirname(dirname(__DIR__)) . '/Guardian Dome/guardian-dome-waf.php',
        dirname(dirname(__DIR__)) . '/guardian-dome/guardian-dome-waf.php',
        dirname(__DIR__) . '/Guardian Dome/guardian-dome-waf.php',
        dirname(__DIR__) . '/guardian-dome/guardian-dome-waf.php',
    ];
    foreach ($gd_waf_candidates as $gd_waf) {
        if ($gd_waf && file_exists($gd_waf)) {
            require_once $gd_waf;
            break;
        }
    }
}

/**
 * ==============================================================================
 * ILMUNA NOTES — CENTRALIZED CONFIGURATION & DATABASE CONNECTION (SSOT)
 * ==============================================================================
 * Platform  : Sistem Notulensi Rapat Otomatis (Rekam Suara -> Python AI -> PDF)
 * Domain    : notes.ilmuna.my.id
 * Theme     : Lumina Gold & Nusantara (#1D3B5E, #0D7A87, #52B2DC, #F59E0B)
 * Arsitektur: 100% Selaras dengan c:\laragon\www\learn\config.php
 * ==============================================================================
 */

date_default_timezone_set('Asia/Jakarta');

// PHP 7.4 Compatibility Polyfills
if (!function_exists('str_starts_with')) {
    function str_starts_with($haystack, $needle) {
        return (string)$needle !== '' && strncmp((string)$haystack, (string)$needle, strlen((string)$needle)) === 0;
    }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with($haystack, $needle) {
        return (string)$needle === '' || (string)$needle === substr((string)$haystack, -strlen((string)$needle));
    }
}
if (!function_exists('str_contains')) {
    function str_contains($haystack, $needle) {
        return (string)$needle !== '' && mb_strpos((string)$haystack, (string)$needle) !== false;
    }
}

// Start session if not active and not in CLI mode
if (session_status() === PHP_SESSION_NONE && !headers_sent() && php_sapi_name() !== 'cli') {
    session_start();
}

// WAJIB: Izinkan Akses Mikrofon (self) untuk Perekam Suara Notulen di Browser
if (!headers_sent() && php_sapi_name() !== 'cli') {
    header("Permissions-Policy: microphone=(self), geolocation=(), camera=()");
}

// Muat file .env lokal jika tersedia (tanpa dependency eksternal)
if (!function_exists('notes_load_env')) {
    function notes_load_env($envFile) {
        if (!is_file($envFile) || !is_readable($envFile)) {
            return;
        }
        $lines = @file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) return;
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
            list($k, $v) = explode('=', $line, 2);
            $k = trim($k);
            $v = trim($v);
            if ((strlen($v) >= 2) && (($v[0] === '"' && substr($v, -1) === '"') || ($v[0] === "'" && substr($v, -1) === "'"))) {
                $v = substr($v, 1, -1);
            }
            if ($k !== '' && getenv($k) === false) {
                @putenv($k . '=' . $v);
                $_ENV[$k] = $v;
            }
        }
    }
}
notes_load_env(__DIR__ . '/.env');

if (!function_exists('notes_env')) {
    function notes_env($key, $default = '') {
        $val = getenv($key);
        if ($val !== false && $val !== '') return $val;
        return isset($_ENV[$key]) && $_ENV[$key] !== '' ? $_ENV[$key] : $default;
    }
}

// Application Constants
define('APP_NAME', 'Ilmuna Notes');
define('APP_TAGLINE', 'Notulensi Rapat Otomatis Berbasis Rekam Suara & AI');
define('APP_VERSION', '1.0.0-foundation');
define('APP_DOMAIN', notes_env('APP_DOMAIN', 'notes.ilmuna.my.id'));
define('APP_KEY', notes_env('APP_KEY', '778d6b985185ae64918448c72658c822aeebacfeb86a46dfe649f393ff0ddec6'));

// Base URL Auto-detection (Persis learn/config.php)
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)) ? "https://" : "http://";
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$basePath = preg_replace('#/(dashboard/.*|dashboard|api/.*|api|includes/.*|includes|sdk/.*|sdk)$#', '', $scriptDir);
$basePath = rtrim($basePath, '/');
if ($basePath === '.' || $basePath === './') {
    $basePath = '';
}
define('BASE_URL', $protocol . $host . $basePath);
define('BASE_PATH', __DIR__);

// ==============================================================================
// MARGO ONE — ILMUNA SSO INTEGRATION (OAuth 2.0 + PKCE S256 + Global SLO)
// ==============================================================================
if (!defined('ILMUNA_SSO_ENABLED')) {
    define('ILMUNA_SSO_ENABLED', filter_var(notes_env('ILMUNA_SSO_ENABLED', 'true'), FILTER_VALIDATE_BOOLEAN));
}
if (!defined('ILMUNA_SSO_ENFORCED')) {
    define('ILMUNA_SSO_ENFORCED', filter_var(notes_env('ILMUNA_SSO_ENFORCED', 'false'), FILTER_VALIDATE_BOOLEAN));
}
if (!defined('ILMUNA_SSO_URL')) {
    define('ILMUNA_SSO_URL', notes_env('ILMUNA_SSO_URL', 'https://margo-one.ilmuna.my.id'));
}
if (!defined('ILMUNA_SSO_PUBLIC_KEY')) {
    define('ILMUNA_SSO_PUBLIC_KEY', notes_env('ILMUNA_SSO_PUBLIC_KEY', 'pk_sso_d7f2d469e3052220bbbc861ea4b40f0b'));
}
if (!defined('ILMUNA_SSO_PRIVATE_KEY')) {
    define('ILMUNA_SSO_PRIVATE_KEY', notes_env('ILMUNA_SSO_PRIVATE_KEY', 'sk_sso_457cc72470551734d7be18b051f4b10a9a2d3dec8c84218f2a59fdec40d85002'));
}
if (!defined('ILMUNA_SSO_SIG_MODE')) {
    define('ILMUNA_SSO_SIG_MODE', notes_env('ILMUNA_SSO_SIG_MODE', 'HMAC-SHA256'));
}
if (!defined('ILMUNA_SSO_RSA_PRIVATE_PEM')) {
    define('ILMUNA_SSO_RSA_PRIVATE_PEM', notes_env('ILMUNA_SSO_RSA_PRIVATE_PEM', ''));
}

/**
 * Resolve URL Margo One SSO & redirect_uri otomatis (lokal Laragon /SSO vs produksi margo-one.ilmuna.my.id)
 */
function notes_resolve_sso_endpoints() {
    $currHost = strtolower((string)(parse_url(BASE_URL, PHP_URL_HOST) ?: ($_SERVER['HTTP_HOST'] ?? 'notes.ilmuna.my.id')));
    $isLocal  = ($currHost === 'localhost' || $currHost === '127.0.0.1' || substr($currHost, -5) === '.test');
    $scheme   = (strpos(BASE_URL, 'https://') === 0) ? 'https://' : 'http://';
    $httpHost = $_SERVER['HTTP_HOST'] ?? 'localhost';

    $ssoUrl = ($isLocal && is_dir(dirname(BASE_PATH) . '/SSO'))
        ? ($scheme . $httpHost . '/SSO')
        : rtrim((string)ILMUNA_SSO_URL, '/');

    $redirectUri = BASE_URL . '/sso-callback';

    return [
        'is_local'     => $isLocal,
        'sso_url'      => $ssoUrl,
        'redirect_uri' => $redirectUri,
        'site_host'    => $isLocal ? 'notes.ilmuna.my.id' : ($currHost ?: 'notes.ilmuna.my.id'),
    ];
}

// Centralized Favicon & PWA
define('APP_FAVICON_FILE', '/assets/images/logo.ico');
define('APP_FAVICON', BASE_URL . APP_FAVICON_FILE);

function getFaviconUrl() {
    $relativePath = defined('APP_FAVICON_FILE') ? APP_FAVICON_FILE : '/assets/images/logo.ico';
    $absolutePath = BASE_PATH . $relativePath;
    $version = file_exists($absolutePath) ? filemtime($absolutePath) : APP_VERSION;
    return BASE_URL . $relativePath . '?v=' . $version;
}

function renderPwaHead() {
    $base = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
    $e    = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
    $ver  = file_exists(BASE_PATH . '/manifest.json') ? filemtime(BASE_PATH . '/manifest.json') : APP_VERSION;
    return '    <!-- PWA via config.php -->' . "\n"
         . '    <link rel="manifest" href="' . $e($base . '/manifest.json?v=' . $ver) . '">' . "\n"
         . '    <meta name="theme-color" content="#0D7A87">' . "\n"
         . '    <meta name="mobile-web-app-capable" content="yes">' . "\n"
         . '    <meta name="apple-mobile-web-app-capable" content="yes">' . "\n"
         . '    <meta name="apple-mobile-web-app-title" content="' . $e(APP_NAME) . '">';
}

function renderFavicon() {
    $url = htmlspecialchars(getFaviconUrl(), ENT_QUOTES, 'UTF-8');
    return '    <!-- Centralized Website Favicon via config.php -->' . "\n"
         . '    <link rel="icon" type="image/x-icon" href="' . $url . '">' . "\n"
         . '    <link rel="shortcut icon" type="image/x-icon" href="' . $url . '">' . "\n"
         . renderPwaHead();
}

// ==============================================================================
// CENTRALIZED UI TEMPLATES & ICONIFY SOLAR ENGINE (100% IDENTIK ILMUNA LEARN)
// ==============================================================================
define('ICONIFY_CDN_URL', 'https://code.iconify.design/iconify-icon/2.1.0/iconify-icon.min.js');
define('ICONIFY_OFFICIAL_SET', 'solar');

define('INCLUDES_PATH', BASE_PATH . '/includes');
define('TEMPLATE_MODAL_PATH', BASE_PATH . '/includes/modal-template.php');
define('TEMPLATE_CALENDAR_PATH', BASE_PATH . '/includes/calendar-template.php');
define('TEMPLATE_TABLE_PATH', BASE_PATH . '/includes/table-template.php');
define('ALERT_JS_PATH', BASE_PATH . '/assets/js/alert.js');

function renderIconifyScript() {
    return '    <!-- Centralized Iconify Solar Icons Engine via config.php -->' . "\n"
         . '    <script src="' . ICONIFY_CDN_URL . '" defer></script>';
}

function loadCentralTemplates(array $templates = ['modal', 'calendar', 'table']) {
    foreach ($templates as $tpl) {
        switch (strtolower(trim($tpl))) {
            case 'modal':
                if (file_exists(TEMPLATE_MODAL_PATH)) require_once TEMPLATE_MODAL_PATH;
                break;
            case 'calendar':
            case 'kalender':
                if (file_exists(TEMPLATE_CALENDAR_PATH)) require_once TEMPLATE_CALENDAR_PATH;
                break;
            case 'table':
            case 'tabel':
                if (file_exists(TEMPLATE_TABLE_PATH)) require_once TEMPLATE_TABLE_PATH;
                break;
        }
    }
}

// ==============================================================================
// PYTHON 3 AI AUDIO-TO-NOTULEN PIPELINE CONFIGURATION
// ==============================================================================
define('NOTES_PYTHON_DIR', BASE_PATH . '/python');
define('NOTES_PYTHON_PIPELINE', BASE_PATH . '/python/pipeline.py');
define('NOTES_PYTHON_BIN', notes_env('NOTES_PYTHON_BIN', '')); // Kosong = auto-detect .venv / python3 / python
define('NOTES_ASR_PROVIDER', notes_env('NOTES_ASR_PROVIDER', 'auto')); // auto | gemini | faster-whisper | openai | groq | rule
define('NOTES_LLM_PROVIDER', notes_env('NOTES_LLM_PROVIDER', 'auto')); // auto | gemini | openai | rule
define('NOTES_PYTHON_TIMEOUT', (int)notes_env('NOTES_PYTHON_TIMEOUT', '240'));
define('NOTES_MAX_AUDIO_MB', (int)notes_env('NOTES_MAX_AUDIO_MB', '128'));

// Direktori Storage Terproteksi
define('NOTES_STORAGE_AUDIO', BASE_PATH . '/storage/audio');
define('NOTES_STORAGE_PDF', BASE_PATH . '/storage/pdf');
define('NOTES_STORAGE_JOBS', BASE_PATH . '/storage/jobs');
define('NOTES_STORAGE_LOGS', BASE_PATH . '/storage/logs');

// ==============================================================================
// DATABASE CREDENTIALS (Produksi cPanel uofruaju_notes + Fallback Laragon & SQLite)
// ==============================================================================
define('DB_HOST', notes_env('DB_HOST', 'localhost'));
define('DB_PORT', notes_env('DB_PORT', '3306'));
define('DB_NAME', notes_env('DB_NAME', 'uofruaju_notes'));
define('DB_USER', notes_env('DB_USER', 'uofruaju_notes'));
define('DB_PASS', notes_env('DB_PASS', 'Ilmuna28@'));
define('DB_CHARSET', 'utf8mb4');

/**
 * Get PDO Database Connection (Singleton + Auto-Migration + Laragon & SQLite Fallback)
 */
function getDBConnection() {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $errors = [];
    // 1. Koneksi langsung dengan kredensial utama (Produksi cPanel / .env)
    try {
        $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+07:00'"
        ]);
    } catch (PDOException $e1) {
        $errors[] = "Main MySQL: " . $e1->getMessage();
        // 2. Coba buat database jika belum ada dengan user utama
        try {
            $dsnNoDb = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";charset=" . DB_CHARSET;
            $tmpPdo = new PDO($dsnNoDb, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 3
            ]);
            $tmpPdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+07:00'"
            ]);
        } catch (PDOException $e2) {
            $errors[] = "Create MySQL DB: " . $e2->getMessage();
            // 3. Fallback pengembangan lokal (Laragon / XAMPP: 127.0.0.1 root tanpa sandi)
            try {
                $localPdo = new PDO("mysql:host=127.0.0.1;port=3306;charset=" . DB_CHARSET, 'root', '', [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 2
                ]);
                $localPdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $pdo = new PDO("mysql:host=127.0.0.1;port=3306;dbname=" . DB_NAME . ";charset=" . DB_CHARSET, 'root', '', [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+07:00'"
                ]);
            } catch (PDOException $e3) {
                $errors[] = "Local Dev MySQL: " . $e3->getMessage();
                // 4. Safe offline SQLite fallback agar pondasi tetap dapat berjalan tanpa MySQL
                try {
                    $sqliteFile = BASE_PATH . '/ilmuna_notes.sqlite';
                    $pdo = new PDO("sqlite:" . $sqliteFile, null, null, [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    ]);
                    $pdo->exec("PRAGMA foreign_keys = ON;");
                } catch (PDOException $e4) {
                    die("Database Connection Error: " . htmlspecialchars(implode(' | ', $errors), ENT_QUOTES, 'UTF-8'));
                }
            }
        }
    }

    autoInitializeNotesDatabase($pdo);
    return $pdo;
}

function autoInitializeNotesDatabase($pdo) {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    try {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'mysql') {
            $stmt = $pdo->query("SHOW TABLES LIKE 'notulen_dokumen'");
            $exists = (bool)$stmt->fetch();
        } else {
            $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='notulen_dokumen'");
            $exists = (bool)$stmt->fetch();
        }
        if (!$exists && file_exists(BASE_PATH . '/database.php')) {
            require_once BASE_PATH . '/database.php';
            if (function_exists('runNotesDatabaseMigration')) {
                runNotesDatabaseMigration($pdo);
            }
        }
    } catch (Throwable $e) {
        // Migrasi manual dapat dijalankan lewat database.php
    }
}

/**
 * Helper UUID v4 standar untuk ID dokumen notulen & job Python
 */
function notes_uuid_v4() {
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}
