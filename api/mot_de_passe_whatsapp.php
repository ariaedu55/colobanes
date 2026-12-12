<?php
/**
 * Mot de passe oublié : numéro de téléphone → code reçu sur WhatsApp → nouveau mot de passe (6 chiffres).
 * POST : action = envoyer (telephone) | changer (code, pin, pin_confirm), csrf_token.
 * Réponse JSON : { success, message, numero?, redirect? }
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/session_user.php';
session_start_persistent();
require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/../includes/site_csrf.php';
require_once __DIR__ . '/../includes/app_base.php';
require_once __DIR__ . '/../services/auth_code_whatsapp.php';

function mdp_repondre(bool $ok, string $message, array $extra = []): void
{
    echo json_encode(['success' => $ok, 'message' => $message] + $extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !site_csrf_verify_post()) {
    http_response_code(403);
    mdp_repondre(false, 'Session expirée. Rechargez la page et réessayez.');
}

$action = (string) ($_POST['action'] ?? '');

if ($action === 'envoyer') {
    $numero = wa_numero((string) ($_POST['telephone'] ?? ''));
    if ($numero === '') {
        mdp_repondre(false, 'Numéro invalide : choisissez le pays puis saisissez le numéro.');
    }
    if (!wa_comptes_par_numero($numero)) {
        mdp_repondre(false, 'Aucun compte n’utilise ce numéro. Vérifiez le pays et le numéro, ou créez un compte.');
    }
    if (!wa_disponible()) {
        mdp_repondre(false, 'L’envoi par WhatsApp est momentanément indisponible. Réessayez plus tard ou écrivez à contact@colobanes.com.');
    }
    if (wa_numero_existe($numero) === false) {
        mdp_repondre(false, 'Ce numéro n’a pas de compte WhatsApp : le code ne peut pas lui être envoyé. Écrivez à contact@colobanes.com depuis ce numéro.');
    }
    /* Code lié au numéro (compte_id 0) : il prouve que la personne a bien ce WhatsApp */
    $r = wa_code_envoyer('mdp', 0, $numero, 'Votre code pour changer de mot de passe');
    if (!$r['success']) {
        mdp_repondre(false, $r['message']);
    }
    $_SESSION['mdp_reset_numero'] = $numero;
    mdp_repondre(true, $r['message'], ['numero' => wa_numero_affiche($numero)]);
}

if ($action === 'changer') {
    $numero = (string) ($_SESSION['mdp_reset_numero'] ?? '');
    if ($numero === '') {
        mdp_repondre(false, 'Demandez d’abord un code.');
    }
    $pin = (string) ($_POST['pin'] ?? '');
    $pin2 = (string) ($_POST['pin_confirm'] ?? '');
    if (!preg_match('/^\d{6}$/', $pin)) {
        mdp_repondre(false, 'Le nouveau mot de passe doit comporter exactement 6 chiffres.');
    }
    if ($pin !== $pin2) {
        mdp_repondre(false, 'Les deux saisies du mot de passe ne correspondent pas.');
    }
    $c = wa_code_controler('mdp', 0, $numero, (string) ($_POST['code'] ?? ''));
    if (!$c['success']) {
        mdp_repondre(false, $c['message']);
    }

    require_once __DIR__ . '/../includes/securite_mdp.php';
    $hash = securite_mdp_hash($pin);
    global $db;
    $comptes = wa_comptes_par_numero($numero);
    try {
        foreach ($comptes as $cpt) {
            $table = $cpt['type'] === 'vendeur' ? 'admin' : 'users';
            /* Le code reçu sur WhatsApp prouve aussi que le numéro est bien un WhatsApp */
            $db->prepare("UPDATE `$table` SET password = :p, whatsapp_verifie_le = NOW() WHERE id = :id")
                ->execute(['p' => $hash, 'id' => $cpt['id']]);
        }
    } catch (PDOException $e) {
        error_log('[mot_de_passe_whatsapp] ' . $e->getMessage());
        mdp_repondre(false, 'Service momentanément indisponible. Réessayez.');
    }
    unset($_SESSION['mdp_reset_numero']);
    $_SESSION['inscription_success'] = 'Mot de passe changé. Connectez-vous avec votre numéro et votre nouveau mot de passe.';
    mdp_repondre(true, '', ['redirect' => app_url('/choix-connexion.php')]);
}

http_response_code(400);
mdp_repondre(false, 'Requête invalide.');
