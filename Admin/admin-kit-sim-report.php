<?php
include 'layouts/session.php';
require_once 'layouts/config.php';
require_once 'layouts/auth-guard.php';
require_once 'layouts/helpers.php';
require_role([1, 2, 6, 3, 5]);

// Filtros (seleccion multiple)
$filter_brands  = array_values(array_unique(array_filter(array_map('intval', (array) ($_GET["brand_id"] ?? [])), function ($v) { return $v > 0; })));
$filter_classes = array_values(array_unique(array_filter(array_map('intval', (array) ($_GET["classification_id"] ?? [])), function ($v) { return $v > 0; })));
$filter_generos = array_values(array_filter((array) ($_GET["genero"] ?? []), function ($v) { return in_array($v, ["hombre", "mujer"], true); }));

$conds = []; $params = []; $types = "";
if (!empty($filter_brands))  { $ph = implode(",", array_fill(0, count($filter_brands), "?"));  $conds[] = "s.brand_id IN ($ph)";          foreach ($filter_brands as $v) { $params[] = $v; $types .= "i"; } }
if (!empty($filter_classes)) { $ph = implode(",", array_fill(0, count($filter_classes), "?")); $conds[] = "s.classification_id IN ($ph)"; foreach ($filter_classes as $v) { $params[] = $v; $types .= "i"; } }
if (!empty($filter_generos)) { $ph = implode(",", array_fill(0, count($filter_generos), "?")); $conds[] = "s.genero IN ($ph)";             foreach ($filter_generos as $v) { $params[] = $v; $types .= "s"; } }
$where = $conds ? (" WHERE " . implode(" AND ", $conds)) : "";

$sql = "SELECT s.id, s.name, s.kit_quantity, s.genero, s.brand_id, s.classification_id,
               cl.name AS classification_name, b.name AS brand_name,
               COUNT(i.id) AS num_items,
               COALESCE(SUM(i.unit_price * i.quantity * (1 + i.iva_rate/100)), 0) AS total
        FROM kit_simulations s
        LEFT JOIN client_classifications cl ON cl.id = s.classification_id
        LEFT JOIN brands b ON b.id = s.brand_id
        LEFT JOIN kit_simulation_items i ON i.simulation_id = s.id
        $where
        GROUP BY s.id
        ORDER BY s.id DESC";
$stmt = mysqli_prepare($link, $sql);
if ($params) { mysqli_stmt_bind_param($stmt, $types, ...$params); }
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$sims = [];
while ($r = mysqli_fetch_assoc($res)) { $sims[] = $r; }

$byBrand = [];
foreach ($sims as $s) {
    $bn = $s["brand_name"] !== null && $s["brand_name"] !== "" ? $s["brand_name"] : "Sin marca";
    $byBrand[$bn][] = $s;
}
ksort($byBrand);

$matrix = [];
$matrix_has_noclass = false;
foreach ($sims as $s) {
    $bn  = $s["brand_name"] !== null && $s["brand_name"] !== "" ? $s["brand_name"] : "Sin marca";
    $cid = $s["classification_id"] !== null ? (int) $s["classification_id"] : 0;
    if ($cid === 0) $matrix_has_noclass = true;
    if (!isset($matrix[$bn][$cid])) { $matrix[$bn][$cid] = ["value" => (float) $s["total"], "count" => 1]; }
    else { $matrix[$bn][$cid]["count"]++; }
}
ksort($matrix);

$matrix_cols = [];
$cf = mysqli_query($link, "SELECT id, name FROM client_classifications ORDER BY id");
while ($x = mysqli_fetch_assoc($cf)) { $matrix_cols[] = $x; }
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Reporte Presupuesto Kits | Detallia</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; color: #2d3748; margin: 24px; }
        .header { border-bottom: 2px solid #556ee6; padding-bottom: 10px; margin-bottom: 14px; }
        h1 { font-size: 18px; margin: 0; }
        h2 { font-size: 14px; margin: 18px 0 6px; }
        .meta { color: #74788d; font-size: 12px; margin-top: 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th, td { border: 1px solid #c9ccd6; padding: 5px 7px; font-size: 11px; text-align: left; }
        th { background: #f1f3f9; }
        .num { text-align: right; }
        .brandhdr th { background: #e9ecf5; }
        @media print { .no-print { display: none; } @page { size: landscape; margin: 10mm; } }
    </style>
</head>
<body>
    <div class="header">
        <h1>Presupuesto Kits — Reporte de costos</h1>
        <div class="meta">Fecha de impresión: <?php echo date("d/m/Y H:i"); ?> · <?php echo count($sims); ?> presupuesto(s)</div>
    </div>

    <div class="no-print" style="margin-bottom:12px;">
        <button onclick="window.print()">Imprimir / Guardar PDF</button>
    </div>

    <h2>Costo por kit — Marca × Clasificación</h2>
    <table>
        <thead>
            <tr>
                <th>Marca</th>
                <?php foreach ($matrix_cols as $mc): ?><th class="num"><?php echo htmlspecialchars($mc["name"]); ?></th><?php endforeach; ?>
                <?php if ($matrix_has_noclass): ?><th class="num">Sin clasif.</th><?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($matrix as $bn => $cells): ?>
                <tr>
                    <td><?php echo htmlspecialchars($bn); ?></td>
                    <?php foreach ($matrix_cols as $mc): $cell = $cells[(int) $mc["id"]] ?? null; ?>
                        <td class="num"><?php echo $cell ? ('$' . number_format($cell["value"], 2)) : '—'; ?></td>
                    <?php endforeach; ?>
                    <?php if ($matrix_has_noclass): $cell = $cells[0] ?? null; ?>
                        <td class="num"><?php echo $cell ? ('$' . number_format($cell["value"], 2)) : '—'; ?></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($matrix)): ?><tr><td colspan="<?php echo count($matrix_cols) + 2; ?>" style="text-align:center;">Sin datos.</td></tr><?php endif; ?>
        </tbody>
    </table>

    <h2>Detalle por marca</h2>
    <?php foreach ($byBrand as $bn => $items): ?>
        <?php $brandTotal = 0; foreach ($items as $it) { $brandTotal += $it["total"] * max(1, (int) $it["kit_quantity"]); } ?>
        <table>
            <thead>
                <tr class="brandhdr"><th colspan="6"><?php echo htmlspecialchars($bn); ?> — <?php echo count($items); ?> kit(s) · Valor total marca: $<?php echo number_format($brandTotal, 2); ?></th></tr>
                <tr>
                    <th>Clasificación</th><th>Género</th><th>Presupuesto</th>
                    <th class="num">Cant. kits</th><th class="num">Valor por kit</th><th class="num">Valor total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $s): $kq = max(1, (int) $s["kit_quantity"]); ?>
                    <tr>
                        <td><?php echo htmlspecialchars($s["classification_name"] ?? "—"); ?></td>
                        <td><?php echo !empty($s["genero"]) ? ($s["genero"] === 'mujer' ? 'Mujer' : 'Hombre') : '—'; ?></td>
                        <td><?php echo htmlspecialchars($s["name"]); ?></td>
                        <td class="num"><?php echo $kq; ?></td>
                        <td class="num">$<?php echo number_format($s["total"], 2); ?></td>
                        <td class="num">$<?php echo number_format($s["total"] * $kq, 2); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <br>
    <?php endforeach; ?>
    <?php if (empty($byBrand)): ?><p style="text-align:center;">No hay presupuestos para los filtros seleccionados.</p><?php endif; ?>
</body>
</html>
