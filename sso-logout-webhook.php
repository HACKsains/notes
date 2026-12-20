<?php
/**
 * ==============================================================================
 * ILMUNA NOTES — MARGO ONE BACK-CHANNEL SINGLE LOGOUT (SLO) WEBHOOK RECEIVER
 * ==============================================================================
 * Menerima notifikasi logout bertanda tangan dari Margo One SSO saat pengguna
 * keluar dari Margo One / Ilmuna Learn / WordPress / perangkat lain.
 * ==============================================================================
 */
if (!defined('ILMUNA_SKIP_GD_WAF_INTERSTITIAL')) {
    define('ILMUNA_SKIP_GD_WAF_INTERSTITIAL', true);
}

require_once __DIR__ . '/config.php';
require_once BASE_PATH . '/sdk/ilmuna-sso-client.php';

header('Content-Type: application/json; charset=utf-8');

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'METHOD_NOT_ALLOWED']);
    exit;
}

try {
    $ep = notes_resolve_sso_endpoints();
    $client = new MargoOneSsoClient([
        'sso_url'     => $ep['sso_url'],
        'public_key'  => defined('ILMUNA_SSO_PUBLIC_KEY') ? ILMUNA_SSO_PUBLIC_KEY : '',
        'private_key' => defined('ILMUNA_SSO_PRIVATE_KEY') ? ILMUNA_SSO_PRIVATE_KEY : '',
    ]);

    $ver = $client->handleLogoutWebhook();
    if (empty($ver['ok'])) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => $ver['code'], 'message' => $ver['message']]);
        exit;
    }

    $pdo = getDBConnection();
    $stmt = $pdo->prepare("INSERT INTO margo_slo_revocations (sso_session_id, user_id) VALUES (?, ?)");
    $stmt->execute([
        !empty($ver['sid']) ? (int)$ver['sid'] : null,
        !empty($ver['user_id']) ? (int)$ver['user_id'] : null,
    ]);

    // Pruning ringan entri > 7 hari
    if (mt_rand(1, 20) === 1 && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        @$pdo->exec("DELETE FROM margo_slo_revocations WHERE revoked_at < DATE_SUB(NOW(), INTERVAL 7 DAY)");
    }

    echo json_encode(['success' => true, 'message' => 'SLO revocation Ilmuna Notes dicatat.']);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'INTERNAL_ERROR', 'message' => $e->getMessage()]);
    exit;
}
