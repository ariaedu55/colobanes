<?php
/**
 * Pages de liste (Nouveautés, Top ventes, Plus consultés, Promo) : la grille .lp-grid--une-ligne
 * n'affiche qu'une ligne de cartes produits, quel que soit le nombre de colonnes de l'écran.
 * À inclure une fois, après la grille.
 */
if (defined('LP_UNE_LIGNE')) {
    return;
}
define('LP_UNE_LIGNE', true);
?>
<style>
    .lp-grid--une-ligne > .lp-item[hidden] { display: none !important; }
    .lp-page .mp-rayons { margin-top: 22px; padding: 0; }
    .lp-back { margin: 0 0 14px; }
    .lp-back a { display: inline-flex; align-items: center; gap: 8px; font-weight: 600; color: #1d4ed8; text-decoration: none; }
    .mp-rayon-card__price:has(em) { display: flex; flex-wrap: wrap; align-items: center; gap: 2px 6px; }
    .mp-rayon-card__price s { color: #98a2b3; font-weight: 500; font-size: .85em; }
    .mp-rayon-card__price em { font-style: normal; font-size: .8em; font-weight: 800; color: #fff; background: #e5484d; border-radius: 6px; padding: 1px 5px; }
</style>
<script>
(function () {
    function uneLigne() {
        document.querySelectorAll('.lp-grid--une-ligne').forEach(function (g) {
            var items = g.querySelectorAll(':scope > .lp-item');
            items.forEach(function (it) { it.hidden = false; });
            var cols = getComputedStyle(g).gridTemplateColumns.split(' ').filter(Boolean).length || 1;
            items.forEach(function (it, i) { it.hidden = i >= cols; });
        });
    }
    uneLigne();
    var t;
    window.addEventListener('resize', function () { clearTimeout(t); t = setTimeout(uneLigne, 120); });
})();
</script>
