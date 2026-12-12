<?php
/**
 * Accueil — lot suivant de cartes par rayon (défilement infini sous les tuiles rayons).
 * GET offset, seed → JSON { html, next_offset, done }
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/api_rate_limit.php';
if (!api_rate_limit_check('home_rayon_cards_html', 90, 60)) {
    api_rate_limit_deny_json();
}

require_once __DIR__ . '/../includes/session_user.php';
session_start_persistent();
require_once __DIR__ . '/../includes/image_optimizer.php';
require_once __DIR__ . '/../includes/app_base.php';
require_once __DIR__ . '/../models/model_produits.php';
if (is_file(__DIR__ . '/../includes/marketplace_helpers.php')) {
    require_once __DIR__ . '/../includes/marketplace_helpers.php';
}
require_once __DIR__ . '/../includes/home_rayon_cards.php';

$lot = 8;
$offset = max(0, min(2000, (int) ($_GET['offset'] ?? 0)));
$seed = max(1, (int) ($_GET['seed'] ?? 1));

$mp_rayon_cards = home_rayon_cards($seed, $lot + 1, 4, $offset);
$done = count($mp_rayon_cards) <= $lot;
$mp_rayon_cards = array_slice($mp_rayon_cards, 0, $lot);

$html = '';
if ($mp_rayon_cards) {
    $rc_offset = $offset;
    $rc_fallback = app_url('/image/produit1.jpg');
    ob_start();
    require __DIR__ . '/../includes/partials/home_rayon_card_items.php';
    $html = ob_get_clean();
}

echo json_encode([
    'html' => $html,
    'next_offset' => $offset + count($mp_rayon_cards),
    'done' => $done,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
