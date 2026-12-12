<?php
/**
 * Bouton panier rond accroché au coin bas droit de la photo d'une carte produit.
 * Le conteneur de la carte porte la classe « cfab-host » (styles : css/product-cards.css).
 *
 * Variables : $cfab_pid (int), $cfab_nom (string), $cfab_quantite (int, défaut 1),
 *             $cfab_return_url (string, défaut page courante).
 */
if (empty($cfab_pid) || (int) $cfab_pid <= 0) {
    return;
}
if (!function_exists('app_url')) {
    require_once __DIR__ . '/../app_base.php';
}
if (!function_exists('site_add_to_panier_hidden_fields')) {
    require_once __DIR__ . '/../site_csrf.php';
}
$cfab_q = max(1, (int) ($cfab_quantite ?? 1));
$cfab_ret = isset($cfab_return_url) && (string) $cfab_return_url !== ''
    ? (string) $cfab_return_url
    : (string) ($_SERVER['REQUEST_URI'] ?? '/index.php');
$cfab_label = 'Ajouter ' . trim((string) ($cfab_nom ?? 'ce produit')) . ' au panier';
?>
<form method="POST" action="<?php echo htmlspecialchars(app_url('/add-to-panier.php'), ENT_QUOTES, 'UTF-8'); ?>" class="cfab-form">
    <?php site_add_to_panier_hidden_fields(); ?>
    <input type="hidden" name="produit_id" value="<?php echo (int) $cfab_pid; ?>">
    <input type="hidden" name="quantite" value="<?php echo $cfab_q; ?>">
    <input type="hidden" name="return_url" value="<?php echo htmlspecialchars($cfab_ret, ENT_QUOTES, 'UTF-8'); ?>">
    <button type="submit" class="cfab" aria-label="<?php echo htmlspecialchars($cfab_label, ENT_QUOTES, 'UTF-8'); ?>" title="Ajouter au panier">
        <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i>
    </button>
</form>
<?php
unset($cfab_pid, $cfab_nom, $cfab_quantite, $cfab_return_url, $cfab_q, $cfab_ret, $cfab_label);
