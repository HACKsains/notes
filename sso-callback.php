<?php
/**
 * ==============================================================================
 * ILMUNA NOTES — MARGO ONE SSO CALLBACK HANDLER (notes.ilmuna.my.id/sso-callback.php)
 * ==============================================================================
 * Alur:
 *   1. Terima code + state dari Margo One SSO (/authorize)
 *   2. Tukar token bertanda tangan (PKCE S256 + HMAC-SHA256/RSA + JWT RS256)
 *   3. Cocokkan atau JIT-provision pengguna lokal via notes_find_or_provision_sso_user()
 *   4. Simpan sesi lokal + metadata Global Single Logout (margo_sso_sid) -> index.php
 * ==============================================================================
 */
if (!defined('ILMUNA_SKIP_GD_WAF_INTERSTITIAL')) {
    define('ILMUNA_SKIP_GD_WAF_INTERSTITIAL', true);
}

require_once __DIR__ . '/config.php';
require_once BASE_PATH . '/auth.php';
require_once BASE_PATH . '/sdk/ilmuna-sso-client.php';

if (!defined('ILMUNA_SSO_ENABLED') || !ILMUNA_SSO_ENABLED) {
    header('Location: ' . BASE_URL . '/login');
    exit;
}

if (!empty($_GET['error'])) {
    $errDesc = isset($_GET['error_description']) ? (string)$_GET['error_description'] : (string)$_GET['error'];
    header('Location: ' . BASE_URL . '/login?sso_error=' . urlencode($errDesc));
    exit;
}

$code  = trim((string)($_GET['code'] ?? ''));
$state = trim((string)($_GET['state'] ?? ''));

if ($code === '' || $state === '') {
    header('Location: ' . BASE_URL . '/login?sso_error=' . urlencode('Parameter otorisasi SSO tidak lengkap.'));
    exit;
}

try {
    $ep = notes_resolve_sso_endpoints();
    $resolvedSsoUrl      = !empty($_SESSION['margo_sso_resolved_url']) ? (string)$_SESSION['margo_sso_resolved_url'] : $ep['sso_url'];
    $resolvedRedirectUri = !empty($_SESSION['margo_sso_redirect_uri']) ? (string)$_SESSION['margo_sso_redirect_uri'] : $ep['redirect_uri'];
    $resolvedSiteHost    = !empty($_SESSION['margo_sso_site_host']) ? (string)$_SESSION['margo_sso_site_host'] : $ep['site_host'];

    $client = new MargoOneSsoClient([
        'sso_url'         => $resolvedSsoUrl,
        'public_key'      => defined('ILMUNA_SSO_PUBLIC_KEY') ? ILMUNA_SSO_PUBLIC_KEY : '',
        'private_key'     => defined('ILMUNA_SSO_PRIVATE_KEY') ? ILMUNA_SSO_PRIVATE_KEY : '',
        'sig_mode'        => defined('ILMUNA_SSO_SIG_MODE') ? ILMUNA_SSO_SIG_MODE : 'HMAC-SHA256',
        'rsa_private_pem' => defined('ILMUNA_SSO_RSA_PRIVATE_PEM') ? ILMUNA_SSO_RSA_PRIVATE_PEM : '',
        'redirect_uri'    => $resolvedRedirectUri,
        'site_host'       => $resolvedSiteHost,
    ]);

    $tokenData = $client->exchangeCode($code, $state);
    $claims    = isset($tokenData['id_token_claims']) && is_array($tokenData['id_token_claims']) ? $tokenData['id_token_claims'] : [];

    if (empty($claims['sub']) && empty($claims['preferred_username']) && empty($claims['email'])) {
        throw new RuntimeException('Klaim identitas pada token Margo One SSO tidak valid.');
    }

    $pdo = getDBConnection();
    $synced = notes_find_or_provision_sso_user($pdo, $claims);
    if (empty($synced['user'])) {
        throw new RuntimeException('Gagal menyinkronkan profil pengguna SSO ke Ilmuna Notes.');
    }

    notes_establish_user_session($pdo, $synced['user'], $synced['roles'], [
        'authenticated' => true,
        'sub'           => (int)($claims['sub'] ?? $synced['user']['id']),
        'sid'           => (string)($tokenData['sid'] ?? ($claims['sid'] ?? '')),
        'access_token'  => (string)($tokenData['access_token'] ?? ''),
        'refresh_token' => (string)($tokenData['refresh_token'] ?? ''),
    ]);

    header('Location: ' . BASE_URL . '/');
    exit;
} catch (Throwable $e) {
    error_log('[Ilmuna Notes SSO Callback] ' . $e->getMessage());
    header('Location: ' . BASE_URL . '/login?sso_error=' . urlencode('Autentikasi Margo One SSO gagal: ' . $e->getMessage()));
    exit;
}
