<?php
/**
 * ==============================================================================
 * ILMUNA NOTES — AUTHENTICATION, MARGO ONE SSO, GLOBAL SLO, RBAC & CSRF
 * ==============================================================================
 * Selaras 100% dengan auth.php di learn.ilmuna.my.id & Margo One SSO:
 *   - Verifikasi Real-Time Global Single Logout (SLO) via sso_sessions & margo_slo_revocations
 *   - Just-In-Time (JIT) User Provisioning dari JWT Claims Margo One SSO
 *   - Pemetaan peran ekosistem (admin -> admin; guru/guru_bk/bendahara/ketua_kelas -> notulis; siswa -> peserta)
 *   - Fallback login lokal admin darurat & perlindungan CSRF penuh
 * ==============================================================================
 */

if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/config.php';
}

function notes_csrf_token() {
    if (empty($_SESSION['notes_csrf_token'])) {
        $_SESSION['notes_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['notes_csrf_token'];
}

function notes_verify_csrf($token = null) {
    $expected = isset($_SESSION['notes_csrf_token']) ? (string)$_SESSION['notes_csrf_token'] : '';
    if ($expected === '') return false;
    if ($token === null) {
        $token = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    }
    return is_string($token) && $token !== '' && hash_equals($expected, $token);
}

function notes_json_response($success, $message, $data = null, $httpCode = 200) {
    if (!headers_sent()) {
        http_response_code((int)$httpCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }
    echo json_encode([
        'success' => (bool)$success,
        'message' => (string)$message,
        'data'    => $data,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Verifikasi apakah sesi lokal telah dicabut oleh Margo One Global Single Logout (SLO)
 */
function notes_is_session_revoked_by_sso() {
    $uid     = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    $ssoUid  = isset($_SESSION['margo_sso_sub']) ? (int)$_SESSION['margo_sso_sub'] : $uid;
    $sid     = isset($_SESSION['margo_sso_sid']) ? (int)$_SESSION['margo_sso_sid'] : 0;
    $loginAt = isset($_SESSION['notes_login_at']) ? (int)$_SESSION['notes_login_at'] : 0;

    if ($uid <= 0 && $sid <= 0) {
        return false;
    }

    try {
        $pdo = getDBConnection();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $prefixes = ($driver === 'mysql') ? ['', '`uofruaju_margo_one`.'] : [''];

        // 1. Jika membawa SSO Session ID ($sid), cek langsung tabel sso_sessions bila satu server DB
        if ($sid > 0 && $driver === 'mysql') {
            foreach ($prefixes as $pfx) {
                try {
                    $stS = $pdo->prepare("SELECT revoked_at, expires_at FROM {$pfx}`sso_sessions` WHERE id = ? LIMIT 1");
                    $stS->execute([$sid]);
                    $sRow = $stS->fetch(PDO::FETCH_ASSOC);
                    if ($sRow !== false) {
                        if (!empty($sRow['revoked_at'])) {
                            return true;
                        }
                        if (!empty($sRow['expires_at']) && strtotime((string)$sRow['expires_at']) <= time()) {
                            return true;
                        }
                        return false;
                    }
                } catch (Throwable $eS) {
                    // lanjut ke fallback margo_slo_revocations
                }
            }
        }

        // 2. Cek tabel margo_slo_revocations (diisi oleh sso-logout-webhook.php / logout.php)
        foreach ($prefixes as $pfx) {
            try {
                if ($sid > 0) {
                    $st = $pdo->prepare("SELECT id FROM {$pfx}`margo_slo_revocations` WHERE sso_session_id = ? LIMIT 1");
                    $st->execute([$sid]);
                    if ($st->fetch()) {
                        return true;
                    }
                }
                if ($ssoUid > 0 && $loginAt > 0) {
                    if ($driver === 'mysql') {
                        $stU = $pdo->prepare("SELECT id FROM {$pfx}`margo_slo_revocations` WHERE user_id = ? AND UNIX_TIMESTAMP(revoked_at) >= ? LIMIT 1");
                        $stU->execute([$ssoUid, $loginAt]);
                    } else {
                        $stU = $pdo->prepare("SELECT id FROM margo_slo_revocations WHERE user_id = ? AND strftime('%s', revoked_at) >= ? LIMIT 1");
                        $stU->execute([$ssoUid, $loginAt]);
                    }
                    if ($stU->fetch()) {
                        return true;
                    }
                }
            } catch (Throwable $eR) {
                // Non-fatal
            }
        }
    } catch (Throwable $e) {
        // Non-fatal
    }

    return false;
}

function notes_logout_local() {
    $_SESSION = [];
    if (ini_get('session.use_cookies') && !headers_sent() && php_sapi_name() !== 'cli') {
        $params = session_get_cookie_params();
        @setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_destroy();
    }
}

function notes_is_logged_in() {
    if (empty($_SESSION['notes_user']) || empty($_SESSION['user_id'])) {
        return false;
    }
    if (notes_is_session_revoked_by_sso()) {
        notes_logout_local();
        return false;
    }
    return true;
}

/**
 * Pemetaan peran Margo One SSO ke peran lokal Ilmuna Notes
 */
function notes_map_sso_role($ssoRole) {
    $r = strtolower(trim((string)$ssoRole));
    if ($r === 'admin' || $r === 'superadmin') return 'admin';
    if (in_array($r, ['guru', 'guru_bk', 'bendahara', 'ketua_kelas', 'notulis', 'staf', 'staff'], true)) return 'notulis';
    return 'peserta';
}

/**
 * Inisialisasi sesi lokal Ilmuna Notes (dipanggil oleh login lokal maupun sso-callback.php)
 */
function notes_establish_user_session(PDO $pdo, array $user, array $roles = [], array $ssoMeta = []) {
    if (session_status() === PHP_SESSION_NONE && !headers_sent() && php_sapi_name() !== 'cli') {
        session_start();
    }
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent() && php_sapi_name() !== 'cli') {
        @session_regenerate_id(true);
    }

    $uid = (int)($user['id'] ?? 0);
    if (empty($roles) && $uid > 0) {
        try {
            $stR = $pdo->prepare("SELECT r.kode FROM user_roles ur INNER JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ?");
            $stR->execute([$uid]);
            $roles = $stR->fetchAll(PDO::FETCH_COLUMN) ?: [];
        } catch (Throwable $e) {
            $roles = [];
        }
    }
    if (empty($roles)) {
        $roles = ['notulis'];
    }

    $activeRole = in_array('admin', $roles, true) ? 'admin' : $roles[0];

    $_SESSION['user_id']        = $uid;
    $_SESSION['user_roles']     = array_values(array_unique($roles));
    $_SESSION['active_role']    = $activeRole;
    $_SESSION['notes_login_at'] = time();
    $_SESSION['notes_user']     = [
        'id'           => $uid,
        'username'     => (string)($user['username'] ?? ''),
        'email'        => (string)($user['email'] ?? ''),
        'nama_lengkap' => (string)($user['nama_lengkap'] ?? ($user['username'] ?? 'Pengguna')),
        'jabatan'      => (string)($user['jabatan'] ?? ucfirst($activeRole)),
        'avatar'       => (string)($user['avatar'] ?? ''),
        'role'         => $activeRole,
        'roles'        => $_SESSION['user_roles'],
        'via_sso'      => !empty($ssoMeta['authenticated']),
    ];

    if (!empty($ssoMeta['authenticated'])) {
        $_SESSION['margo_sso_authenticated'] = true;
        $_SESSION['margo_sso_sid']           = (string)($ssoMeta['sid'] ?? '');
        $_SESSION['margo_sso_sub']           = (int)($ssoMeta['sub'] ?? $uid);
        $_SESSION['margo_sso_access_token']  = (string)($ssoMeta['access_token'] ?? '');
        $_SESSION['margo_sso_refresh_token'] = (string)($ssoMeta['refresh_token'] ?? '');
    }

    // Update last_login_at & bersihkan catatan SLO lama user ini
    try {
        $pdo->prepare("UPDATE users SET last_login_at = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $uid]);
        $ssoSub = (int)($ssoMeta['sub'] ?? $uid);
        @$pdo->prepare("DELETE FROM margo_slo_revocations WHERE user_id = ?")->execute([$ssoSub]);
    } catch (Throwable $e) {
        // Non-fatal
    }

    return ['success' => true, 'user' => $_SESSION['notes_user']];
}

/**
 * Pencocokan & Just-In-Time (JIT) Provisioning pengguna dari JWT Claims Margo One SSO
 * Sehingga setiap Admin / Guru / Staf / Siswa dari Margo One langsung bisa masuk ke Ilmuna Notes.
 */
function notes_find_or_provision_sso_user(PDO $pdo, array $claims) {
    $sub      = trim((string)($claims['sub'] ?? ''));
    $username = strtolower(trim((string)($claims['preferred_username'] ?? ($claims['username'] ?? ''))));
    $email    = strtolower(trim((string)($claims['email'] ?? '')));
    $fullName = trim((string)($claims['name'] ?? ($claims['full_name'] ?? ($username ?: 'Pengguna Ilmuna'))));

    $rawRoles = [];
    if (!empty($claims['roles']) && is_array($claims['roles'])) {
        $rawRoles = $claims['roles'];
    } elseif (!empty($claims['active_role'])) {
        $rawRoles = [(string)$claims['active_role']];
    }
    $mappedRoles = [];
    foreach ($rawRoles as $rr) {
        $mappedRoles[] = notes_map_sso_role($rr);
    }
    if (empty($mappedRoles)) {
        $mappedRoles = ['notulis'];
    }
    $mappedRoles = array_values(array_unique($mappedRoles));

    $user = null;
    if ($sub !== '') {
        $st = $pdo->prepare("SELECT * FROM users WHERE sso_subject = ? LIMIT 1");
        $st->execute([$sub]);
        $user = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    if (!$user && $username !== '') {
        $st = $pdo->prepare("SELECT * FROM users WHERE LOWER(username) = ? LIMIT 1");
        $st->execute([$username]);
        $user = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    if (!$user && $email !== '') {
        $st = $pdo->prepare("SELECT * FROM users WHERE LOWER(email_google) = ? OR LOWER(email) = ? LIMIT 1");
        $st->execute([$email, $email]);
        $user = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    if (!$user) {
        // JIT Auto-Provision akun lokal dari klaim resmi Margo One SSO
        $newUsername = $username !== '' ? $username : ('sso_' . ($sub !== '' ? $sub : substr(md5($email . microtime(true)), 0, 8)));
        $chkDup = $pdo->prepare("SELECT id FROM users WHERE LOWER(username) = ? LIMIT 1");
        $chkDup->execute([strtolower($newUsername)]);
        if ($chkDup->fetch()) {
            $newUsername .= '_' . substr(md5(microtime(true)), 0, 4);
        }
        $jabatan = !empty($claims['active_role']) ? ucwords(str_replace('_', ' ', (string)$claims['active_role'])) : 'Pengguna SSO';
        $randPassHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);

        $ins = $pdo->prepare("
            INSERT INTO users (username, email, email_google, nama_lengkap, jabatan, password_hash, status, sso_subject)
            VALUES (?, ?, ?, ?, ?, ?, 'aktif', ?)
        ");
        $ins->execute([
            $newUsername,
            $email !== '' ? $email : null,
            $email !== '' ? $email : null,
            $fullName,
            $jabatan,
            $randPassHash,
            $sub !== '' ? $sub : null,
        ]);
        $newId = (int)$pdo->lastInsertId();
        $stU = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        $stU->execute([$newId]);
        $user = $stU->fetch(PDO::FETCH_ASSOC);
    } else {
        // Sinkronisasi nama, email & sso_subject bila diperbarui di Margo One
        $upd = $pdo->prepare("UPDATE users SET nama_lengkap = ?, sso_subject = COALESCE(sso_subject, ?), email_google = COALESCE(email_google, ?) WHERE id = ?");
        $upd->execute([$fullName !== '' ? $fullName : $user['nama_lengkap'], $sub !== '' ? $sub : null, $email !== '' ? $email : null, (int)$user['id']]);
        $user['nama_lengkap'] = $fullName !== '' ? $fullName : $user['nama_lengkap'];
    }

    // Pastikan role hasil pemetaan SSO tertaut di user_roles
    if ($user && !empty($user['id'])) {
        $uid = (int)$user['id'];
        foreach ($mappedRoles as $rk) {
            $stRk = $pdo->prepare("SELECT id FROM roles WHERE kode = ? LIMIT 1");
            $stRk->execute([$rk]);
            $rId = (int)$stRk->fetchColumn();
            if ($rId > 0) {
                $stChk = $pdo->prepare("SELECT id FROM user_roles WHERE user_id = ? AND role_id = ? LIMIT 1");
                $stChk->execute([$uid, $rId]);
                if (!$stChk->fetch()) {
                    $pdo->prepare("INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)")->execute([$uid, $rId]);
                }
            }
        }
    }

    return ['user' => $user, 'roles' => $mappedRoles];
}

function notes_current_user() {
    if (notes_is_logged_in()) {
        return $_SESSION['notes_user'];
    }
    return null;
}

function requireLogin($isApi = false) {
    if (notes_is_logged_in()) {
        return $_SESSION['notes_user'];
    }
    if ($isApi || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || isset($_GET['ajax'])) {
        notes_json_response(false, 'Sesi login berakhir. Silakan masuk kembali melalui Margo One SSO.', ['redirect' => BASE_URL . '/login'], 401);
    }
    $target = BASE_URL . '/login';
    if (defined('ILMUNA_SSO_ENABLED') && ILMUNA_SSO_ENABLED && defined('ILMUNA_SSO_ENFORCED') && ILMUNA_SSO_ENFORCED) {
        $target = BASE_URL . '/login?sso_login=1';
    }
    header('Location: ' . $target);
    exit;
}

function requireRole($allowedRoles = ['admin', 'notulis'], $isApi = true) {
    if (is_string($allowedRoles)) {
        $allowedRoles = [$allowedRoles];
    }
    $user = requireLogin($isApi);
    $userRoles = isset($user['roles']) && is_array($user['roles']) ? $user['roles'] : [($user['role'] ?? '')];
    $ok = in_array('admin', $userRoles, true) || count(array_intersect($allowedRoles, $userRoles)) > 0;
    if (!$ok) {
        if ($isApi) {
            notes_json_response(false, 'Anda tidak memiliki hak akses untuk fitur ini.', null, 403);
        }
        http_response_code(403);
        exit('403 Forbidden — Hak akses tidak mencukupi.');
    }
    return $user;
}
