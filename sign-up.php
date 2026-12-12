<?php
/**
 * Ancienne page d'inscription (modèle de démo inutilisé) : renvoie vers l'inscription COLObanes.
 */
require_once __DIR__ . '/includes/app_base.php';
header('Location: ' . app_url('/choix-inscription.php'), true, 301);
exit;
