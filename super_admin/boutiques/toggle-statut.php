<?php
/**
 * Active / désactive l'accès boutique (compte vendeur)
 */
require_once __DIR__ . '/../includes/require_login.php';
require_once dirname(__DIR__, 2) . '/models/model_super_admin.php';
require_once dirname(__DIR__, 2) . '/controllers/controller_super_admin.php';
require_once dirname(__DIR__, 2) . '/includes/marketplace_countries.php';
require_once __DIR__ . '/_redirect.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$tok = $_POST['csrf_token'] ?? '';
if (!super_admin_csrf_valid($tok)) {
    $_SESSION['super_admin_flash_err'] = 'Jeton de sécurité invalide.';
    header('Location: index.php');
    exit;
}

$vid = isset($_POST['vendeur_id']) ? (int) $_POST['vendeur_id'] : 0;
$statut = isset($_POST['nouveau_statut']) ? (string) $_POST['nouveau_statut'] : '';

if ($vid <= 0 || !in_array($statut, ['actif', 'inactif'], true)) {
    $_SESSION['super_admin_flash_err'] = 'Données invalides.';
    header('Location: index.php');
    exit;
}

if (super_admin_set_vendeur_statut($vid, $statut)) {
    $detail = super_admin_get_boutique_stats($vid);
    $label = $detail ? ($detail['boutique_nom'] ?: $detail['nom']) : '#' . $vid;
    super_admin_log_action(
        (int) $_SESSION['super_admin_id'],
        $statut === 'actif' ? 'boutique_activée' : 'boutique_désactivée',
        'boutique',
        $vid,
        'Boutique : ' . $label
    );
    $_SESSION['super_admin_flash_ok'] = $statut === 'actif'
        ? 'La boutique a été réactivée.'
        : 'La boutique a été désactivée (connexion vendeur bloquée).';
} else {
    $_SESSION['super_admin_flash_err'] = 'Impossible de modifier le statut.';
}

$retQ = [
    'q' => isset($_POST['return_q']) ? trim((string) $_POST['return_q']) : '',
    'pays' => isset($_POST['return_pays']) ? strtoupper(trim((string) $_POST['return_pays'])) : '',
    'statut' => isset($_POST['return_statut']) ? trim((string) $_POST['return_statut']) : '',
    'cert' => isset($_POST['return_cert']) ? trim((string) $_POST['return_cert']) : '',
    'per' => isset($_POST['return_per']) ? (int) $_POST['return_per'] : 15,
    'p' => isset($_POST['return_p']) ? (int) $_POST['return_p'] : 1,
];

$qs = sb_boutiques_redirect_query($retQ);
header('Location: index.php' . ($qs ? '?' . http_build_query($qs) : ''));
exit;
