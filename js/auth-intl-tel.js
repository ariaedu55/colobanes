/**
 * Indicatif téléphonique international (intl-tel-input) — pages auth.
 * Pays initial détecté via IP (meta auth-geo-country) ; liste modifiable par l'utilisateur.
 */
(function () {
  function getGeoCountryCode() {
    var meta = document.querySelector('meta[name="auth-geo-country"]');
    var code = meta ? String(meta.getAttribute('content') || '').trim().toLowerCase() : '';
    return /^[a-z]{2}$/.test(code) ? code : 'sn';
  }

  function getE164(iti) {
    try {
      if (
        typeof intlTelInput !== 'undefined' &&
        intlTelInput.utils &&
        typeof intlTelInput.utils.numberFormat !== 'undefined'
      ) {
        return iti.getNumber(intlTelInput.utils.numberFormat.E164);
      }
    } catch (e) {}
    try {
      return iti.getNumber();
    } catch (e2) {
      return '';
    }
  }

  /**
   * @param {string} inputId
   */
  function initAuthIntlTel(inputId) {
    var input = document.getElementById(inputId);
    if (!input || typeof window.intlTelInput === 'undefined') {
      return null;
    }

    var geoCountry = getGeoCountryCode();
    var preferred = [geoCountry, 'sn', 'ga', 'ci', 'fr', 'ml', 'tg', 'bf', 'ne', 'cm', 'bj'];
    var seen = {};
    preferred = preferred.filter(function (c) {
      if (seen[c]) return false;
      seen[c] = true;
      return true;
    });

    /* Pages de connexion / inscription : l'indicatif (+221…) s'affiche à côté du drapeau, hors du champ.
       On tape seulement « 77 123 45 67 » ; le numéro complet (+221…) est envoyé au serveur. */
    var indicatifSepare = !!(document.body && document.body.classList.contains('al-page'));
    var options = {
      initialCountry: geoCountry,
      preferredCountries: preferred,
      nationalMode: indicatifSepare,
      formatOnDisplay: true,
      strictMode: false
    };
    if (indicatifSepare) {
      options.separateDialCode = true;
      options.autoPlaceholder = 'aggressive';
      options.customPlaceholder = function (exemple, pays) {
        return pays && pays.iso2 === 'sn' ? '77 123 45 67' : exemple;
      };
    }
    var iti = window.intlTelInput(input, options);

    if (indicatifSepare) {
      /* Le texte commence juste après « drapeau + indicatif », quelle que soit sa longueur (+1, +221, +1268…) */
      var bloc = input.parentNode && input.parentNode.querySelector('.iti__country-container');
      var ajusterMarge = function () {
        if (bloc && bloc.offsetWidth) {
          input.style.setProperty('--iti-marge', (bloc.offsetWidth + 8) + 'px');
        }
      };
      ajusterMarge();
      /* L'indicatif change de largeur avec le pays (+1, +221, +355…) : on suit sa taille */
      if (bloc && typeof ResizeObserver !== 'undefined') {
        new ResizeObserver(ajusterMarge).observe(bloc);
      } else {
        input.addEventListener('countrychange', function () { setTimeout(ajusterMarge, 0); });
        window.addEventListener('load', ajusterMarge);
      }
    }

    var form = input.closest('form');
    if (form) {
      form.addEventListener('submit', function () {
        var n = getE164(iti);
        if (n) {
          input.value = n;
        }
      });
    }

    return iti;
  }

  window.initAuthIntlTel = initAuthIntlTel;
})();
