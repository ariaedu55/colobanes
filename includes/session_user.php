<?php
/* Filet de sécurité : jamais de page blanche en cas d'erreur (voir includes/erreurs_gracieuses.php) */
require_once __DIR__ . '/erreurs_gracieuses.php';
/* Protection : maintenance 503, limitation de débit, pièges à robots, Turnstile (voir includes/protection_site.php) */
require_once __DIR__ . '/protection_site.php';
protection_appliquer();
/**
 * Sessions persistantes (client + admin).
 * Stockage principal : MySQL (table php_sessions).
 * Secours : fichiers hors Webuzo (/home/colobanes/tmp/sessions ou tmp/sessions).
 *
 * Inclure AVANT session_start(), ou utiliser session_start_persistent().
 */

require_once __DIR__ . '/app_base.php';
app_base_start_output_buffer();

require_once __DIR__ . '/session_mysql_handler.php';

if (!function_exists('session_persistent_lifetime')) {
    function session_persistent_lifetime(): int
    {
        // 30 jours — renouvelé à chaque visite connectée.
        return 30 * 24 * 3600;
    }
}

if (!function_exists('session_request_is_https')) {
    function session_request_is_https(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])
            && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
            return true;
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_SSL'])
            && strtolower((string) $_SERVER['HTTP_X_FORWARDED_SSL']) === 'on') {
            return true;
        }

        return isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443;
    }
}

if (!function_exists('session_configure_persistent')) {
    /**
     * À appeler avant le premier session_start() de la requête.
     */
    function session_configure_persistent(): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            return;
        }

        $lifetime = session_persistent_lifetime();

        // MySQL d'abord ; sinon fichiers hors dossier Webuzo.
        $using_mysql = false;
        if (function_exists('php_session_mysql_register')) {
            $using_mysql = php_session_mysql_register();
        }

        if (!$using_mysql) {
            $save_path = php_session_files_fallback_path();
            ini_set('session.save_handler', 'files');
            ini_set('session.save_path', $save_path);
        }

        session_set_cookie_params([
            'lifetime' => $lifetime,
            'path' => '/',
            'domain' => '',
            'secure' => session_request_is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        ini_set('session.gc_maxlifetime', (string) $lifetime);
        ini_set('session.cookie_lifetime', (string) $lifetime);
        // GC léger pour purger les vieilles lignes php_sessions / fichiers.
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
    }
}

if (!function_exists('session_refresh_persistent_cookie')) {
    /**
     * Prolonge le cookie de session (évite déconnexion à la fermeture du navigateur / WebView).
     */
    function session_refresh_persistent_cookie(): void
    {
        /* Une seule fois par page et par identifiant (une régénération le renvoie) ; après le début
           de l'affichage, un cookie ne peut plus partir (« headers already sent ») : celui du haut de page suffit */
        static $deja_envoye = null;
        if (session_status() !== PHP_SESSION_ACTIVE || headers_sent() || $deja_envoye === session_id()) {
            return;
        }
        $deja_envoye = session_id();

        $lifetime = session_persistent_lifetime();
        $params = session_get_cookie_params();
        $expires = time() + $lifetime;

        setcookie(session_name(), session_id(), [
            'expires' => $expires,
            'path' => $params['path'] !== '' ? $params['path'] : '/',
            'domain' => $params['domain'] ?? '',
            'secure' => (bool) ($params['secure'] ?? session_request_is_https()),
            'httponly' => (bool) ($params['httponly'] ?? true),
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
}

if (!function_exists('session_touch_persistent_if_authenticated')) {
    function session_touch_persistent_if_authenticated(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        $has_user = !empty($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0;
        $has_admin = !empty($_SESSION['admin_id']) && (int) $_SESSION['admin_id'] > 0;
        $has_super = !empty($_SESSION['super_admin_id']) && (int) $_SESSION['super_admin_id'] > 0;

        if ($has_user || $has_admin || $has_super) {
            session_refresh_persistent_cookie();
        }
    }
}

if (!function_exists('session_regenerate_persistent')) {
    function session_regenerate_persistent(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        session_regenerate_id(true);
        session_refresh_persistent_cookie();
    }
}

if (!function_exists('client_session_clear_user')) {
    function client_session_clear_user(): void
    {
        foreach ([
            'user_id', 'user_nom', 'user_prenom', 'user_email', 'user_telephone',
            'user_statut', 'user_password_fp', 'user_revalidated_at',
        ] as $key) {
            unset($_SESSION[$key]);
        }
    }
}

if (!function_exists('client_session_revalidate')) {
    /**
     * Relit users.statut et l'empreinte du mot de passe au plus une fois par minute.
     * Une désactivation ou un changement/reset de mot de passe coupe donc la session
     * cliente sans devoir supprimer les lignes php_sessions.
     */
    function client_session_revalidate(): void
    {
        $user_id = (int) ($_SESSION['user_id'] ?? 0);
        if ($user_id <= 0 || session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        $last = (int) ($_SESSION['user_revalidated_at'] ?? 0);
        $now = time();
        if ($last > 0 && ($now - $last) < 60) {
            return;
        }

        $db = function_exists('php_session_mysql_db') ? php_session_mysql_db() : null;
        if (!$db) {
            return;
        }

        try {
            $stmt = $db->prepare('SELECT id, statut, password FROM users WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $user_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('[client_session_revalidate] ' . $e->getMessage());
            return;
        }

        if (!$user || ($user['statut'] ?? '') !== 'actif') {
            client_session_clear_user();
            return;
        }

        $fp = hash('sha256', (string) ($user['password'] ?? ''));
        if (!empty($_SESSION['user_password_fp']) && !hash_equals((string) $_SESSION['user_password_fp'], $fp)) {
            client_session_clear_user();
            return;
        }

        if (empty($_SESSION['user_password_fp'])) {
            $_SESSION['user_password_fp'] = $fp;
        }
        $_SESSION['user_statut'] = 'actif';
        $_SESSION['user_revalidated_at'] = $now;
    }
}

if (!function_exists('session_start_persistent')) {
    function session_start_persistent(): bool
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_touch_persistent_if_authenticated();
            client_session_revalidate();
            if (!function_exists('client_tracking_bootstrap')) {
                require_once __DIR__ . '/client_tracking.php';
            }
            client_tracking_bootstrap();
            return true;
        }

        /* La page a déjà commencé à s'afficher : PHP refuserait d'ouvrir la session (et l'écrirait 10 fois au journal) */
        if (headers_sent()) {
            return false;
        }

        session_configure_persistent();
        $started = session_start();
        if ($started) {
            session_touch_persistent_if_authenticated();
            client_session_revalidate();
            if (!function_exists('client_tracking_bootstrap')) {
                require_once __DIR__ . '/client_tracking.php';
            }
            client_tracking_bootstrap();
        }

        return $started;
    }
}

if (!function_exists('session_storage_backend')) {
    /**
     * Pour diagnostic : mysql | files
     */
    function session_storage_backend(): string
    {
        $handler = (string) ini_get('session.save_handler');
        if ($handler === 'user') {
            return 'mysql';
        }

        return $handler !== '' ? $handler : 'files';
    }
}

/* Tâches automatiques (notifications, nettoyage, maintenance) : lancées toutes seules pendant les visites,
   après l'envoi de la page. Voir services/taches_auto.php. */
require_once dirname(__DIR__) . '/services/taches_auto.php';
taches_auto_enregistrer();
