<?php
include 'layouts/session.php';
require_once 'layouts/config.php';
require_once 'layouts/auth-guard.php';
require_once 'layouts/helpers.php';
require_role([1, 2, 3, 6]);

$STATUS_LABELS = [
    'pendiente' => 'Pendiente', 'entregado' => 'Entregado',
    'devuelto' => 'Devuelto', 'cancelado' => 'Entrega cancelada',
];

// Filtros multiseleccion (campo[])
$strArr = function ($key) {
    return array_values(array_unique(array_filter(array_map(function ($v) { return trim((string) $v); }, (array) ($_GET[$key] ?? [])), function ($v) { return $v !== ""; })));
};
$intArr = function ($key) {
    return array_values(array_unique(array_filter(array_map('intval', (array) ($_GET[$key] ?? [])), function ($v) { return $v > 0; })));
};
$filter_provincias = $strArr("provincia");
$filter_ciudades   = $strArr("ciudad");
$filter_zonas      = $strArr("zona");
$filter_brands     = $intArr("brand_id");
$filter_classes    = $intArr("classification_id");
$filter_carriers   = $intArr("carrier");
$filter_estados    = array_values(array_filter($strArr("estado"), function ($v) use ($STATUS_LABELS) { return isset($STATUS_LABELS[$v]); }));
$filter_fechas     = array_values(array_filter($strArr("fecha"), function ($v) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v); }));

$sql = "SELECT c.id, c.name, c.contact_name, c.account_executive, c.ciudad, c.zona, c.provincia, c.address,
               cl.name AS classification_name, b.name AS brand_name,
               COALESCE(rd.status,'pendiente') AS rstatus, rd.delivery_date,
               ca.name AS carrier_name
        FROM clients c
        LEFT JOIN client_classifications cl ON cl.id = c.classification_id
        LEFT JOIN brands b ON b.id = c.brand_id
        LEFT JOIN route_deliveries rd ON rd.client_id = c.id
        LEFT JOIN carriers ca ON ca.id = rd.carrier_id";
$conds = []; $params = []; $types = "";
$addIn = function ($column, $values, $type) use (&$conds, &$params, &$types) {
    if (empty($values)) return;
    $ph = implode(",", array_fill(0, count($values), "?"));
    $conds[] = "$column IN ($ph)";
    foreach ($values as $v) { $params[] = $v; $types .= $type; }
};
$addIn("c.provincia", $filter_provincias, "s");
$addIn("c.ciudad", $filter_ciudades, "s");
$addIn("c.zona", $filter_zonas, "s");
$addIn("c.brand_id", $filter_brands, "i");
$addIn("c.classification_id", $filter_classes, "i");
$addIn("COALESCE(rd.status,'pendiente')", $filter_estados, "s");
$addIn("rd.carrier_id", $filter_carriers, "i");
$addIn("rd.delivery_date", $filter_fechas, "s");

// Busqueda por columna (misma que la lista) para que el PDF respete el filtro
$routes_col_search_map = [
    "cs1" => "c.name", "cs2" => "c.contact_name", "cs3" => "c.account_executive",
    "cs4" => "cl.name", "cs5" => "b.name", "cs6" => "c.ciudad", "cs7" => "c.zona",
    "cs8" => "c.provincia", "cs10" => "ca.name",
];
foreach ($routes_col_search_map as $p => $expr) {
    $v = trim($_GET[$p] ?? "");
    if ($v !== "") { $conds[] = "$expr LIKE ?"; $params[] = "%" . $v . "%"; $types .= "s"; }
}

if ($conds) { $sql .= " WHERE " . implode(" AND ", $conds); }
$sql .= " ORDER BY c.contact_name ASC, c.name ASC";
$stmt = mysqli_prepare($link, $sql);
if ($params) { mysqli_stmt_bind_param($stmt, $types, ...$params); }
mysqli_stmt_execute($stmt);
$rows = mysqli_stmt_get_result($stmt);

$carrier_names = [];
if (!empty($filter_carriers)) {
    $ph = implode(",", array_fill(0, count($filter_carriers), "?"));
    $cs = mysqli_prepare($link, "SELECT name FROM carriers WHERE id IN ($ph)");
    mysqli_stmt_bind_param($cs, str_repeat("i", count($filter_carriers)), ...$filter_carriers);
    mysqli_stmt_execute($cs);
    $cr = mysqli_stmt_get_result($cs);
    while ($cc = mysqli_fetch_assoc($cr)) { $carrier_names[] = $cc["name"]; }
}
$carrier_name = implode(", ", $carrier_names);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Hoja de ruta | Detallia</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; color: #2d3748; margin: 24px; }
        .header { display: flex; align-items: center; justify-content: space-between; border-bottom: 2px solid #556ee6; padding-bottom: 12px; margin-bottom: 14px; }
        h1 { font-size: 18px; margin: 0; }
        .meta { color: #74788d; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #c9ccd6; padding: 5px 6px; font-size: 11px; text-align: left; vertical-align: top; }
        th { background: #f1f3f9; }
        .box { width: 16px; height: 16px; border: 1.5px solid #555; display: inline-block; }
        .firma { margin-top: 36px; font-size: 12px; }
        @media print { .no-print { display: none; } @page { size: landscape; margin: 10mm; } }
    </style>
</head>
<body>
    <div class="header">
        <h1>Hoja de ruta — Detallia</h1>
        <div class="meta">
            <?php echo $carrier_name ? ("Transportador: <strong>" . htmlspecialchars($carrier_name) . "</strong><br>") : ""; ?>
            Fecha de impresión: <?php echo date("d/m/Y H:i"); ?>
            <?php
            $fl = [];
            if (!empty($filter_estados)) $fl[] = "Estado: " . implode(", ", array_map(function ($e) use ($STATUS_LABELS) { return $STATUS_LABELS[$e]; }, $filter_estados));
            if (!empty($filter_ciudades)) $fl[] = "Ciudad: " . implode(", ", $filter_ciudades);
            if (!empty($filter_zonas)) $fl[] = "Zona: " . implode(", ", $filter_zonas);
            if (!empty($filter_provincias)) $fl[] = "Provincia: " . implode(", ", $filter_provincias);
            if (!empty($filter_fechas)) $fl[] = "Fecha entrega: " . implode(", ", array_map(function ($f) { return date("d/m/Y", strtotime($f)); }, $filter_fechas));
            echo $fl ? ("<br>" . htmlspecialchars(implode(" · ", $fl))) : "";
            ?>
        </div>
    </div>

    <div class="no-print" style="margin-bottom:12px;">
        <button onclick="window.print()">Imprimir / Guardar PDF</button>
    </div>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Empresa</th>
                <th>Contacto</th>
                <th>Ejecutivo de cuenta</th>
                <th>Clasif.</th>
                <th>Marca</th>
                <th>Ciudad</th>
                <th>Zona</th>
                <th>Dirección</th>
                <th>Estado</th>
                <th>Entregado<br>(visto)</th>
                <th>Fecha<br>entrega</th>
                <th>Comentario / incidencia</th>
            </tr>
        </thead>
        <tbody>
            <?php $n = 0; while ($r = mysqli_fetch_assoc($rows)): $n++; ?>
                <tr>
                    <td><?php echo $n; ?></td>
                    <td><?php echo htmlspecialchars($r["contact_name"] ?? ""); ?></td>
                    <td><?php echo htmlspecialchars($r["name"]); ?></td>
                    <td><?php echo htmlspecialchars($r["account_executive"] ?? ""); ?></td>
                    <td><?php echo htmlspecialchars($r["classification_name"] ?? ""); ?></td>
                    <td><?php echo htmlspecialchars($r["brand_name"] ?? ""); ?></td>
                    <td><?php echo htmlspecialchars($r["ciudad"] ?? ""); ?></td>
                    <td><?php echo htmlspecialchars($r["zona"] ?? ""); ?></td>
                    <td><?php echo htmlspecialchars($r["address"] ?? ""); ?></td>
                    <td><?php echo htmlspecialchars($STATUS_LABELS[$r["rstatus"]] ?? $r["rstatus"]); ?></td>
                    <td style="text-align:center;"><span class="box"></span></td>
                    <td style="min-width:70px;">&nbsp;</td>
                    <td style="min-width:150px;">&nbsp;</td>
                </tr>
            <?php endwhile; ?>
            <?php if ($n === 0): ?>
                <tr><td colspan="13" style="text-align:center;">No hay registros para los filtros seleccionados.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="firma">
        Transportador: ______________________________ &nbsp;&nbsp;&nbsp;
        Firma: ______________________________ &nbsp;&nbsp;&nbsp;
        Fecha: ____________________
    </div>
</body>
</html>
