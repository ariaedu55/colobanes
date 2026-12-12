<?php
/**
 * Modèle Super Administrateur (plateforme marketplace)
 * Programmation procédurale uniquement
 */

require_once __DIR__ . '/../conn/conn.php';

/**
 * Indique si au moins un compte super_admin existe
 */
function super_admin_exists() {
    global $db;
    if (!$db) {
        return false;
    }
    try {
        $stmt = $db->query("SELECT COUNT(*) FROM super_admin");
        return ((int) $stmt->fetchColumn()) > 0;
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Email déjà utilisé
 */
function super_admin_email_exists($email) {
    global $db;
    try {
        $stmt = $db->prepare("SELECT COUNT(*) FROM super_admin WHERE email = :e");
        $stmt->execute(['e' => (string) $email]);
        return ((int) $stmt->fetchColumn()) > 0;
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Crée un super administrateur
 * @return int|false
 */
function create_super_admin($nom, $prenom, $email, $password_hash) {
    global $db;
    try {
        $stmt = $db->prepare("
            INSERT INTO super_admin (nom, prenom, email, password, date_creation, statut)
            VALUES (:nom, :prenom, :email, :pw, NOW(), 'actif')
        ");
        $ok = $stmt->execute([
            'nom' => $nom,
            'prenom' => $prenom,
            'email' => $email,
            'pw' => $password_hash,
        ]);
        return $ok ? (int) $db->lastInsertId() : false;
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * @return array|false
 */
function get_super_admin_by_email($email) {
    global $db;
    if ($email === '' || $email === null) {
        return false;
    }
    try {
        $stmt = $db->prepare("SELECT * FROM super_admin WHERE email = :e LIMIT 1");
        $stmt->execute(['e' => $email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $row : false;
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * @return array|false
 */
function get_super_admin_by_id($id) {
    global $db;
    $id = (int) $id;
    if ($id <= 0) {
        return false;
    }
    try {
        $stmt = $db->prepare("SELECT * FROM super_admin WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $row : false;
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Liste tous les comptes super administrateur
 * @return array
 */
function super_admin_list_all() {
    global $db;
    super_admin_ensure_acces_schema();
    try {
        $stmt = $db->query("
            SELECT id, nom, prenom, email, date_creation, derniere_connexion, statut, principal
            FROM super_admin
            ORDER BY principal DESC, statut = 'en_attente', date_creation DESC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return $rows ? $rows : [];
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Nombre de comptes super admin actifs
 */
function super_admin_count_actifs() {
    global $db;
    try {
        $stmt = $db->query("SELECT COUNT(*) FROM super_admin WHERE statut = 'actif'");
        return (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}

/**
 * Met à jour nom, prénom et e-mail d'un super admin
 */
function super_admin_update_profile($id, $nom, $prenom, $email) {
    global $db;
    $id = (int) $id;
    if ($id <= 0) {
        return false;
    }
    try {
        $stmt = $db->prepare("
            UPDATE super_admin
            SET nom = :nom, prenom = :prenom, email = :email
            WHERE id = :id
        ");
        return $stmt->execute([
            'id' => $id,
            'nom' => $nom,
            'prenom' => $prenom,
            'email' => $email,
        ]);
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Met à jour le mot de passe hashé
 */
function super_admin_update_password($id, $password_hash) {
    global $db;
    $id = (int) $id;
    if ($id <= 0 || $password_hash === '') {
        return false;
    }
    try {
        $stmt = $db->prepare("UPDATE super_admin SET password = :pw WHERE id = :id");
        return $stmt->execute(['id' => $id, 'pw' => $password_hash]);
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Active ou désactive un compte super admin
 */
function super_admin_set_statut($id, $statut) {
    global $db;
    $id = (int) $id;
    if ($id <= 0 || !in_array($statut, ['actif', 'inactif'], true)) {
        return false;
    }
    try {
        $stmt = $db->prepare("UPDATE super_admin SET statut = :s WHERE id = :id");
        return $stmt->execute(['s' => $statut, 'id' => $id]);
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Supprime définitivement un compte super administrateur déjà désactivé.
 *
 * Règles de sécurité :
 * - le compte doit être au statut « inactif » (désactivation préalable obligatoire) ;
 * - le compte principal ne peut jamais être supprimé ;
 * - un administrateur ne peut pas supprimer son propre compte.
 *
 * @return array{ok:bool,message:string,email?:string}
 */
function super_admin_supprimer_compte($id, $acteur_id = 0) {
    global $db;
    $id = (int) $id;
    $acteur_id = (int) $acteur_id;
    $out = ['ok' => false, 'message' => ''];

    if ($id <= 0) {
        $out['message'] = 'Compte invalide.';
        return $out;
    }

    try {
        $stmt = $db->prepare("SELECT id, email, statut, principal FROM super_admin WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $id]);
        $compte = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$compte) {
            $out['message'] = 'Compte introuvable.';
            return $out;
        }
        if ($id === $acteur_id) {
            $out['message'] = 'Vous ne pouvez pas supprimer votre propre compte.';
            return $out;
        }
        if (!empty($compte['principal'])) {
            $out['message'] = 'Le compte principal ne peut pas être supprimé.';
            return $out;
        }
        if ((string) ($compte['statut'] ?? '') !== 'inactif') {
            $out['message'] = 'Désactivez d’abord ce compte avant de le supprimer.';
            return $out;
        }

        $db->beginTransaction();

        /* Liens d'invitation sans FK : on nettoie ceux du compte supprimé. */
        $db->prepare('DELETE FROM super_admin_invitation_liens WHERE super_admin_id = :id')
            ->execute(['id' => $id]);
        if ($acteur_id > 0) {
            /* Les invitations encore en attente créées par ce compte restent utilisables. */
            $db->prepare('UPDATE super_admin_invitation_liens SET cree_par = :acteur WHERE cree_par = :id')
                ->execute(['acteur' => $acteur_id, 'id' => $id]);
        }

        $stmt = $db->prepare("DELETE FROM super_admin WHERE id = :id AND statut = 'inactif' AND principal = 0");
        $stmt->execute(['id' => $id]);
        if ($stmt->rowCount() < 1) {
            throw new RuntimeException('Compte non supprimé.');
        }

        $db->commit();
        $out['ok'] = true;
        $out['message'] = 'Compte super administrateur supprimé.';
        $out['email'] = (string) ($compte['email'] ?? '');
        return $out;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('[super_admin] suppression compte #' . $id . ' : ' . $e->getMessage());
        $out['message'] = 'Impossible de supprimer ce compte. Réessayez.';
        return $out;
    }
}

/**
 * Met à jour la dernière connexion
 */
function super_admin_update_last_login($id) {
    global $db;
    try {
        $stmt = $db->prepare("UPDATE super_admin SET derniere_connexion = NOW() WHERE id = :id");
        return $stmt->execute(['id' => (int) $id]);
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Colonne admin.supprime_le (suppression / archivage d'une boutique).
 */
function super_admin_boutique_suppression_column_ready() {
    static $ready = null;
    if ($ready === true) {
        return true;
    }
    global $db;
    try {
        $ready = (bool) $db->query("SHOW COLUMNS FROM admin LIKE 'supprime_le'")->fetchColumn();
    } catch (Throwable $e) {
        $ready = false;
    }
    return $ready;
}

/**
 * Ajoute la colonne de suppression si elle manque (migration à chaud).
 */
function super_admin_ensure_boutique_suppression_schema() {
    static $done = null;
    if ($done !== null) {
        return $done;
    }
    global $db;
    $done = false;
    try {
        if (!super_admin_boutique_suppression_column_ready()) {
            $db->exec("ALTER TABLE admin ADD COLUMN supprime_le DATETIME NULL DEFAULT NULL");
        }
        $done = super_admin_boutique_suppression_column_ready();
    } catch (Throwable $e) {
        error_log('[super_admin] ajout admin.supprime_le impossible : ' . $e->getMessage());
        $done = super_admin_boutique_suppression_column_ready();
    }
    return $done;
}

/**
 * Condition SQL à ajouter aux requêtes listant des boutiques.
 */
function super_admin_boutiques_suppression_where($alias = 'a') {
    if (!super_admin_ensure_boutique_suppression_schema() || !super_admin_boutique_suppression_column_ready()) {
        return '';
    }
    $alias = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $alias);
    if ($alias === '') {
        $alias = 'a';
    }
    return ' AND ' . $alias . '.supprime_le IS NULL';
}

/**
 * Liste des boutiques vendeurs avec compteurs produits
 * @return array
 */
function super_admin_list_boutiques_with_stats() {
    global $db;
    try {
        $suppr_where = super_admin_boutiques_suppression_where('a');
        $stmt = $db->query("
            SELECT
                a.id,
                a.nom,
                a.prenom,
                a.email,
                a.telephone,
                a.boutique_nom,
                a.boutique_slug,
                a.statut,
                a.date_creation,
                a.role,
                COALESCE(COUNT(p.id), 0) AS nb_produits_total,
                COALESCE(SUM(CASE WHEN p.statut IN ('actif', 'rupture_stock') THEN 1 ELSE 0 END), 0) AS nb_produits_catalogue,
                COALESCE(SUM(CASE WHEN p.statut = 'actif' THEN 1 ELSE 0 END), 0) AS nb_produits_actifs
            FROM admin a
            LEFT JOIN produits p ON p.admin_id = a.id
            WHERE a.role = 'vendeur'" . $suppr_where . "
            GROUP BY a.id
            ORDER BY a.date_creation DESC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return $rows ? $rows : [];
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Clause WHERE pour la liste des boutiques (alias a) + paramètres PDO.
 *
 * @param string $search Nom, slug, e-mail, téléphone, etc.
 * @param string $statut_filtre '' | 'actif' | 'inactif'
 * @param string $cert_filtre '' | 'certifie' | 'non_certifie'
 * @param string $country_filtre Code ISO pays (ex. SN) ou ''
 * @return array{sql:string,params:array}
 */
function _super_admin_boutiques_filter_sql($search, $statut_filtre, $cert_filtre = '', $country_filtre = '') {
    $search = trim((string) $search);
    $statut_filtre = (string) $statut_filtre;
    $cert_filtre = (string) $cert_filtre;
    $country_filtre = strtoupper(trim((string) $country_filtre));
    $parts = ["a.role = 'vendeur'"];
    $params = [];
    $suppr_where = super_admin_boutiques_suppression_where('a');
    if ($suppr_where !== '') {
        $parts[] = 'a.supprime_le IS NULL';
    }

    if ($search !== '') {
        $like = '%' . $search . '%';
        $parts[] = '(a.boutique_nom LIKE :b1 OR a.boutique_slug LIKE :b2 OR a.nom LIKE :b3 OR a.prenom LIKE :b4 OR a.email LIKE :b5 OR COALESCE(a.telephone,\'\') LIKE :b6)';
        $params['b1'] = $like;
        $params['b2'] = $like;
        $params['b3'] = $like;
        $params['b4'] = $like;
        $params['b5'] = $like;
        $params['b6'] = $like;
    }
    if ($statut_filtre === 'actif' || $statut_filtre === 'inactif') {
        $parts[] = 'a.statut = :bstat';
        $params['bstat'] = $statut_filtre;
    }

    $cert_col_ok = false;
    if (file_exists(dirname(__DIR__) . '/models/model_vendeur_certification.php')) {
        require_once dirname(__DIR__) . '/models/model_vendeur_certification.php';
        $cert_col_ok = vendeur_certification_admin_column_exists();
    }
    if ($cert_col_ok && ($cert_filtre === 'certifie' || $cert_filtre === 'non_certifie')) {
        if ($cert_filtre === 'certifie') {
            $parts[] = "a.certification_niveau IS NOT NULL AND a.certification_niveau <> ''";
        } else {
            $parts[] = '(a.certification_niveau IS NULL OR a.certification_niveau = \'\')';
        }
    }

    if ($country_filtre !== '') {
        if (!function_exists('marketplace_country_is_valid')) {
            require_once dirname(__DIR__) . '/includes/marketplace_countries.php';
        }
        if (marketplace_country_is_valid($country_filtre)) {
            if (!function_exists('admin_has_boutique_country_column')) {
                require_once __DIR__ . '/model_admin.php';
            }
            if (admin_has_boutique_country_column()) {
                $parts[] = 'a.boutique_country = :bcountry';
                $params['bcountry'] = $country_filtre;
            } elseif ($country_filtre !== 'SN') {
                $parts[] = '1 = 0';
            }
        }
    }

    return [
        'sql' => implode(' AND ', $parts),
        'params' => $params,
    ];
}

/**
 * Nombre de boutiques (vendeurs) correspondant aux filtres.
 */
function count_boutiques_platform_filtered($search, $statut_filtre, $cert_filtre = '', $country_filtre = '') {
    global $db;

    $f = _super_admin_boutiques_filter_sql($search, $statut_filtre, $cert_filtre, $country_filtre);
    try {
        $stmt = $db->prepare('SELECT COUNT(*) FROM admin a WHERE ' . $f['sql']);
        $stmt->execute($f['params']);
        return (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}

/**
 * Boutiques vendeurs avec stats produits, filtrées et paginées.
 *
 * @return array
 */
function get_boutiques_platform_paginated($search, $statut_filtre, $page, $per_page, $cert_filtre = '', $country_filtre = '') {
    global $db;

    $page = max(1, (int) $page);
    $per_page = max(5, min(100, (int) $per_page));
    $offset = ($page - 1) * $per_page;

    $f = _super_admin_boutiques_filter_sql($search, $statut_filtre, $cert_filtre, $country_filtre);
    $whereSql = $f['sql'];

    $cert_select = '';
    if (file_exists(dirname(__DIR__) . '/models/model_vendeur_certification.php')) {
        require_once dirname(__DIR__) . '/models/model_vendeur_certification.php';
        if (vendeur_certification_admin_column_exists()) {
            $cert_select = ', a.certification_niveau, a.certification_date';
        }
    }

    $country_select = '';
    if (!function_exists('admin_has_boutique_country_column')) {
        require_once __DIR__ . '/model_admin.php';
    }
    if (admin_has_boutique_country_column()) {
        $country_select = ', a.boutique_country';
    }

    try {
        $sql = "
            SELECT
                a.id,
                a.nom,
                a.prenom,
                a.email,
                a.telephone,
                a.boutique_nom,
                a.boutique_slug,
                a.statut,
                a.date_creation,
                a.role
                $cert_select
                $country_select,
                COALESCE(COUNT(p.id), 0) AS nb_produits_total,
                COALESCE(SUM(CASE WHEN p.statut IN ('actif', 'rupture_stock') THEN 1 ELSE 0 END), 0) AS nb_produits_catalogue,
                COALESCE(SUM(CASE WHEN p.statut = 'actif' THEN 1 ELSE 0 END), 0) AS nb_produits_actifs
            FROM admin a
            LEFT JOIN produits p ON p.admin_id = a.id
            WHERE $whereSql
            GROUP BY a.id
            ORDER BY a.date_creation DESC
            LIMIT " . (int) $per_page . ' OFFSET ' . (int) $offset . '
        ';
        $stmt = $db->prepare($sql);
        $stmt->execute($f['params']);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $rows ? $rows : [];
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Récupère une ligne boutique vendeur + compteurs (pour fiche détail)
 * @return array|false
 */
function super_admin_get_boutique_stats($admin_id) {
    global $db;
    $admin_id = (int) $admin_id;
    if ($admin_id <= 0) {
        return false;
    }
    try {
        $suppr_where = super_admin_boutiques_suppression_where('a');
        $stmt = $db->prepare("
            SELECT
                a.*,
                COALESCE(COUNT(p.id), 0) AS nb_produits_total,
                COALESCE(SUM(CASE WHEN p.statut IN ('actif', 'rupture_stock') THEN 1 ELSE 0 END), 0) AS nb_produits_catalogue,
                COALESCE(SUM(CASE WHEN p.statut = 'actif' THEN 1 ELSE 0 END), 0) AS nb_produits_actifs,
                COALESCE(SUM(CASE WHEN p.statut = 'inactif' THEN 1 ELSE 0 END), 0) AS nb_produits_inactifs,
                COALESCE(SUM(CASE WHEN p.statut = 'rupture_stock' THEN 1 ELSE 0 END), 0) AS nb_produits_rupture
            FROM admin a
            LEFT JOIN produits p ON p.admin_id = a.id
            WHERE a.id = :id AND a.role = 'vendeur'" . $suppr_where . "
            GROUP BY a.id
        ");
        $stmt->execute(['id' => $admin_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $row : false;
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Active / désactive l'accès d'une boutique (compte vendeur uniquement)
 */
function super_admin_set_vendeur_statut($vendeur_admin_id, $statut) {
    global $db;
    $vendeur_admin_id = (int) $vendeur_admin_id;
    if ($vendeur_admin_id <= 0 || !in_array($statut, ['actif', 'inactif'], true)) {
        return false;
    }
    try {
        $suppr_where = super_admin_boutiques_suppression_where('admin');
        if ($suppr_where !== '') {
            $check = $db->prepare("SELECT 1 FROM admin WHERE id = :id AND role = 'vendeur'" . $suppr_where . " LIMIT 1");
            $check->execute(['id' => $vendeur_admin_id]);
            if (!$check->fetchColumn()) {
                return false;
            }
        }
        $stmt = $db->prepare("
            UPDATE admin SET statut = :s WHERE id = :id AND role = 'vendeur'" . $suppr_where . "
        ");
        return $stmt->execute(['s' => $statut, 'id' => $vendeur_admin_id]);
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Suppression définitive d'une boutique sans historique de commandes / ventes.
 *
 * @return array{ok:bool,mode:string,message:string,label?:string}
 */
function super_admin_supprimer_boutique_definitivement($vendeur_admin_id, $label = '') {
    global $db;
    $id = (int) $vendeur_admin_id;
    $label = trim((string) $label);
    $out = [
        'ok' => false,
        'mode' => 'hard',
        'message' => '',
        'label' => $label,
    ];
    if ($id <= 0) {
        $out['message'] = 'Boutique invalide.';
        return $out;
    }

    try {
        /* Des catégories de la boutique peuvent être utilisées par le stock plateforme (FK RESTRICT). */
        $stmt = $db->prepare("
            SELECT COUNT(*)
            FROM stock_articles sa
            INNER JOIN categories c ON c.id = sa.categorie_id
            WHERE c.admin_id = :id
        ");
        $stmt->execute(['id' => $id]);
        if ((int) $stmt->fetchColumn() > 0) {
            $out['message'] = 'Des articles de stock utilisent encore les catégories de cette boutique.';
            return $out;
        }

        /* Les lignes de caisse bloquent la suppression des produits (FK RESTRICT). */
        $stmt = $db->prepare("
            SELECT COUNT(*)
            FROM caisse_vente_lignes cvl
            INNER JOIN produits p ON p.id = cvl.produit_id
            WHERE p.admin_id = :id
        ");
        $stmt->execute(['id' => $id]);
        if ((int) $stmt->fetchColumn() > 0) {
            $out['message'] = 'Des ventes de caisse référencent les produits de cette boutique.';
            return $out;
        }

        $db->beginTransaction();

        /* Le panier est rattaché au vendeur avec une FK RESTRICT. */
        $db->prepare('DELETE FROM panier WHERE vendeur_id = :id')->execute(['id' => $id]);

        /* Données produit sans FK en cascade. */
        $childTables = [
            'produits_avis',
            'produits_genres',
            'produits_sous_categories',
            'produit_alerte_prix',
            'favoris_produit_snapshot',
        ];
        foreach ($childTables as $table) {
            $db->prepare("
                DELETE child FROM `$table` child
                INNER JOIN produits p ON p.id = child.produit_id
                WHERE p.admin_id = :id
            ")->execute(['id' => $id]);
        }

        /* Références produit nullables sans FK. */
        $refTables = [
            'client_evenements',
            'notification_log',
            'notification_segment_queue',
        ];
        foreach ($refTables as $table) {
            $db->prepare("
                UPDATE `$table` ref
                INNER JOIN produits p ON p.id = ref.produit_id
                SET ref.produit_id = NULL
                WHERE p.admin_id = :id
            ")->execute(['id' => $id]);
        }

        /* Modération d'images : par boutique et/ou par produit. */
        $db->prepare("
            DELETE pim FROM produit_image_moderation pim
            LEFT JOIN produits p ON p.id = pim.produit_id
            WHERE pim.admin_id = :id_admin OR p.admin_id = :id_produit
        ")->execute(['id_admin' => $id, 'id_produit' => $id]);

        /* Produits puis catégories (produits.categorie_id est en SET NULL). */
        $db->prepare('DELETE FROM produits WHERE admin_id = :id')->execute(['id' => $id]);
        $db->prepare('UPDATE categories SET parent_id = NULL WHERE admin_id = :id')->execute(['id' => $id]);
        $db->prepare('DELETE FROM categories WHERE admin_id = :id')->execute(['id' => $id]);

        /* Tables boutique sans FK en cascade. */
        $shopTables = [
            'boutique_slug_redirects',
            'contacts',
            'employes',
            'fcm_tokens',
            'logos',
            'notification_log',
            'platform_annonce_lectures',
            'produit_image_moderation',
            'push_campagnes_envois',
            'section4_config',
            'slider',
            'trending_config',
            'vendeur_certification_demandes',
            'vendeur_onboarding',
            'vendeur_rappels_dismissals',
            'vendeur_rappel_idees_projet',
            'videos',
            'zones_livraison',
        ];
        foreach ($shopTables as $table) {
            $db->prepare("DELETE FROM `$table` WHERE admin_id = :id")->execute(['id' => $id]);
        }

        /* Tables avec FK en cascade : suppression explicite pour les schémas plus anciens. */
        $cascadeTables = [
            'boutique_abonnements',
            'conversations_vendeur',
            'messages_vendeur_blocages',
            'prix_negociations',
        ];
        foreach ($cascadeTables as $table) {
            $db->prepare("DELETE FROM `$table` WHERE admin_id = :id")->execute(['id' => $id]);
        }
        $db->prepare('DELETE FROM vendeur_comptes_acces WHERE vendeur_admin_id = :id')->execute(['id' => $id]);

        /* Jetons de réinitialisation de mot de passe liés à l'e-mail du compte. */
        $stmt = $db->prepare('SELECT email FROM admin WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $email = (string) ($stmt->fetchColumn() ?: '');
        if ($email !== '') {
            $db->prepare('DELETE FROM admin_password_reset WHERE email = :e')->execute(['e' => $email]);
        }

        $stmt = $db->prepare("DELETE FROM admin WHERE id = :id AND role = 'vendeur'");
        $stmt->execute(['id' => $id]);
        if ($stmt->rowCount() < 1) {
            throw new RuntimeException('Boutique introuvable au moment de la suppression.');
        }

        $db->commit();
        $out['ok'] = true;
        $out['mode'] = 'hard';
        $out['message'] = 'La boutique et ses données ont été supprimées définitivement.';
        return $out;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('[super_admin] suppression définitive boutique #' . $id . ' : ' . $e->getMessage());
        $out['message'] = 'Suppression définitive impossible.';
        return $out;
    }
}

/**
 * Supprime une boutique désactivée.
 * Suppression définitive si aucun historique, sinon archivage (statut inactif + supprime_le).
 *
 * @return array{ok:bool,mode:string,message:string,label?:string}
 */
function super_admin_supprimer_boutique($vendeur_admin_id) {
    global $db;
    $id = (int) $vendeur_admin_id;
    $out = [
        'ok' => false,
        'mode' => 'error',
        'message' => '',
        'label' => '',
    ];
    if ($id <= 0) {
        $out['message'] = 'Boutique invalide.';
        return $out;
    }
    if (!super_admin_ensure_boutique_suppression_schema() || !super_admin_boutique_suppression_column_ready()) {
        $out['message'] = 'Suppression indisponible : exécutez la migration add_admin_suppression_boutique.sql.';
        return $out;
    }

    try {
        $stmt = $db->prepare("
            SELECT id, boutique_nom, nom, email, statut, supprime_le
            FROM admin
            WHERE id = :id AND role = 'vendeur'
            LIMIT 1
        ");
        $stmt->execute(['id' => $id]);
        $boutique = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$boutique) {
            $out['message'] = 'Boutique introuvable.';
            return $out;
        }
        if ((string) ($boutique['statut'] ?? '') !== 'inactif') {
            $out['message'] = 'Désactivez cette boutique avant de la supprimer.';
            return $out;
        }
        if (!empty($boutique['supprime_le'])) {
            $out['message'] = 'Cette boutique a déjà été supprimée.';
            return $out;
        }

        $label = trim((string) (($boutique['boutique_nom'] ?? '') !== '' ? $boutique['boutique_nom'] : $boutique['nom']));
        if ($label === '') {
            $label = '#' . $id;
        }
        $out['label'] = $label;

        $stmt = $db->prepare('SELECT COUNT(*) FROM commandes WHERE vendeur_id = :id');
        $stmt->execute(['id' => $id]);
        $nb_commandes = (int) $stmt->fetchColumn();

        $stmt = $db->prepare('SELECT COUNT(*) FROM caisse_ventes WHERE admin_id = :id');
        $stmt->execute(['id' => $id]);
        $nb_caisse = (int) $stmt->fetchColumn();

        if ($nb_commandes === 0 && $nb_caisse === 0) {
            $hard = super_admin_supprimer_boutique_definitivement($id, $label);
            if (!empty($hard['ok'])) {
                return $hard;
            }
            error_log('[super_admin] repli vers archivage boutique #' . $id . ' : ' . (string) ($hard['message'] ?? ''));
        }

        /* Historique à conserver : anonymisation + archivage. */
        $db->beginTransaction();
        $email = (string) ($boutique['email'] ?? '');
        if ($email !== '') {
            $db->prepare('DELETE FROM admin_password_reset WHERE email = :e')->execute(['e' => $email]);
        }
        $stmt = $db->prepare("
            UPDATE admin
            SET supprime_le = NOW(),
                statut = 'inactif',
                email = NULL,
                telephone = NULL,
                firebase_uid = NULL,
                boutique_slug = NULL,
                boutique_logo = NULL,
                boutique_couverture = NULL
            WHERE id = :id AND role = 'vendeur'
        ");
        $stmt->execute(['id' => $id]);
        if ($stmt->rowCount() < 1) {
            throw new RuntimeException('Boutique non mise à jour.');
        }
        $db->commit();

        $out['ok'] = true;
        $out['mode'] = 'archive';
        $out['message'] = 'La boutique a été supprimée. Son historique de commandes / ventes est conservé (archivage).';
        return $out;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('[super_admin] suppression boutique #' . $id . ' : ' . $e->getMessage());
        $out['message'] = 'Impossible de supprimer la boutique. Réessayez.';
        return $out;
    }
}

/**
 * KPI tableau de bord plateforme
 * @return array
 */
function super_admin_dashboard_kpis() {
    global $db;
    $out = [
        'nb_boutiques' => 0,
        'nb_boutiques_actives' => 0,
        'nb_clients' => 0,
        'nb_clients_actifs' => 0,
        'nb_commandes' => 0,
        'ca_mois' => 0.0,
        'nb_produits_catalogue' => 0,
    ];
    try {
        $suppr = super_admin_boutiques_suppression_where('admin');
        $suppr_a = super_admin_boutiques_suppression_where('a');
        $stmt = $db->query("
            SELECT
                (SELECT COUNT(*) FROM admin WHERE role = 'vendeur'" . $suppr . ") AS nb_boutiques,
                (SELECT COUNT(*) FROM admin WHERE role = 'vendeur' AND statut = 'actif'" . $suppr . ") AS nb_boutiques_actives,
                (SELECT COUNT(*) FROM users) AS nb_clients,
                (SELECT COUNT(*) FROM users WHERE statut = 'actif') AS nb_clients_actifs,
                (SELECT COUNT(*) FROM commandes WHERE statut <> 'annulee') AS nb_commandes,
                (SELECT COALESCE(SUM(montant_total), 0) FROM commandes
                 WHERE statut <> 'annulee' AND YEAR(date_commande) = YEAR(CURDATE()) AND MONTH(date_commande) = MONTH(CURDATE())) AS ca_mois,
                (SELECT COALESCE(COUNT(*), 0) FROM produits p
                 INNER JOIN admin a ON a.id = p.admin_id AND a.role = 'vendeur'" . $suppr_a . "
                 WHERE p.statut IN ('actif', 'rupture_stock')) AS nb_produits_catalogue
        ");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $out['nb_boutiques'] = (int) $row['nb_boutiques'];
            $out['nb_boutiques_actives'] = (int) $row['nb_boutiques_actives'];
            $out['nb_clients'] = (int) $row['nb_clients'];
            $out['nb_clients_actifs'] = (int) $row['nb_clients_actifs'];
            $out['nb_commandes'] = (int) $row['nb_commandes'];
            $out['ca_mois'] = (float) $row['ca_mois'];
            $out['nb_produits_catalogue'] = (int) $row['nb_produits_catalogue'];
        }
    } catch (PDOException $e) {
        // garder zéros si tables manquantes
    }
    return $out;
}

/**
 * CA plateforme pour un mois calendaire (commandes hors annulées, montant TTC).
 *
 * @return array{ca_total: float, nb_commandes: int}
 */
function super_admin_ca_pour_mois($annee, $mois) {
    global $db;
    $annee = (int) $annee;
    $mois = (int) $mois;
    if ($annee < 2000 || $annee > 2100 || $mois < 1 || $mois > 12) {
        return ['ca_total' => 0.0, 'nb_commandes' => 0];
    }
    try {
        $stmt = $db->prepare("
            SELECT
                COALESCE(SUM(montant_total), 0) AS ca_total,
                COUNT(*) AS nb_commandes
            FROM commandes
            WHERE statut <> 'annulee'
              AND YEAR(date_commande) = :y
              AND MONTH(date_commande) = :m
        ");
        $stmt->execute(['y' => $annee, 'm' => $mois]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return ['ca_total' => 0.0, 'nb_commandes' => 0];
        }
        return [
            'ca_total' => (float) $row['ca_total'],
            'nb_commandes' => (int) $row['nb_commandes'],
        ];
    } catch (PDOException $e) {
        return ['ca_total' => 0.0, 'nb_commandes' => 0];
    }
}

/**
 * Premier mois avec au moins une commande (pour limiter la navigation).
 *
 * @return array{annee: int, mois: int}|null
 */
function super_admin_ca_premier_mois_activite() {
    global $db;
    try {
        $stmt = $db->query("
            SELECT YEAR(MIN(date_commande)) AS y, MONTH(MIN(date_commande)) AS m
            FROM commandes
            WHERE statut <> 'annulee' AND date_commande IS NOT NULL
        ");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || empty($row['y']) || empty($row['m'])) {
            return null;
        }
        return ['annee' => (int) $row['y'], 'mois' => (int) $row['m']];
    } catch (PDOException $e) {
        return null;
    }
}

/**
 * Indique si la table commandes possède vendeur_id (marketplace).
 */
function super_admin_commandes_have_vendeur_id() {
    global $db;
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = false;
    try {
        $r = $db->query("SHOW COLUMNS FROM commandes LIKE 'vendeur_id'");
        $cache = $r && (bool) $r->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $cache = false;
    }
    return $cache;
}

/**
 * CA par boutique pour un mois (hors commandes annulées).
 *
 * @return array<int, array{vendeur_id: int, boutique_nom: string, nb_commandes: int, ca_total: float}>
 */
function super_admin_ca_par_boutique_mois($annee, $mois) {
    global $db;
    $annee = (int) $annee;
    $mois = (int) $mois;
    if ($annee < 2000 || $annee > 2100 || $mois < 1 || $mois > 12) {
        return [];
    }
    try {
        // CA et commandes par boutique = lignes commande_produits → produit → vendeur (boutiques avec ventes uniquement).
        $stmt = $db->prepare("
            SELECT
                a.id AS vendeur_id,
                COALESCE(NULLIF(TRIM(a.boutique_nom), ''), TRIM(a.nom), CONCAT('Boutique #', a.id)) AS boutique_nom,
                COUNT(DISTINCT c.id) AS nb_commandes,
                COALESCE(SUM(cp.prix_total), 0) AS ca_total
            FROM commandes c
            INNER JOIN commande_produits cp ON cp.commande_id = c.id
            INNER JOIN produits p ON p.id = cp.produit_id
            INNER JOIN admin a ON a.id = p.admin_id AND a.role = 'vendeur'
            WHERE c.statut <> 'annulee'
              AND YEAR(c.date_commande) = :y
              AND MONTH(c.date_commande) = :m
            GROUP BY a.id, a.boutique_nom, a.nom
            HAVING ca_total > 0
            ORDER BY ca_total DESC, boutique_nom ASC
        ");
        $stmt->execute(['y' => $annee, 'm' => $mois]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $row) {
            $ca = (float) $row['ca_total'];
            $nb = (int) $row['nb_commandes'];
            if ($ca <= 0 && $nb <= 0) {
                continue;
            }
            $out[] = [
                'vendeur_id' => (int) $row['vendeur_id'],
                'boutique_nom' => (string) $row['boutique_nom'],
                'nb_commandes' => $nb,
                'ca_total' => $ca,
            ];
        }
        return $out;
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Articles vendus par boutique pour un mois, regroupés par produit.
 *
 * @return array<int, array<int, array{produit_id: int, produit_nom: string, quantite: int, montant: float}>>
 */
function super_admin_articles_vendus_boutiques_mois($annee, $mois) {
    global $db;
    $annee = (int) $annee;
    $mois = (int) $mois;
    if ($annee < 2000 || $annee > 2100 || $mois < 1 || $mois > 12) {
        return [];
    }
    try {
        $sql = "
            SELECT
                p.admin_id AS vendeur_id,
                p.id AS produit_id,
                COALESCE(NULLIF(TRIM(p.nom), ''), CONCAT('Produit #', p.id)) AS produit_nom,
                SUM(cp.quantite) AS quantite,
                COALESCE(SUM(cp.prix_total), 0) AS montant
            FROM commande_produits cp
            INNER JOIN commandes c ON c.id = cp.commande_id
            INNER JOIN produits p ON p.id = cp.produit_id
            INNER JOIN admin a ON a.id = p.admin_id AND a.role = 'vendeur'
            WHERE c.statut <> 'annulee'
              AND YEAR(c.date_commande) = :y
              AND MONTH(c.date_commande) = :m
            GROUP BY p.admin_id, p.id, p.nom
            HAVING montant > 0
            ORDER BY p.admin_id ASC, montant DESC, produit_nom ASC
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute(['y' => $annee, 'm' => $mois]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $row) {
            $vid = (int) ($row['vendeur_id'] ?? 0);
            if ($vid <= 0) {
                continue;
            }
            if (!isset($out[$vid])) {
                $out[$vid] = [];
            }
            $out[$vid][] = [
                'produit_id' => (int) $row['produit_id'],
                'produit_nom' => (string) $row['produit_nom'],
                'quantite' => (int) $row['quantite'],
                'montant' => (float) $row['montant'],
            ];
        }
        return $out;
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Liste des mois avec CA (du plus récent au plus ancien), jusqu'à $limite entrées.
 *
 * @return array<int, array{annee: int, mois: int, ca_total: float, nb_commandes: int}>
 */
function super_admin_ca_historique_mois($limite = 24) {
    global $db;
    $limite = (int) $limite;
    if ($limite < 1) {
        $limite = 12;
    }
    if ($limite > 60) {
        $limite = 60;
    }
    try {
        $stmt = $db->prepare("
            SELECT
                YEAR(date_commande) AS annee,
                MONTH(date_commande) AS mois,
                COALESCE(SUM(montant_total), 0) AS ca_total,
                COUNT(*) AS nb_commandes
            FROM commandes
            WHERE statut <> 'annulee' AND date_commande IS NOT NULL
            GROUP BY YEAR(date_commande), MONTH(date_commande)
            ORDER BY annee DESC, mois DESC
            LIMIT " . $limite
        );
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'annee' => (int) $row['annee'],
                'mois' => (int) $row['mois'],
                'ca_total' => (float) $row['ca_total'],
                'nb_commandes' => (int) $row['nb_commandes'],
            ];
        }
        return $out;
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Journal d'audit
 */
function super_admin_log_action($super_admin_id, $action, $cible_type = null, $cible_id = null, $details = null) {
    global $db;
    try {
        require_once __DIR__ . '/../includes/client_ip.php';
        $ip = client_ip_resolve();
        if (strlen((string) $ip) > 45) {
            $ip = substr((string) $ip, 0, 45);
        }
        $stmt = $db->prepare("
            INSERT INTO super_admin_logs (super_admin_id, action, cible_type, cible_id, details, date_action, ip)
            VALUES (:sid, :act, :ctype, :cid, :det, NOW(), :ip)
        ");
        return $stmt->execute([
            'sid' => (int) $super_admin_id,
            'act' => $action,
            'ctype' => $cible_type,
            'cid' => $cible_id !== null ? (int) $cible_id : null,
            'det' => $details,
            'ip' => $ip,
        ]);
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Dernières entrées du journal
 * @return array
 */
function super_admin_logs_recent($limit = 100) {
    global $db;
    $limit = max(1, min(500, (int) $limit));
    try {
        $stmt = $db->prepare("
            SELECT l.*, s.email AS super_admin_email, s.nom AS super_admin_nom, s.prenom AS super_admin_prenom
            FROM super_admin_logs l
            INNER JOIN super_admin s ON s.id = l.super_admin_id
            ORDER BY l.date_action DESC
            LIMIT $limit
        ");
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return $rows ? $rows : [];
    } catch (PDOException $e) {
        return [];
    }
}

/* ================= Téléphone de connexion et invitations ================= */

/** Adresse du compte principal de l'administration (marqué une fois, à la création de la colonne). */
if (!defined('SUPER_ADMIN_PRINCIPAL_EMAIL')) {
    define('SUPER_ADMIN_PRINCIPAL_EMAIL', 'vrolingmendy0@gmail.com');
}

/**
 * Colonne « telephone » (connexion par numéro) et table des invitations : créées une fois si absentes.
 */
function super_admin_ensure_acces_schema() {
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    global $db;
    $ok = false;
    try {
        /* Compte principal de l'administration : ne peut pas être désactivé par un autre administrateur */
        if (!$db->query("SHOW COLUMNS FROM super_admin LIKE 'principal'")->fetchColumn()) {
            $db->exec("ALTER TABLE super_admin ADD COLUMN principal TINYINT(1) NOT NULL DEFAULT 0");
            $db->prepare("UPDATE super_admin SET principal = 1 WHERE email = :e")->execute(['e' => SUPER_ADMIN_PRINCIPAL_EMAIL]);
        }
        if (!$db->query("SHOW COLUMNS FROM super_admin LIKE 'telephone'")->fetchColumn()) {
            $db->exec("ALTER TABLE super_admin ADD COLUMN telephone VARCHAR(20) NULL DEFAULT NULL AFTER email, ADD UNIQUE KEY uk_super_admin_telephone (telephone)");
        }
        $db->exec("
            CREATE TABLE IF NOT EXISTS super_admin_invitation_liens (
                id INT AUTO_INCREMENT PRIMARY KEY,
                jeton_hash CHAR(64) NOT NULL,
                note VARCHAR(190) NULL,
                cree_par INT NOT NULL,
                date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                expire_le DATETIME NOT NULL,
                utilisee_le DATETIME NULL,
                super_admin_id INT NULL,
                annulee TINYINT(1) NOT NULL DEFAULT 0,
                UNIQUE KEY uk_sa_invitation_jeton (jeton_hash),
                KEY idx_sa_invitation_cree_par (cree_par)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $ok = true;
    } catch (PDOException $e) {
        error_log('[super_admin] schéma accès : ' . $e->getMessage());
    }
    return $ok;
}

/**
 * Numéro au format international, chiffres seuls (« 77 123 45 67 » → 221771234567).
 */
function super_admin_phone_digits($telephone) {
    $d = preg_replace('/\D+/', '', (string) $telephone);
    if (strpos($d, '00') === 0) {
        $d = substr($d, 2);
    }
    if (strlen($d) === 9 && preg_match('/^[37]/', $d)) {
        $d = '221' . $d;
    }
    return (strlen($d) >= 8 && strlen($d) <= 15) ? $d : '';
}

/**
 * @return array|false
 */
function get_super_admin_by_telephone($telephone) {
    global $db;
    $d = super_admin_phone_digits($telephone);
    if ($d === '' || !super_admin_ensure_acces_schema()) {
        return false;
    }
    try {
        $stmt = $db->prepare("SELECT * FROM super_admin WHERE telephone = :t LIMIT 1");
        $stmt->execute(['t' => $d]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $row : false;
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Définit (ou retire, si vide) le numéro de connexion d'un super admin.
 *
 * @return string '' si enregistré, sinon le message d'erreur
 */
function super_admin_set_telephone($id, $telephone) {
    global $db;
    if (!super_admin_ensure_acces_schema()) {
        return 'Mise à jour impossible pour le moment.';
    }
    $telephone = trim((string) $telephone);
    $d = $telephone === '' ? null : super_admin_phone_digits($telephone);
    if ($d === '') {
        return 'Numéro invalide : indiquez-le avec l’indicatif (ex. +221 77 123 45 67).';
    }
    if ($d !== null) {
        $autre = get_super_admin_by_telephone($d);
        if ($autre && (int) $autre['id'] !== (int) $id) {
            return 'Ce numéro est déjà utilisé par un autre compte super admin.';
        }
    }
    try {
        $stmt = $db->prepare("UPDATE super_admin SET telephone = :t WHERE id = :id");
        $stmt->execute(['t' => $d, 'id' => (int) $id]);
        return '';
    } catch (PDOException $e) {
        return 'Mise à jour impossible pour le moment.';
    }
}

/**
 * @return array|false
 */
function get_super_admin_by_firebase_uid($uid) {
    global $db;
    $uid = trim((string) $uid);
    if ($uid === '') {
        return false;
    }
    try {
        $stmt = $db->prepare("SELECT * FROM super_admin WHERE firebase_uid = :u LIMIT 1");
        $stmt->execute(['u' => $uid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $row : false;
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Invite un administrateur : son compte est créé « en attente », sans mot de passe.
 * Il l'active en ouvrant le lien reçu par e-mail, puis se connecte avec un code reçu par e-mail.
 * Une adresse déjà invitée (compte en attente) reçoit un nouveau lien, l'ancien ne marche plus.
 *
 * @return array{success: bool, message: string, jeton?: string, super_admin_id?: int}
 */
function super_admin_inviter($prenom, $nom, $email, $cree_par, $jours = 7) {
    global $db;
    $prenom = mb_substr(trim((string) $prenom), 0, 120, 'UTF-8');
    $nom = mb_substr(trim((string) $nom), 0, 120, 'UTF-8');
    $email = mb_strtolower(trim((string) $email), 'UTF-8');
    if ($prenom === '' || $nom === '') {
        return ['success' => false, 'message' => 'Le prénom et le nom sont obligatoires.'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'message' => 'L’adresse e-mail n’est pas valide.'];
    }
    if (!super_admin_ensure_acces_schema()) {
        return ['success' => false, 'message' => 'Invitation impossible pour le moment.'];
    }
    $existant = get_super_admin_by_email($email);
    if ($existant && ($existant['statut'] ?? '') !== 'en_attente') {
        return ['success' => false, 'message' => 'Cette adresse a déjà un compte administrateur.'];
    }
    $jeton = bin2hex(random_bytes(24));
    try {
        $db->beginTransaction();
        if ($existant) {
            $sa_id = (int) $existant['id'];
            $db->prepare("UPDATE super_admin SET prenom = :p, nom = :n WHERE id = :id")
                ->execute(['p' => $prenom, 'n' => $nom, 'id' => $sa_id]);
            /* Nouveau lien : les précédents ne marchent plus */
            $db->prepare("UPDATE super_admin_invitation_liens SET annulee = 1 WHERE super_admin_id = :id AND utilisee_le IS NULL")
                ->execute(['id' => $sa_id]);
        } else {
            $db->prepare("
                INSERT INTO super_admin (nom, prenom, email, password, date_creation, statut)
                VALUES (:n, :p, :e, NULL, NOW(), 'en_attente')
            ")->execute(['n' => $nom, 'p' => $prenom, 'e' => $email]);
            $sa_id = (int) $db->lastInsertId();
        }
        $db->prepare("
            INSERT INTO super_admin_invitation_liens (jeton_hash, note, cree_par, date_creation, expire_le, super_admin_id)
            VALUES (:h, :note, :c, NOW(), DATE_ADD(NOW(), INTERVAL :j DAY), :sa)
        ")->execute([
            'h' => hash('sha256', $jeton),
            'note' => mb_substr($email, 0, 190, 'UTF-8'),
            'c' => (int) $cree_par,
            'j' => max(1, min(30, (int) $jours)),
            'sa' => $sa_id,
        ]);
        $db->commit();
    } catch (PDOException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('[super_admin] invitation : ' . $e->getMessage());
        return ['success' => false, 'message' => 'Invitation impossible pour le moment.'];
    }
    super_admin_log_action((int) $cree_par, 'super_admin_invite', 'super_admin', $sa_id, $email);
    return ['success' => true, 'message' => '', 'jeton' => $jeton, 'super_admin_id' => $sa_id];
}

/**
 * Invitation encore utilisable, avec le compte invité (en attente).
 *
 * @return array|false invitation + invite_prenom, invite_nom, invite_email
 */
function super_admin_invitation_valide($jeton) {
    global $db;
    $jeton = trim((string) $jeton);
    if (!preg_match('/^[a-f0-9]{48}$/', $jeton) || !super_admin_ensure_acces_schema()) {
        return false;
    }
    try {
        $stmt = $db->prepare("
            SELECT i.*, s.prenom AS invite_prenom, s.nom AS invite_nom, s.email AS invite_email
            FROM super_admin_invitation_liens i
            JOIN super_admin s ON s.id = i.super_admin_id AND s.statut = 'en_attente'
            WHERE i.jeton_hash = :h AND i.utilisee_le IS NULL AND i.annulee = 0 AND i.expire_le > NOW()
            LIMIT 1
        ");
        $stmt->execute(['h' => hash('sha256', $jeton)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $row : false;
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Active le compte invité. Ouvrir le lien reçu prouve que l'adresse est bien à la personne.
 *
 * @return array|false le compte activé
 */
function super_admin_invitation_accepter($jeton) {
    global $db;
    $inv = super_admin_invitation_valide($jeton);
    if (!$inv) {
        return false;
    }
    try {
        $db->beginTransaction();
        /* Verrou : une invitation ne sert qu'une fois, même avec deux clics simultanés */
        $lock = $db->prepare("SELECT id FROM super_admin_invitation_liens WHERE id = :id AND utilisee_le IS NULL AND annulee = 0 FOR UPDATE");
        $lock->execute(['id' => (int) $inv['id']]);
        if (!$lock->fetchColumn()) {
            $db->rollBack();
            return false;
        }
        $sa_id = (int) $inv['super_admin_id'];
        $db->prepare("UPDATE super_admin SET statut = 'actif' WHERE id = :id AND statut = 'en_attente'")->execute(['id' => $sa_id]);
        $db->prepare("UPDATE super_admin_invitation_liens SET utilisee_le = NOW() WHERE id = :id")->execute(['id' => (int) $inv['id']]);
        $db->commit();
    } catch (PDOException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('[super_admin] activation invitation : ' . $e->getMessage());
        return false;
    }
    super_admin_log_action((int) $inv['cree_par'], 'invitation_acceptee', 'super_admin', $sa_id, (string) $inv['invite_email']);
    return get_super_admin_by_id($sa_id);
}

/**
 * Retire une invitation pas encore acceptée : le compte en attente est supprimé.
 */
function super_admin_invitation_retirer($super_admin_id) {
    global $db;
    try {
        $db->beginTransaction();
        $st = $db->prepare("DELETE FROM super_admin WHERE id = :id AND statut = 'en_attente'");
        $st->execute(['id' => (int) $super_admin_id]);
        $ok = $st->rowCount() > 0;
        if ($ok) {
            $db->prepare("UPDATE super_admin_invitation_liens SET annulee = 1 WHERE super_admin_id = :id AND utilisee_le IS NULL")
                ->execute(['id' => (int) $super_admin_id]);
        }
        $db->commit();
        return $ok;
    } catch (PDOException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return false;
    }
}

/**
 * Lien d'activation à mettre dans l'e-mail (adresse complète du site).
 */
function super_admin_invitation_lien($jeton) {
    require_once __DIR__ . '/../includes/site_url.php';
    return rtrim(get_site_base_url(), '/') . '/invitation-admin.php?jeton=' . rawurlencode((string) $jeton);
}

/**
 * Envoie l'e-mail d'invitation. En local (sans serveur d'envoi), le lien est écrit dans un journal de test.
 */
function super_admin_invitation_envoyer_mail($email, $prenom, $lien, $invite_par) {
    require_once __DIR__ . '/../services/mail_gabarit.php';
    $html = mail_gabarit_page(
        $invite_par . ' vous invite comme administrateur de COLObanes',
        'Votre accès administrateur',
        'Bonjour ' . htmlspecialchars((string) $prenom) . ',<br>' . htmlspecialchars((string) $invite_par)
            . ' vous a ajouté comme <strong>administrateur</strong> de COLObanes.',
        mail_gabarit_bouton('Activer mon compte', (string) $lien),
        'Ensuite, connectez-vous avec cette adresse e-mail : vous recevrez un code à chaque connexion, sans mot de passe.<br>'
            . 'Le lien est valable 7 jours. Si vous n’attendiez pas cette invitation, ignorez cet e-mail.'
    );

    require_once __DIR__ . '/../includes/app_env.php';
    if (app_is_local()) {
        $dir = __DIR__ . '/../storage/auth_codes_local';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($dir . '/codes.log', date('c') . " invitation_admin $email $lien\n", FILE_APPEND | LOCK_EX);
        return true;
    }
    require_once __DIR__ . '/../includes/composer_autoload.php';
    app_composer_autoload();
    require_once __DIR__ . '/../services/mail.php';
    try {
        $r = mail_send((string) $email, 'Votre accès administrateur COLObanes', $html, true);
    } catch (Throwable $e) {
        $r = ['success' => false, 'error' => $e->getMessage()];
    }
    if (empty($r['success'])) {
        error_log('[super_admin] e-mail d’invitation : ' . ($r['error'] ?? ''));
        return false;
    }
    return true;
}
