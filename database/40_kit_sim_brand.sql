-- Migracion 40: marca en el presupuesto de kit (simulador)
ALTER TABLE `kit_simulations`
  ADD COLUMN `brand_id` INT DEFAULT NULL AFTER `classification_id`,
  ADD KEY `fk_kitsim_brand` (`brand_id`),
  ADD CONSTRAINT `fk_kitsim_brand` FOREIGN KEY (`brand_id`) REFERENCES `brands` (`id`) ON DELETE SET NULL;
