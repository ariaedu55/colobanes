<?php
/**
 * Codes de vérification envoyés par e-mail (connexion et création de compte sans mot de passe).
 *
 * - Code à 6 chiffres, valable 10 minutes, jamais stocké en clair (hash).
 * - 5 essais au plus par code ; un nouvel envoi annule le code précédent.
 * - Au plus 3 envois par adresse en 10 minutes et 10 par adresse IP en 1 heure.
 * - Les données de l'inscription en cours (nom, boutique…) attendent avec le code et ne servent qu'après vérification.
 */

require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/../includes/client_ip.php';
require_once __DIR__ . '/../includes/app_env.php';
require_once __DIR__ . '/../includes/auth_code_transaction.php';

const AUTH_CODE_DUREE_MIN = 10;
const AUTH_CODE_ESSAIS_MAX = 5;
const AUTH_CODE_ENVOIS_PAR_EMAIL = 3;
const AUTH_CODE_ENVOIS_PAR_IP = 10;

/** Usages possibles d'un code. */
function auth_code_buts(): array
{
    return ['connexion', 'inscription_client', 'inscription_vendeur'];
}

function auth_code_table(): bool
{
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    global $db;
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS auth_codes_email (
                id INT AUTO_INCREMENT PRIMARY KEY,
                email VARCHAR(190) NOT NULL,
                but VARCHAR(32) NOT NULL,
                code_hash CHAR(64) NOT NULL,
                donnees TEXT NULL,
                tentatives TINYINT UNSIGNED NOT NULL DEFAULT 0,
                ip VARCHAR(45) NULL,
                date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                expire_le DATETIME NOT NULL,
                utilise_le DATETIME NULL,
                KEY idx_auth_code_email (email, but),
                KEY idx_auth_code_ip (ip, date_creation)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $ok = true;
    } catch (PDOException $e) {
        error_log('[auth_code] table : ' . $e->getMessage());
        $ok = false;
    }
    return $ok;
}

function auth_code_normaliser_email($email): string
{
    return mb_strtolower(trim((string) $email), 'UTF-8');
}

function auth_code_hash(string $email, string $code): string
{
    /* Lié à l'adresse : un code ne vaut que pour l'e-mail auquel il a été envoyé */
    return hash('sha256', $email . '|' . $code);
}

function auth_code_ip(): string
{
    return mb_substr(client_ip_resolve(), 0, 45);
}

/** Site local (XAMPP) : pas de serveur d'envoi, le code est écrit dans un journal de test. */
function auth_code_site_local(): bool
{
    return app_is_local();
}

/**
 * Crée un code et l'envoie.
 *
 * @param array $donnees informations à garder jusqu'à la vérification (inscription)
 * @return array{success: bool, message: string}
 */
function auth_code_envoyer(string $email, string $but, array $donnees = []): array
{
    global $db;
    $email = auth_code_normaliser_email($email);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($but, auth_code_buts(), true)) {
        return ['success' => false, 'message' => 'Adresse e-mail invalide.'];
    }
    if (!auth_code_table()) {
        return ['success' => false, 'message' => 'Service momentanément indisponible. Réessayez.'];
    }

    $ip = auth_code_ip();
    $scopes = ['email:adresse:' . $email];
    if ($ip !== '') {
        $scopes[] = 'email:ip:' . $ip;
    }
    try {
        $reservation = auth_code_transaction($db, $scopes, function () use ($db, $email, $but, $donnees, $ip): array {
            $st = $db->prepare("SELECT COUNT(*) FROM auth_codes_email WHERE email = :e AND date_creation > NOW() - INTERVAL 10 MINUTE");
            $st->execute(['e' => $email]);
            if ((int) $st->fetchColumn() >= AUTH_CODE_ENVOIS_PAR_EMAIL) {
                return ['success' => false, 'message' => 'Trop de codes demandés pour cette adresse. Réessayez dans quelques minutes.'];
            }
            if ($ip !== '') {
                $st = $db->prepare("SELECT COUNT(*) FROM auth_codes_email WHERE ip = :ip AND date_creation > NOW() - INTERVAL 1 HOUR");
                $st->execute(['ip' => $ip]);
                if ((int) $st->fetchColumn() >= AUTH_CODE_ENVOIS_PAR_IP) {
                    return ['success' => false, 'message' => 'Trop de codes demandés. Réessayez plus tard.'];
                }
            }

            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            /* Le nouveau code remplace le précédent */
            $db->prepare("UPDATE auth_codes_email SET utilise_le = NOW() WHERE email = :e AND but = :b AND utilise_le IS NULL")
                ->execute(['e' => $email, 'b' => $but]);
            $db->prepare("
                INSERT INTO auth_codes_email (email, but, code_hash, donnees, ip, date_creation, expire_le)
                VALUES (:e, :b, :h, :d, :ip, NOW(), NOW() + INTERVAL " . (int) AUTH_CODE_DUREE_MIN . " MINUTE)
            ")->execute([
                'e' => $email,
                'b' => $but,
                'h' => auth_code_hash($email, $code),
                'd' => $donnees ? json_encode($donnees, JSON_UNESCAPED_UNICODE) : null,
                'ip' => $ip !== '' ? $ip : null,
            ]);
            return ['code' => $code];
        });
        if (!isset($reservation['code'])) {
            return $reservation;
        }
        $code = $reservation['code'];
    } catch (Throwable $e) {
        error_log('[auth_code] envoi : ' . $e->getMessage());
        return ['success' => false, 'message' => 'Service momentanément indisponible. Réessayez.'];
    }

    if (!auth_code_envoyer_mail($email, $code, $but)) {
        return ['success' => false, 'message' => 'L’e-mail n’a pas pu être envoyé. Vérifiez l’adresse et réessayez.'];
    }
    return ['success' => true, 'message' => 'Un code à 6 chiffres vient d’être envoyé à ' . $email . '.'];
}

function auth_code_envoyer_mail(string $email, string $code, string $but): bool
{
    require_once __DIR__ . '/mail_gabarit.php';
    $connexion = $but === 'connexion';
    $titre = $connexion ? 'Votre code de connexion' : 'Confirmez votre adresse e-mail';
    $html = mail_gabarit_page(
        'Votre code : ' . $code . ' (valable ' . (int) AUTH_CODE_DUREE_MIN . ' minutes)',
        $titre,
        $connexion
            ? 'Saisissez ce code sur COLObanes pour vous connecter :'
            : 'Saisissez ce code sur COLObanes pour créer votre compte :',
        mail_gabarit_cases_code($code),
        'Ce code est valable ' . (int) AUTH_CODE_DUREE_MIN . ' minutes et ne sert qu’une fois.<br>'
            . 'Si vous n’êtes pas à l’origine de cette demande, ignorez cet e-mail : personne ne pourra se connecter sans ce code.'
    );
    $sujet = ($connexion ? 'Votre code de connexion COLObanes : ' : 'Votre code de confirmation COLObanes : ') . $code;

    if (auth_code_site_local()) {
        $dir = __DIR__ . '/../storage/auth_codes_local';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($dir . '/codes.log', date('c') . " $but $email $code\n", FILE_APPEND | LOCK_EX);
        return true;
    }

    /* PHPMailer vient de Composer : services/mail.php ne le charge pas lui-même */
    require_once __DIR__ . '/../includes/composer_autoload.php';
    app_composer_autoload();
    require_once __DIR__ . '/mail.php';
    try {
        $r = mail_send($email, $sujet, $html, true);
    } catch (Throwable $e) {
        $r = ['success' => false, 'error' => $e->getMessage()];
    }
    if (empty($r['success'])) {
        error_log('[auth_code] mail : ' . ($r['error'] ?? ''));
        return false;
    }
    return true;
}

/**
 * Vérifie un code. En cas de succès, le code est consommé.
 *
 * @return array{success: bool, message: string, donnees?: array}
 */
function auth_code_verifier(string $email, string $but, string $code): array
{
    global $db;
    $email = auth_code_normaliser_email($email);
    $code = preg_replace('/\D+/', '', $code);
    if ($email === '' || strlen($code) !== 6 || !auth_code_table()) {
        return ['success' => false, 'message' => 'Saisissez le code à 6 chiffres reçu par e-mail.'];
    }
    try {
        return auth_code_transaction($db, [], function () use ($db, $email, $but, $code): array {
            $st = $db->prepare("
                SELECT * FROM auth_codes_email
                WHERE email = :e AND but = :b AND utilise_le IS NULL
                ORDER BY id DESC LIMIT 1 FOR UPDATE
            ");
            $st->execute(['e' => $email, 'b' => $but]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row || strtotime((string) $row['expire_le']) < time()) {
                return ['success' => false, 'message' => 'Ce code n’est plus valable. Demandez-en un nouveau.'];
            }
            if ((int) $row['tentatives'] >= AUTH_CODE_ESSAIS_MAX) {
                return ['success' => false, 'message' => 'Trop d’essais. Demandez un nouveau code.'];
            }
            if (!hash_equals((string) $row['code_hash'], auth_code_hash($email, $code))) {
                $db->prepare("UPDATE auth_codes_email SET tentatives = tentatives + 1 WHERE id = :id")->execute(['id' => (int) $row['id']]);
                $restants = AUTH_CODE_ESSAIS_MAX - (int) $row['tentatives'] - 1;
                return ['success' => false, 'message' => $restants > 0
                    ? 'Code incorrect. Il vous reste ' . $restants . ' essai' . ($restants > 1 ? 's' : '') . '.'
                    : 'Code incorrect. Demandez un nouveau code.'];
            }
            /* Consommation atomique : un code ne sert qu'une fois */
            $up = $db->prepare("UPDATE auth_codes_email SET utilise_le = NOW() WHERE id = :id AND utilise_le IS NULL");
            $up->execute(['id' => (int) $row['id']]);
            if ($up->rowCount() !== 1) {
                return ['success' => false, 'message' => 'Ce code a déjà été utilisé. Demandez-en un nouveau.'];
            }
            $donnees = $row['donnees'] ? json_decode((string) $row['donnees'], true) : [];
            return ['success' => true, 'message' => '', 'donnees' => is_array($donnees) ? $donnees : []];
        });
    } catch (Throwable $e) {
        error_log('[auth_code] vérification : ' . $e->getMessage());
        return ['success' => false, 'message' => 'Service momentanément indisponible. Réessayez.'];
    }
}
