<?php
require_once __DIR__ . '/includes/session_user.php';
session_start_persistent();

// Inclusion des modèles
require_once __DIR__ . '/models/model_produits.php';
require_once __DIR__ . '/includes/produit_boutique_line.php';
require_once __DIR__ . '/includes/catalogue_shuffle.php';
require_once __DIR__ . '/includes/image_optimizer.php';
require_once __DIR__ . '/includes/site_csrf.php';

// Récupérer les produits (recherche + filtres ou tous)
$produits_tous = [];
$total_produits = 0;
$catalogue_seed = null;
$recherche_actuelle = isset($_GET['recherche']) ? trim($_GET['recherche']) : '';
$prix_min = isset($_GET['prix_min']) && $_GET['prix_min'] !== '' ? (float) $_GET['prix_min'] : null;
$prix_max = isset($_GET['prix_max']) && $_GET['prix_max'] !== '' ? (float) $_GET['prix_max'] : null;
$categorie_id = isset($_GET['categorie']) && $_GET['categorie'] !== '' ? (int) $_GET['categorie'] : null;
$tri = isset($_GET['tri']) && in_array($_GET['tri'], ['date', 'prix_asc', 'prix_desc', 'nom']) ? $_GET['tri'] : 'date';
$has_filters = !empty($recherche_actuelle) || $prix_min !== null || $prix_max !== null || $categorie_id !== null || $tri !== 'date';

if (file_exists(__DIR__ . '/models/model_produits.php')) {
    if ($has_filters) {
        $produits_tous = search_produits_with_filters($recherche_actuelle, $prix_min, $prix_max, $categorie_id, $tri, 0, 20);
        $total_produits = count_search_produits_with_filters($recherche_actuelle, $prix_min, $prix_max, $categorie_id);
    } else {
        $seed_param = isset($_GET['seed']) ? (int) $_GET['seed'] : null;
        $catalogue_seed = catalogue_seed_pagination('produits', $seed_param, $seed_param === null);
        $produits_tous = get_all_produits_paginated(0, 20, null, $catalogue_seed);
        $total_produits = count_all_produits_actifs();
    }
}
/* Sans recherche : cartes par rayon (titre + 4 produits), comme l'accueil */
$mp_rayon_cards = [];
if (!$has_filters) {
    require_once __DIR__ . '/includes/home_rayon_cards.php';
    $mp_rayon_cards = home_rayon_cards((int) ($catalogue_seed ?? 1), 12, 4);
}
/* Aucun résultat : l'IA traduit la phrase en produits du catalogue (« cadeau pour ma maman » → parfum, sac…) */
$recherche_ia = null;
if ($recherche_actuelle !== '' && empty($produits_tous)) {
    require_once __DIR__ . '/includes/api_rate_limit.php';
    $ia_autorisee = api_rate_limit_check('produits_recherche_ia', 20, 60);
    if ($ia_autorisee) {
        try {
            require_once __DIR__ . '/includes/assistant/assistant_recherche_ia.php';
            $recherche_ia = assistant_recherche_ia($recherche_actuelle, $prix_min, $prix_max, $categorie_id);
        } catch (Throwable $e) {
            error_log('[recherche_ia] ' . $e->getMessage());
        }
    }
    if (!empty($recherche_ia['produits'])) {
        $produits_tous = $recherche_ia['produits'];
        $total_produits = count($produits_tous);
    } else {
        $recherche_ia = null;
    }
}
if (!empty($produits_tous) && file_exists(__DIR__ . '/models/model_produits_avis.php')) {
    require_once __DIR__ . '/models/model_produits_avis.php';
    if (function_exists('produits_avis_enrich_products')) {
        $produits_tous = produits_avis_enrich_products($produits_tous);
    }
}
if ($recherche_actuelle !== '' && file_exists(__DIR__ . '/models/model_recherches_catalogue.php')) {
    require_once __DIR__ . '/models/model_recherches_catalogue.php';
    $uid_log = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    log_recherche_catalogue($recherche_actuelle, $uid_log);
    require_once __DIR__ . '/includes/client_tracking.php';
    client_tracking_log_event('recherche', ['terme_recherche' => $recherche_actuelle, 'source' => 'catalogue']);
}

// Inclusion du fichier de connexion à la BDD (pour les autres fonctionnalités si nécessaire)
if (file_exists(__DIR__ . '/controllers/controller_commerce_users.php')) {
    require_once __DIR__ . '/controllers/controller_commerce_users.php';
}

// Meta SEO
require_once __DIR__ . '/includes/site_url.php';
require_once __DIR__ . '/includes/site_brand.php';
$base = get_site_base_url();
$seo_title = 'Catalogue produits — ' . SITE_BRAND_NAME . ' | Global Marketplace';
$seo_description = 'Parcourez le catalogue ' . SITE_BRAND_NAME . ' : produits de centaines de boutiques, partout dans le monde. Mode, maison, high-tech, alimentaire, artisanat. Achat en ligne, multi-vendeurs.';
$seo_keywords = site_brand_seo_keywords_default() . ', catalogue produits, catalogue en ligne';
$seo_canonical = $base . '/produits.php';

$return_url_list = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/produits.php';
$card_partial = __DIR__ . '/includes/partials/home_mp_product_card.php';
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/pwa_meta.php'; ?>
    <?php include __DIR__ . '/includes/seo_meta.php'; ?>
    <?php require_once __DIR__ . '/includes/ui_font_awesome.php'; ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="/css/variables.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/style.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/a_style.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/product-cards.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/mp-category-page.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/home-rayon-cards.css?v=<?php echo (int) @filemtime(__DIR__ . '/css/home-rayon-cards.css'); ?>">
    <style>
        @keyframes produitsFadeIn {
            from {
                opacity: 0;
                transform: translateY(12px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        #produits-container {
            animation: produitsFadeIn 0.25s ease-out both;
        }

        .mp-card {
            animation: produitsFadeIn 0.22s ease-out both;
        }

        .mp-card:nth-child(1) {
            animation-delay: 0.00s;
        }

        .mp-card:nth-child(2) {
            animation-delay: 0.03s;
        }

        .mp-card:nth-child(3) {
            animation-delay: 0.06s;
        }

        .mp-card:nth-child(4) {
            animation-delay: 0.09s;
        }

        .mp-card:nth-child(n+5) {
            animation-delay: 0.00s;
        }

        .mp-card--loading-anim {
            animation: produitsFadeIn 0.22s ease-out both;
        }

        .produits-page-header {
            background: var(--couleur-dominante);
            padding: 40px 20px;
            text-align: center;
            color: var(--texte-clair);
            margin-bottom: 40px;
        }

        .produits-page-header h1 {
            font-size: 32px;
            margin-bottom: 10px;
            font-weight: 700;
        }

        .produits-page-header p {
            font-size: 16px;
            opacity: 0.9;
        }

        .produits-container-wrapper {
            max-width: 1400px;
            margin: 0 auto;
            padding-left: 16px;
            padding-right: 16px;
            box-sizing: border-box;
        }

        /* Charger plus : compteur + barre de progression + bouton pilule */
        .pl-more {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 12px;
            margin: 36px auto 8px;
            max-width: 340px;
            text-align: center;
        }

        .pl-more__count {
            margin: 0;
            font-size: 14px;
            color: #667085;
        }

        .pl-more__count strong {
            color: #101828;
            font-weight: 700;
        }

        .pl-more__bar {
            width: 100%;
            max-width: 240px;
            height: 4px;
            border-radius: 999px;
            background: #e4e7ec;
            overflow: hidden;
        }

        .pl-more__bar span {
            display: block;
            height: 100%;
            border-radius: inherit;
            background: var(--mk-orange, #f47920);
            transition: width 0.4s ease;
        }

        .pl-more__btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            min-width: 260px;
            margin-top: 6px;
            padding: 13px 28px;
            border: 1.5px solid #0f1f3d;
            border-radius: 999px;
            background: #fff;
            color: #0f1f3d;
            font: inherit;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.15s ease, color 0.15s ease, transform 0.15s ease;
        }

        .pl-more__btn:hover {
            background: #0f1f3d;
            color: #fff;
        }

        .pl-more__btn:active {
            transform: scale(0.98);
        }

        .pl-more__btn:disabled {
            cursor: wait;
        }

        .pl-more__spin,
        .pl-more__btn.is-loading .pl-more__ico {
            display: none;
        }

        .pl-more__btn.is-loading .pl-more__spin {
            display: inline-block;
        }

        .pl-more.is-done .pl-more__count::after {
            content: " — vous avez tout vu";
        }

        @media (max-width: 600px) {
            .pl-more__btn {
                width: 100%;
                min-width: 0;
            }
        }

        .pl-sr-only {
            position: absolute; width: 1px; height: 1px; overflow: hidden;
            clip: rect(0 0 0 0); white-space: nowrap;
        }

        .pl-head {
            max-width: 1400px;
            margin: 18px auto 4px;
            padding: 0 16px;
            box-sizing: border-box;
        }

        .pl-head__title {
            display: flex;
            align-items: baseline;
            flex-wrap: wrap;
            gap: 6px 12px;
            margin: 0;
            font-size: clamp(18px, 2.2vw, 24px);
            font-weight: 700;
            color: var(--titres, #101828);
        }

        .pl-head__count,
        .pl-section-title span {
            font-size: 14px;
            font-weight: 500;
            color: #667085;
        }

        .pl-head .filtres-actifs span {
            background: #eef2f8;
            color: #344054;
        }

        .pl-section-title {
            display: flex;
            align-items: baseline;
            gap: 10px;
            margin: 28px 2px 14px;
            font-size: clamp(17px, 2vw, 20px);
            font-weight: 700;
            color: var(--titres, #101828);
        }

        .produits-container-wrapper .mp-rayons {
            margin-top: 20px;
        }

        /* Le catalogue suit exactement la largeur des cartes rayons */
        html body .produits-container-wrapper section.section00 {
            max-width: none !important;
            margin: 0 0 60px !important;
            padding: 0 !important;
        }

        html body .produits-container-wrapper section.produit_vedetes {
            display: block;
            margin: 0;
            padding: 0;
        }

        html body .pl-head .pl-head__title {
            justify-content: flex-start;
            text-align: left;
        }

        @media (min-width: 1400px) {
            html body .pl-head {
                max-width: min(calc(100% - 2 * var(--ls-gutter, 24px)), var(--ls-max, 1600px));
            }
        }

        .produits-container-wrapper .pl-section-title {
            width: auto;
            justify-content: flex-start;
        }

        .btn-voir-plus {
            padding: 15px 40px;
            background: var(--couleur-dominante);
            color: var(--texte-clair);
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            margin: 30px auto;
        }

        .btn-voir-plus:hover {
            background: var(--couleur-dominante-hover);
            transform: translateY(-2px);
            box-shadow: var(--ombre-promo);
        }

        .btn-voir-plus:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        .produits-count {
            text-align: center;
            margin-top: 15px;
            color: var(--gris-moyen);
            font-size: 14px;
        }

        /* Assurer que le contenu principal a un espacement suffisant pour le footer */
        body {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            margin: 0;
            padding: 0;
        }

        .produits-container-wrapper {
            flex: 1;
            padding-bottom: 100px;
            margin-bottom: 0;
        }

        /* S'assurer que le footer est bien positionné et ne se superpose pas */
        .footer {
            margin-top: 80px;
            position: relative;
            width: 100%;
            clear: both;
            flex-shrink: 0;
        }

        /* Espacement supplémentaire pour la section des produits */
        .section00 {
            margin-bottom: 60px;
        }

        /* S'assurer que le wrapper principal a un espacement suffisant */
        .produits-page-header {
            margin-bottom: 40px;
        }

        .filtres-actifs {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            justify-content: center;
            margin-top: 12px;
            font-size: 14px;
            opacity: 0.95;
        }

        .filtres-actifs span {
            background: rgba(255, 255, 255, 0.25);
            padding: 6px 12px;
            border-radius: 20px;
        }

        /* ---- Responsive header produits ---- */
        @media (max-width: 768px) {
            .produits-page-header {
                padding: 28px 16px;
                margin-bottom: 24px;
            }

            .produits-page-header h1 {
                font-size: 22px;
                margin-bottom: 8px;
            }

            .produits-page-header p {
                font-size: 13px;
            }

            .filtres-actifs {
                gap: 8px;
                font-size: 12px;
            }

            .filtres-actifs span {
                padding: 4px 10px;
                font-size: 12px;
            }
        }

        @media (max-width: 480px) {
            .produits-page-header {
                padding: 18px 12px;
                margin-bottom: 16px;
            }

            .produits-page-header h1 {
                font-size: 16px;
                margin-bottom: 6px;
                line-height: 1.3;
            }

            .produits-page-header h1 i {
                font-size: 14px;
            }

            .produits-page-header p {
                font-size: 11px;
            }

            .filtres-actifs {
                gap: 6px;
                margin-top: 8px;
            }

            .filtres-actifs span {
                padding: 3px 8px;
                font-size: 11px;
                border-radius: 14px;
            }
        }

        /* Recherche assistée par l'IA */
        .rech-ia {
            max-width: 1200px;
            margin: 0 auto 18px;
            padding: 16px 18px;
            display: flex;
            align-items: center;
            gap: 14px;
            border-radius: 16px;
            background: linear-gradient(135deg, rgba(53, 100, 166, .08), rgba(255, 107, 53, .08));
            border: 1px solid rgba(53, 100, 166, .18);
        }
        .rech-ia__ico {
            flex: none;
            width: 44px;
            height: 44px;
            border-radius: 50%;
            display: grid;
            place-items: center;
            background: var(--couleur-dominante, #3564a6);
            color: #fff;
            font-size: 18px;
        }
        .rech-ia__txt { flex: 1; min-width: 0; }
        .rech-ia__txt strong { display: block; font-size: 15px; color: var(--titres, #101828); }
        .rech-ia__chips { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
        .rech-ia__chips a,
        .rech-ia__chips span {
            padding: 5px 12px;
            border-radius: 999px;
            background: #fff;
            border: 1px solid rgba(53, 100, 166, .25);
            font-size: 13px;
            font-weight: 600;
            color: var(--couleur-dominante, #3564a6);
            text-decoration: none;
        }
        .rech-ia__chips span { color: var(--gris-moyen, #667085); border-color: #e4e9f2; }
        .rech-ia__btn {
            flex: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 16px;
            border-radius: 999px;
            background: #ff6b35;
            color: #fff;
            font-weight: 700;
            font-size: 14px;
            text-decoration: none;
        }
        @media (max-width: 640px) {
            .rech-ia { margin: 0 12px 16px; flex-wrap: wrap; }
            .rech-ia__btn { width: 100%; justify-content: center; }
        }
    </style>
</head>

<body>
    <?php include('nav_bar.php'); ?>

    <?php if ($has_filters): ?>
    <div class="pl-head">
        <h1 class="pl-head__title">
            <?php echo !empty($recherche_actuelle) ? 'Résultats pour « ' . htmlspecialchars($recherche_actuelle) . ' »' : 'Produits'; ?>
            <span class="pl-head__count"><?php echo (int) $total_produits; ?> produit<?php echo $total_produits > 1 ? 's' : ''; ?></span>
        </h1>
        <?php if ($prix_min !== null || $prix_max !== null): ?>
            <p class="filtres-actifs">
                <?php if ($prix_min !== null): ?><span><i class="fas fa-coins"></i> Min
                        <?php echo number_format($prix_min, 0, ',', ' '); ?> FCFA</span><?php endif; ?>
                <?php if ($prix_max !== null): ?><span><i class="fas fa-coins"></i> Max
                        <?php echo number_format($prix_max, 0, ',', ' '); ?> FCFA</span><?php endif; ?>
            </p>
        <?php endif; ?>
    </div>
    <?php else: ?>
    <h1 class="pl-sr-only">Tous nos produits</h1>
    <?php endif; ?>

    <?php if ($recherche_ia):
        $bot_nom = (string) (assistant_config()['bot_name'] ?? 'Kennassy'); ?>
        <div class="rech-ia" role="status">
            <span class="rech-ia__ico" aria-hidden="true"><i class="fas fa-wand-magic-sparkles"></i></span>
            <div class="rech-ia__txt">
                <strong>Aucun produit ne porte exactement ce nom. <?php echo ($recherche_ia['source'] ?? '') === 'ia' ? htmlspecialchars($bot_nom) . ' a cherché pour vous' : 'Nous avons cherché'; ?> :</strong>
                <div class="rech-ia__chips">
                    <?php foreach ($recherche_ia['mots_cles'] as $mot): ?>
                        <a href="/produits.php?recherche=<?php echo rawurlencode($mot); ?>"><?php echo htmlspecialchars($mot); ?></a>
                    <?php endforeach; ?>
                    <?php if ($recherche_ia['prix_max'] !== null): ?>
                        <span><i class="fas fa-coins" aria-hidden="true"></i> Max <?php echo number_format((float) $recherche_ia['prix_max'], 0, ',', ' '); ?> FCFA</span>
                    <?php endif; ?>
                    <?php if ($recherche_ia['tri'] === 'prix_asc'): ?>
                        <span><i class="fas fa-arrow-down-short-wide" aria-hidden="true"></i> Petits prix d’abord</span>
                    <?php endif; ?>
                </div>
            </div>
            <a href="#assistant" class="rech-ia__btn" data-open-assistant data-assistant-question="<?php echo htmlspecialchars($recherche_actuelle); ?>">
                <i class="fas fa-comment-dots" aria-hidden="true"></i> Demander à <?php echo htmlspecialchars($bot_nom); ?>
            </a>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['error'])): ?>
        <div
            style="max-width: 600px; margin: 20px auto; padding: 15px 25px; background: var(--error-bg); border-left: 4px solid var(--error-border); border-radius: 8px; color: var(--titres);">
            <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($_GET['error']); ?>
        </div>
    <?php endif; ?>
    <div class="produits-container-wrapper">
        <?php if (!empty($mp_rayon_cards)) {
            $mp_rayons_heading = 'Nos rayons';
            $mp_rayons_no_all_link = true;
            require __DIR__ . '/includes/partials/home_rayon_cards.php';
        } ?>
        <section class="section00">
            <section class="produit_vedetes">
                <?php if (!$has_filters): ?>
                    <h2 class="pl-section-title">Tout le catalogue <span><?php echo (int) $total_produits; ?> produits</span></h2>
                <?php endif; ?>
                <div class="mp-grid" id="produits-container">
                    <?php if (empty($produits_tous)): ?>
                        <div
                            style="text-align: center; padding: 40px; color: var(--gris-moyen); width: 100%; grid-column: 1/-1;">
                            <i class="fas fa-box-open" style="font-size: 48px; margin-bottom: 20px; opacity: 0.5;"></i>
                            <p style="font-size: 16px;">Aucun produit publié pour le moment.</p>
                        </div>
                    <?php else: ?>
                        <?php
                        foreach ($produits_tous as $produit) {
                            $return_url = $return_url_list;
                            require $card_partial;
                        }
                        ?>
                    <?php endif; ?>
                </div>

                <?php if (!empty($produits_tous) && $total_produits > 20): ?>
                    <?php $pl_shown = min(20, count($produits_tous)); ?>
                    <div class="pl-more" id="pl-more">
                        <p class="pl-more__count" id="produits-count">
                            <strong id="count-actuel"><?php echo (int) $pl_shown; ?></strong> sur <?php echo (int) $total_produits; ?> produits vus
                        </p>
                        <div class="pl-more__bar" aria-hidden="true">
                            <span id="pl-more-fill" style="width: <?php echo round($pl_shown / max(1, $total_produits) * 100, 1); ?>%"></span>
                        </div>
                        <button type="button" class="pl-more__btn" id="btn-voir-plus-produits">
                            <span class="pl-more__label">Afficher plus de produits</span>
                            <i class="fa-solid fa-chevron-down pl-more__ico" aria-hidden="true"></i>
                            <i class="fa-solid fa-circle-notch fa-spin pl-more__spin" aria-hidden="true"></i>
                        </button>
                    </div>
                <?php endif; ?>
            </section>
        </section>
    </div>

    <?php include('footer.php'); ?>

    <script>
        (function () {
            let offsetActuel = 20;
            const limit = 20;
            const totalProduits = <?php echo $total_produits; ?>;
            let loading = false;
            const container = document.getElementById('produits-container');
            const btnVoirPlus = document.getElementById('btn-voir-plus-produits');
            const loader = null;
            const fillEl = document.getElementById('pl-more-fill');
            const moreBox = document.getElementById('pl-more');
            const countEl = document.getElementById('count-actuel');
            const userLoggedIn = <?php echo !empty($_SESSION['user_id']) ? 'true' : 'false'; ?>;
            const favoriIds = new Set(<?php
                $favori_ids_js = [];
                if (!empty($_SESSION['user_id']) && file_exists(__DIR__ . '/models/model_favoris.php')) {
                    require_once __DIR__ . '/models/model_favoris.php';
                    $favori_ids_js = get_favori_produit_ids_by_user((int) $_SESSION['user_id']);
                }
                echo json_encode(array_values($favori_ids_js), JSON_UNESCAPED_UNICODE);
            ?>);
            window.__MP_FAVORI_IDS__ = favoriIds;
            const loginRedirectBase = '/choix-connexion.php?redirect=';

            const apiBaseParams = '<?php
            $p = ['offset' => 0, 'limit' => 20];
            if ($has_filters) {
                if (!empty($recherche_actuelle))
                    $p['recherche'] = $recherche_actuelle;
                if ($prix_min !== null)
                    $p['prix_min'] = $prix_min;
                if ($prix_max !== null)
                    $p['prix_max'] = $prix_max;
                if ($categorie_id !== null)
                    $p['categorie'] = $categorie_id;
                $p['tri'] = $tri;
            } elseif ($catalogue_seed !== null) {
                $p['seed'] = (int) $catalogue_seed;
            }
            echo http_build_query($p);
            ?>';

        function getApiUrl() {
            const params = new URLSearchParams(apiBaseParams);
            params.set('offset', offsetActuel);
            return '/api/get_produits.php?' + params.toString();
        }

        function formatNumber(n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '\u00a0'); }

        function escapeHtml(t) {
            const d = document.createElement('div');
            d.textContent = t == null ? '' : t;
            return d.innerHTML;
        }

        function buildFavoriHtml(produitId, returnUrl, csrfTokenValue) {
            if (!userLoggedIn) {
                const loginUrl = loginRedirectBase + encodeURIComponent(window.location.pathname + window.location.search);
                return '<div class="mp-favori"><a href="' + loginUrl + '" class="mp-favori-btn mp-favori-btn--guest" aria-label="Connectez-vous pour ajouter aux favoris"><i class="fa-regular fa-heart" aria-hidden="true"></i></a></div>';
            }
            const isFav = favoriIds.has(parseInt(produitId, 10));
            const iconClass = isFav ? 'fa-solid fa-heart' : 'fa-regular fa-heart';
            const btnClass = isFav ? 'mp-favori-btn mp-favori-btn--active' : 'mp-favori-btn';
            const label = isFav ? 'Retirer des favoris' : 'Ajouter aux favoris';
            return '<div class="mp-favori"><form method="POST" action="/favori-action.php" class="mp-favori-form">' +
                '<input type="hidden" name="csrf_token" value="' + escapeHtml(csrfTokenValue) + '">' +
                '<input type="hidden" name="produit_id" value="' + produitId + '">' +
                '<input type="hidden" name="return_url" value="' + returnUrl + '">' +
                '<button type="button" data-mp-favori-toggle data-produit-id="' + produitId + '" class="' + btnClass + '" aria-label="' + label + '" aria-pressed="' + (isFav ? 'true' : 'false') + '">' +
                '<i class="' + iconClass + '" aria-hidden="true"></i></button></form></div>';
        }

        function buildStarsHTML(produit) {
            const count = parseInt(produit.avis_count, 10) || 0;
            const note = parseFloat(produit.avis_moyenne) || 0;
            if (count <= 0 && note <= 0) return '';
            const pct = Math.max(0, Math.min(100, (note / 5) * 100));
            const noteStr = note.toFixed(1).replace('.', ',');
            const label = noteStr + ' sur 5' + (count > 0 ? ' (' + count + ' avis)' : '');
            const countHTML = count > 0 ? `<span class="pr-stars__count">${noteStr}</span>` : '';
            const stars = '<i class="fa-solid fa-star"></i>'.repeat(5);
            return `<span class="pr-stars pr-stars--readonly pr-stars--sm" style="--pr-rating: ${pct};" role="img" aria-label="${escapeHtml(label)}">` +
                `<span class="pr-stars__track" aria-hidden="true">` +
                `<span class="pr-stars__empty">${stars}</span>` +
                `<span class="pr-stars__fill">${stars}</span>` +
                `</span>${countHTML}</span>`;
        }

        function buildCard(produit) {
            const article = document.createElement('article');
            article.className = 'mp-card cfab-host mp-card--loading-anim';
            article.setAttribute('data-produit-id', produit.id);
            const starsHTML = buildStarsHTML(produit);
            let prixHTML = produit.has_promotion
                ? `<span class="mp-card-price-old">${formatNumber(produit.prix)} FCFA</span><span class="mp-card-price">${formatNumber(produit.prix_affichage)} FCFA</span>`
                : `<span class="mp-card-price">${formatNumber(produit.prix_affichage)} FCFA</span>`;
            const returnUrl = (window.location.pathname + window.location.search).replace(/&/g, '&amp;').replace(/"/g, '&quot;');
            const csrfToken = <?php echo json_encode(site_csrf_token(), JSON_UNESCAPED_UNICODE); ?>;
            const shareUrl = window.location.origin + '/produit.php?id=' + produit.id;
            const shareText = 'Regarde ce que j\'ai trouvé sur COLObanes : ' + (produit.nom || 'Produit') + ' à ' + formatNumber(produit.prix_affichage).replace(/\u00a0/g, ' ') + ' FCFA';
            const shareHtml = (typeof window.buildProductShareHtml === 'function')
                ? window.buildProductShareHtml({ url: shareUrl, text: shareText, title: produit.nom || 'Produit' })
                : '';
            article.innerHTML = `
                    ${shareHtml}
                    ${buildFavoriHtml(produit.id, returnUrl, csrfToken)}
                    <a href="produit.php?id=${produit.id}" class="mp-card-link">
                        <div class="mp-card-img"><img src="${escapeHtml(produit.image_url_sm || produit.image_url || ('/upload/' + (produit.image_principale || 'produit1.jpg')))}"${produit.image_url_sm && produit.image_url && produit.image_url_sm !== produit.image_url ? ` srcset="${escapeHtml(produit.image_url_sm)} 400w, ${escapeHtml(produit.image_url)} 800w" sizes="(max-width: 768px) 33vw, 260px"` : ''} alt="${escapeHtml(produit.nom)}" loading="lazy" onerror="this.src='/image/produit1.jpg'"></div>
                        <div class="mp-card-body"><h3 class="mp-card-title">${escapeHtml(produit.nom)}</h3>${starsHTML}<div class="mp-card-price-row">${prixHTML}</div></div>
                    </a>
                    <form method="POST" action="/add-to-panier.php" class="cfab-form">
                        <input type="hidden" name="csrf_token" value="${escapeHtml(csrfToken)}">
                        <input type="hidden" name="produit_id" value="${produit.id}">
                        <input type="hidden" name="quantite" value="1">
                        <input type="hidden" name="return_url" value="${returnUrl}">
                        <button type="submit" class="cfab" aria-label="Ajouter ${escapeHtml(produit.nom)} au panier" title="Ajouter au panier"><i class="fa-solid fa-cart-shopping" aria-hidden="true"></i></button>
                    </form>`;
            return article;
        }

        function charger() {
            if (loading || offsetActuel >= totalProduits) return;
            loading = true;
            if (btnVoirPlus) { btnVoirPlus.disabled = true; btnVoirPlus.classList.add('is-loading'); }

            fetch(getApiUrl())
                .then(r => r.json())
                .then(data => {
                    if (data.success && data.produits.length > 0) {
                        data.produits.forEach(p => container.appendChild(buildCard(p)));
                        offsetActuel += data.produits.length;
                        if (countEl) countEl.textContent = Math.min(offsetActuel, totalProduits);
                        if (fillEl) fillEl.style.width = Math.min(100, offsetActuel / totalProduits * 100) + '%';
                    }
                    if (offsetActuel >= totalProduits && btnVoirPlus) {
                        btnVoirPlus.style.display = 'none';
                        if (moreBox) moreBox.classList.add('is-done');
                    }
                })
                .catch(() => { })
                .finally(() => {
                    loading = false;
                    if (btnVoirPlus) btnVoirPlus.classList.remove('is-loading');
                    if (btnVoirPlus && offsetActuel < totalProduits) {
                        btnVoirPlus.disabled = false;
                    }
                });
        }

        if (btnVoirPlus) {
            btnVoirPlus.addEventListener('click', charger);
        }
        }) ();
    </script>
</body>

</html>