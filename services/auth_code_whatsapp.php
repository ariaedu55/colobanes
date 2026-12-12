<?php
/**
 * Vérification du numéro WhatsApp après une connexion par numéro : code à 6 chiffres envoyé par WhatsApp (WAHA).
 *
 * - WAHA tourne sur le serveur (conteneur « waha », session « default »). Réglages dans config/whatsapp.php :
 *   return ['url' => 'http://127.0.0.1:3000', 'api_key' => '…', 'session' => 'default'];
 * - En local (XAMPP), rien n'est envoyé : le code est écrit dans storage/auth_codes_local/codes.log.
 * - Code valable 10 minutes, 5 essais, jamais stocké en clair ; 3 envois par numéro en 10 minutes, 10 par adresse IP en 1 heure.
 */

require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/../includes/client_ip.php';
require_once __DIR__ . '/../includes/app_env.php';
require_once __DIR__ . '/../includes/auth_code_transaction.php';

const WA_CODE_DUREE_MIN = 10;
const WA_CODE_ESSAIS_MAX = 5;
const WA_CODE_ENVOIS_PAR_NUMERO = 3;
const WA_CODE_ENVOIS_PAR_IP = 10;

function wa_config(): ?array
{
    static $c = false;
    if ($c === false) {
        $f = __DIR__ . '/../config/whatsapp.php';
        $c = is_file($f) ? require $f : null;
        if (!is_array($c) || empty($c['url']) || empty($c['api_key'])) {
            $c = null;
        }
    }
    return $c;
}

function wa_site_local(): bool
{
    return app_is_local();
}

/** Le service d'envoi est-il utilisable (local : toujours, journal de test) ? */
function wa_disponible(): bool
{
    return wa_site_local() || wa_config() !== null;
}

/**
 * Numéro international en chiffres (« 77 123 45 67 » → 221771234567). '' si invalide.
 * Les anciens comptes sans indicatif à 9 chiffres (7…/3…) sont des numéros du Sénégal.
 */
function wa_numero($telephone): string
{
    $d = preg_replace('/\D+/', '', (string) $telephone);
    if (strpos($d, '00') === 0) {
        $d = substr($d, 2);
    }
    if (strlen($d) === 9 && preg_match('/^[37]/', $d)) {
        $d = '221' . $d;
    }
    return (strlen($d) >= 8 && strlen($d) <= 15) ? $d : '';
}

/** « +221 77 123 45 67 » pour l'affichage. */
function wa_numero_affiche(string $numero): string
{
    if (preg_match('/^221(\d{2})(\d{3})(\d{2})(\d{2})$/', $numero, $m)) {
        return '+221 ' . $m[1] . ' ' . $m[2] . ' ' . $m[3] . ' ' . $m[4];
    }
    return '+' . $numero;
}

/**
 * Appel à WAHA. @return array{ok: bool, code: int, data: mixed}
 */
function wa_api(string $methode, string $chemin, ?array $corps = null): array
{
    $c = wa_config();
    if (!$c) {
        return ['ok' => false, 'code' => 0, 'data' => null];
    }
    $ch = curl_init(rtrim((string) $c['url'], '/') . $chemin);
    $entetes = ['Accept: application/json', 'X-Api-Key: ' . $c['api_key']];
    if ($corps !== null) {
        $entetes[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps, JSON_UNESCAPED_UNICODE));
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $methode,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $entetes,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 15,
    ]);
    $rep = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($rep === false) {
        error_log('[whatsapp] ' . $chemin . ' : ' . curl_error($ch));
    }
    $data = is_string($rep) ? json_decode($rep, true) : null;
    return ['ok' => $code >= 200 && $code < 300, 'code' => $code, 'data' => $data];
}

function wa_session(): string
{
    $c = wa_config();
    return (string) ($c['session'] ?? 'default');
}

/**
 * Le numéro a-t-il un compte WhatsApp ? true / false, ou null si on ne peut pas le savoir.
 */
function wa_numero_existe(string $numero): ?bool
{
    if (wa_site_local()) {
        return true;
    }
    $r = wa_api('GET', '/api/contacts/check-exists?' . http_build_query(['phone' => $numero, 'session' => wa_session()]));
    if (!$r['ok'] || !is_array($r['data']) || !array_key_exists('numberExists', $r['data'])) {
        return null;
    }
    return (bool) $r['data']['numberExists'];
}

function wa_envoyer_texte(string $numero, string $texte): bool
{
    if (wa_site_local()) {
        $dir = __DIR__ . '/../storage/auth_codes_local';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($dir . '/codes.log', date('c') . " whatsapp $numero " . str_replace("\n", ' | ', $texte) . "\n", FILE_APPEND | LOCK_EX);
        return true;
    }
    $r = wa_api('POST', '/api/sendText', [
        'session' => wa_session(),
        'chatId' => $numero . '@c.us',
        'text' => $texte,
    ]);
    if (!$r['ok']) {
        error_log('[whatsapp] envoi refusé (HTTP ' . $r['code'] . ')');
    }
    return $r['ok'];
}

/* ---------------- Base de données ---------------- */

function wa_schema(): bool
{
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    global $db;
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS auth_codes_whatsapp (
                id INT AUTO_INCREMENT PRIMARY KEY,
                compte_type VARCHAR(10) NOT NULL,
                compte_id INT NOT NULL,
                numero VARCHAR(20) NOT NULL,
                code_hash CHAR(64) NOT NULL,
                tentatives TINYINT UNSIGNED NOT NULL DEFAULT 0,
                ip VARCHAR(45) NULL,
                date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                expire_le DATETIME NOT NULL,
                utilise_le DATETIME NULL,
                KEY idx_wa_compte (compte_type, compte_id),
                KEY idx_wa_numero (numero, date_creation),
                KEY idx_wa_ip (ip, date_creation)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        foreach (['users', 'admin'] as $t) {
            if (!$db->query("SHOW COLUMNS FROM `$t` LIKE 'whatsapp_verifie_le'")->fetchColumn()) {
                $db->exec("ALTER TABLE `$t` ADD COLUMN whatsapp_verifie_le DATETIME NULL DEFAULT NULL");
            }
        }
        $ok = true;
    } catch (PDOException $e) {
        error_log('[whatsapp] schéma : ' . $e->getMessage());
        $ok = false;
    }
    return $ok;
}

/** 'client' → table users, 'vendeur' → table admin */
function wa_table(string $type): string
{
    return $type === 'vendeur' ? 'admin' : 'users';
}

/** @return array|null id, telephone, whatsapp_verifie_le */
function wa_compte(string $type, int $id): ?array
{
    global $db;
    if (!wa_schema() || $id <= 0) {
        return null;
    }
    $st = $db->prepare('SELECT id, telephone, whatsapp_verifie_le FROM `' . wa_table($type) . '` WHERE id = :id LIMIT 1');
    $st->execute(['id' => $id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/** Faut-il demander la vérification WhatsApp à ce compte ? */
function wa_verification_requise(string $type, int $id): bool
{
    $c = wa_compte($type, $id);
    return $c !== null && empty($c['whatsapp_verifie_le']);
}

/**
 * Le numéro appartient-il déjà à un autre compte du même type ?
 */
function wa_numero_pris(string $type, int $id, string $numero): bool
{
    global $db;
    $local = (strlen($numero) === 12 && strpos($numero, '221') === 0) ? substr($numero, 3) : $numero;
    $valeurs = array_values(array_unique([$numero, '+' . $numero, $local]));
    $in = implode(',', array_fill(0, count($valeurs), '?'));
    $st = $db->prepare('SELECT id FROM `' . wa_table($type) . "` WHERE telephone IN ($in) AND id <> ? LIMIT 1");
    $st->execute(array_merge($valeurs, [$id]));
    return (bool) $st->fetchColumn();
}

/**
 * Crée et envoie un code par WhatsApp.
 * @return array{success: bool, message: string}
 */
function wa_code_envoyer(string $type, int $id, string $numero, string $objet = 'Votre code de vérification'): array
{
    global $db;
    if (!wa_schema()) {
        return ['success' => false, 'message' => 'Service momentanément indisponible. Réessayez.'];
    }
    $ip = mb_substr(client_ip_resolve(), 0, 45);
    $scopes = ['wa:numero:' . $numero];
    if ($type !== 'mdp') {
        $scopes[] = 'wa:compte:' . $type . ':' . $id;
    }
    if ($ip !== '') {
        $scopes[] = 'wa:ip:' . $ip;
    }
    try {
        $reservation = auth_code_transaction($db, $scopes, function () use ($db, $type, $id, $numero, $ip): array {
            $st = $db->prepare("SELECT COUNT(*) FROM auth_codes_whatsapp WHERE numero = :n AND date_creation > NOW() - INTERVAL 10 MINUTE");
            $st->execute(['n' => $numero]);
            if ((int) $st->fetchColumn() >= WA_CODE_ENVOIS_PAR_NUMERO) {
                return ['success' => false, 'message' => 'Trop de codes demandés pour ce numéro. Réessayez dans quelques minutes.'];
            }
            if ($ip !== '') {
                $st = $db->prepare("SELECT COUNT(*) FROM auth_codes_whatsapp WHERE ip = :ip AND date_creation > NOW() - INTERVAL 1 HOUR");
                $st->execute(['ip' => $ip]);
                if ((int) $st->fetchColumn() >= WA_CODE_ENVOIS_PAR_IP) {
                    return ['success' => false, 'message' => 'Trop de codes demandés. Réessayez plus tard.'];
                }
            }
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $params = ['t' => $type, 'id' => $id];
            $sql = 'UPDATE auth_codes_whatsapp SET utilise_le = NOW() WHERE compte_type = :t AND compte_id = :id AND utilise_le IS NULL';
            if ($type === 'mdp') {
                $sql .= ' AND numero = :numero';
                $params['numero'] = $numero;
            }
            $db->prepare($sql)->execute($params);
            $db->prepare("
                INSERT INTO auth_codes_whatsapp (compte_type, compte_id, numero, code_hash, ip, date_creation, expire_le)
                VALUES (:t, :id, :n, :h, :ip, NOW(), NOW() + INTERVAL " . (int) WA_CODE_DUREE_MIN . " MINUTE)
            ")->execute([
                't' => $type, 'id' => $id, 'n' => $numero,
                'h' => hash('sha256', $type . '|' . $id . '|' . $numero . '|' . $code),
                'ip' => $ip !== '' ? $ip : null,
            ]);
            return ['code' => $code];
        });
        if (!isset($reservation['code'])) {
            return $reservation;
        }
        $code = $reservation['code'];
    } catch (Throwable $e) {
        error_log('[whatsapp] code : ' . $e->getMessage());
        return ['success' => false, 'message' => 'Service momentanément indisponible. Réessayez.'];
    }

    $texte = "*COLObanes*\n" . $objet . " : *" . $code . "*\n\n"
        . 'Il est valable ' . (int) WA_CODE_DUREE_MIN . " minutes. Ne le partagez avec personne, même pas avec l'équipe COLObanes.";
    if (!wa_envoyer_texte($numero, $texte)) {
        return ['success' => false, 'message' => 'Le message WhatsApp n’a pas pu partir. Réessayez dans un instant.'];
    }
    return ['success' => true, 'message' => 'Code envoyé sur WhatsApp au ' . wa_numero_affiche($numero) . '.'];
}

/**
 * Contrôle un code (sans rien changer au compte). En cas de succès, le code est consommé.
 * @return array{success: bool, message: string}
 */
function wa_code_controler(string $type, int $id, string $numero, string $code): array
{
    global $db;
    $code = preg_replace('/\D+/', '', $code);
    if (strlen($code) !== 6 || !wa_schema()) {
        return ['success' => false, 'message' => 'Saisissez le code à 6 chiffres reçu sur WhatsApp.'];
    }
    try {
        return auth_code_transaction($db, [], function () use ($db, $type, $id, $numero, $code): array {
            $st = $db->prepare("
                SELECT * FROM auth_codes_whatsapp
                WHERE compte_type = :t AND compte_id = :id AND numero = :n AND utilise_le IS NULL
                ORDER BY id DESC LIMIT 1 FOR UPDATE
            ");
            $st->execute(['t' => $type, 'id' => $id, 'n' => $numero]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row || strtotime((string) $row['expire_le']) < time()) {
                return ['success' => false, 'message' => 'Ce code n’est plus valable. Demandez-en un nouveau.'];
            }
            if ((int) $row['tentatives'] >= WA_CODE_ESSAIS_MAX) {
                return ['success' => false, 'message' => 'Trop d’essais. Demandez un nouveau code.'];
            }
            if (!hash_equals((string) $row['code_hash'], hash('sha256', $type . '|' . $id . '|' . $numero . '|' . $code))) {
                $db->prepare("UPDATE auth_codes_whatsapp SET tentatives = tentatives + 1 WHERE id = :id")->execute(['id' => (int) $row['id']]);
                $restants = WA_CODE_ESSAIS_MAX - (int) $row['tentatives'] - 1;
                return ['success' => false, 'message' => $restants > 0
                    ? 'Code incorrect. Il vous reste ' . $restants . ' essai' . ($restants > 1 ? 's' : '') . '.'
                    : 'Code incorrect. Demandez un nouveau code.'];
            }
            $up = $db->prepare("UPDATE auth_codes_whatsapp SET utilise_le = NOW() WHERE id = :id AND utilise_le IS NULL");
            $up->execute(['id' => (int) $row['id']]);
            if ($up->rowCount() !== 1) {
                return ['success' => false, 'message' => 'Ce code a déjà été utilisé. Demandez-en un nouveau.'];
            }
            return ['success' => true, 'message' => ''];
        });
    } catch (Throwable $e) {
        error_log('[whatsapp] contrôle : ' . $e->getMessage());
        return ['success' => false, 'message' => 'Service momentanément indisponible. Réessayez.'];
    }
}

/**
 * Vérifie le code ; en cas de succès, le numéro devient celui du compte et il est marqué « WhatsApp vérifié ».
 * @return array{success: bool, message: string}
 */
function wa_code_verifier(string $type, int $id, string $numero, string $code): array
{
    global $db;
    $c = wa_code_controler($type, $id, $numero, $code);
    if (!$c['success']) {
        return $c;
    }
    try {
        /* Même format que celui du compte : vendeurs « +221… », clients en chiffres */
        $stocke = $type === 'vendeur' ? '+' . $numero : $numero;
        $compte = wa_compte($type, $id);
        $change = $compte && wa_numero((string) $compte['telephone']) !== $numero;
        if ($change && wa_numero_pris($type, $id, $numero)) {
            return ['success' => false, 'message' => 'Ce numéro est déjà utilisé par un autre compte.'];
        }
        $sql = 'UPDATE `' . wa_table($type) . '` SET whatsapp_verifie_le = NOW()' . ($change ? ', telephone = :tel' : '') . ' WHERE id = :id';
        $params = ['id' => $id];
        if ($change) {
            $params['tel'] = $stocke;
        }
        $db->prepare($sql)->execute($params);
        if ($change) {
            if ($type === 'vendeur') {
                $_SESSION['admin_telephone'] = $stocke;
            } else {
                $_SESSION['user_telephone'] = $stocke;
            }
        }
        return ['success' => true, 'message' => ''];
    } catch (PDOException $e) {
        error_log('[whatsapp] vérification : ' . $e->getMessage());
        return ['success' => false, 'message' => 'Service momentanément indisponible. Réessayez.'];
    }
}

/**
 * Comptes (client, vendeur) qui se connectent avec ce numéro.
 * @return array<int, array{type: string, id: int}>
 */
function wa_comptes_par_numero(string $numero): array
{
    global $db;
    if ($numero === '' || !wa_schema()) {
        return [];
    }
    $local = (strlen($numero) === 12 && strpos($numero, '221') === 0) ? substr($numero, 3) : $numero;
    $valeurs = array_values(array_unique([$numero, '+' . $numero, $local]));
    $in = implode(',', array_fill(0, count($valeurs), '?'));
    $out = [];
    try {
        $st = $db->prepare("SELECT id FROM users WHERE telephone IN ($in) AND statut = 'actif' LIMIT 1");
        $st->execute($valeurs);
        if ($id = (int) $st->fetchColumn()) {
            $out[] = ['type' => 'client', 'id' => $id];
        }
        $st = $db->prepare("SELECT id FROM admin WHERE telephone IN ($in) AND role = 'vendeur' LIMIT 1");
        $st->execute($valeurs);
        if ($id = (int) $st->fetchColumn()) {
            $out[] = ['type' => 'vendeur', 'id' => $id];
        }
    } catch (PDOException $e) {
        error_log('[whatsapp] comptes : ' . $e->getMessage());
    }
    return $out;
}
