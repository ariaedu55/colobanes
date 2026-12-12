<?php
/**
 * « Vente en gros » : tous les produits à prix dégressif par quantité, filtrés par pays / région
 * comme le reste du catalogue (lien « Voir plus » de la section de l'accueil).
 */
require_once __DIR__ . '/includes/session_user.php';
session_start_persistent();

require_once __DIR__ . '/models/model_produits.php';
require_once __DIR__ . '/includes/asset_version.php';
require_once __DIR__ . '/includes/app_base.php';
require_once __DIR__ . '/includes/site_url.php';
require_once __DIR__ . '/includes/site_brand.php';
require_once __DIR__ . '/includes/image_optimizer.php';
require_once __DIR__ . '/includes/produit_vente_gros.php';

$produits_gros = vente_gros_produits_accueil(300);
$total_produits = count($produits_gros);

$base = get_site_base_url();
$seo_title = 'Vente en gros — ' . SITE_BRAND_NAME . ' | Achetez en quantité';
$seo_description = 'Achetez en gros sur ' . SITE_BRAND_NAME . ' : prix dégressifs à la pièce selon la quantité, auprès des boutiques du marketplace.';
$seo_keywords = site_brand_seo_keywords_default() . ', vente en gros, prix de gros, achat en quantité';
$seo_canonical = $base . '/vente-en-gros.php';

$lp_active = 'gros';
$lp_title = 'Vente en gros';
$lp_sub = 'Achetez en quantité, payez moins cher la pièce.';
$lp_icon = 'fa-boxes-stacked';
$lp_count = $total_produits . ' produit' . ($total_produits > 1 ? 's' : '');
$lp_show_tabs = false;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/pwa_meta.php'; ?>
    <?php include __DIR__ . '/includes/seo_meta.php'; ?>
    <?php require_once __DIR__ . '/includes/ui_font_awesome.php'; ?>
    <link rel="stylesheet" href="/css/variables.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/style.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/a_style.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/mp-category-page.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/mp-list-page.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/accueil.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/product-cards.css<?php echo asset_version_query(); ?>">
</head>
<body class="lp-body">
    <?php include __DIR__ . '/nav_bar.php'; ?>
    <?php require __DIR__ . '/includes/partials/mp_list_header.php'; ?>

    <main class="lp-page">
        <div class="lp-shell">
            <?php if (empty($produits_gros)): ?>
                <div class="lp-empty">
                    <i class="fas fa-boxes-stacked" aria-hidden="true"></i>
                    <p>Aucun produit en vente en gros dans votre pays pour le moment.</p>
                    <a href="<?php echo htmlspecialchars(app_url('/index.php'), ENT_QUOTES, 'UTF-8'); ?>">Retour à l’accueil</a>
                </div>
            <?php else: ?>
                <div class="gros-grid">
                    <?php foreach ($produits_gros as $gp): $g_mp_ref = 'page_gros'; require __DIR__ . '/includes/partials/mp_gros_card.php'; endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <?php include __DIR__ . '/footer.php'; ?>
</body>
</html>
