-- =====================================================================
-- 42 — Permitir 3 decimales en el precio unitario de los productos del
--      presupuesto (kit_simulation_items), igual que en las compras.
-- =====================================================================

ALTER TABLE `kit_simulation_items`
    MODIFY COLUMN `unit_price` DECIMAL(12,3) NOT NULL DEFAULT 0.000;
