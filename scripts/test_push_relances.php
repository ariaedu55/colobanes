<?php
/**
 * Test complet des notifications push qui font revenir les gens sur COLObanes
 * (campagnes nouveautés / dons / conseils vendeurs, relances « reviens sur l'app »,
 * relances panier / favoris / inactivité — ces dernières partent en push ET par e-mail).
 *
 *   php scripts/test_push_relances.php                     contrôle + aperçu, rien n'est envoyé
 *   php scripts/test_push_relances.php --envoyer --user=12   envoie 1 push de test aux appareils du client 12
 *   php scripts/test_push_relances.php --envoyer --admin=3   envoie 1 push de test aux appareils du vendeur 3
 *
 * Le push de test n'est pas enregistré comme une campagne : il ne bloque pas les vraies relances.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/require_cli_only.php';
require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/../services/firebase_push.php';
require_once __DIR__ . '/../models/model_fcm.php';
require_once __DIR__ . '/../services/push_campagnes.php';

$args = array_slice($argv, 1);
$opt = static function (string $nom) use ($args): ?string {
    foreach ($args as $a) {
        if (strpos($a, "--$nom=") === 0) {
            return substr($a, strlen($nom) + 3);
        }
    }
    return null;
};
$envoyer = in_array('--envoyer', $args, true);
$user_id = (int) ($opt('user') ?? 0);
$admin_id = (int) ($opt('admin') ?? 0);

$problemes = 0;
$ok = static function (bool $cond, string $txt, string $aide = '') use (&$problemes): bool {
    echo ($cond ? '  [OK]   ' : '  [!!]   ') . $txt . "\n";
    if (!$cond) {
        $problemes++;
        if ($aide !== '') {
            echo "         → $aide\n";
        }
    }
    return $cond;
};
$titre = static function (string $t): void {
    echo "\n== $t " . str_repeat('=', max(3, 60 - strlen($t))) . "\n";
};

echo "Test des notifications push COLObanes — " . date('Y-m-d H:i:s') . "\n";

/* 1. Configuration ------------------------------------------------------- */
$titre('1. Configuration Firebase');
$srv = _firebase_get_config();
$cred = (string) ($srv['credentials_path'] ?? '');
$web = is_file(__DIR__ . '/../config/firebase_config.php') ? (require __DIR__ . '/../config/firebase_config.php') : [];
$vapid = trim((string) ($web['vapidKey'] ?? '')) ?: trim((string) getenv('FIREBASE_VAPID_KEY'));
$web_project = (string) ($web['projectId'] ?? '');

$cred_ok = $ok(is_file($cred), 'Fichier compte de service : ' . basename($cred),
    'Console Firebase → Paramètres du projet → Comptes de service → Générer une clé privée, puis placer le fichier à : ' . $cred);
$cred_project = '';
if ($cred_ok) {
    $j = json_decode((string) file_get_contents($cred), true);
    $cred_project = (string) ($j['project_id'] ?? '');
    $ok($cred_project !== '' && !empty($j['private_key']), 'Compte de service lisible (projet ' . ($cred_project ?: '?') . ')',
        'Le fichier n\'est pas une clé de compte de service valide.');
    $ok($web_project === '' || $cred_project === $web_project, 'Même projet côté site (' . $web_project . ') et côté serveur',
        'Le compte de service doit venir du même projet Firebase que config/firebase_config.php.');
}
$ok($vapid !== '', 'Clé VAPID (navigateurs / PWA)',
    'Console Firebase → Cloud Messaging → Certificats Web Push → Générer une paire de clés ; coller la clé publique dans config/firebase_config.php (vapidKey) ou la variable FIREBASE_VAPID_KEY.');
if ($cred_ok) {
    $jeton = firebase_get_access_token($cred);
    $ok(is_string($jeton) && $jeton !== '', 'Connexion à Google (jeton d\'accès FCM obtenu)',
        'Vérifier l\'heure du serveur, l\'accès Internet sortant et que la clé n\'a pas été révoquée.');
}

/* 2. Appareils ------------------------------------------------------------ */
$titre('2. Appareils inscrits aux notifications');
global $db;
$cfg = push_campagnes_config();
$actif_j = (int) $cfg['appareil_actif_jours'];
try {
    $st = $db->query("SELECT type, COUNT(*) total,
        SUM(COALESCE(last_seen_at, date_creation) >= NOW() - INTERVAL $actif_j DAY) actifs
        FROM fcm_tokens WHERE token <> '' GROUP BY type");
    $par_type = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $par_type[$r['type']] = $r;
    }
} catch (Throwable $e) {
    $par_type = [];
    echo "  Lecture impossible : " . $e->getMessage() . "\n";
}
foreach (['user' => 'Clients', 'admin' => 'Vendeurs'] as $t => $lib) {
    $r = $par_type[$t] ?? ['total' => 0, 'actifs' => 0];
    printf("  %-9s %4d appareil(s), dont %d vu(s) ces %d derniers jours\n", $lib, $r['total'], $r['actifs'], $actif_j);
}
$ok(((int) ($par_type['user']['actifs'] ?? 0)) > 0, 'Au moins un client peut recevoir les relances',
    'Aucun client n\'a encore accepté les notifications : se connecter sur le site (ou la PWA) et toucher « Activer les notifications ».');

/* 3. Aperçu --------------------------------------------------------------- */
$titre('3. Ce qui partirait maintenant (aperçu, rien n\'est envoyé)');
echo "  (plages horaires ignorées pour l'aperçu ; en vrai : 10h–13h et 17h–21h, 1 push max par appareil et par jour)\n";
$c = push_campagnes_run(true, true);
$exemples = [];
foreach ((array) ($c['apercu'] ?? []) as $a) {
    $exemples[$a['campagne']] = $exemples[$a['campagne']] ?? $a;
}
if (empty($c['ok'])) {
    $ok(false, 'Campagnes : ' . (string) ($c['reason'] ?? 'erreur'));
} elseif (!$exemples) {
    echo "  Campagnes : rien à envoyer pour l'instant (délais entre deux envois, ou pas assez de contenu).\n";
} else {
    foreach ($exemples as $camp => $a) {
        $n = count(array_filter((array) $c['apercu'], static fn ($x) => $x['campagne'] === $camp));
        printf("  • %-22s %3d appareil(s) — « %s »\n      %s  →  %s\n", $camp, $n, $a['titre'], $a['texte'], $a['lien']);
    }
}
if (function_exists('reengagement_run')) {
    $r = reengagement_run(true, true);
    printf("  • %-22s %3d appareil(s) inactif(s) depuis 3 jours ou plus\n", 'reviens sur l\'app', (int) ($r['targets'] ?? 0));
}
echo "  Relances panier / favoris / inactivité : envoyées par services/notification_worker.php en push + e-mail.\n";

/* 4. Envoi réel ----------------------------------------------------------- */
$titre('4. Push de test');
if (!$envoyer) {
    echo "  Non envoyé. Pour recevoir un vrai push : --envoyer --user=ID (client) ou --envoyer --admin=ID (vendeur).\n";
} elseif ($user_id <= 0 && $admin_id <= 0) {
    $ok(false, 'Destinataire manquant', 'Ajouter --user=ID ou --admin=ID.');
} else {
    $tokens = $user_id > 0 ? get_fcm_tokens_by_user($user_id) : get_fcm_tokens_by_admin($admin_id);
    $qui = $user_id > 0 ? "client #$user_id" : "vendeur #$admin_id";
    if ($ok(!empty($tokens), count($tokens) . " appareil(s) trouvé(s) pour le $qui",
        'Ce compte n\'a activé les notifications sur aucun appareil.')) {
        $res = firebase_send_notification(
            $tokens,
            'Test COLObanes 🔔',
            'Les notifications fonctionnent : touchez pour voir les nouveautés.',
            ['type' => 'test', 'link' => '/nouveautes.php']
        );
        $ok((int) ($res['success'] ?? 0) > 0,
            'Envoyé : ' . (int) ($res['success'] ?? 0) . ' réussi(s), ' . (int) ($res['failed'] ?? 0) . ' échec(s)',
            'Erreurs FCM : ' . implode(' | ', array_slice((array) ($res['errors'] ?? []), 0, 3)));
    }
}

echo "\n" . ($problemes === 0 ? 'Tout est prêt.' : "$problemes point(s) à corriger (voir [!!] ci-dessus).") . "\n";
exit($problemes === 0 ? 0 : 1);
