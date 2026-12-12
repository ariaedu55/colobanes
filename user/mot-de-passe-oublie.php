<?php
require_once __DIR__ . '/../includes/app_base.php';
require_once __DIR__ . '/../includes/session_user.php';
/**
 * @deprecated Redirection vers le formulaire unifié (clients + boutiques).
 */
header('Location: ' . app_url('/mot-de-passe-oublie.php'), true, 302);
exit;
