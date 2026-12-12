-- =============================================================================
-- Suppression / archivage des boutiques désactivées (Super Admin)
-- =============================================================================
-- supprime_le : date à laquelle la boutique a été supprimée depuis le back-office.
-- Les boutiques archivées (historique de commandes / ventes) sont masquées de la
-- liste des boutiques mais leurs commandes restent rattachées au compte.
--
-- Migration idempotente : la colonne peut déjà avoir été créée à chaud par
-- super_admin_ensure_boutique_suppression_schema().
-- =============================================================================

SET @has_col := (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'admin'
    AND COLUMN_NAME = 'supprime_le'
);
SET @sql := IF(
  @has_col = 0,
  'ALTER TABLE `admin` ADD COLUMN `supprime_le` DATETIME NULL DEFAULT NULL COMMENT ''Date de suppression/archivage de la boutique (masquée du back-office)''',
  'DO 0'
);
PREPARE stmt_col FROM @sql;
EXECUTE stmt_col;
DEALLOCATE PREPARE stmt_col;

SET @has_idx := (
  SELECT COUNT(*)
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'admin'
    AND INDEX_NAME = 'idx_admin_supprime_le'
);
SET @sql := IF(
  @has_idx = 0,
  'ALTER TABLE `admin` ADD KEY `idx_admin_supprime_le` (`supprime_le`)',
  'DO 0'
);
PREPARE stmt_idx FROM @sql;
EXECUTE stmt_idx;
DEALLOCATE PREPARE stmt_idx;
