<?php
/**
 * ==============================================================================
 * ILMUNA NOTES — GLOBAL SINGLE LOGOUT (SLO) ACTION
 * ==============================================================================
 */
if (!defined('ILMUNA_SKIP_GD_WAF_INTERSTITIAL')) {
    define('ILMUNA_SKIP_GD_WAF_INTERSTITIAL', true);
}

require_once __DIR__ . '/config.php';
require_once BASE_PATH . '/auth.php';

$uid    = isset($_SESSION['margo_sso_sub']) ? (int)$_SESSION['margo_sso_sub'] : (int)($_SESSION['user_id'] ?? 0);
$sid    = isset($_SESSION['margo_sso_sid']) ? (int)$_SESSION['margo_sso_sid'] : 0;
$viaSso = !empty($_SESSION['margo_sso_authenticated']) || $sid > 0;

if ($uid > 0 || $sid > 0) {
    try {
        $pdo = getDBConnection();
        $pdo->prepare("INSERT INTO margo_slo_revocations (sso_session_id, user_id) VALUES (?, ?)")
            ->execute([$sid > 0 ? $sid : null, $uid > 0 ? $uid : null]);
    } catch (Throwable $e) {
        // Non-fatal
    }
}

$sloRedirectUrl = BASE_URL . '/login?msg=logged_out';

if ($viaSso && defined('ILMUNA_SSO_ENABLED') && ILMUNA_SSO_ENABLED) {
    $ep = notes_resolve_sso_endpoints();
    $ssoBaseUrl = !empty($_SESSION['margo_sso_resolved_url']) ? (string)$_SESSION['margo_sso_resolved_url'] : $ep['sso_url'];

    if (file_exists(BASE_PATH . '/sdk/ilmuna-sso-client.php')) {
        require_once BASE_PATH . '/sdk/ilmuna-sso-client.php';
        try {
            $client = new MargoOneSsoClient([
                'sso_url'     => $ssoBaseUrl,
                'public_key'  => defined('ILMUNA_SSO_PUBLIC_KEY') ? ILMUNA_SSO_PUBLIC_KEY : '',
                'private_key' => defined('ILMUNA_SSO_PRIVATE_KEY') ? ILMUNA_SSO_PRIVATE_KEY : '',
            ]);
            if ($uid > 0 || $sid > 0) {
                @$client->triggerBackchannelLogout($sid, $uid > 0 ? $uid : null, true);
            }
            $sloRedirectUrl = $client->buildLogoutUrl(BASE_URL . '/login?msg=logged_out', true, $uid, $sid);
        } catch (Throwable $eSdk) {
            $sloRedirectUrl = rtrim($ssoBaseUrl, '/') . '/logout?all=1';
        }
    }
}

notes_logout_local();

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Location: ' . $sloRedirectUrl);
exit;
