<?php
/**
 * Activation d'un compte administrateur invité (lien reçu par e-mail).
 * GET : affiche l'invitation. POST (bouton) : active le compte et ouvre la session.
 * L'activation passe par un bouton : les antivirus de messagerie qui ouvrent les liens ne l'activent pas.
 */
require_once __DIR__ . '/includes/session_user.php';
require_once __DIR__ . '/includes/auth_redirect.php';
require_once __DIR__ . '/includes/site_csrf.php';
require_once __DIR__ . '/includes/app_base.php';
session_start_persistent();
require_once __DIR__ . '/conn/conn.php';
require_once __DIR__ . '/models/model_super_admin.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$jeton = trim((string) ($_POST['jeton'] ?? $_GET['jeton'] ?? ''));
$erreur = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!site_csrf_verify_post()) {
        $erreur = 'Session expirée. Rechargez la page et réessayez.';
    } else {
        $compte = super_admin_invitation_accepter($jeton);
        if ($compte) {
            auth_complete_super_admin_login($compte);
            auth_redirect_after_login(auth_super_admin_dashboard_url());
        }
        $erreur = 'Ce lien ne marche plus. Demandez une nouvelle invitation.';
    }
}

$inv = super_admin_invitation_valide($jeton);
$connexion_href = auth_choix_connexion_url(app_url('/super_admin/dashboard.php'));
require_once __DIR__ . '/includes/asset_version.php';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Activer mon compte - COLObanes</title>
    <link rel="stylesheet" href="/css/variables.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/auth-connexion.css<?php echo asset_version_query(); ?>">
    <link rel="stylesheet" href="/css/auth-login-v2.css<?php echo asset_version_query(); ?>">
    <?php require_once __DIR__ . '/includes/ui_font_awesome.php'; ?>
</head>
<body class="auth-page al-page">
    <div class="auth-hub-shell">
        <main class="al-wrap">
            <div class="al-card">
                <?php if ($inv): ?>
                <div class="al-head">
                    <h1 class="al-title">Bonjour <?php echo htmlspecialchars((string) $inv['invite_prenom'], ENT_QUOTES, 'UTF-8'); ?></h1>
                    <p class="al-sub">Vous êtes invité comme administrateur de COLObanes.</p>
                </div>

                <?php if ($erreur !== ''): ?>
                <div class="al-messages"><div class="error-message"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($erreur, ENT_QUOTES, 'UTF-8'); ?></div></div>
                <?php endif; ?>

                <div class="al-invite">
                    <p class="al-invite__ligne"><i class="fas fa-user" aria-hidden="true"></i>
                        <span><?php echo htmlspecialchars(trim($inv['invite_prenom'] . ' ' . $inv['invite_nom']), ENT_QUOTES, 'UTF-8'); ?></span></p>
                    <p class="al-invite__ligne"><i class="fas fa-envelope" aria-hidden="true"></i>
                        <span><?php echo htmlspecialchars((string) $inv['invite_email'], ENT_QUOTES, 'UTF-8'); ?></span></p>
                </div>

                <form method="post" class="al-form">
                    <?php echo site_csrf_field(); ?>
                    <input type="hidden" name="jeton" value="<?php echo htmlspecialchars($jeton, ENT_QUOTES, 'UTF-8'); ?>">
                    <button type="submit" class="al-submit">Activer mon compte</button>
                </form>
                <p class="al-hint al-hint--after">Pas de mot de passe : pour vous reconnecter plus tard, saisissez cette adresse e-mail sur la page de connexion, puis le code reçu par e-mail.</p>
                <?php else: ?>
                <div class="al-head">
                    <h1 class="al-title">Lien expiré</h1>
                    <p class="al-sub"><?php echo $erreur !== '' ? htmlspecialchars($erreur, ENT_QUOTES, 'UTF-8') : 'Ce lien d’invitation a déjà servi, a été retiré ou a expiré. Demandez-en un nouveau à un administrateur.'; ?></p>
                </div>
                <a class="al-submit al-submit--ghost" href="<?php echo htmlspecialchars($connexion_href, ENT_QUOTES, 'UTF-8'); ?>" style="text-decoration:none">Aller à la connexion</a>
                <?php endif; ?>
            </div>
        </main>
    </div>
</body>
</html>
