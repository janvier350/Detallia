-- Migracion 38: genero (hombre/mujer) en kits y en simulador de kits
-- Permite diferenciar el kit por genero. En Rutas, al marcar Entregado, se
-- usa tambien el genero del cliente para elegir el kit correcto.

ALTER TABLE `kits`
  ADD COLUMN `genero` VARCHAR(10) DEFAULT NULL AFTER `classification_id`;

ALTER TABLE `kit_simulations`
  ADD COLUMN `genero` VARCHAR(10) DEFAULT NULL AFTER `classification_id`;
