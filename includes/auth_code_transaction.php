<?php

/**
 * Sérialise les contrôles de quota partageant un destinataire, un compte ou une IP.
 * Les envois réseau doivent rester hors de la transaction.
 */
function auth_code_transaction(PDO $db, array $scopes, callable $work): array
{
    $locks = [];
    $started = false;
    sort($scopes, SORT_STRING);

    try {
        if ($scopes !== []) {
            $acquire = $db->prepare('SELECT GET_LOCK(:name, 2)');
            foreach (array_unique($scopes) as $scope) {
                $name = 'otp:' . substr(hash('sha256', $scope), 0, 60);
                $acquire->execute(['name' => $name]);
                $acquired = $acquire->fetchColumn();
                $acquire->closeCursor();
                if ((int) $acquired !== 1) {
                    throw new RuntimeException('Verrou de quota indisponible.');
                }
                $locks[] = $name;
            }
        }

        $started = $db->beginTransaction();
        if (!$started) {
            throw new RuntimeException('Transaction OTP indisponible.');
        }

        $result = $work();
        if (!$db->commit()) {
            throw new RuntimeException('Validation de la transaction OTP impossible.');
        }
        return $result;
    } finally {
        try {
            if ($started && $db->inTransaction()) {
                $db->rollBack();
            }
        } finally {
            foreach (array_reverse($locks) as $name) {
                try {
                    $release = $db->prepare('SELECT RELEASE_LOCK(:name)');
                    $release->execute(['name' => $name]);
                    $release->closeCursor();
                } catch (PDOException $e) {
                    // La connexion non persistante libère aussi ses verrous à sa fermeture.
                    error_log('[auth_code_transaction] libération du verrou impossible.');
                }
            }
        }
    }
}
