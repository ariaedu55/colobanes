<?php
/**
 * Retour vers la liste des boutiques après une action (activation, suppression…).
 *
 * Centralise la même logique que sb_boutiques_query_params dans index.php.
 */

require_once dirname(__DIR__, 2) . '/includes/marketplace_countries.php';

if (!function_exists('sb_boutiques_redirect_query')) {
    /**
     * @return array<string, mixed>
     */
    function sb_boutiques_redirect_query(array $overrides) {
        $countries_nav = marketplace_countries_nav_list();
        $default_pays = $countries_nav ? (string) array_key_first($countries_nav) : 'SN';
        $m = array_merge([
            'q' => '',
            'pays' => $default_pays,
            'statut' => 'actif',
            'cert' => 'non_certifie',
            'per' => 15,
            'p' => 1,
        ], $overrides);
        if (!marketplace_country_is_valid($m['pays'])) {
            $m['pays'] = $default_pays;
        }
        if ($m['statut'] !== 'actif' && $m['statut'] !== 'inactif') {
            $m['statut'] = 'actif';
        }
        if ($m['per'] < 5) {
            $m['per'] = 5;
        }
        if ($m['per'] > 100) {
            $m['per'] = 100;
        }
        if ($m['p'] < 1) {
            $m['p'] = 1;
        }
        $q = [];
        if ($m['q'] !== '') {
            $q['q'] = $m['q'];
        }
        $q['pays'] = $m['pays'];
        if ($m['statut'] === 'actif' || $m['statut'] === 'inactif') {
            $q['statut'] = $m['statut'];
        }
        if ($m['cert'] === 'certifie' || $m['cert'] === 'non_certifie') {
            $q['cert'] = $m['cert'];
        }
        if ((int) $m['per'] !== 15) {
            $q['per'] = (int) $m['per'];
        }
        if ((int) $m['p'] > 1) {
            $q['p'] = (int) $m['p'];
        }
        return $q;
    }
}

if (!function_exists('sb_boutiques_redirect_url')) {
    function sb_boutiques_redirect_url(array $overrides) {
        $q = sb_boutiques_redirect_query($overrides);
        return 'index.php' . ($q ? '?' . http_build_query($q) : '');
    }
}
