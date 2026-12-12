<?php
/**
 * Supprime une boutique désactivée.
 *
 * - suppression définitive lorsque la boutique n'a aucun historique ;
 * - archivage (masquage + anonymisation) lorsqu'elle conserve des commandes
 *   ou des ventes de caisse, afin de ne pas casser l'historique.
 */
require_once __DIR__ . '/../includes/require_login.php';
require_once dirname(__DIR__, 2) . '/models/model_super_admin.php';
require_once __DIR__ . '/_redirect.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$retQ = [
    'q' => isset($_POST['return_q']) ? trim((string) $_POST['return_q']) : '',
    'pays' => isset($_POST['return_pays']) ? strtoupper(trim((string) $_POST['return_pays'])) : '',
    'statut' => isset($_POST['return_statut']) ? trim((string) $_POST['return_statut']) : '',
    'cert' => isset($_POST['return_cert']) ? trim((string) $_POST['return_cert']) : '',
    'per' => isset($_POST['return_per']) ? (int) $_POST['return_per'] : 15,
    'p' => isset($_POST['return_p']) ? (int) $_POST['return_p'] : 1,
];

$tok = $_POST['csrf_token'] ?? '';
if (!super_admin_csrf_valid($tok)) {
    $_SESSION['super_admin_flash_err'] = 'Jeton de sécurité invalide.';
    header('Location: ' . sb_boutiques_redirect_url($retQ));
    exit;
}

$vid = isset($_POST['vendeur_id']) ? (int) $_POST['vendeur_id'] : 0;
if ($vid <= 0) {
    $_SESSION['super_admin_flash_err'] = 'Boutique invalide.';
    header('Location: ' . sb_boutiques_redirect_url($retQ));
    exit;
}

$res = super_admin_supprimer_boutique($vid);
if (!empty($res['ok'])) {
    $label = trim((string) ($res['label'] ?? ''));
    if ($label === '') {
        $label = '#' . $vid;
    }
    $mode_label = ($res['mode'] ?? '') === 'hard'
        ? 'suppression définitive'
        : 'archivage (historique conservé)';
    super_admin_log_action(
        (int) $_SESSION['super_admin_id'],
        'boutique_supprimee',
        'vendeur',
        $vid,
        'Boutique : ' . $label . ' · ' . $mode_label
    );
    $_SESSION['super_admin_flash_ok'] = (string) ($res['message'] ?? 'Boutique supprimée.');
} else {
    $_SESSION['super_admin_flash_err'] = (string) ($res['message'] ?? 'Impossible de supprimer la boutique.');
}

header('Location: ' . sb_boutiques_redirect_url($retQ));
exit;
