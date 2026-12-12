<?php
/**
 * Bootstrap commun — endpoints API messagerie temps réel
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/session_user.php';
session_start_persistent();

require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/../models/model_messages_vendeur.php';

if (!function_exists('app_url')) {
    require_once __DIR__ . '/app_base.php';
}

/**
 * @return array{role:string, id:int}|null
 */
function messages_vendeur_api_resolve_auth()
{
    global $db;

    $admin_id = (int) ($_SESSION['admin_id'] ?? 0);
    if ($admin_id > 0 && $db instanceof PDO) {
        try {
            $st = $db->prepare('SELECT id, statut, role, password FROM admin WHERE id = :id LIMIT 1');
            $st->execute(['id' => $admin_id]);
            $admin = $st->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('[messages_api] admin : ' . $e->getMessage());
            return null;
        }
        if (!$admin || ($admin['statut'] ?? '') !== 'actif') {
            return null;
        }

        $admin_fp = hash('sha256', (string) ($admin['password'] ?? ''));
        if (!empty($_SESSION['admin_password_fp']) && !hash_equals((string) $_SESSION['admin_password_fp'], $admin_fp)) {
            return null;
        }
        $_SESSION['admin_password_fp'] = $admin_fp;

        $collab_id = (int) ($_SESSION['vendeur_collaborateur_id'] ?? 0);
        if ($collab_id > 0) {
            try {
                $st = $db->prepare('SELECT statut, vendeur_admin_id, password FROM vendeur_comptes_acces WHERE id = :id LIMIT 1');
                $st->execute(['id' => $collab_id]);
                $collab = $st->fetch(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {
                error_log('[messages_api] collaborateur : ' . $e->getMessage());
                return null;
            }
            if (!$collab
                || ($collab['statut'] ?? '') !== 'actif'
                || (int) ($collab['vendeur_admin_id'] ?? 0) !== $admin_id) {
                return null;
            }
            $collab_fp = hash('sha256', (string) ($collab['password'] ?? ''));
            if (!empty($_SESSION['vendeur_collaborateur_password_fp'])
                && !hash_equals((string) $_SESSION['vendeur_collaborateur_password_fp'], $collab_fp)) {
                return null;
            }
            $_SESSION['vendeur_collaborateur_password_fp'] = $collab_fp;
        }

        return ['role' => 'vendeur', 'id' => $admin_id];
    }

    if (!empty($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0) {
        return ['role' => 'client', 'id' => (int) $_SESSION['user_id']];
    }

    return null;
}

/**
 * @param string $message
 * @param int $code
 * @return never
 */
function messages_vendeur_api_json_error($message, $code = 400)
{
    http_response_code($code);
    echo json_encode([
        'ok' => false,
        'error' => (string) $message,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * @param array<string, mixed> $payload
 * @return never
 */
function messages_vendeur_api_json_ok(array $payload)
{
    $payload['ok'] = true;
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * @param int $conv_id
 * @param array{role:string, id:int} $auth
 * @return array<string, mixed>|null
 */
function messages_vendeur_api_load_conv($conv_id, array $auth)
{
    $conv_id = (int) $conv_id;
    if ($conv_id <= 0 || !messages_vendeur_tables_exist()) {
        return null;
    }

    if ($auth['role'] === 'client') {
        if (!conversation_vendeur_belongs_to_user($conv_id, (int) $auth['id'])) {
            return null;
        }
    } else {
        if (!conversation_vendeur_belongs_to_admin($conv_id, (int) $auth['id'])) {
            return null;
        }
    }

    return conversation_vendeur_get_by_id($conv_id);
}

require_once __DIR__ . '/api_rate_limit.php';
$rl_script = basename($_SERVER['SCRIPT_FILENAME'] ?? 'messages_vendeur', '.php');
if (!api_rate_limit_check('messages_vendeur_' . $rl_script, 120, 60)) {
    messages_vendeur_api_json_error('Trop de requêtes. Réessayez dans un instant.', 429);
}
