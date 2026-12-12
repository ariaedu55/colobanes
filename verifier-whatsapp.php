<?php
/**
 * Après une connexion par numéro : « Est-ce votre numéro WhatsApp ? »
 * Oui → code envoyé sur WhatsApp. Non → la personne saisit son numéro WhatsApp, puis reçoit le code dessus.
 * Le numéro vérifié devient celui du compte (api/verifier_whatsapp.php).
 */
require_once __DIR__ . '/includes/session_user.php';
session_start_persistent();
require_once __DIR__ . '/conn/conn.php';
require_once __DIR__ . '/includes/site_csrf.php';
require_once __DIR__ . '/includes/app_base.php';
require_once __DIR__ . '/includes/auth_redirect.php';
require_once __DIR__ . '/services/auth_code_whatsapp.php';

$etat = $_SESSION['wa_verif'] ?? null;
$type = is_array($etat) ? (string) ($etat['type'] ?? '') : '';
$id = is_array($etat) ? (int) ($etat['id'] ?? 0) : 0;
$connecte = ($type === 'client' && (int) ($_SESSION['user_id'] ?? 0) === $id)
    || ($type === 'vendeur' && (int) ($_SESSION['admin_id'] ?? 0) === $id);
if (!$connecte || $id <= 0) {
    unset($_SESSION['wa_verif']);
    auth_redirect_after_login('/index.php');
}
$compte = wa_compte($type, $id);
if (!$compte || !empty($compte['whatsapp_verifie_le'])) {
    $suite = (string) ($etat['redirect'] ?? app_url('/index.php'));
    unset($_SESSION['wa_verif']);
    header('Location: ' . $suite, true, 302);
    exit;
}
$numero = wa_numero((string) $compte['telephone']);
$numero_affiche = $numero !== '' ? wa_numero_affiche($numero) : '';

require_once __DIR__ . '/includes/asset_version.php';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Votre numéro WhatsApp - COLObanes</title>
    <script>window.__APP_BASE__=<?php echo json_encode(get_app_base_path(), JSON_UNESCAPED_SLASHES); ?>;</script>
    <link rel="stylesheet" href="/css/variables.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/auth-connexion.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/auth-login-v2.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/mc-v2-shop-promo.css<?php echo asset_version_query(); ?>">
    <?php include __DIR__ . '/includes/auth_intl_tel_head.php'; ?>
    <?php require_once __DIR__ . '/includes/ui_font_awesome.php'; ?>
</head>
<body class="auth-page al-page">
    <div class="auth-hub-shell">
        <?php
        $mc_v2_shop_promo_id = 'auth-shop-promo-title';
        include __DIR__ . '/includes/mc_v2_shop_promo.php';
        ?>
        <main class="al-wrap">
            <div class="al-card" id="waCarte" data-etape="<?php echo $numero !== '' ? 'question' : 'changer'; ?>">
                <div class="al-head">
                    <h1 class="al-title">Votre numéro WhatsApp</h1>
                    <p class="al-sub">Les vendeurs et le service client vous écrivent sur WhatsApp pour vos commandes. Confirmons le bon numéro.</p>
                </div>

                <!-- 1. Question -->
                <div class="wa-etape" data-wa="question">
                    <p class="wa-numero"><?php echo htmlspecialchars($numero_affiche, ENT_QUOTES, 'UTF-8'); ?></p>
                    <p class="wa-question">Est-ce votre numéro WhatsApp ?</p>
                    <button type="button" class="al-submit" data-wa-action="envoyer_actuel">
                        <i class="fab fa-whatsapp" aria-hidden="true"></i>&nbsp; Oui, m’envoyer le code
                    </button>
                    <button type="button" class="al-submit al-submit--ghost wa-non" data-wa-aller="changer">Non, changer de numéro</button>
                </div>

                <!-- 2. Autre numéro -->
                <form class="wa-etape al-form" data-wa="changer" hidden novalidate>
                    <label class="al-label" for="wa_telephone">Votre numéro WhatsApp</label>
                    <div class="al-field input-wrapper--intl-tel">
                        <input type="tel" id="wa_telephone" name="telephone" autocomplete="tel" required>
                    </div>
                    <p class="al-hint">Ce numéro remplacera celui de votre compte. Vous vous connecterez ensuite avec lui.</p>
                    <button type="submit" class="al-submit"><i class="fab fa-whatsapp" aria-hidden="true"></i>&nbsp; Recevoir le code sur WhatsApp</button>
                    <?php if ($numero !== ''): ?>
                    <button type="button" class="al-link al-link--muted wa-retour" data-wa-aller="question">Retour</button>
                    <?php endif; ?>
                </form>

                <!-- 3. Code -->
                <form class="wa-etape al-form" data-wa="code" hidden novalidate>
                    <div class="al-otp">
                        <p class="al-otp__sent">
                            <i class="fab fa-whatsapp" aria-hidden="true"></i>
                            <span>Code envoyé sur WhatsApp au <strong id="waNumeroCode"></strong></span>
                        </p>
                        <label class="al-label" for="wa_code">Code de confirmation</label>
                        <input class="al-otp__input" type="text" id="wa_code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="••••••">
                        <p class="al-otp__help">6 chiffres, valable 10 minutes.</p>
                        <div class="al-otp__links">
                            <button type="button" class="al-link" id="waRenvoyer">Renvoyer le code</button>
                            <button type="button" class="al-link al-link--muted" data-wa-aller="changer">Changer de numéro</button>
                        </div>
                    </div>
                    <button type="submit" class="al-submit">Valider</button>
                </form>

                <p class="al-otp-msg" id="waMsg" role="status" aria-live="polite" hidden></p>
                <button type="button" class="al-link al-link--muted wa-plus-tard" id="waPlusTard" data-wa-action="plus_tard" hidden>Continuer sans vérifier pour l’instant</button>
                <?php echo site_csrf_field(); ?>
            </div>
        </main>
    </div>

    <?php include __DIR__ . '/includes/auth_intl_tel_scripts.php'; ?>
    <script>
    (function () {
        var API = <?php echo json_encode(app_url('/api/verifier_whatsapp.php'), JSON_UNESCAPED_SLASHES); ?>;
        var carte = document.getElementById('waCarte');
        var msg = document.getElementById('waMsg');
        var plusTard = document.getElementById('waPlusTard');
        var csrf = carte.querySelector('input[name="csrf_token"]').value;
        var dernierEnvoi = 'envoyer_actuel';
        var occupe = false;
        var minuterie = null;
        var itiWa = null;

        function dire(texte, ok) {
            msg.textContent = texte || '';
            msg.hidden = !texte;
            msg.className = 'al-otp-msg ' + (ok ? 'is-ok' : 'is-err');
        }

        function aller(etape) {
            carte.setAttribute('data-etape', etape);
            carte.querySelectorAll('.wa-etape').forEach(function (el) { el.hidden = el.getAttribute('data-wa') !== etape; });
            dire('');
            var champ = etape === 'changer' ? document.getElementById('wa_telephone') : (etape === 'code' ? document.getElementById('wa_code') : null);
            if (champ) setTimeout(function () { champ.focus(); }, 50);
        }

        function appeler(action, donnees) {
            var fd = new FormData();
            fd.set('action', action);
            fd.set('csrf_token', csrf);
            Object.keys(donnees || {}).forEach(function (k) { fd.set(k, donnees[k]); });
            return fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .catch(function () { return { success: false, message: 'Connexion au serveur impossible. Vérifiez votre réseau.' }; });
        }

        function chargement(bouton, oui) {
            occupe = oui;
            if (bouton) {
                bouton.disabled = oui;
                bouton.classList.toggle('is-busy', oui);
            }
        }

        function compteARebours() {
            var b = document.getElementById('waRenvoyer');
            var reste = 30;
            clearInterval(minuterie);
            b.disabled = true;
            b.textContent = 'Renvoyer le code (' + reste + ' s)';
            minuterie = setInterval(function () {
                reste -= 1;
                if (reste <= 0) {
                    clearInterval(minuterie);
                    b.disabled = false;
                    b.textContent = 'Renvoyer le code';
                } else {
                    b.textContent = 'Renvoyer le code (' + reste + ' s)';
                }
            }, 1000);
        }

        function envoyer(action, bouton) {
            if (occupe) return;
            var donnees = {};
            if (action === 'envoyer_nouveau') {
                var tel = document.getElementById('wa_telephone');
                var complet = '';
                try { complet = itiWa ? itiWa.getNumber() : ''; } catch (err) { complet = ''; }
                donnees.telephone = complet || tel.value;
                if (!donnees.telephone.replace(/\D/g, '')) {
                    dire('Saisissez votre numéro WhatsApp.', false);
                    tel.focus();
                    return;
                }
            }
            dernierEnvoi = action;
            chargement(bouton, true);
            appeler(action, donnees).then(function (r) {
                chargement(bouton, false);
                if (r.success) {
                    document.getElementById('waNumeroCode').textContent = r.numero || '';
                    aller('code');
                    compteARebours();
                    return;
                }
                if (r.redirect) { window.location.href = r.redirect; return; }
                if (r.changer) aller('changer');
                if (r.plus_tard) plusTard.hidden = false;
                dire(r.message, false);
            });
        }

        carte.querySelectorAll('[data-wa-aller]').forEach(function (b) {
            b.addEventListener('click', function () { aller(b.getAttribute('data-wa-aller')); });
        });
        carte.querySelector('[data-wa-action="envoyer_actuel"]').addEventListener('click', function () { envoyer('envoyer_actuel', this); });
        carte.querySelector('form[data-wa="changer"]').addEventListener('submit', function (e) {
            e.preventDefault();
            envoyer('envoyer_nouveau', this.querySelector('.al-submit'));
        });
        document.getElementById('waRenvoyer').addEventListener('click', function () {
            envoyer(dernierEnvoi, null);
        });

        var champCode = document.getElementById('wa_code');
        function verifier() {
            var code = champCode.value.replace(/\D/g, '');
            if (code.length !== 6) { dire('Saisissez les 6 chiffres reçus sur WhatsApp.', false); return; }
            if (occupe) return;
            var bouton = carte.querySelector('form[data-wa="code"] .al-submit');
            chargement(bouton, true);
            appeler('verifier', { code: code }).then(function (r) {
                if (r.success) {
                    dire('Numéro WhatsApp confirmé.', true);
                    window.location.href = r.redirect;
                    return;
                }
                chargement(bouton, false);
                if (r.redirect) { window.location.href = r.redirect; return; }
                dire(r.message, false);
                champCode.select();
            });
        }
        carte.querySelector('form[data-wa="code"]').addEventListener('submit', function (e) { e.preventDefault(); verifier(); });
        champCode.addEventListener('input', function () {
            var v = champCode.value.replace(/\D/g, '').slice(0, 6);
            if (v !== champCode.value) champCode.value = v;
            if (v.length === 6 && !occupe) verifier();
        });

        plusTard.addEventListener('click', function () {
            appeler('plus_tard', {}).then(function (r) {
                if (r.redirect) window.location.href = r.redirect;
                else dire(r.message, false);
            });
        });

        aller(carte.getAttribute('data-etape'));
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof window.initAuthIntlTel === 'function') itiWa = window.initAuthIntlTel('wa_telephone');
        });
    })();
    </script>
</body>
</html>
