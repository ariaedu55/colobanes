<?php
/**
 * Réglages simples du site (clé → valeur), modifiables par le super administrateur.
 * Table site_parametres créée au premier usage.
 */
require_once __DIR__ . '/../conn/conn.php';

if (!function_exists('site_param_tous')) {
    /** @return array<string, string> */
    function site_param_tous(bool $recharger = false): array
    {
        static $cache = null;
        if ($cache !== null && !$recharger) {
            return $cache;
        }
        require_once __DIR__ . '/schema_runtime_cache.php';
        global $db;
        $cache = [];
        try {
            if (!schema_runtime_module_ready('site_parametres')) {
                $db->exec("
                    CREATE TABLE IF NOT EXISTS site_parametres (
                        cle VARCHAR(60) NOT NULL PRIMARY KEY,
                        valeur TEXT NOT NULL,
                        modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
                schema_runtime_mark_module_ready('site_parametres');
            }
            foreach ($db->query("SELECT cle, valeur FROM site_parametres") as $r) {
                $cache[(string) $r['cle']] = (string) $r['valeur'];
            }
        } catch (PDOException $e) {
            error_log('[site_parametres] ' . $e->getMessage());
        }
        return $cache;
    }

    function site_param(string $cle, string $defaut = ''): string
    {
        $tous = site_param_tous();
        return array_key_exists($cle, $tous) ? $tous[$cle] : $defaut;
    }

    /** @param array<string, string> $valeurs */
    function site_param_enregistrer(array $valeurs): bool
    {
        global $db;
        site_param_tous();
        try {
            $st = $db->prepare("INSERT INTO site_parametres (cle, valeur) VALUES (:c, :v) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)");
            foreach ($valeurs as $c => $v) {
                $st->execute(['c' => (string) $c, 'v' => (string) $v]);
            }
            site_param_tous(true);
            return true;
        } catch (PDOException $e) {
            error_log('[site_parametres] enregistrement : ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('vendre_banniere_defauts')) {
    /** Textes par défaut de l'invitation « Vendez sur COLObanes ». */
    function vendre_banniere_defauts(): array
    {
        return [
            'carte_active' => '1',
            'bouton_haut_actif' => '1',
            'titre' => 'Vendez sur COLObanes',
            'texte' => 'Ouvrez votre boutique gratuitement, depuis n’importe quel pays',
            'bouton' => 'Créer',
            'bouton_haut' => 'Créer ma boutique',
        ];
    }

    /**
     * Réglages de l'invitation à ouvrir une boutique :
     * carte sur l'accueil (téléphone, tablette) et bouton de la barre du haut (ordinateur).
     */
    function vendre_banniere_config(): array
    {
        $out = [];
        foreach (vendre_banniere_defauts() as $k => $defaut) {
            $v = site_param('vendre_' . $k, $defaut);
            $out[$k] = ($v === '' && !in_array($k, ['carte_active', 'bouton_haut_actif'], true)) ? $defaut : $v;
        }
        $out['carte_active'] = $out['carte_active'] === '1';
        $out['bouton_haut_actif'] = $out['bouton_haut_actif'] === '1';
        return $out;
    }
}
