<?php
/**
 * Carte « vente en gros » (prix dégressif par pièce) — accueil et page vente-en-gros.php.
 * Variables : $gp (produit), $g_mp_ref (suivi de provenance, défaut home_gros).
 */
if (!function_exists('vente_gros_paliers')) {
    require_once __DIR__ . '/../produit_vente_gros.php';
}
                        $gid = (int) $gp['id'];
                        $g_paliers = vente_gros_paliers($gp);
                        $g_min_prix = vente_gros_prix_min($gp);
                        $g_detail = vente_gros_prix_detail($gp);
                        $g_moq = vente_gros_quantite_min($gp);
                        $g_pct = ($g_detail > 0 && $g_min_prix !== null) ? (int) round(($g_detail - $g_min_prix) / $g_detail * 100) : 0;
                        $g_nom = (string) ($gp['nom'] ?? 'Produit');
$g_ref = isset($g_mp_ref) ? (string) $g_mp_ref : 'home_gros';
$g_href = app_url('/produit.php?id=' . $gid . '&mp_ref=' . rawurlencode($g_ref));
?>
                    <div class="cfab-host mp-gros-host">
                    <a class="mp-gros-card" href="<?php echo htmlspecialchars($g_href, ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="mp-gros-card__img">
                            <img src="<?php echo htmlspecialchars(upload_image_url($gp['image_principale'] ?? '', 'sm'), ENT_QUOTES, 'UTF-8'); ?>"
                                alt="<?php echo htmlspecialchars($g_nom, ENT_QUOTES, 'UTF-8'); ?>" loading="lazy"
                                onerror="this.onerror=null;this.src='<?php echo htmlspecialchars(app_url('/image/produit1.jpg'), ENT_QUOTES, 'UTF-8'); ?>'">
                            <?php if ($g_pct > 0): ?><span class="mp-gros-card__save">Jusqu’à -<?php echo $g_pct; ?> %</span><?php endif; ?>
                        </div>
                        <div class="mp-gros-card__body">
                            <p class="mp-gros-card__title"><?php echo htmlspecialchars($g_nom, ENT_QUOTES, 'UTF-8'); ?></p>
                            <p class="mp-gros-card__price">
                                <small>dès</small>
                                <strong><?php echo number_format((float) $g_min_prix, 0, ',', ' '); ?> FCFA</strong>
                                <small>/ pièce</small>
                            </p>
                            <ul class="mp-gros-card__tiers">
                                <?php foreach (array_slice($g_paliers, 0, 3) as $pl): ?>
                                    <li><span><?php echo (int) $pl['q']; ?>+</span> <?php echo number_format($pl['p'], 0, ',', ' '); ?></li>
                                <?php endforeach; ?>
                            </ul>
                            <p class="mp-gros-card__moq">
                                <i class="fas fa-box" aria-hidden="true"></i>
                                <?php echo $g_moq > 1 ? 'Min. ' . (int) $g_moq . ' pièces' : 'Dès 1 pièce'; ?>
                            </p>
                        </div>
                    </a>
                    <?php
                    $cfab_pid = $gid;
                    $cfab_nom = $g_nom;
                    $cfab_quantite = $g_moq;
                    require __DIR__ . '/cart_fab_form.php';
                    ?>
                    </div>
