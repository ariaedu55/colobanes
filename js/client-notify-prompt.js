/**
 * Demande d'activation des notifications push (acheteurs) — PWA Android / iPhone et navigateur.
 * L'activation elle-même passe par js/firebase-notifications.js (bouton #btn-enable-notifications).
 * « Plus tard » : la demande revient au bout de 14 jours.
 * ?notif_demo=1 force l'affichage (démonstration / test local sans clé VAPID).
 */
(function () {
    'use strict';

    var SNOOZE_KEY = 'colobanes_client_notify_snooze_until';
    var SNOOZE_DAYS = 14;
    var SHOW_DELAY_MS = 3500;

    var box = document.getElementById('clientNotifyPrompt');
    if (!box) return;

    var demo = /[?&]notif_demo=1\b/.test(location.search);

    function variant(name) {
        box.querySelectorAll('[data-cnp-variant]').forEach(function (el) {
            el.hidden = el.getAttribute('data-cnp-variant') !== name;
        });
    }

    function show(name) {
        variant(name);
        box.hidden = false;
        requestAnimationFrame(function () { box.classList.add('is-open'); });
    }

    function hide() {
        box.classList.remove('is-open');
        setTimeout(function () { box.hidden = true; }, 250);
    }

    function snooze() {
        try {
            localStorage.setItem(SNOOZE_KEY, String(Date.now() + SNOOZE_DAYS * 864e5));
        } catch (e) { /* stockage indisponible */ }
        hide();
    }

    function isSnoozed() {
        try {
            return Number(localStorage.getItem(SNOOZE_KEY) || 0) > Date.now();
        } catch (e) {
            return false;
        }
    }

    function isIos() {
        var ua = navigator.userAgent || '';
        return /iPhone|iPad|iPod/i.test(ua) || (/Macintosh/i.test(ua) && navigator.maxTouchPoints > 1);
    }

    function isStandalone() {
        return window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    }

    function isNativeApp() {
        return document.documentElement.classList.contains('is-colobanes-native-app')
            || window.__COLOBANES_NATIVE_APP === true || !!window.flutter_inappwebview
            || /ColobanesApp/i.test(navigator.userAgent || '');
    }

    function pushSupported() {
        return window.isSecureContext && 'Notification' in window
            && 'serviceWorker' in navigator && 'PushManager' in window;
    }

    function decide() {
        /* L'application native gère ses notifications elle-même */
        if (isNativeApp()) return null;
        if (demo) return isIos() && !isStandalone() ? 'ios' : 'ask';
        if (isSnoozed()) return null;
        /* Sans clé VAPID, l'activation échouerait : on ne propose rien */
        if (!window.FIREBASE_VAPID_KEY) return null;
        /* iPhone dans Safari : push possible seulement depuis l'icône de l'écran d'accueil */
        if (isIos() && !isStandalone()) return 'ios';
        if (!pushSupported()) return null;
        if (Notification.permission !== 'default') return null;
        return 'ask';
    }

    document.getElementById('cnpClose').addEventListener('click', snooze);
    document.getElementById('cnpLater').addEventListener('click', snooze);
    document.getElementById('cnpIosOk').addEventListener('click', snooze);

    /* Fin de l'activation : firebase-notifications.js ajoute .notifications-enabled au bouton */
    var btn = document.getElementById('btn-enable-notifications');
    if (btn && 'MutationObserver' in window) {
        new MutationObserver(function () {
            if (btn.classList.contains('notifications-enabled')) {
                show('done');
                setTimeout(hide, 2600);
            } else if (btn.classList.contains('notifications-denied')) {
                snooze();
            }
        }).observe(btn, { attributes: true, attributeFilter: ['class'] });
    }

    window.addEventListener('load', function () {
        setTimeout(function () {
            var v = decide();
            if (v) show(v);
        }, demo ? 300 : SHOW_DELAY_MS);
    });
})();
