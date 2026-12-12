<?php
/**
 * Connexion et création de compte par e-mail, avec un code reçu par e-mail (sans mot de passe).
 * POST (formulaire) : action = envoyer | verifier, but = connexion | inscription_client | inscription_vendeur,
 *                     email, code (pour verifier), csrf_token, + champs de l'inscription (pour envoyer).
 * Réponse JSON : { success, message, redirect? }
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/session_user.php';
session_start_persistent();
require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/../includes/site_csrf.php';
require_once __DIR__ . '/../includes/auth_redirect.php';
require_once __DIR__ . '/../includes/firebase_auth_flow.php';
require_once __DIR__ . '/../services/auth_code_email.php';
require_once __DIR__ . '/../models/model_users.php';
require_once __DIR__ . '/../models/model_admin.php';
require_once __DIR__ . '/../models/model_super_admin.php';
require_once __DIR__ . '/../controllers/controller_users.php';
require_once __DIR__ . '/../controllers/controller_admin.php';

function auth_code_repondre(bool $ok, string $message, string $redirect = ''): void
{
    echo json_encode(array_filter(['success' => $ok, 'message' => $message, 'redirect' => $redirect], static fn ($v) => $v !== ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !site_csrf_verify_post()) {
    http_response_code(403);
    auth_code_repondre(false, 'Session expirée. Rechargez la page et réessayez.');
}

$action = (string) ($_POST['action'] ?? '');
$but = (string) ($_POST['but'] ?? '');
$email = auth_code_normaliser_email($_POST['email'] ?? '');
if (!in_array($but, auth_code_buts(), true) || !in_array($action, ['envoyer', 'verifier'], true)) {
    http_response_code(400);
    auth_code_repondre(false, 'Requête invalide.');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    auth_code_repondre(false, 'Saisissez une adresse e-mail valide.');
}

/** Compte qui se connecte avec cet e-mail : super admin, boutique, puis client. */
function auth_code_compte(string $email): ?array
{
    $sa = get_super_admin_by_email($email);
    if ($sa && ($sa['statut'] ?? '') === 'actif') {
        return ['type' => 'super_admin', 'row' => $sa];
    }
    $admin = get_admin_by_email($email);
    if ($admin && normalize_admin_role($admin['role'] ?? '') === 'vendeur') {
        return ['type' => 'vendeur', 'row' => $admin];
    }
    $user = get_user_by_email($email);
    if ($user) {
        return ['type' => 'client', 'row' => $user];
    }
    return null;
}

/** Champs de l'inscription gardés avec le code (jamais de mot de passe). */
function auth_code_champs_inscription(string $but): array
{
    $champs = ['prenom', 'nom', 'insc_geo_lat', 'insc_geo_lng', 'insc_geo_precision'];
    if ($but === 'inscription_vendeur') {
        $champs = array_merge($champs, ['boutique_nom', 'boutique_country', 'boutique_region', 'boutique_type_id', 'boutique_adresse']);
    }
    $out = [];
    foreach ($champs as $c) {
        $out[$c] = mb_substr(trim((string) ($_POST[$c] ?? '')), 0, 255, 'UTF-8');
    }
    return $out;
}

/* Chemin sûr, déjà complété avec la base du site */
$redirect_client = firebase_auth_safe_redirect((string) ($_POST['redirect'] ?? ''), '/index.php');

/* ---------- Envoi du code ---------- */
if ($action === 'envoyer') {
    if ($but === 'connexion') {
        if (!auth_code_compte($email)) {
            auth_code_repondre(false, 'Aucun compte n’utilise cette adresse e-mail. Créez un compte.');
        }
        $r = auth_code_envoyer($email, $but);
        auth_code_repondre($r['success'], $r['message']);
    }

    $donnees = auth_code_champs_inscription($but) + ['email' => $email];
    $controle = $but === 'inscription_client'
        ? process_user_inscription($donnees, 'email', true)
        : process_inscription_vendeur($donnees, 'email', true);
    if (empty($controle['success'])) {
        auth_code_repondre(false, str_ireplace(['<br>', '<br/>', '<br />'], "\n", (string) $controle['message']));
    }
    $r = auth_code_envoyer($email, $but, $donnees);
    auth_code_repondre($r['success'], $r['message']);
}

/* ---------- Vérification du code ---------- */
$v = auth_code_verifier($email, $but, (string) ($_POST['code'] ?? ''));
if (!$v['success']) {
    auth_code_repondre(false, $v['message']);
}

if ($but === 'connexion') {
    $compte = auth_code_compte($email);
    if (!$compte) {
        auth_code_repondre(false, 'Aucun compte n’utilise cette adresse e-mail.');
    }
    $row = $compte['row'];
    if ($compte['type'] === 'super_admin') {
        auth_complete_super_admin_login($row);
        auth_code_repondre(true, '', auth_super_admin_dashboard_url());
    }
    if ($compte['type'] === 'vendeur') {
        require_once __DIR__ . '/../models/model_vendeur_onboarding.php';
        if (!admin_statut_allows_admin_login($row)) {
            auth_code_repondre(false, 'Votre compte boutique est désactivé. Contactez la plateforme.');
        }
        update_admin_last_login((int) $row['id']);
        firebase_auth_set_admin_session($row);
        auth_code_repondre(true, '', app_url('/admin/dashboard.php'));
    }
    if (($row['statut'] ?? '') !== 'actif') {
        auth_code_repondre(false, 'Votre compte est désactivé. Contactez le support.');
    }
    firebase_auth_set_user_session($row);
    auth_code_repondre(true, '', $redirect_client);
}

/* Inscription : le code prouve que l'adresse est bien à la personne ; on crée le compte puis on connecte */
$donnees = $v['donnees'] + ['email' => $email];
if ($but === 'inscription_client') {
    $r = process_user_inscription($donnees, 'email');
    if (empty($r['success'])) {
        auth_code_repondre(false, (string) $r['message']);
    }
    $user = get_user_by_id((int) $r['user_id']);
    if ($user) {
        firebase_auth_set_user_session($user);
    }
    auth_code_repondre(true, '', $redirect_client);
}

$r = process_inscription_vendeur($donnees, 'email');
if (empty($r['success'])) {
    auth_code_repondre(false, str_ireplace(['<br>', '<br/>', '<br />'], "\n", (string) $r['message']));
}
$admin = get_admin_by_id((int) ($r['admin_id'] ?? 0));
if ($admin) {
    firebase_auth_set_admin_session($admin);
}
auth_code_repondre(true, '', app_url('/admin/dashboard.php'));
