<?php
/**
 * Nettoyage de la page HTML avant envoi au navigateur.
 *
 * Retire de ce que l'on voit avec « Afficher le code source » / l'inspecteur :
 *  - les commentaires HTML (<!-- … -->), y compris le code mis en commentaire ;
 *  - dans les <script> et <style> intégrés : les commentaires sur des lignes entières
 *    (lignes qui commencent par // ou blocs qui commencent par /*).
 *
 * Ne touche jamais : les réponses qui ne sont pas du HTML (JSON, images, JS servi par PHP…),
 * le contenu de <pre> et <textarea>, les commentaires conditionnels <!--[if …]>.
 * Rien en ligne de commande.
 */

if (!function_exists('html_sortie_propre_filtrer')) {

    function html_sortie_propre_est_html(string $buffer): bool
    {
        foreach (headers_list() as $h) {
            if (stripos($h, 'content-type:') === 0) {
                return stripos($h, 'text/html') !== false;
            }
        }
        // Pas d'en-tête explicite : PHP enverra text/html ; on vérifie que ça ressemble à du HTML
        return preg_match('~^\s*<~', substr($buffer, 0, 200)) === 1;
    }

    function html_sortie_propre_code(string $code, bool $js): string
    {
        // Blocs /* … */ qui commencent en début de ligne
        $code = preg_replace('~^[ \t]*/\*(?!!)(?:(?!\*/)[\s\S])*\*/[ \t]*\r?\n~m', '', $code) ?? $code;
        if ($js) {
            // Lignes entièrement en commentaire « // … » (pas les URL : elles ne commencent pas une ligne)
            $code = preg_replace('~^[ \t]*//(?![#@]).*\r?\n~m', '', $code) ?? $code;
        }
        return $code;
    }

    function html_sortie_propre_filtrer(string $buffer, int $phase = 0): string
    {
        if ($buffer === '' || strlen($buffer) > 6 * 1024 * 1024 || !html_sortie_propre_est_html($buffer)) {
            return $buffer;
        }

        $parties = preg_split(
            '~(<script\b[^>]*>[\s\S]*?</script>|<style\b[^>]*>[\s\S]*?</style>|<pre\b[^>]*>[\s\S]*?</pre>|<textarea\b[^>]*>[\s\S]*?</textarea>)~i',
            $buffer,
            -1,
            PREG_SPLIT_DELIM_CAPTURE
        );
        if (!is_array($parties)) {
            return $buffer;
        }

        foreach ($parties as $i => $p) {
            if ($i % 2 === 0) {
                // HTML : commentaires retirés (sauf conditionnels IE)
                $p = preg_replace('~<!--(?!\[if|\s*<!\[endif)[\s\S]*?-->~', '', $p) ?? $p;
                // Lignes devenues vides
                $parties[$i] = preg_replace('~\n[ \t]*(?=\n)~', '', $p) ?? $p;
                continue;
            }
            if (stripos($p, '<script') === 0) {
                if (preg_match('~^<script\b[^>]*\btype\s*=\s*["\']?(application/(ld\+)?json|text/template|text/html)~i', $p)) {
                    continue;
                }
                $pos = strpos($p, '>') + 1;
                $fin = strripos($p, '</script>');
                $parties[$i] = substr($p, 0, $pos) . html_sortie_propre_code(substr($p, $pos, $fin - $pos), true) . substr($p, $fin);
            } elseif (stripos($p, '<style') === 0) {
                $pos = strpos($p, '>') + 1;
                $fin = strripos($p, '</style>');
                $parties[$i] = substr($p, 0, $pos) . html_sortie_propre_code(substr($p, $pos, $fin - $pos), false) . substr($p, $fin);
            }
        }

        return implode('', $parties);
    }
}

if (PHP_SAPI !== 'cli' && !defined('HTML_SORTIE_PROPRE_ACTIF')) {
    define('HTML_SORTIE_PROPRE_ACTIF', true);
    ob_start('html_sortie_propre_filtrer');
}
