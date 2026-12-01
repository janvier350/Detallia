-- Migracion 39: confirmacion de direccion del cliente
-- Marca si la direccion del contacto fue revisada/confirmada.

ALTER TABLE `clients`
  ADD COLUMN `address_confirmed` TINYINT(1) NOT NULL DEFAULT 0 AFTER `address`,
  ADD COLUMN `address_confirmed_at` DATETIME DEFAULT NULL AFTER `address_confirmed`;
