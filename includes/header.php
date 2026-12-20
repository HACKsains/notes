<?php
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
$pageTitle   = $pageTitle ?? 'Ilmuna Notes';
$pageIcon    = $pageIcon ?? 'solar:microphone-3-bold';
$currentUser = function_exists('notes_current_user') ? notes_current_user() : ['nama_lengkap' => 'Administrator', 'jabatan' => 'Notulis'];
$verCss      = file_exists(BASE_PATH . '/assets/css/notes-app.css') ? filemtime(BASE_PATH . '/assets/css/notes-app.css') : APP_VERSION;
$verLumina   = file_exists(BASE_PATH . '/assets/css/lumina-lms.css') ? filemtime(BASE_PATH . '/assets/css/lumina-lms.css') : APP_VERSION;
$verAlert    = file_exists(BASE_PATH . '/assets/js/alert.js') ? filemtime(BASE_PATH . '/assets/js/alert.js') : APP_VERSION;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo htmlspecialchars($pageTitle . ' · ' . APP_NAME, ENT_QUOTES, 'UTF-8'); ?></title>
    <?php echo renderFavicon(); ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    <?php echo renderIconifyScript(); ?>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/lumina-lms.css?v=<?php echo $verLumina; ?>">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/ilmuna-unified-responsive.css?v=<?php echo $verLumina; ?>">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/notes-app.css?v=<?php echo $verCss; ?>">
    <script>
        window.ILMUNA_BASE_URL = <?php echo json_encode(BASE_URL); ?>;
        window.NOTES_CSRF = <?php echo json_encode(function_exists('notes_csrf_token') ? notes_csrf_token() : ''); ?>;
    </script>
    <script src="<?php echo BASE_URL; ?>/assets/js/alert.js?v=<?php echo $verAlert; ?>" defer></script>
</head>
<body class="notes-shell-body">
    <header class="notes-topbar">
        <div class="notes-topbar__inner">
            <a href="<?php echo BASE_URL; ?>/" class="notes-brand">
                <img src="<?php echo BASE_URL; ?>/assets/images/logo.png" alt="Ilmuna Notes" class="notes-brand__logo">
                <div>
                    <div class="notes-brand__name">ILMUNA NOTES</div>
                    <div class="notes-brand__sub">Notulensi Suara Otomatis → PDF Resmi</div>
                </div>
            </a>

            <div class="notes-topbar__right">
                <button type="button" class="notes-topbar__pill" id="sysHealthBadge" title="Klik untuk melihat diagnostik engine Python & PDF">
                    <iconify-icon icon="solar:cpu-bolt-bold" width="15"></iconify-icon>
                    <span>Memeriksa Engine…</span>
                </button>
                <div class="notes-user-chip">
                    <div class="notes-user-chip__avatar">
                        <iconify-icon icon="solar:user-bold" width="16"></iconify-icon>
                    </div>
                    <div class="notes-user-chip__info">
                        <strong><?php echo htmlspecialchars((string)($currentUser['nama_lengkap'] ?? 'Notulis'), ENT_QUOTES, 'UTF-8'); ?></strong>
                        <span>
                            <?php echo htmlspecialchars((string)($currentUser['jabatan'] ?? 'Admin'), ENT_QUOTES, 'UTF-8'); ?>
                            <?php if (!empty($currentUser['via_sso'])): ?> · Margo One SSO<?php endif; ?>
                        </span>
                    </div>
                </div>
                <a href="<?php echo BASE_URL; ?>/logout" data-ilm-logout="<?php echo BASE_URL; ?>/logout" class="notes-logout-btn" title="Keluar Sesi (Global Logout)">
                    <iconify-icon icon="solar:logout-2-bold" width="17"></iconify-icon>
                    <span class="notes-logout-lbl">Keluar</span>
                </a>
            </div>
        </div>
    </header>
    <main class="notes-main-wrap">
