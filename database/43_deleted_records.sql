-- =====================================================================
-- 43 — Papelera: copia (JSON) de cada registro eliminado, para poder
--      restaurarlo y para saber quien lo borro y cuando.
--      Esta tabla faltaba en la base de produccion, por eso el modulo de
--      Papelera y el rastreo de eliminados no guardaban nada.
-- =====================================================================

CREATE TABLE IF NOT EXISTS `deleted_records` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `module` VARCHAR(60) NOT NULL,
  `table_name` VARCHAR(60) NOT NULL,
  `record_id` INT NOT NULL,
  `label` VARCHAR(255) DEFAULT NULL,
  `data` MEDIUMTEXT NOT NULL,
  `deleted_by` INT DEFAULT NULL,
  `deleted_by_name` VARCHAR(150) DEFAULT NULL,
  `deleted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `restored` TINYINT(1) NOT NULL DEFAULT 0,
  `restored_at` DATETIME DEFAULT NULL,
  `restored_by_name` VARCHAR(150) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_del_module` (`module`),
  KEY `idx_del_restored` (`restored`),
  KEY `idx_del_deleted_at` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
