<?php
/**
 * ==============================================================================
 * ILMUNA NOTES — PORTAL MASUK (MARGO ONE SSO + LOGIN LOKAL DARURAT)
 * Tema: Lumina Gold & Sentuhan Nusantara (Split-Panel Overlap Identik learn/login.php)
 * ==============================================================================
 */
if (isset($_GET['sso_login']) && !defined('ILMUNA_SKIP_GD_WAF_INTERSTITIAL')) {
    define('ILMUNA_SKIP_GD_WAF_INTERSTITIAL', true);
}

require_once __DIR__ . '/config.php';
require_once BASE_PATH . '/auth.php';
require_once BASE_PATH . '/sdk/ilmuna-sso-client.php';

if (notes_is_logged_in() && !isset($_GET['force_login'])) {
    header('Location: ' . BASE_URL . '/');
    exit;
}

$error = trim((string)($_GET['sso_error'] ?? ''));
$infoMsg = '';
if (isset($_GET['msg']) && $_GET['msg'] === 'logged_out') {
    $infoMsg = 'Anda telah keluar dari Ilmuna Notes dengan aman.';
}

$isLocalBypass = isset($_GET['local_admin']);
$ssoEnabled = defined('ILMUNA_SSO_ENABLED') && ILMUNA_SSO_ENABLED;
$shouldAutoSso = $ssoEnabled && defined('ILMUNA_SSO_ENFORCED') && ILMUNA_SSO_ENFORCED
    && !$isLocalBypass && $error === '' && empty($_GET['msg']) && strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET';

// 1. Jalur Otorisasi Margo One SSO (?sso_login=1 atau ENFORCED)
if ($ssoEnabled && (isset($_GET['sso_login']) || $shouldAutoSso)) {
    $pub = defined('ILMUNA_SSO_PUBLIC_KEY') ? trim((string)ILMUNA_SSO_PUBLIC_KEY) : '';
    $prv = defined('ILMUNA_SSO_PRIVATE_KEY') ? trim((string)ILMUNA_SSO_PRIVATE_KEY) : '';
    if ($pub === '' || $prv === '') {
        $error = 'Kunci Margo One SSO (Public/Private Key) belum diisi di config.php.';
    } else {
        try {
            $ep = notes_resolve_sso_endpoints();
            $_SESSION['margo_sso_resolved_url'] = $ep['sso_url'];
            $_SESSION['margo_sso_redirect_uri'] = $ep['redirect_uri'];
            $_SESSION['margo_sso_site_host']    = $ep['site_host'];

            $ssoClient = new MargoOneSsoClient([
                'sso_url'         => $ep['sso_url'],
                'public_key'      => $pub,
                'private_key'     => $prv,
                'sig_mode'        => defined('ILMUNA_SSO_SIG_MODE') ? ILMUNA_SSO_SIG_MODE : 'HMAC-SHA256',
                'rsa_private_pem' => defined('ILMUNA_SSO_RSA_PRIVATE_PEM') ? ILMUNA_SSO_RSA_PRIVATE_PEM : '',
                'redirect_uri'    => $ep['redirect_uri'],
                'site_host'       => $ep['site_host'],
            ]);
            header('Location: ' . $ssoClient->buildAuthorizeUrl());
            exit;
        } catch (Throwable $e) {
            $error = 'Gagal memulai autentikasi Margo One SSO: ' . $e->getMessage();
        }
    }
}

// 2. Jalur Login Lokal Fallback (Admin / Notulis Offline)
if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!notes_verify_csrf()) {
        $error = 'Token keamanan formulir tidak valid. Silakan coba lagi.';
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        if ($username === '' || $password === '') {
            $error = 'Username dan kata sandi wajib diisi.';
        } else {
            try {
                $pdo = getDBConnection();
                $st = $pdo->prepare("SELECT * FROM users WHERE (LOWER(username) = LOWER(?) OR LOWER(email) = LOWER(?)) AND status = 'aktif' LIMIT 1");
                $st->execute([$username, $username]);
                $u = $st->fetch(PDO::FETCH_ASSOC);
                if ($u && password_verify($password, (string)$u['password_hash'])) {
                    notes_establish_user_session($pdo, $u);
                    header('Location: ' . BASE_URL . '/');
                    exit;
                }
                $error = 'Username/email atau kata sandi lokal tidak cocok.';
            } catch (Throwable $e) {
                $error = 'Gagal memverifikasi akun: ' . $e->getMessage();
            }
        }
    }
}

$epInfo = notes_resolve_sso_endpoints();
$verAlert = file_exists(BASE_PATH . '/assets/js/alert.js') ? filemtime(BASE_PATH . '/assets/js/alert.js') : APP_VERSION;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Masuk · <?php echo htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8'); ?></title>
    <?php echo renderFavicon(); ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <?php echo renderIconifyScript(); ?>
    <script>window.ILMUNA_BASE_URL = <?php echo json_encode(BASE_URL); ?>;</script>
    <script src="<?php echo BASE_URL; ?>/assets/js/alert.js?v=<?php echo $verAlert; ?>" defer></script>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            min-height: 100dvh;
            background: radial-gradient(circle at 18% 18%, #E6F4F9 0%, #F8FAFC 55%, #EEF6FA 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 18px;
            color: #1E293B;
        }
        .login-shell {
            width: 100%;
            max-width: 980px;
            display: grid;
            grid-template-columns: 1.05fr 1fr;
            background: #FFFFFF;
            border-radius: 28px;
            overflow: hidden;
            box-shadow: 0 22px 54px -18px rgba(29, 59, 94, 0.22);
            border: 1px solid #E2E8F0;
        }
        .login-hero {
            background: linear-gradient(135deg, #1D3B5E 0%, #0D7A87 56%, #152C47 100%);
            color: #FFFFFF;
            padding: 40px 36px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
            overflow: hidden;
        }
        .login-hero::after {
            content: '';
            position: absolute;
            right: -24px;
            bottom: -18px;
            width: 210px;
            height: 210px;
            background: url('<?php echo BASE_URL; ?>/assets/img/gunungan.png') no-repeat center/contain;
            opacity: 0.12;
            pointer-events: none;
        }
        .hero-brand { display: flex; align-items: center; gap: 12px; }
        .hero-brand img { width: 46px; height: 46px; border-radius: 12px; background: rgba(255,255,255,0.12); padding: 4px; }
        .hero-brand h1 { font-family: 'Outfit', sans-serif; font-size: 22px; font-weight: 800; letter-spacing: 0.4px; }
        .hero-brand span { font-size: 12px; color: #BAE6FD; font-weight: 600; display: block; }
        .hero-copy { margin: 28px 0; position: relative; z-index: 2; }
        .hero-copy h2 { font-family: 'Outfit', sans-serif; font-size: 26px; line-height: 1.25; margin-bottom: 12px; }
        .hero-copy p { font-size: 13.5px; line-height: 1.65; color: #E2E8F0; }
        .hero-pills { display: flex; flex-wrap: wrap; gap: 8px; position: relative; z-index: 2; }
        .hero-pill {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 6px 12px; border-radius: 999px;
            background: rgba(255,255,255,0.14); border: 1px solid rgba(255,255,255,0.22);
            font-size: 11.5px; font-weight: 700; color: #F8FAFC;
        }
        .login-panel {
            padding: 40px 36px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        .panel-title { font-family: 'Outfit', sans-serif; font-size: 22px; font-weight: 800; color: #1D3B5E; margin-bottom: 6px; }
        .panel-sub { font-size: 13px; color: #64748B; margin-bottom: 22px; }
        .btn-sso-margo {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            width: 100%;
            min-height: 50px;
            padding: 12px 18px;
            border-radius: 14px;
            background: linear-gradient(135deg, #1D3B5E 0%, #0D7A87 60%, #52B2DC 100%);
            color: #FFFFFF;
            text-decoration: none;
            font-weight: 700;
            font-size: 14px;
            box-shadow: 0 10px 24px -8px rgba(13, 122, 135, 0.45);
            transition: transform 0.18s ease, box-shadow 0.2s ease;
        }
        .btn-sso-margo:hover { transform: translateY(-1px); box-shadow: 0 14px 28px -8px rgba(13, 122, 135, 0.55); }
        .sso-brand-pill {
            background: rgba(255,255,255,0.22);
            padding: 3px 9px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 800;
        }
        .divider {
            display: flex; align-items: center; gap: 10px;
            margin: 20px 0 16px; color: #94A3B8; font-size: 12px; font-weight: 600;
        }
        .divider::before, .divider::after { content: ''; flex: 1; height: 1px; background: #E2E8F0; }
        .field { margin-bottom: 14px; }
        .field label { display: block; font-size: 12px; font-weight: 700; color: #1D3B5E; margin-bottom: 6px; }
        .field-input-wrap { position: relative; }
        .field-input-wrap iconify-icon.field-ico {
            position: absolute; left: 13px; top: 50%; transform: translateY(-50%);
            color: #64748B; pointer-events: none;
        }
        .field input {
            width: 100%; min-height: 46px; padding: 10px 42px 10px 40px;
            border: 1px solid #CBD5E1; border-radius: 12px;
            font-family: inherit; font-size: 14.5px; color: #0F1D2F; outline: none;
            background: #F8FAFC; transition: border-color 0.2s, background 0.2s, box-shadow 0.2s;
        }
        .field input:focus { background: #FFFFFF; border-color: #0D7A87; box-shadow: 0 0 0 3px rgba(82, 178, 220, 0.2); }
        .toggle-pass-btn {
            position: absolute; right: 10px; top: 50%; transform: translateY(-50%);
            width: 32px; height: 32px; border: none; background: transparent; color: #64748B;
            cursor: pointer; display: inline-flex; align-items: center; justify-content: center; border-radius: 8px;
        }
        .toggle-pass-btn:hover { color: #0D7A87; background: rgba(13, 122, 135, 0.08); }
        .btn-local {
            width: 100%; min-height: 46px; border: 1px solid #CBD5E1; border-radius: 12px;
            background: #F8FAFC; color: #1D3B5E; font-family: inherit; font-size: 13.5px; font-weight: 700;
            cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 8px;
        }
        .btn-local:hover { background: #EEF6FA; border-color: #52B2DC; }
        .alert-inline {
            padding: 11px 14px; border-radius: 12px; font-size: 12.5px; font-weight: 600;
            margin-bottom: 16px; display: flex; align-items: center; gap: 8px;
        }
        .alert-inline--err { background: #FEF2F2; color: #B91C1C; border: 1px solid #FECACA; }
        .alert-inline--ok { background: #ECFDF5; color: #047857; border: 1px solid #A7F3D0; }
        .sso-endpoint-note { margin-top: 16px; font-size: 11.5px; color: #64748B; text-align: center; }
        @media (max-width: 820px) {
            .login-shell { grid-template-columns: 1fr; max-width: 460px; }
            .login-hero { padding: 26px 24px; }
            .hero-copy { margin: 16px 0; }
            .hero-copy h2 { font-size: 20px; }
            .login-panel { padding: 26px 24px; }
        }
    </style>
</head>
<body>
    <div class="login-shell">
        <div class="login-hero">
            <div class="hero-brand">
                <img src="<?php echo BASE_URL; ?>/assets/images/logo.png" alt="Ilmuna Notes">
                <div>
                    <h1>ILMUNA NOTES</h1>
                    <span>Notulensi Suara Otomatis → PDF Resmi</span>
                </div>
            </div>
            <div class="hero-copy">
                <h2>Satu Akun Ekosistem Ilmuna untuk Semua Notulen Rapat</h2>
                <p>Rekam suara rapat langsung dari HP atau laptop, rapikan otomatis dengan mesin Python (tabel kondisional cerdas), dan cetak PDF A4 resmi ber-kop instansi dalam hitungan detik.</p>
            </div>
            <div class="hero-pills">
                <span class="hero-pill"><iconify-icon icon="solar:shield-keyhole-bold" width="14"></iconify-icon> Margo One SSO</span>
                <span class="hero-pill"><iconify-icon icon="solar:microphone-3-bold" width="14"></iconify-icon> Voice-to-PDF</span>
                <span class="hero-pill"><iconify-icon icon="solar:widget-2-bold" width="14"></iconify-icon> Tabel Kondisional</span>
            </div>
        </div>

        <div class="login-panel">
            <h2 class="panel-title">Selamat Datang</h2>
            <p class="panel-sub">Masuk menggunakan akun resmi ekosistem Ilmuna Anda.</p>

            <?php if ($error !== ''): ?>
                <div class="alert-inline alert-inline--err">
                    <iconify-icon icon="solar:danger-triangle-bold" width="18"></iconify-icon>
                    <span><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            <?php endif; ?>
            <?php if ($infoMsg !== ''): ?>
                <div class="alert-inline alert-inline--ok">
                    <iconify-icon icon="solar:check-circle-bold" width="18"></iconify-icon>
                    <span><?php echo htmlspecialchars($infoMsg, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            <?php endif; ?>

            <?php if ($ssoEnabled): ?>
                <a href="<?php echo htmlspecialchars(BASE_URL . '/login?sso_login=1', ENT_QUOTES, 'UTF-8'); ?>" class="btn-sso-margo" id="btnMargoSsoLogin">
                    <iconify-icon icon="solar:shield-keyhole-bold" width="20"></iconify-icon>
                    <span>Masuk dengan SSO</span>
                    <span class="sso-brand-pill">Margo One</span>
                </a>
                <div class="divider">atau masuk akun lokal</div>
            <?php endif; ?>

            <form method="POST" action="<?php echo htmlspecialchars(BASE_URL . '/login', ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars(notes_csrf_token(), ENT_QUOTES, 'UTF-8'); ?>">
                <div class="field">
                    <label for="inpUser">Username atau Email</label>
                    <div class="field-input-wrap">
                        <iconify-icon icon="solar:user-linear" width="18" class="field-ico"></iconify-icon>
                        <input type="text" id="inpUser" name="username" required autocomplete="username" placeholder="Masukkan username atau email">
                    </div>
                </div>
                <div class="field">
                    <label for="inpPass">Kata Sandi</label>
                    <div class="field-input-wrap">
                        <iconify-icon icon="solar:lock-keyhole-linear" width="18" class="field-ico"></iconify-icon>
                        <input type="password" id="inpPass" name="password" required autocomplete="current-password" placeholder="Masukkan kata sandi">
                        <button type="button" class="toggle-pass-btn" id="btnTogglePass" aria-label="Tampilkan sandi">
                            <iconify-icon icon="solar:eye-linear" width="18" id="icoTogglePass"></iconify-icon>
                        </button>
                    </div>
                </div>
                <button type="submit" class="btn-local">
                    <iconify-icon icon="solar:login-2-bold" width="18"></iconify-icon>
                    <span>Masuk Akun Lokal</span>
                </button>
            </form>

            <p class="sso-endpoint-note">
                IdP Terhubung: <strong><?php echo htmlspecialchars($epInfo['sso_url'], ENT_QUOTES, 'UTF-8'); ?></strong>
            </p>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const btn = document.getElementById('btnMargoSsoLogin');
        if (btn) {
            btn.addEventListener('click', function () {
                btn.style.opacity = '0.85';
                btn.innerHTML = '<iconify-icon icon="solar:refresh-bold" width="19"></iconify-icon><span>Menghubungkan ke Margo One SSO…</span>';
            });
        }
        const tgl = document.getElementById('btnTogglePass');
        const inp = document.getElementById('inpPass');
        const ico = document.getElementById('icoTogglePass');
        if (tgl && inp && ico) {
            tgl.addEventListener('click', function () {
                const show = inp.type === 'password';
                inp.type = show ? 'text' : 'password';
                ico.setAttribute('icon', show ? 'solar:eye-closed-linear' : 'solar:eye-linear');
            });
        }
    });
    </script>
</body>
</html>
