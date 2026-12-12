/**
 * Pages de connexion et d'inscription :
 * - [data-al-modes] : deux boutons « Par numéro » / « Par e-mail » qui affichent chacun leur formulaire ;
 * - form[data-otp] : e-mail → envoi d'un code → section du code ouverte sous l'adresse → validation.
 *   L'API répond { success, message, redirect }.
 */
(function () {
    'use strict';

    var base = (window.__APP_BASE__ || '').replace(/\/$/, '');
    var API = base + '/api/auth_code_email.php';

    /* ---------- Choix du mode ---------- */
    function initModes(root) {
        var btns = root.querySelectorAll('[data-al-mode]');
        var scope = root.closest('.al-card') || document;
        function show(mode, focus) {
            btns.forEach(function (b) {
                var on = b.getAttribute('data-al-mode') === mode;
                b.classList.toggle('is-active', on);
                b.setAttribute('aria-selected', on ? 'true' : 'false');
                b.tabIndex = on ? 0 : -1;
            });
            scope.querySelectorAll('[data-al-panel]').forEach(function (p) {
                var off = p.getAttribute('data-al-panel') !== mode;
                p.hidden = off;
                /* Les champs du mode caché ne bloquent pas l'envoi et ne partent pas */
                p.querySelectorAll('input, select, textarea').forEach(function (el) { el.disabled = off; });
            });
            if (focus) {
                var panel = scope.querySelector('[data-al-panel="' + mode + '"]');
                var first = panel && panel.querySelector('input:not([type=hidden]):not([type=checkbox]):not([readonly])');
                if (first) first.focus({ preventScroll: true });
            }
        }
        btns.forEach(function (b) {
            b.addEventListener('click', function () { show(b.getAttribute('data-al-mode'), true); });
            b.addEventListener('keydown', function (e) {
                if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
                var list = Array.prototype.slice.call(btns);
                var i = list.indexOf(b) + (e.key === 'ArrowRight' ? 1 : -1);
                var next = list[(i + list.length) % list.length];
                next.focus();
                show(next.getAttribute('data-al-mode'), false);
            });
        });
        show(root.getAttribute('data-al-modes') || 'phone', false);
    }

    /* ---------- Formulaires e-mail + code ---------- */
    function initOtp(form) {
        var but = form.getAttribute('data-otp');
        var email = form.querySelector('input[name="email"]');
        var otp = form.querySelector('.al-otp');
        var code = form.querySelector('input[name="code"]');
        var submit = form.querySelector('.al-submit[data-label-send]') || form.querySelector('.al-submit');
        var msg = form.querySelector('.al-otp-msg');
        var target = form.querySelector('.al-otp__to');
        var resend = form.querySelector('[data-otp-resend]');
        var edit = form.querySelector('[data-otp-edit]');
        var labelSend = submit.getAttribute('data-label-send') || submit.textContent;
        var labelCheck = submit.getAttribute('data-label-check') || 'Valider le code';
        var timer = null;
        var busy = false;
        /* Formulaire à deux modes (vendeur) : le code ne sert que si le mode e-mail est affiché */
        var panel = form.getAttribute('data-otp-panel') ? form.querySelector('[data-al-panel="' + form.getAttribute('data-otp-panel') + '"]') : null;
        function actif() { return !panel || !panel.hidden; }

        function say(text, ok) {
            msg.textContent = text || '';
            msg.hidden = !text;
            msg.className = 'al-otp-msg ' + (ok ? 'is-ok' : 'is-err');
        }

        function setBusy(on) {
            busy = on;
            submit.disabled = on;
            submit.classList.toggle('is-busy', on);
            submit.setAttribute('aria-busy', on ? 'true' : 'false');
        }

        /* Champs à envoyer avec la demande de code (inscription) */
        function lockFields(on) {
            form.querySelectorAll('[data-otp-lock]').forEach(function (el) {
                if (el.tagName === 'SELECT') {
                    el.disabled = on;
                } else {
                    el.readOnly = on;
                }
            });
            email.readOnly = on;
        }

        function countdown(sec) {
            clearInterval(timer);
            if (!resend) return;
            resend.disabled = true;
            var left = sec;
            resend.textContent = 'Renvoyer le code (' + left + ' s)';
            timer = setInterval(function () {
                left -= 1;
                if (left <= 0) {
                    clearInterval(timer);
                    resend.disabled = false;
                    resend.textContent = 'Renvoyer le code';
                } else {
                    resend.textContent = 'Renvoyer le code (' + left + ' s)';
                }
            }, 1000);
        }

        function post(action) {
            var fd = new FormData(form);
            /* Les listes verrouillées (disabled) ne partent pas : on les remet */
            form.querySelectorAll('select[data-otp-lock]').forEach(function (s) {
                if (s.name) fd.set(s.name, s.value);
            });
            /* Position facultative remplie par geo-inscription-location.js (champs de la page) */
            ['insc_geo_lat', 'insc_geo_lng', 'insc_geo_precision'].forEach(function (id) {
                var el = document.getElementById(id);
                if (el && !fd.has(id)) fd.set(id, el.value);
            });
            /* Page vendeur : le jeton du formulaire est celui de l'administration */
            if (form.getAttribute('data-site-csrf')) fd.set('csrf_token', form.getAttribute('data-site-csrf'));
            fd.set('action', action);
            fd.set('but', but);
            return fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .catch(function () { return { success: false, message: 'Connexion au serveur impossible. Vérifiez votre réseau et réessayez.' }; });
        }

        function openCode(renvoi) {
            form.classList.add('is-code');
            otp.hidden = false;
            code.required = true;
            if (target) target.textContent = email.value.trim();
            submit.textContent = labelCheck;
            lockFields(true);
            /* L'adresse est déjà rappelée dans la section : message seulement après un renvoi */
            say(renvoi ? 'Nouveau code envoyé. Le précédent ne marche plus.' : '', true);
            countdown(30);
            code.value = '';
            setTimeout(function () { code.focus(); }, 50);
        }

        function closeCode() {
            form.classList.remove('is-code');
            otp.hidden = true;
            code.required = false;
            submit.textContent = labelSend;
            lockFields(false);
            say('');
            clearInterval(timer);
            email.focus();
        }

        function send() {
            var renvoi = form.classList.contains('is-code');
            setBusy(true);
            post('envoyer').then(function (r) {
                setBusy(false);
                if (r.success) {
                    openCode(renvoi);
                } else {
                    say(r.message || 'Envoi impossible.', false);
                }
            });
        }

        function check() {
            var v = (code.value || '').replace(/\D+/g, '');
            if (v.length !== 6) {
                say('Saisissez les 6 chiffres reçus par e-mail.', false);
                code.focus();
                return;
            }
            code.value = v;
            setBusy(true);
            post('verifier').then(function (r) {
                if (r.success) {
                    say('C’est bon, ouverture de votre compte…', true);
                    window.location.href = r.redirect || (base + '/index.php');
                    return;
                }
                setBusy(false);
                say(r.message || 'Code incorrect.', false);
                code.select();
            });
        }

        form.addEventListener('submit', function (e) {
            if (!actif()) return;
            e.preventDefault();
            if (busy) return;
            if (!form.classList.contains('is-code')) {
                if (!form.reportValidity()) return;
                send();
            } else {
                check();
            }
        });

        code.addEventListener('input', function () {
            var v = code.value.replace(/\D+/g, '').slice(0, 6);
            if (v !== code.value) code.value = v;
            if (v.length === 6 && !busy) check();
        });

        if (resend) {
            resend.addEventListener('click', function () {
                if (busy) return;
                send();
            });
        }
        if (edit) edit.addEventListener('click', closeCode);
    }

    function init() {
        document.querySelectorAll('[data-al-modes]').forEach(initModes);
        document.querySelectorAll('form[data-otp]').forEach(initOtp);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
