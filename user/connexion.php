<?php
/**
 * Ancienne adresse de connexion : renvoie vers la page de connexion unique (choix-connexion.php).
 */

require_once __DIR__ . '/../includes/session_user.php';
require_once __DIR__ . '/../includes/auth_redirect.php';
/* App relancée sur cette page gardée en mémoire : retour à l'accueil */
auth_app_relance_vers_accueil();
session_start_persistent();

// Redirection après connexion (page demandée ou index)
$redirect_after = isset($_POST['redirect']) ? trim($_POST['redirect']) : (isset($_GET['redirect']) ? trim($_GET['redirect']) : '');
if ($redirect_after && $redirect_after[0] !== '/') {
    $redirect_after = '/' . $redirect_after;
}
$redirect_url = (!empty($redirect_after) && strpos($redirect_after, '//') === false && !preg_match('/[\\\\\x00-\x1F\x7F]/', (string) $redirect_after)) ? $redirect_after : '/index.php';

if (!empty($_SESSION['super_admin_id'])) {
    header('Location: ' . auth_super_admin_dashboard_url());
    exit;
}

// Vendeur déjà connecté → tableau de bord boutique
if (auth_session_is_vendeur()) {
    header('Location: ' . auth_vendeur_dashboard_url());
    exit;
}

// Si l'utilisateur est déjà connecté, rediriger
if (!empty($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0) {
    header('Location: ' . $redirect_url);
    exit;
}

/* Ancienne page de connexion (avec e-mail) : tout passe désormais par choix-connexion.php */
header('Location: ' . auth_choix_connexion_url($redirect_after), true, 302);
exit;
