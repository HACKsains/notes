<?php
/**
 * ==============================================================================
 * ILMUNA NOTES — SYSTEM HEALTH DIAGNOSTICS API
 * ==============================================================================
 */
define('ILMUNA_SKIP_GD_WAF_INTERSTITIAL', true);
require_once __DIR__ . '/../config.php';
require_once BASE_PATH . '/auth.php';
require_once BASE_PATH . '/includes/python-bridge.php';
require_once BASE_PATH . '/includes/headless-pdf-helper.php';

try {
    $pdo = getDBConnection();
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $tableCount = 0;
    if ($driver === 'mysql') {
        $tableCount = count($pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN));
    } else {
        $tableCount = (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table'")->fetchColumn();
    }

    $pythonBin = notes_detect_python_bin();
    $chromeBin = function_exists('ilmuna_resolve_headless_browser_bin') ? ilmuna_resolve_headless_browser_bin() : null;
    $ssoEp = function_exists('notes_resolve_sso_endpoints') ? notes_resolve_sso_endpoints() : [];

    $geminiReady = notes_env('GEMINI_API_KEY', '') !== '';
    $groqReady   = notes_env('GROQ_API_KEY', '') !== '';
    $openaiReady = notes_env('OPENAI_API_KEY', '') !== '';
    $activeAsrEngines = [];
    if ($geminiReady) $activeAsrEngines[] = 'gemini';
    if ($groqReady)   $activeAsrEngines[] = 'groq';
    if ($openaiReady) $activeAsrEngines[] = 'openai';

    notes_json_response(true, 'Sistem Ilmuna Notes siap beroperasi.', [
        'app'                => APP_NAME,
        'version'            => APP_VERSION,
        'php_version'        => PHP_VERSION,
        'db_driver'          => $driver,
        'db_tables'          => $tableCount,
        'python_ready'       => $pythonBin !== null,
        'python_bin'         => $pythonBin,
        'asr_provider'       => NOTES_ASR_PROVIDER,
        'asr_ready'          => !empty($activeAsrEngines),
        'asr_active_engines' => $activeAsrEngines,
        'gemini_configured'  => $geminiReady,
        'groq_configured'    => $groqReady,
        'openai_configured'  => $openaiReady,
        'env_file_exists'    => is_file(BASE_PATH . '/.env'),
        'pdf_ready'          => $chromeBin !== null,
        'chrome_bin'         => $chromeBin,
        'sso_enabled'        => defined('ILMUNA_SSO_ENABLED') && ILMUNA_SSO_ENABLED,
        'sso_url'            => $ssoEp['sso_url'] ?? (defined('ILMUNA_SSO_URL') ? ILMUNA_SSO_URL : ''),
        'sso_redirect'       => $ssoEp['redirect_uri'] ?? '',
        'sso_client_id'      => defined('ILMUNA_SSO_PUBLIC_KEY') ? substr(ILMUNA_SSO_PUBLIC_KEY, 0, 14) . '...' : '',
        'storage_ready'      => is_writable(NOTES_STORAGE_AUDIO) && is_writable(NOTES_STORAGE_PDF) && is_writable(NOTES_STORAGE_JOBS),
    ]);
} catch (Throwable $e) {
    notes_json_response(false, 'Pemeriksaan kesehatan sistem gagal: ' . $e->getMessage(), null, 500);
}
