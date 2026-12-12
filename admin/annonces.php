<?php
/**
 * Annonces plateforme — espace vendeur
 */
require_once __DIR__ . '/includes/require_admin_session.php';
require_once __DIR__ . '/includes/require_access.php';
require_once dirname(__DIR__) . '/models/model_annonces.php';
require_once dirname(__DIR__) . '/includes/app_base.php';

$role = admin_normalize_role_for_route($_SESSION['admin_role'] ?? '');
if ($role !== 'vendeur') {
    header('Location: dashboard.php');
    exit;
}

$admin_id = (int) ($_SESSION['admin_id'] ?? 0);
$focus_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($focus_id > 0) {
    annonce_mark_read_vendeur($focus_id, $admin_id);
} else {
    annonce_mark_all_read_vendeur($admin_id);
}

$annonces = annonces_list_for_vendeur($admin_id, 80);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include dirname(__DIR__) . '/includes/favicon.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Annonces — Administration</title>
    <?php require_once dirname(__DIR__) . '/includes/asset_version.php'; ?>
    <?php require_once dirname(__DIR__, 1) . '/includes/ui_font_awesome.php'; ?>
    <link rel="stylesheet" href="/css/admin-dashboard.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/platform-annonces.css<?php echo asset_version_query(); ?>">
</head>
<body class="admin-page-annonces">
    <?php include __DIR__ . '/includes/nav.php'; ?>

    <div class="pa-page">
        <header class="vd-page-head">
            <div class="vd-page-head__text">
                <h1 class="vd-page-head__title">Annonces</h1>
                <p class="vd-page-head__sub">Les informations importantes de l&apos;équipe COLObanes.</p>
            </div>
        </header>

        <?php if (empty($annonces)): ?>
        <div class="pa-empty">
            <div><i class="fas fa-inbox" aria-hidden="true"></i></div>
            <p>Aucune annonce pour le moment.</p>
        </div>
        <?php else: ?>
        <div class="pa-list" role="list">
            <?php foreach ($annonces as $a):
                $aid = (int) ($a['id'] ?? 0);
                $is_unread = empty($a['est_lue']);
                $is_focus = ($focus_id > 0 && $aid === $focus_id);
            ?>
            <article class="pa-card<?php echo ($is_unread || $is_focus) ? ' pa-card--unread' : ''; ?>" role="listitem" id="annonce-<?php echo $aid; ?>">
                <div class="pa-card__top">
                    <h2 class="pa-card__title"><?php echo htmlspecialchars((string) ($a['titre'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></h2>
                    <time class="pa-card__date" datetime="<?php echo htmlspecialchars((string) ($a['date_envoi'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                        <?php echo !empty($a['date_envoi']) ? date('d/m/Y H:i', strtotime((string) $a['date_envoi'])) : ''; ?>
                    </time>
                </div>
                <p class="pa-card__body"><?php echo nl2br(htmlspecialchars((string) ($a['message'] ?? ''), ENT_QUOTES, 'UTF-8')); ?></p>
                <?php if (annonce_a_whatsapp($a)): /* le numéro reste côté serveur */ ?>
                <a class="pa-card__whatsapp" href="<?php echo htmlspecialchars(app_url('/annonce-whatsapp.php?id=' . $aid), ENT_QUOTES, 'UTF-8'); ?>"
                    target="_blank" rel="noopener noreferrer">
                    <i class="fab fa-whatsapp" aria-hidden="true"></i> Contacter sur WhatsApp
                </a>
                <?php endif; ?>
                <?php if ($is_unread): ?>
                <span class="pa-card__badge-new">Nouveau</span>
                <?php endif; ?>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/includes/footer.php'; ?>
