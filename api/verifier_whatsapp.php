<?php
/**
 * Vérification du numéro WhatsApp juste après une connexion par numéro (page verifier-whatsapp.php).
 * POST : action = envoyer_actuel | envoyer_nouveau | verifier | plus_tard, csrf_token, telephone (nouveau), code.
 * Réponse JSON : { success, message, redirect?, changer? }
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/session_user.php';
session_start_persistent();
require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/../includes/site_csrf.php';
require_once __DIR__ . '/../includes/app_base.php';
require_once __DIR__ . '/../services/auth_code_whatsapp.php';

function wa_repondre(bool $ok, string $message, array $extra = []): void
{
    echo json_encode(['success' => $ok, 'message' => $message] + $extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !site_csrf_verify_post()) {
    http_response_code(403);
    wa_repondre(false, 'Session expirée. Rechargez la page et réessayez.');
}

$etat = $_SESSION['wa_verif'] ?? null;
$type = is_array($etat) ? (string) ($etat['type'] ?? '') : '';
$id = is_array($etat) ? (int) ($etat['id'] ?? 0) : 0;
/* Le compte vérifié est celui de la session ouverte, jamais un identifiant envoyé par le navigateur */
$connecte = ($type === 'client' && (int) ($_SESSION['user_id'] ?? 0) === $id)
    || ($type === 'vendeur' && (int) ($_SESSION['admin_id'] ?? 0) === $id);
if (!$connecte || $id <= 0) {
    wa_repondre(false, 'Votre session a expiré. Reconnectez-vous.', ['redirect' => app_url('/choix-connexion.php')]);
}
$suite = (string) ($etat['redirect'] ?? app_url('/index.php'));

$action = (string) ($_POST['action'] ?? '');

/* Envoi impossible (service arrêté) : on laisse continuer, on redemandera à la prochaine connexion */
if ($action === 'plus_tard') {
    if (wa_disponible() && empty($etat['echec'])) {
        wa_repondre(false, 'Confirmez votre numéro WhatsApp pour continuer.');
    }
    unset($_SESSION['wa_verif']);
    wa_repondre(true, '', ['redirect' => $suite]);
}

if ($action === 'envoyer_actuel' || $action === 'envoyer_nouveau') {
    if (!wa_disponible()) {
        $_SESSION['wa_verif']['echec'] = true;
        wa_repondre(false, 'La vérification WhatsApp est momentanément indisponible.', ['plus_tard' => true]);
    }
    if ($action === 'envoyer_actuel') {
        $compte = wa_compte($type, $id);
        $numero = $compte ? wa_numero((string) $compte['telephone']) : '';
        if ($numero === '') {
            wa_repondre(false, 'Indiquez votre numéro WhatsApp.', ['changer' => true]);
        }
    } else {
        $numero = wa_numero((string) ($_POST['telephone'] ?? ''));
        if ($numero === '') {
            wa_repondre(false, 'Numéro invalide : choisissez le pays puis saisissez le numéro.');
        }
        if (wa_numero_pris($type, $id, $numero)) {
            wa_repondre(false, 'Ce numéro est déjà utilisé par un autre compte.');
        }
    }
    $existe = wa_numero_existe($numero);
    if ($existe === false) {
        wa_repondre(false, 'Le ' . wa_numero_affiche($numero) . ' n’a pas de compte WhatsApp. Indiquez votre numéro WhatsApp.', ['changer' => true]);
    }
    $r = wa_code_envoyer($type, $id, $numero);
    if (!$r['success']) {
        $_SESSION['wa_verif']['echec'] = true;
        wa_repondre(false, $r['message'], ['plus_tard' => true]);
    }
    $_SESSION['wa_verif']['numero'] = $numero;
    wa_repondre(true, $r['message'], ['numero' => wa_numero_affiche($numero)]);
}

if ($action === 'verifier') {
    $numero = (string) ($etat['numero'] ?? '');
    if ($numero === '') {
        wa_repondre(false, 'Demandez d’abord un code.');
    }
    $r = wa_code_verifier($type, $id, $numero, (string) ($_POST['code'] ?? ''));
    if (!$r['success']) {
        wa_repondre(false, $r['message']);
    }
    unset($_SESSION['wa_verif']);
    wa_repondre(true, '', ['redirect' => $suite]);
}

http_response_code(400);
wa_repondre(false, 'Requête invalide.');
