<?php
/**
 * « Promotions » : produits en réduction — même design que Nouveautés.
 */
require_once __DIR__ . '/includes/session_user.php';
session_start_persistent();

require_once __DIR__ . '/models/model_produits.php';
require_once __DIR__ . '/includes/produit_boutique_line.php';
require_once __DIR__ . '/includes/asset_version.php';
require_once __DIR__ . '/includes/app_base.php';
require_once __DIR__ . '/includes/site_url.php';
require_once __DIR__ . '/includes/site_brand.php';

$total_produits = count_produits_en_promo();
$page = 1;
$produits = get_produits_en_promo(0, 400);
if (!empty($produits) && file_exists(__DIR__ . '/models/model_produits_avis.php')) {
    require_once __DIR__ . '/models/model_produits_avis.php';
    if (function_exists('produits_avis_enrich_products')) {
        $produits = produits_avis_enrich_products($produits);
    }
}

if (file_exists(__DIR__ . '/controllers/controller_commerce_users.php')) {
    require_once __DIR__ . '/controllers/controller_commerce_users.php';
}

$promo_flag = static function (array $p): string {
    $prix = (float) ($p['prix'] ?? 0);
    $promo = (float) ($p['prix_promotion'] ?? 0);
    if ($prix <= 0 || $promo <= 0 || $promo >= $prix) {
        return '';
    }
    $pct = (int) round((($prix - $promo) / $prix) * 100);
    return $pct > 0 ? ('-' . $pct . ' %') : '';
};

/* Tranches de remise : la page montre une ligne de produits, puis des cartes 2×2 par tranche
   (plus grosse remise d'abord). ?remise=<clé> affiche tous les produits d'une tranche. */
$promo_tranches = [
    '50' => ['min' => 50, 'max' => 100, 'nom' => '-50 % et plus'],
    '30' => ['min' => 30, 'max' => 49, 'nom' => '-30 à -49 %'],
    '20' => ['min' => 20, 'max' => 29, 'nom' => '-20 à -29 %'],
    '10' => ['min' => 10, 'max' => 19, 'nom' => '-10 à -19 %'],
    '1' => ['min' => 0, 'max' => 9, 'nom' => 'Jusqu’à -9 %'],
];
$promo_pct = static function (array $p): int {
    $prix = (float) ($p['prix'] ?? 0);
    $promo = (float) ($p['prix_promotion'] ?? 0);
    return ($prix > 0 && $promo > 0 && $promo < $prix) ? (int) round((($prix - $promo) / $prix) * 100) : 0;
};
$promo_tranche_de = static function (int $pct) use ($promo_tranches): ?string {
    foreach ($promo_tranches as $k => $t) {
        if ($pct >= $t['min'] && $pct <= $t['max']) {
            return (string) $k;
        }
    }
    return null;
};
$remise_sel = isset($_GET['remise'], $promo_tranches[(string) $_GET['remise']]) ? (string) $_GET['remise'] : '';

require_once __DIR__ . '/includes/image_optimizer.php';
require_once __DIR__ . '/includes/home_rayon_cards.php';
if ($remise_sel !== '') {
    $produits = array_values(array_filter($produits, static function ($p) use ($promo_pct, $promo_tranche_de, $remise_sel) {
        return $promo_tranche_de($promo_pct($p)) === $remise_sel;
    }));
    $produits_ligne = $produits;
    $mp_rayon_cards = [];
} else {
    /* Pas de ligne de produits : toutes les promos sont en cartes par remise */
    $produits_ligne = [];
    $par_tranche = array_fill_keys(array_keys($promo_tranches), []);
    foreach ($produits as $p) {
        $k = $promo_tranche_de($promo_pct($p));
        if ($k !== null && trim((string) ($p['image_principale'] ?? '')) !== '') {
            $p['gid'] = (int) $k;
            $p['gnom'] = $promo_tranches[$k]['nom'];
            $p['ghref'] = '/promo.php?remise=' . $k;
            $par_tranche[$k][] = $p;
        }
    }
    foreach ($par_tranche as &$liste) {
        usort($liste, static function ($a, $b) use ($promo_pct) { return $promo_pct($b) <=> $promo_pct($a); });
    }
    unset($liste);
    $mp_rayon_cards = rayon_cards_from_rows(array_merge(...array_values($par_tranche)), 4, true, true);
}

$base = get_site_base_url();
$seo_title = 'Promotions & bonnes affaires — ' . SITE_BRAND_NAME;
$seo_description = 'Promotions et produits en réduction sur ' . SITE_BRAND_NAME . ', marketplace global multi-boutiques. Économisez sur des milliers d’articles.';
$seo_keywords = site_brand_seo_keywords_default() . ', promotions, soldes en ligne, bonnes affaires';
$seo_canonical = $base . '/promo.php' . ($remise_sel !== '' ? '?remise=' . $remise_sel : '');

$card_partial = __DIR__ . '/includes/partials/home_mp_product_card.php';
$return_url_list = app_url('/promo.php' . ($remise_sel !== '' ? '?remise=' . $remise_sel : ''));
$mp_ref = 'promo';

$lp_active = 'promo';
$lp_title = $remise_sel !== '' ? 'Promotions ' . $promo_tranches[$remise_sel]['nom'] : 'Promotions';
if ($remise_sel !== '') {
    $total_produits = count($produits);
}
$lp_icon = 'fa-percent';
$lp_count = $total_produits . ' produit' . ($total_produits > 1 ? 's' : '');
$lp_show_tabs = false;
$page_href = function (int $n) {
    return app_url('/promo.php' . ($n > 1 ? '?page=' . $n : ''));
};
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
            <?php if (isset($_GET['error'])): ?>
                <div class="cat-page-alert cat-page-alert--err">
                    <i class="fas fa-exclamation-circle" aria-hidden="true"></i> <?php echo htmlspecialchars((string) $_GET['error'], ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <?php if (empty($produits)): ?>
                <div class="lp-empty">
                    <i class="fas fa-tags" aria-hidden="true"></i>
                    <p>Aucun produit en promotion pour le moment.</p>
                    <a href="<?php echo htmlspecialchars(app_url('/produits.php'), ENT_QUOTES, 'UTF-8'); ?>">Voir le catalogue</a>
                </div>
            <?php else: ?>
                <?php if ($remise_sel !== ''): ?>
                <p class="lp-back"><a href="<?php echo htmlspecialchars(app_url('/promo.php'), ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-arrow-left" aria-hidden="true"></i> Toutes les promotions</a></p>
                <?php endif; ?>
                <?php if (!empty($produits_ligne)): ?>
                <div class="mp-grid lp-grid">
                    <?php foreach ($produits_ligne as $produit):
                        $flag = $promo_flag($produit); ?>
                        <div class="lp-item">
                            <?php if ($flag !== ''): ?>
                                <span class="lp-flag lp-flag--new"><i class="fas fa-percent" aria-hidden="true"></i> <?php echo htmlspecialchars($flag, ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php endif; ?>
                            <?php $return_url = $return_url_list; require $card_partial; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <?php require __DIR__ . '/includes/partials/lp_une_ligne.php'; ?>

                <?php
                $mp_rayons_heading = 'Par remise';
                $mp_rayons_no_all_link = true;
                $rc_mp_ref = 'promo_remise';
                $rc_show_remise = true;
                $rc_more_label = 'Voir toutes ces promos';
                require __DIR__ . '/includes/partials/home_rayon_cards.php';
                ?>
            <?php endif; ?>
        </div>
    </main>

    <?php include __DIR__ . '/footer.php'; ?>
</body>
</html>
