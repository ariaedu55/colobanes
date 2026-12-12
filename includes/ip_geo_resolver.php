<?php
/**
 * Détection du pays visiteur à partir de l'adresse IP (sans duplication par page).
 */

require_once __DIR__ . '/marketplace_countries.php';

function ip_geo_country_from_headers(): ?string
{
    $keys = [
        'HTTP_CF_IPCOUNTRY',
        'HTTP_X_APPENGINE_COUNTRY',
        'HTTP_CLOUDFRONT_VIEWER_COUNTRY',
        'GEOIP_COUNTRY_CODE',
    ];
    foreach ($keys as $key) {
        if (empty($_SERVER[$key])) {
            continue;
        }
        $code = strtoupper(trim((string) $_SERVER[$key]));
        if ($code === 'XX' || $code === 'T1') {
            continue;
        }
        if (marketplace_country_is_valid($code)) {
            return $code;
        }
    }
    return null;
}

/**
 * Détecte le pays fourni par l'infrastructure, ou utilise le pays par défaut.
 * La suggestion de catalogue ne nécessite aucun transfert d'adresse IP.
 */
function ip_geo_detect_country_code(): string
{
    return ip_geo_country_from_headers() ?? marketplace_country_default_code();
}
