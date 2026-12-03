-- =====================================================================
-- 41 — Vincular los productos del presupuesto (kit_simulation_items)
--      a un articulo del inventario cuando este exista.
--      article_id NULL = producto de texto libre (aun no en inventario).
--      Necesario para poder convertir un presupuesto en Kit oficial:
--      solo se permite cuando TODOS los items tienen article_id.
-- =====================================================================

ALTER TABLE `kit_simulation_items`
    ADD COLUMN `article_id` INT DEFAULT NULL AFTER `product_name`,
    ADD KEY `fk_kitsimitem_article` (`article_id`),
    ADD CONSTRAINT `fk_kitsimitem_article`
        FOREIGN KEY (`article_id`) REFERENCES `articles` (`id`) ON DELETE SET NULL;
