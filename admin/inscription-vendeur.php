<?php
require_once __DIR__ . '/../includes/session_admin.php';
/**
 * Inscription vendeur — création boutique (sans session admin requise).
 */
session_start_persistent();
require_once __DIR__ . '/../includes/admin_csrf.php';
require_once __DIR__ . '/../includes/site_csrf.php';
require_once __DIR__ . '/../includes/google_auth_coop.php';
require_once __DIR__ . '/../includes/auth_redirect.php';

if (ob_get_level() === 0) {
    ob_start();
}

require_once __DIR__ . '/../controllers/controller_admin.php';

if (isset($_SESSION['admin_id'])) {
    auth_redirect_after_login('/admin/dashboard.php');
}

admin_csrf_token();
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    admin_csrf_enforce_post();
}

$result = process_inscription_vendeur();
if (!empty($result['success'])) {
    $_SESSION['inscription_success'] = $result['message'];
    auth_redirect_after_login('/choix-connexion.php');
}

$err = (!empty($result['message']) && empty($result['success'])) ? $result['message'] : '';

require_once __DIR__ . '/../includes/asset_version.php';
require_once __DIR__ . '/../includes/site_url.php';
$url_choix_connexion = get_site_base_url() . '/choix-connexion.php';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../includes/favicon.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ouvrir ma boutique — inscription vendeur</title>
    <script>window.__APP_BASE__=<?php require_once __DIR__ . '/../includes/app_base.php'; echo json_encode(get_app_base_path(), JSON_UNESCAPED_SLASHES); ?>;</script>
    <link rel="stylesheet" href="/css/variables.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/auth-connexion.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/auth-login-v2.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/mc-v2-shop-promo.css<?php echo asset_version_query(); ?>">
    <?php include __DIR__ . '/../includes/auth_intl_tel_head.php'; ?>
    <?php require_once dirname(__DIR__, 1) . '/includes/ui_font_awesome.php'; ?>
</head>
<body class="auth-page auth-page--vendor page-inscription-vendeur al-page">
    <div class="auth-hub-shell">
        <?php
        $mc_v2_shop_promo_id = 'auth-shop-promo-title';
        include __DIR__ . '/../includes/mc_v2_shop_promo.php';
        ?>

        <main class="al-wrap">
            <div class="al-card">

                <div class="al-head">
                    <h1 class="al-title">Ouvrir ma boutique</h1>
                    <p class="al-sub">Gratuit, en deux petites étapes.</p>
                </div>

                <div class="al-messages">
                    <?php if ($err): ?>
                        <div class="error-message">
                            <i class="fas fa-exclamation-circle"></i> <?php echo $err; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <form method="post" action="" class="al-form auth-inscription-form" id="inscriptionVendeurForm"
                    data-otp="inscription_vendeur" data-otp-panel="email" data-site-csrf="<?php echo htmlspecialchars(site_csrf_token(), ENT_QUOTES, 'UTF-8'); ?>">
<?php echo function_exists('protection_champs_formulaire') ? protection_champs_formulaire() : ''; ?>
                    <?php echo admin_csrf_field(); ?>
                    <?php
                    require_once __DIR__ . '/../includes/marketplace_countries.php';
                    require_once __DIR__ . '/../includes/geo_regions.php';
                    require_once __DIR__ . '/../includes/ip_geo_resolver.php';
                    $sel_country = isset($_POST['boutique_country'])
                        ? strtoupper((string) $_POST['boutique_country'])
                        : ip_geo_detect_country_code();
                    if (!marketplace_country_is_valid($sel_country)) {
                        $sel_country = marketplace_country_default_code();
                    }
                    $sel_region = isset($_POST['boutique_region']) ? (string) $_POST['boutique_region'] : '';
                    require_once __DIR__ . '/../includes/boutique_types.php';
                    $sel_boutique_type = isset($_POST['boutique_type_id']) ? (int) $_POST['boutique_type_id'] : 0;
                    $boutique_types_required = boutique_types_inscription_required();
                    ?>
                    <script type="application/json" id="geoRegionsData"><?php echo geo_regions_json_for_js(); ?></script>
                    <ol class="al-stepper" aria-label="Étapes de l’inscription">
                        <li class="al-stepper__item" data-step="1" aria-current="step">
                            <span class="al-stepper__dot" aria-hidden="true"><span class="al-stepper__num">1</span><i class="fas fa-check"></i></span>
                            <span class="al-stepper__text"><small>Étape 1</small><span><span class="al-stepper__votre">Votre </span>boutique</span></span>
                        </li>
                        <li class="al-stepper__line" aria-hidden="true"><span></span></li>
                        <li class="al-stepper__item" data-step="2">
                            <span class="al-stepper__dot" aria-hidden="true"><span class="al-stepper__num">2</span><i class="fas fa-check"></i></span>
                            <span class="al-stepper__text"><small>Étape 2</small><span><span class="al-stepper__votre">Votre </span>accès</span></span>
                        </li>
                    </ol>

                    <fieldset class="al-etape" data-etape="1">
                        <legend class="visually-hidden">Votre boutique</legend>
                        <div class="al-pair">
                            <div>
                                <label class="al-label" for="prenom">Prénom</label>
                                <div class="al-field">
                                    <input type="text" id="prenom" name="prenom" required maxlength="100" autocomplete="given-name" data-otp-lock
                                        value="<?php echo isset($_POST['prenom']) ? htmlspecialchars($_POST['prenom']) : ''; ?>">
                                </div>
                            </div>
                            <div>
                                <label class="al-label" for="nom">Nom</label>
                                <div class="al-field">
                                    <input type="text" id="nom" name="nom" required maxlength="100" autocomplete="family-name" data-otp-lock
                                        value="<?php echo isset($_POST['nom']) ? htmlspecialchars($_POST['nom']) : ''; ?>">
                                </div>
                            </div>
                        </div>

                        <label class="al-label" for="boutique_nom">Nom de la boutique</label>
                        <div class="al-field">
                            <input type="text" id="boutique_nom" name="boutique_nom" required data-otp-lock maxlength="255" autocomplete="organization"
                                value="<?php echo isset($_POST['boutique_nom']) ? htmlspecialchars($_POST['boutique_nom']) : ''; ?>">
                        </div>

                        <div class="al-pair">
                            <div>
                                <label class="al-label" for="boutique_country">Pays</label>
                                <div class="al-field al-field--select">
                                    <select id="boutique_country" name="boutique_country" required class="auth-select" data-otp-lock>
                                        <?php echo marketplace_countries_options_html($sel_country, false); ?>
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="al-label" for="boutique_region">Région</label>
                                <div class="al-field al-field--select">
                                    <select id="boutique_region" name="boutique_region" required class="auth-select" data-otp-lock
                                        data-selected="<?php echo htmlspecialchars($sel_region, ENT_QUOTES, 'UTF-8'); ?>"
                                        data-empty-label="Région">
                                        <?php echo geo_regions_options_html($sel_country, $sel_region, true, 'Région'); ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <?php if ($boutique_types_required): ?>
                        <label class="al-label" for="boutique_type_id">Type de boutique</label>
                        <div class="al-field al-field--select">
                            <select id="boutique_type_id" name="boutique_type_id" required class="auth-select" data-otp-lock>
                                <?php echo boutique_types_options_html($sel_boutique_type, true, 'Type de boutique'); ?>
                            </select>
                        </div>
                        <?php endif; ?>

                        <button type="button" class="al-submit al-next">Continuer</button>
                    </fieldset>

                    <fieldset class="al-etape" data-etape="2">
                        <legend class="visually-hidden">Votre accès</legend>
                        <div class="al-modes" role="tablist" aria-label="Mode de connexion à la boutique" data-al-modes="<?php echo (isset($_GET['mode']) && $_GET['mode'] === 'email') ? 'email' : 'phone'; ?>">
                            <button type="button" class="al-mode" role="tab" id="tab-phone" aria-controls="acces-phone" data-al-mode="phone">
                                <i class="fas fa-mobile-screen-button" aria-hidden="true"></i><span>Par numéro</span>
                            </button>
                            <button type="button" class="al-mode" role="tab" id="tab-email" aria-controls="acces-email" data-al-mode="email">
                                <i class="fas fa-envelope" aria-hidden="true"></i><span>Par e-mail</span>
                            </button>
                        </div>

                        <!-- Numéro + mot de passe -->
                        <div id="acces-phone" role="tabpanel" aria-labelledby="tab-phone" data-al-panel="phone">
                            <label class="al-label" for="telephone">Numéro de téléphone</label>
                            <div class="al-field input-wrapper--intl-tel">
                                <input type="tel" id="telephone" name="telephone" required autocomplete="tel"
                                    value="<?php echo isset($_POST['telephone']) ? htmlspecialchars($_POST['telephone']) : ''; ?>">
                            </div>

                            <div class="al-pair">
                                <div>
                                    <label class="al-label" for="pin">Mot de passe</label>
                                    <div class="al-field al-field--password">
                                        <input type="password" id="pin" name="pin" inputmode="numeric" pattern="[0-9]{6}" maxlength="6"
                                            placeholder="6 chiffres" required autocomplete="new-password" title="6 chiffres">
                                        <button type="button" class="al-eye" aria-label="Afficher le mot de passe" onclick="togglePin('pin', this)">
                                            <i class="fas fa-eye-slash" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </div>
                                <div>
                                    <label class="al-label" for="pin_confirm">Confirmer</label>
                                    <div class="al-field al-field--password">
                                        <input type="password" id="pin_confirm" name="pin_confirm" inputmode="numeric" pattern="[0-9]{6}" maxlength="6"
                                            placeholder="6 chiffres" required autocomplete="new-password" title="6 chiffres">
                                        <button type="button" class="al-eye" aria-label="Afficher la confirmation" onclick="togglePin('pin_confirm', this)">
                                            <i class="fas fa-eye-slash" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="al-etape__actions">
                                <button type="button" class="al-back" aria-label="Revenir à l’étape 1"><i class="fas fa-arrow-left" aria-hidden="true"></i></button>
                                <button type="submit" class="al-submit">Créer ma boutique</button>
                            </div>
                        </div>

                        <!-- E-mail + code de confirmation (sans mot de passe) -->
                        <div id="acces-email" role="tabpanel" aria-labelledby="tab-email" data-al-panel="email" hidden>
                            <label class="al-label" for="e_email">Adresse e-mail</label>
                            <div class="al-field">
                                <input type="email" id="e_email" name="email" required autocomplete="email" inputmode="email" placeholder="vous@exemple.com">
                            </div>
                            <p class="al-hint">Pas de mot de passe : nous vous envoyons un code pour confirmer l’adresse.</p>
                            <?php $otp_code_id = 'vendeur_code'; include __DIR__ . '/../includes/auth_otp_block.php'; ?>
                            <div class="al-etape__actions">
                                <button type="button" class="al-back" aria-label="Revenir à l’étape 1"><i class="fas fa-arrow-left" aria-hidden="true"></i></button>
                                <button type="submit" class="al-submit" data-label-send="Recevoir le code" data-label-check="Créer ma boutique">Recevoir le code</button>
                            </div>
                        </div>
                    </fieldset>
                    <input type="hidden" name="insc_geo_lat" id="insc_geo_lat" value="">
                    <input type="hidden" name="insc_geo_lng" id="insc_geo_lng" value="">
                    <input type="hidden" name="insc_geo_precision" id="insc_geo_precision" value="">
                    <input type="hidden" name="insc_geo_manual" id="insc_geo_manual" value="">
                    <input type="hidden" name="redirect" value="/admin/dashboard.php">
                </form>

                <div class="al-sep" aria-hidden="true"><span>Ou continuer avec</span></div>

                <?php
                $social_auth_type = 'vendor';
                $social_auth_redirect = '/admin/dashboard.php';
                $social_auth_position = 'top';
                $social_auth_variant = 'tiles';
                include __DIR__ . '/../includes/google_auth_button.php';
                ?>

                <p class="al-signup">
                    Déjà vendeur ?
                    <a href="<?php echo htmlspecialchars($url_choix_connexion, ENT_QUOTES, 'UTF-8'); ?>">Se connecter</a>
                </p>
            </div>
        </main>
    </div>

    <script>
        function togglePin(inputId, button) {
            var input = document.getElementById(inputId);
            var icon = button.querySelector('i');
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            icon.classList.toggle('fa-eye', show);
            icon.classList.toggle('fa-eye-slash', !show);
        }

        /* Deux étapes (sans JavaScript, tout reste affiché) : la boutique, puis l'accès */
        (function () {
            var form = document.getElementById('inscriptionVendeurForm');
            if (!form) return;
            var items = form.querySelectorAll('.al-stepper__item');

            function aller(etape) {
                form.setAttribute('data-etape', String(etape));
                items.forEach(function (it) {
                    if (it.getAttribute('data-step') === String(etape)) {
                        it.setAttribute('aria-current', 'step');
                    } else {
                        it.removeAttribute('aria-current');
                    }
                });
                var premier = form.querySelector('.al-etape[data-etape="' + etape + '"] [data-al-panel]:not([hidden]) input:not([type=hidden]), .al-etape[data-etape="' + etape + '"] > .al-pair input');
                if (premier && etape === 2) premier.focus();
            }

            form.classList.add('is-etapes');
            aller(1);

            form.querySelector('.al-next').addEventListener('click', function () {
                var champs = form.querySelectorAll('.al-etape[data-etape="1"] input, .al-etape[data-etape="1"] select');
                for (var i = 0; i < champs.length; i++) {
                    if (!champs[i].checkValidity()) {
                        champs[i].reportValidity();
                        return;
                    }
                }
                aller(2);
            });
            form.querySelectorAll('.al-back').forEach(function (b) { b.addEventListener('click', function () { aller(1); }); });

            /* Un champ invalide de l'étape 1 au moment d'envoyer : on y revient */
            form.addEventListener('invalid', function (e) {
                var etape = e.target.closest('.al-etape');
                if (etape && etape.getAttribute('data-etape') !== form.getAttribute('data-etape')) {
                    aller(Number(etape.getAttribute('data-etape')));
                }
            }, true);
        })();
    </script>
    <?php include __DIR__ . '/../includes/auth_intl_tel_scripts.php'; ?>
    <script>
        (function () {
            function bootIntlTelVendeur() {
                if (typeof window.initAuthIntlTel === 'function') {
                    window.initAuthIntlTel('telephone');
                }
            }
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', bootIntlTelVendeur);
            } else {
                bootIntlTelVendeur();
            }
        })();
    </script>
    <script src="/js/auth-modes-otp.js<?php echo asset_version_query(); ?>" defer></script>
    <?php include __DIR__ . '/../includes/google_auth_scripts.php'; ?>
    <script src="/js/geo-country-region.js" defer></script>
    <?php require_once __DIR__ . '/../includes/geo_native_bridge_script.php'; ?>
    <script src="/js/geo-address-format.js<?php echo asset_version_query(); ?>"></script>
    <script src="/js/geo-inscription-location.js<?php echo asset_version_query(); ?>" defer></script>
    <?php include __DIR__ . '/../includes/social_floating.php'; ?>
    <?php admin_csrf_emit_form_inject_script(); ?>
</body>
</html>