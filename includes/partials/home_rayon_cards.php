<?php
/**
 * Accueil — grille de cartes par rayon (style grande place de marché).
 * Variable attendue : $mp_rayon_cards (voir includes/home_rayon_cards.php).
 */
if (empty($mp_rayon_cards)) {
    return;
}
if (!function_exists('upload_image_url')) {
    require_once __DIR__ . '/../image_optimizer.php';
}
$rc_fallback = app_url('/image/produit1.jpg');
?>
<?php $mp_rayons_titre = $mp_rayons_heading ?? 'Explorez nos rayons'; ?>
<section class="mp-rayons" id="mpRayons"<?php echo $mp_rayons_titre !== '' ? ' aria-labelledby="mp-rayons-heading"' : ' aria-label="Produits par rayon"'; ?>>
    <?php if ($mp_rayons_titre !== ''): ?>
    <h2 class="mp-rayons__heading" id="mp-rayons-heading"><?php echo htmlspecialchars($mp_rayons_titre, ENT_QUOTES, 'UTF-8'); ?></h2>
    <?php endif; ?>
    <div class="mp-rayons__grid">
        <?php $rc_offset = 0; require __DIR__ . '/home_rayon_card_items.php'; ?>
    </div>
    <?php if (!empty($mp_rayons_infinite)): ?>
    <div class="mp-rayons__more" id="mpRayonsMore" role="status" aria-label="Chargement de la suite"
        data-endpoint="<?php echo htmlspecialchars(app_url('/api/home_rayon_cards_html.php'), ENT_QUOTES, 'UTF-8'); ?>"
        data-seed="<?php echo (int) ($mp_rayons_seed ?? 1); ?>"
        data-offset="<?php echo count($mp_rayon_cards); ?>">
        <span></span><span></span><span></span>
    </div>
    <script>
    (function () {
        var more = document.getElementById('mpRayonsMore');
        var grid = more && more.parentNode.querySelector('.mp-rayons__grid');
        if (!grid || !('IntersectionObserver' in window)) { if (more) more.remove(); return; }
        var busy = false;
        function charger() {
            if (busy) return;
            busy = true;
            var url = more.dataset.endpoint + '?seed=' + more.dataset.seed + '&offset=' + more.dataset.offset;
            fetch(url, { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d && d.html) grid.insertAdjacentHTML('beforeend', d.html);
                    more.dataset.offset = d && d.next_offset ? d.next_offset : more.dataset.offset;
                    if (!d || d.done) { io.disconnect(); more.remove(); return; }
                    /* l'indicateur peut rester visible : on relance l'observation pour charger la suite */
                    io.unobserve(more); io.observe(more);
                })
                .catch(function () { io.disconnect(); more.remove(); })
                .finally(function () { busy = false; });
        }
        var io = new IntersectionObserver(function (e) { if (e[0].isIntersecting) charger(); }, { rootMargin: '600px 0px' });
        io.observe(more);
    })();
    </script>
    <?php endif; ?>
</section>
