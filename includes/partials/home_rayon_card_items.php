<?php
/**
 * Cartes rayon seules (sans la section) — utilisé par la page et par api/home_rayon_cards_html.php.
 * Variables : $mp_rayon_cards, $rc_offset (index de départ, pour alterner les teintes), $rc_fallback.
 */
$rc_offset = (int) ($rc_offset ?? 0);
$rc_mp_ref = isset($rc_mp_ref) ? (string) $rc_mp_ref : 'home_rayon';
?>
        <?php foreach ($mp_rayon_cards as $rc_i => $rc): ?>
        <?php $rc_href = app_url($rc['href']); ?>
        <article class="mp-rayon-card mp-rayon-card--t<?php echo ($rc_offset + $rc_i) % 6; ?>">
            <a class="mp-rayon-card__head" href="<?php echo htmlspecialchars($rc_href, ENT_QUOTES, 'UTF-8'); ?>">
                <h3><?php echo htmlspecialchars($rc['nom'], ENT_QUOTES, 'UTF-8'); ?></h3>
                <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
            </a>
            <ul class="mp-rayon-card__items" role="list">
                <?php foreach ($rc['produits'] as $rp): ?>
                <?php
                $rp_prix = (!empty($rp['prix_promotion']) && $rp['prix_promotion'] < $rp['prix']) ? $rp['prix_promotion'] : $rp['prix'];
                $rp_href = app_url('/produit.php?id=' . (int) $rp['id'] . '&mp_ref=' . rawurlencode($rc_mp_ref));
                ?>
                <li>
                    <a href="<?php echo htmlspecialchars($rp_href, ENT_QUOTES, 'UTF-8'); ?>">
                        <span class="mp-rayon-card__img">
                            <img src="<?php echo htmlspecialchars(upload_image_url($rp['image_principale'], 'sm'), ENT_QUOTES, 'UTF-8'); ?>"
                                alt="<?php echo htmlspecialchars($rp['nom'], ENT_QUOTES, 'UTF-8'); ?>"
                                loading="lazy" decoding="async"
                                onerror="this.onerror=null;this.src='<?php echo htmlspecialchars($rc_fallback, ENT_QUOTES, 'UTF-8'); ?>'">
                        </span>
                        <span class="mp-rayon-card__name"><?php echo htmlspecialchars($rp['nom'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="mp-rayon-card__price"><?php echo number_format((float) $rp_prix, 0, ',', ' '); ?> FCFA<?php
                        if (!empty($rc_show_remise) && $rp_prix < (float) $rp['prix'] && (float) $rp['prix'] > 0):
                            $rp_pct = (int) round((1 - $rp_prix / (float) $rp['prix']) * 100); ?>
                            <s><?php echo number_format((float) $rp['prix'], 0, ',', ' '); ?></s><em>-<?php echo $rp_pct; ?> %</em><?php endif; ?></span>
                    </a>
                </li>
                <?php endforeach; ?>
            </ul>
            <a class="mp-rayon-card__more" href="<?php echo htmlspecialchars($rc_href, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($rc_more_label ?? 'Voir tout le rayon', ENT_QUOTES, 'UTF-8'); ?></a>
        </article>
        <?php endforeach; ?>
