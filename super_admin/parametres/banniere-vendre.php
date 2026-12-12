<?php
/**
 * Invitation « Vendez sur COLObanes » : carte de l'accueil (téléphone) et bouton de la barre du haut (ordinateur).
 * Désactivée, elle n'est plus du tout affichée : la page se met en forme comme si elle n'avait jamais existé.
 */
require_once __DIR__ . '/../includes/require_login.php';

if (ob_get_level() === 0) {
    ob_start();
}
require_once dirname(__DIR__, 2) . '/includes/flash_toast.php';
require_once dirname(__DIR__, 2) . '/includes/site_parametres.php';
require_once dirname(__DIR__, 2) . '/models/model_super_admin.php';
require_once dirname(__DIR__, 2) . '/controllers/controller_super_admin.php';

$sa_id = (int) ($_SESSION['super_admin_id'] ?? 0);
$flash_ok = isset($_GET['ok']) ? 'Réglages enregistrés. Ils s’appliquent tout de suite sur le site.' : '';
$flash_err = '';
$defauts = vendre_banniere_defauts();
$limites = ['titre' => 60, 'texte' => 140, 'bouton' => 20, 'bouton_haut' => 30];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!super_admin_csrf_valid($_POST['csrf_token'] ?? '')) {
        $flash_err = 'Jeton de sécurité invalide. Rechargez la page.';
    } else {
        $valeurs = [
            'vendre_carte_active' => !empty($_POST['carte_active']) ? '1' : '0',
            'vendre_bouton_haut_actif' => !empty($_POST['bouton_haut_actif']) ? '1' : '0',
        ];
        foreach ($limites as $cle => $max) {
            $v = trim(preg_replace('/\s+/u', ' ', (string) ($_POST[$cle] ?? '')));
            $valeurs['vendre_' . $cle] = mb_substr($v !== '' ? $v : $defauts[$cle], 0, $max, 'UTF-8');
        }
        if (site_param_enregistrer($valeurs)) {
            super_admin_log_action($sa_id, 'banniere_vendre_modifiee', 'site_parametres', 0,
                'carte=' . $valeurs['vendre_carte_active'] . ' bouton=' . $valeurs['vendre_bouton_haut_actif']);
            http_redirect_safe('/super_admin/parametres/banniere-vendre.php?ok=1');
        }
        $flash_err = 'Enregistrement impossible pour le moment. Réessayez.';
    }
}

$cfg = vendre_banniere_config();
$csrf = super_admin_csrf_token();
$h = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <?php include dirname(__DIR__, 2) . '/includes/favicon.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bannière « Vendez » — Super Admin</title>
    <?php require_once dirname(__DIR__, 2) . '/includes/asset_version.php'; ?>
    <?php require_once dirname(__DIR__, 2) . '/includes/ui_font_awesome.php'; ?>
    <link rel="stylesheet" href="/css/admin-dashboard.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/super-admin-clients.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/super-admin-parametres.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/super-admin-app-mobile.css<?php echo asset_version_query(); ?>">
    <style>
        .sa-bv-apercu { display: flex; flex-direction: column; gap: 14px; }
        .sa-bv-apercu__label { margin: 0; font-size: 12px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #667085; }
        .sa-bv-carte { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-radius: 14px;
            background: linear-gradient(120deg, #1f2a44 0%, #2b3f6b 100%); color: #fff; box-shadow: 0 8px 20px rgba(16,24,40,.14); }
        .sa-bv-carte__icon { flex: none; display: grid; place-items: center; width: 42px; height: 42px; border-radius: 10px;
            background: linear-gradient(135deg, #ff8a3d, #f06a1d); font-size: 18px; }
        .sa-bv-carte__txt { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
        .sa-bv-carte__txt strong { font-size: 15px; line-height: 1.25; }
        .sa-bv-carte__txt small { font-size: 12px; line-height: 1.35; color: rgba(255,255,255,.78); }
        .sa-bv-carte__go { flex: none; padding: 8px 12px; border-radius: 10px; background: #fff; color: #f06a1d; font-size: 13px; font-weight: 700; }
        .sa-bv-bouton { align-self: flex-start; display: inline-flex; align-items: center; gap: 8px; height: 40px; padding: 0 16px; border-radius: 10px;
            background: linear-gradient(135deg, #ff8a3d, #f06a1d); color: #fff; font-weight: 700; font-size: 14px; }
        .sa-bv-bouton small { padding: 2px 7px; border-radius: 6px; background: rgba(255,255,255,.22); font-size: 11px; }
        .sa-bv-off { opacity: .35; filter: grayscale(1); }
        .sa-bv-masque { margin: 0; font-size: 12.5px; color: #b42318; }
        .sa-bv-compteur { float: right; font-weight: 500; color: #98a2b3; font-size: 12px; }
    </style>
</head>

<body class="page-users admin-clients-page sa-users-page sa-param-hub-page sa-cat-page sa-am-page">
    <?php include __DIR__ . '/../includes/nav.php'; ?>

    <div class="sa-users-shell sa-param-shell sa-cat-shell">
        <a class="sa-cat-back" href="index.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Paramètres</a>

        <header class="sa-param-hero sa-param-hero--title-stats" aria-labelledby="sa-bv-title">
            <div class="sa-param-hero__title-row">
                <h1 class="sa-param-hero__title" id="sa-bv-title">Bannière « Vendez »</h1>
                <div class="sa-param-hero__stats sa-param-hero__stats--inline" aria-label="Résumé">
                    <div class="sa-param-hero-kpi">
                        <span class="sa-param-hero-kpi__label">Carte (téléphone)</span>
                        <span class="sa-param-hero-kpi__value"><?php echo $cfg['carte_active'] ? 'Affichée' : 'Masquée'; ?></span>
                    </div>
                    <div class="sa-param-hero-kpi">
                        <span class="sa-param-hero-kpi__label">Bouton (ordinateur)</span>
                        <span class="sa-param-hero-kpi__value"><?php echo $cfg['bouton_haut_actif'] ? 'Affiché' : 'Masqué'; ?></span>
                    </div>
                </div>
            </div>
        </header>

        <?php if ($flash_ok !== ''): ?>
            <div class="sa-cat-alert sa-cat-alert--ok" role="status"><i class="fas fa-check-circle" aria-hidden="true"></i> <span><?php echo $h($flash_ok); ?></span></div>
        <?php endif; ?>
        <?php if ($flash_err !== ''): ?>
            <div class="sa-cat-alert sa-cat-alert--err" role="alert"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <span><?php echo $h($flash_err); ?></span></div>
        <?php endif; ?>

        <div class="sa-am-layout">
            <div class="sa-am-form-col">
                <section class="sa-cat-panel sa-am-form-panel" aria-labelledby="sa-bv-form-title">
                    <div class="sa-cat-panel__head">
                        <div class="sa-cat-panel__head-icon" aria-hidden="true"><i class="fas fa-store"></i></div>
                        <div class="sa-cat-panel__head-text">
                            <h2 id="sa-bv-form-title">Invitation à ouvrir une boutique</h2>
                            <p>Désactivée, elle disparaît complètement : les produits et les sections remontent à sa place.</p>
                        </div>
                    </div>
                    <div class="sa-cat-panel__body">
                        <form method="post" class="sa-cat-form" action="banniere-vendre.php" id="saBvForm">
                            <input type="hidden" name="csrf_token" value="<?php echo $h($csrf); ?>">

                            <div class="sa-am-toggle-card">
                                <div class="sa-am-toggle-card__text">
                                    <h3>Carte sur l’accueil (téléphone et tablette)</h3>
                                    <p>Affichée sous les catégories populaires.</p>
                                </div>
                                <label class="sa-am-switch" aria-label="Afficher la carte sur l’accueil">
                                    <input type="checkbox" name="carte_active" value="1" id="carte_active" <?php echo $cfg['carte_active'] ? 'checked' : ''; ?>>
                                    <span class="sa-am-switch__track"></span>
                                    <span class="sa-am-switch__thumb" aria-hidden="true"></span>
                                </label>
                            </div>

                            <div class="sa-cat-field">
                                <label for="titre">Titre <span class="sa-bv-compteur" data-compte="titre"></span></label>
                                <input type="text" id="titre" name="titre" maxlength="<?php echo $limites['titre']; ?>" value="<?php echo $h($cfg['titre']); ?>" data-apercu="titre">
                            </div>
                            <div class="sa-cat-field">
                                <label for="texte">Texte <span class="sa-bv-compteur" data-compte="texte"></span></label>
                                <textarea id="texte" name="texte" rows="2" maxlength="<?php echo $limites['texte']; ?>" data-apercu="texte"><?php echo $h($cfg['texte']); ?></textarea>
                            </div>
                            <div class="sa-cat-field">
                                <label for="bouton">Bouton de la carte</label>
                                <input type="text" id="bouton" name="bouton" maxlength="<?php echo $limites['bouton']; ?>" value="<?php echo $h($cfg['bouton']); ?>" data-apercu="bouton">
                            </div>

                            <div class="sa-am-toggle-card">
                                <div class="sa-am-toggle-card__text">
                                    <h3>Bouton dans la barre du haut (ordinateur)</h3>
                                    <p>À droite de « COLObanes Global Marketplace ».</p>
                                </div>
                                <label class="sa-am-switch" aria-label="Afficher le bouton de la barre du haut">
                                    <input type="checkbox" name="bouton_haut_actif" value="1" id="bouton_haut_actif" <?php echo $cfg['bouton_haut_actif'] ? 'checked' : ''; ?>>
                                    <span class="sa-am-switch__track"></span>
                                    <span class="sa-am-switch__thumb" aria-hidden="true"></span>
                                </label>
                            </div>
                            <div class="sa-cat-field">
                                <label for="bouton_haut">Texte du bouton</label>
                                <input type="text" id="bouton_haut" name="bouton_haut" maxlength="<?php echo $limites['bouton_haut']; ?>" value="<?php echo $h($cfg['bouton_haut']); ?>" data-apercu="bouton_haut">
                            </div>

                            <p class="sa-am-field-hint">Un vendeur déjà connecté voit toujours « Gérer ma boutique » / « Ma boutique », qui mène à son tableau de bord. Un champ laissé vide reprend le texte par défaut.</p>

                            <div class="sa-am-form-actions">
                                <button type="submit" class="sa-am-save-btn"><i class="fas fa-save" aria-hidden="true"></i> Enregistrer</button>
                            </div>
                        </form>
                    </div>
                </section>
            </div>

            <aside class="sa-am-preview-col" aria-labelledby="sa-bv-apercu-title">
                <section class="sa-cat-panel sa-am-preview-sticky">
                    <div class="sa-cat-panel__head">
                        <div class="sa-cat-panel__head-icon" aria-hidden="true" style="background:linear-gradient(145deg,var(--orange-fonce),var(--orange))"><i class="fas fa-eye"></i></div>
                        <div class="sa-cat-panel__head-text">
                            <h2 id="sa-bv-apercu-title">Aperçu</h2>
                            <p>Se met à jour pendant la saisie.</p>
                        </div>
                    </div>
                    <div class="sa-cat-panel__body sa-bv-apercu">
                        <p class="sa-bv-apercu__label">Accueil sur téléphone</p>
                        <div class="sa-bv-carte" id="saBvCarte">
                            <span class="sa-bv-carte__icon" aria-hidden="true"><i class="fas fa-store"></i></span>
                            <span class="sa-bv-carte__txt">
                                <strong data-vers="titre"><?php echo $h($cfg['titre']); ?></strong>
                                <small data-vers="texte"><?php echo $h($cfg['texte']); ?></small>
                            </span>
                            <span class="sa-bv-carte__go"><span data-vers="bouton"><?php echo $h($cfg['bouton']); ?></span> <i class="fas fa-arrow-right" aria-hidden="true"></i></span>
                        </div>
                        <p class="sa-bv-masque" id="saBvCarteOff" hidden>Masquée : la carte n’apparaît pas sur le site.</p>

                        <p class="sa-bv-apercu__label">Barre du haut sur ordinateur</p>
                        <span class="sa-bv-bouton" id="saBvBouton"><i class="fas fa-store" aria-hidden="true"></i> <span data-vers="bouton_haut"><?php echo $h($cfg['bouton_haut']); ?></span> <small>Gratuit</small></span>
                        <p class="sa-bv-masque" id="saBvBoutonOff" hidden>Masqué : le bouton n’apparaît pas sur le site.</p>
                    </div>
                </section>
            </aside>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script>
    (function () {
        var defauts = <?php echo json_encode($defauts, JSON_UNESCAPED_UNICODE); ?>;
        document.querySelectorAll('[data-apercu]').forEach(function (champ) {
            var cle = champ.getAttribute('data-apercu');
            var compteur = document.querySelector('[data-compte="' + cle + '"]');
            function maj() {
                var v = champ.value.trim() || defauts[cle];
                document.querySelectorAll('[data-vers="' + cle + '"]').forEach(function (el) { el.textContent = v; });
                if (compteur) compteur.textContent = champ.value.length + ' / ' + champ.maxLength;
            }
            champ.addEventListener('input', maj);
            maj();
        });
        function bascule(idCase, idBloc, idMessage) {
            var c = document.getElementById(idCase);
            function maj() {
                document.getElementById(idBloc).classList.toggle('sa-bv-off', !c.checked);
                document.getElementById(idMessage).hidden = c.checked;
            }
            c.addEventListener('change', maj);
            maj();
        }
        bascule('carte_active', 'saBvCarte', 'saBvCarteOff');
        bascule('bouton_haut_actif', 'saBvBouton', 'saBvBoutonOff');
    })();
    </script>
</body>

</html>
