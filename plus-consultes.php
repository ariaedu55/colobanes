<?php
/**
 * « Les plus consultés » : les 70 produits les plus vus de la plateforme, classés par nombre de visites.
 */
require_once __DIR__ . '/includes/session_user.php';
session_start_persistent();

require_once __DIR__ . '/models/model_produits.php';
require_once __DIR__ . '/models/model_visites.php';
require_once __DIR__ . '/includes/produit_boutique_line.php';
require_once __DIR__ . '/includes/asset_version.php';
require_once __DIR__ . '/includes/app_base.php';
require_once __DIR__ . '/includes/site_url.php';
require_once __DIR__ . '/includes/site_brand.php';

$produits = get_produits_classement_visites(70);
if (!empty($produits) && file_exists(__DIR__ . '/models/model_produits_avis.php')) {
    require_once __DIR__ . '/models/model_produits_avis.php';
    if (function_exists('produits_avis_enrich_products')) {
        $produits = produits_avis_enrich_products($produits);
    }
}

$rayons = [];
foreach ($produits as $p) {
    $r = trim((string) ($p['categorie_nom'] ?? ''));
    if ($r !== '') {
        $rayons[$r] = ($rayons[$r] ?? 0) + 1;
    }
}
arsort($rayons);
$rayon_label = function (string $n) {
    return mb_strtoupper(mb_substr($n, 0, 1, 'UTF-8'), 'UTF-8') . mb_strtolower(mb_substr($n, 1, null, 'UTF-8'), 'UTF-8');
};

/* Une ligne de cartes produits, puis le reste regroupé par rayon (cartes 2×2), comme l'accueil */
require_once __DIR__ . '/includes/image_optimizer.php';
require_once __DIR__ . '/includes/home_rayon_cards.php';
/* Pas de ligne de produits : tout est en cartes par rayon (dans l'ordre du classement) */
$produits_ligne = [];
$mp_rayon_cards = rayon_cards_from_rows(
    rayon_rows_attach_generale(array_values(array_filter($produits, static function ($p) {
        return trim((string) ($p['image_principale'] ?? '')) !== '';
    }))),
    4,
    true
);

$base = get_site_base_url();
$seo_title = 'Les plus consultés — ' . SITE_BRAND_NAME . ' | Produits les plus vus';
$seo_description = 'Les produits les plus regardés sur ' . SITE_BRAND_NAME . ' : ce qui attire le plus l’attention des clients en ce moment.';
$seo_canonical = $base . '/plus-consultes.php';

$card_partial = __DIR__ . '/includes/partials/home_mp_product_card.php';
$return_url_list = app_url('/plus-consultes.php');
$mp_ref = 'plus_consultes';

$lp_active = 'consultes';
$lp_title = 'Les plus consultés';
$lp_sub = 'Les produits que les clients regardent le plus, classés par nombre de vues.';
$lp_icon = 'fa-eye';
$lp_count = count($produits) . ' produit' . (count($produits) > 1 ? 's' : '');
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
    <link rel="stylesheet" href="/css/product-cards.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/mp-category-page.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/mp-list-page.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/home-rayon-cards.css?v=<?php echo (int) @filemtime(__DIR__ . '/css/home-rayon-cards.css'); ?>">
</head>
<body class="lp-body">
    <?php include __DIR__ . '/nav_bar.php'; ?>
    <?php require __DIR__ . '/includes/partials/mp_list_header.php'; ?>

    <main class="lp-page">
        <div class="lp-shell">
            <?php if (empty($produits)): ?>
                <div class="lp-empty">
                    <i class="fas fa-eye" aria-hidden="true"></i>
                    <p>Aucun produit consulté pour le moment.</p>
                    <a href="<?php echo htmlspecialchars(app_url('/produits.php'), ENT_QUOTES, 'UTF-8'); ?>">Voir le catalogue</a>
                </div>
            <?php else: ?>

                <?php if (!empty($produits_ligne)): ?>
                <div class="mp-grid lp-grid lp-grid--une-ligne" id="lpGrid">
                    <?php foreach ($produits_ligne as $i => $produit):
                        $vues = (int) ($produit['nb_visites'] ?? 0); ?>
                        <div class="lp-item" data-rayon="<?php echo htmlspecialchars(trim((string) ($produit['categorie_nom'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>">
                            <span class="lp-rank<?php echo $i < 3 ? ' lp-rank--top' : ''; ?>">#<?php echo $i + 1; ?></span>
                            <span class="lp-flag"><i class="fas fa-eye" aria-hidden="true"></i> <?php echo $vues; ?> vue<?php echo $vues > 1 ? 's' : ''; ?></span>
                            <?php $return_url = $return_url_list; require $card_partial; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <?php require __DIR__ . '/includes/partials/lp_une_ligne.php'; ?>

                <?php
                $mp_rayons_heading = 'Par rayon';
                $mp_rayons_no_all_link = true;
                $rc_mp_ref = 'consultes_rayon';
                require __DIR__ . '/includes/partials/home_rayon_cards.php';
                ?>
            <?php endif; ?>
        </div>
    </main>

    <?php include __DIR__ . '/footer.php'; ?>

</body>
</html>
