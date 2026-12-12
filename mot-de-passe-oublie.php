<?php
/**
 * Mot de passe oublié (comptes par numéro) : le numéro reçoit un code sur WhatsApp,
 * puis la personne choisit un nouveau mot de passe à 6 chiffres (api/mot_de_passe_whatsapp.php).
 * Les comptes e-mail n'ont pas de mot de passe : ils se connectent avec un code reçu par e-mail.
 */
require_once __DIR__ . '/includes/session_user.php';
session_start_persistent();
require_once __DIR__ . '/includes/auth_redirect.php';
/* App relancée sur cette page gardée en mémoire : retour à l'accueil */
auth_app_relance_vers_accueil();
require_once __DIR__ . '/includes/site_csrf.php';
require_once __DIR__ . '/includes/app_base.php';
require_once __DIR__ . '/includes/asset_version.php';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Mot de passe oublié - COLObanes</title>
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
            <div class="al-card" id="mdpCarte">
                <div class="al-head">
                    <h1 class="al-title">Mot de passe oublié</h1>
                    <p class="al-sub">Saisissez le numéro de votre compte. Vous recevez un code sur WhatsApp pour choisir un nouveau mot de passe.</p>
                </div>

                <!-- 1. Numéro -->
                <form class="al-form mdp-etape" data-mdp="numero" novalidate>
                    <label class="al-label" for="mdp_telephone">Numéro de téléphone</label>
                    <div class="al-field input-wrapper--intl-tel">
                        <input type="tel" id="mdp_telephone" name="telephone" autocomplete="tel" required>
                    </div>
                    <p class="al-hint">Compte créé avec une adresse e-mail ? Il n’a pas de mot de passe : <a href="<?php echo htmlspecialchars(app_url('/choix-connexion.php?mode=email'), ENT_QUOTES, 'UTF-8'); ?>">connectez-vous par e-mail</a>.</p>
                    <button type="submit" class="al-submit"><i class="fab fa-whatsapp" aria-hidden="true"></i>&nbsp; Recevoir le code sur WhatsApp</button>
                </form>

                <!-- 2. Code + nouveau mot de passe -->
                <form class="al-form mdp-etape" data-mdp="code" hidden novalidate>
                    <div class="al-otp">
                        <p class="al-otp__sent">
                            <i class="fab fa-whatsapp" aria-hidden="true"></i>
                            <span>Code envoyé sur WhatsApp au <strong id="mdpNumero"></strong></span>
                        </p>
                        <label class="al-label" for="mdp_code">Code reçu</label>
                        <input class="al-otp__input" type="text" id="mdp_code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="••••••">
                        <div class="al-otp__links">
                            <button type="button" class="al-link" id="mdpRenvoyer">Renvoyer le code</button>
                            <button type="button" class="al-link al-link--muted" id="mdpChanger">Changer de numéro</button>
                        </div>
                    </div>

                    <div class="al-pair">
                        <div>
                            <label class="al-label" for="mdp_pin">Nouveau mot de passe</label>
                            <div class="al-field al-field--password">
                                <input type="password" id="mdp_pin" name="pin" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="6 chiffres" autocomplete="new-password">
                                <button type="button" class="al-eye" aria-label="Afficher le mot de passe" data-oeil="mdp_pin"><i class="fas fa-eye-slash" aria-hidden="true"></i></button>
                            </div>
                        </div>
                        <div>
                            <label class="al-label" for="mdp_pin2">Confirmer</label>
                            <div class="al-field al-field--password">
                                <input type="password" id="mdp_pin2" name="pin_confirm" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="6 chiffres" autocomplete="new-password">
                                <button type="button" class="al-eye" aria-label="Afficher la confirmation" data-oeil="mdp_pin2"><i class="fas fa-eye-slash" aria-hidden="true"></i></button>
                            </div>
                        </div>
                    </div>
                    <button type="submit" class="al-submit">Changer le mot de passe</button>
                </form>

                <p class="al-otp-msg" id="mdpMsg" role="status" aria-live="polite" hidden></p>
                <p class="al-signup">
                    <a href="<?php echo htmlspecialchars(app_url('/choix-connexion.php'), ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-arrow-left" aria-hidden="true"></i> Retour à la connexion</a>
                </p>
                <?php echo site_csrf_field(); ?>
            </div>
        </main>
    </div>

    <?php include __DIR__ . '/includes/auth_intl_tel_scripts.php'; ?>
    <script>
    (function () {
        var API = <?php echo json_encode(app_url('/api/mot_de_passe_whatsapp.php'), JSON_UNESCAPED_SLASHES); ?>;
        var carte = document.getElementById('mdpCarte');
        var msg = document.getElementById('mdpMsg');
        var csrf = carte.querySelector('input[name="csrf_token"]').value;
        var formNumero = carte.querySelector('form[data-mdp="numero"]');
        var formCode = carte.querySelector('form[data-mdp="code"]');
        var iti = null;
        var occupe = false;
        var minuterie = null;
        var dernierNumero = '';

        function dire(texte, ok) {
            msg.textContent = texte || '';
            msg.hidden = !texte;
            msg.className = 'al-otp-msg ' + (ok ? 'is-ok' : 'is-err');
        }
        function etape(nom) {
            formNumero.hidden = nom !== 'numero';
            formCode.hidden = nom !== 'code';
            dire('');
            setTimeout(function () {
                var c = nom === 'code' ? document.getElementById('mdp_code') : document.getElementById('mdp_telephone');
                if (c) c.focus();
            }, 50);
        }
        function chargement(bouton, oui) {
            occupe = oui;
            if (bouton) { bouton.disabled = oui; bouton.classList.toggle('is-busy', oui); }
        }
        function appeler(action, donnees) {
            var fd = new FormData();
            fd.set('action', action);
            fd.set('csrf_token', csrf);
            Object.keys(donnees).forEach(function (k) { fd.set(k, donnees[k]); });
            return fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .catch(function () { return { success: false, message: 'Connexion au serveur impossible. Vérifiez votre réseau.' }; });
        }
        function compteARebours() {
            var b = document.getElementById('mdpRenvoyer');
            var reste = 30;
            clearInterval(minuterie);
            b.disabled = true;
            b.textContent = 'Renvoyer le code (' + reste + ' s)';
            minuterie = setInterval(function () {
                reste -= 1;
                if (reste <= 0) { clearInterval(minuterie); b.disabled = false; b.textContent = 'Renvoyer le code'; }
                else { b.textContent = 'Renvoyer le code (' + reste + ' s)'; }
            }, 1000);
        }
        function envoyer(bouton) {
            if (occupe) return;
            var tel = document.getElementById('mdp_telephone');
            var complet = '';
            try { complet = iti ? iti.getNumber() : ''; } catch (e) { complet = ''; }
            var numero = dernierNumero || complet || tel.value;
            if (!numero.replace(/\D/g, '')) { dire('Saisissez votre numéro de téléphone.', false); tel.focus(); return; }
            chargement(bouton, true);
            appeler('envoyer', { telephone: numero }).then(function (r) {
                chargement(bouton, false);
                if (!r.success) { dire(r.message, false); return; }
                dernierNumero = numero;
                document.getElementById('mdpNumero').textContent = r.numero || '';
                etape('code');
                compteARebours();
            });
        }

        formNumero.addEventListener('submit', function (e) {
            e.preventDefault();
            dernierNumero = '';
            envoyer(formNumero.querySelector('.al-submit'));
        });
        document.getElementById('mdpRenvoyer').addEventListener('click', function () { envoyer(null); });
        document.getElementById('mdpChanger').addEventListener('click', function () { dernierNumero = ''; etape('numero'); });

        var champCode = document.getElementById('mdp_code');
        champCode.addEventListener('input', function () {
            var v = champCode.value.replace(/\D/g, '').slice(0, 6);
            if (v !== champCode.value) champCode.value = v;
            if (v.length === 6) document.getElementById('mdp_pin').focus();
        });
        formCode.addEventListener('submit', function (e) {
            e.preventDefault();
            if (occupe) return;
            var code = champCode.value.replace(/\D/g, '');
            var pin = document.getElementById('mdp_pin').value;
            var pin2 = document.getElementById('mdp_pin2').value;
            if (code.length !== 6) { dire('Saisissez les 6 chiffres reçus sur WhatsApp.', false); champCode.focus(); return; }
            if (!/^\d{6}$/.test(pin)) { dire('Le nouveau mot de passe doit comporter 6 chiffres.', false); document.getElementById('mdp_pin').focus(); return; }
            if (pin !== pin2) { dire('Les deux saisies du mot de passe ne correspondent pas.', false); document.getElementById('mdp_pin2').focus(); return; }
            var bouton = formCode.querySelector('.al-submit');
            chargement(bouton, true);
            appeler('changer', { code: code, pin: pin, pin_confirm: pin2 }).then(function (r) {
                if (r.success) { dire('Mot de passe changé.', true); window.location.href = r.redirect; return; }
                chargement(bouton, false);
                dire(r.message, false);
            });
        });

        carte.querySelectorAll('[data-oeil]').forEach(function (b) {
            b.addEventListener('click', function () {
                var champ = document.getElementById(b.getAttribute('data-oeil'));
                var voir = champ.type === 'password';
                champ.type = voir ? 'text' : 'password';
                var i = b.querySelector('i');
                i.classList.toggle('fa-eye', voir);
                i.classList.toggle('fa-eye-slash', !voir);
            });
        });

        document.addEventListener('DOMContentLoaded', function () {
            if (typeof window.initAuthIntlTel === 'function') iti = window.initAuthIntlTel('mdp_telephone');
        });
    })();
    </script>
</body>
</html>
