<?php
/**
 * Bouton « Contacter sur WhatsApp » d'une annonce plateforme.
 * Le numéro n'apparaît jamais sur le site : cette page vérifie que la personne connectée est destinataire
 * de l'annonce (client ou vendeur), puis redirige vers WhatsApp avec un message prérempli.
 */
require_once __DIR__ . '/includes/session_user.php';
session_start_persistent();
require_once __DIR__ . '/models/model_annonces.php';
require_once __DIR__ . '/includes/app_base.php';

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$annonce = $id > 0 ? annonce_get_by_id($id) : false;
$audience = is_array($annonce) ? (string) ($annonce['audience'] ?? 'client') : 'client';

$uid = (int) ($_SESSION['user_id'] ?? 0);
$admin_id = (int) ($_SESSION['admin_id'] ?? 0);
$super_admin_id = (int) ($_SESSION['super_admin_id'] ?? 0);
$retour = $audience === 'vendeur' ? '/admin/annonces.php' : '/user/annonces.php';

if (!is_array($annonce) || !annonce_a_whatsapp($annonce)) {
    header('Location: ' . app_url($retour), true, 302);
    exit;
}

$destinataire = $super_admin_id > 0
    || ($audience === 'vendeur' && $admin_id > 0)
    || ($audience !== 'vendeur' && $uid > 0);
if (!$destinataire) {
    header('Location: ' . app_url('/choix-connexion.php?redirect=' . rawurlencode('/annonce-whatsapp.php?id=' . $id)), true, 302);
    exit;
}

/* Ouvrir WhatsApp vaut lecture de l'annonce */
if ($audience === 'vendeur' && $admin_id > 0) {
    annonce_mark_read_vendeur($id, $admin_id);
} elseif ($audience !== 'vendeur' && $uid > 0) {
    annonce_mark_read_client($id, $uid);
}

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('Location: ' . annonce_whatsapp_lien($annonce), true, 302);
exit;
