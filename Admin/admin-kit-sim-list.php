<?php
include 'layouts/session.php';
require_once 'layouts/config.php';
require_once 'layouts/auth-guard.php';
require_once 'layouts/helpers.php';
require_role([1, 2, 6, 3, 5]);

$can_edit = in_array((int) $_SESSION["role_id"], [1, 2, 3, 5], true);
$can_make_kit = in_array((int) $_SESSION["role_id"], [1, 2, 6], true); // quienes pueden crear kits
$success_msg = "";

// ---------------------------------------------------------------
// Eliminar
// ---------------------------------------------------------------
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "delete") {
    $id = (int) ($_POST["id"] ?? 0);
    if ($id > 0) {
        // Guardamos copia en la papelera antes de borrar (items se borran en cascada)
        $snap = snapshot_record($link, "kit_simulations", $id, [['table' => 'kit_simulation_items', 'fk' => 'simulation_id']]);
        $lbl  = $snap ? ($snap['parent']['name'] ?? ('#' . $id)) : ('#' . $id);
        $stmt = mysqli_prepare($link, "DELETE FROM kit_simulations WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $id);
        if (mysqli_stmt_execute($stmt)) {
            archive_snapshot($link, "Simulador de kits", "kit_simulations", $id, $lbl, $snap);
        }
        $_SESSION["flash_success"] = "Simulacro eliminado. Puedes recuperarlo desde la Papelera.";
        log_activity($link, "elimino", "Simulador de kits", "Elimino simulacro #" . $id);
        header("location: admin-kit-sim-list.php");
        exit;
    }
}

// ---------------------------------------------------------------
// Duplicar (copia cabecera + productos)
// ---------------------------------------------------------------
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "duplicate") {
    $id = (int) ($_POST["id"] ?? 0);
    $src = null;
    if ($id > 0) {
        $stmt = mysqli_prepare($link, "SELECT * FROM kit_simulations WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $id);
        mysqli_stmt_execute($stmt);
        $src = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    }
    if ($src) {
        $newName   = mb_substr($src["name"] . " (copia)", 0, 150);
        $today     = date("Y-m-d");
        $classId   = $src["classification_id"] !== null ? (int) $src["classification_id"] : null;
        $brandId   = $src["brand_id"] !== null ? (int) $src["brand_id"] : null;
        $genero    = in_array($src["genero"] ?? "", ["hombre", "mujer"], true) ? $src["genero"] : null;
        $kitQty    = max(1, (int) ($src["kit_quantity"] ?? 1));
        $imagePath = $src["image_path"];
        $notes     = $src["notes"];
        $createdBy = (int) $_SESSION["id"];
        $ins = mysqli_prepare($link, "INSERT INTO kit_simulations (name, sim_date, classification_id, brand_id, genero, kit_quantity, image_path, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($ins, "ssiisissi", $newName, $today, $classId, $brandId, $genero, $kitQty, $imagePath, $notes, $createdBy);
        mysqli_stmt_execute($ins);
        $newId = mysqli_insert_id($link);

        // Copiar items
        mysqli_query($link, "INSERT INTO kit_simulation_items (simulation_id, product_name, provider_id, provider_name, unit_price, iva_rate, quantity, sort_order)
                             SELECT " . (int) $newId . ", product_name, provider_id, provider_name, unit_price, iva_rate, quantity, sort_order
                             FROM kit_simulation_items WHERE simulation_id = " . (int) $id);

        $_SESSION["flash_success"] = "Simulacro duplicado. Ajusta el tipo de cliente o los precios en la copia.";
        header("location: admin-kit-sim-form.php?id=" . (int) $newId);
        exit;
    }
}

if (isset($_SESSION["flash_success"])) {
    $success_msg = $_SESSION["flash_success"];
    unset($_SESSION["flash_success"]);
}

// Filtros (seleccion multiple)
$filter_brands  = array_values(array_unique(array_filter(array_map('intval', (array) ($_GET["brand_id"] ?? [])), function ($v) { return $v > 0; })));
$filter_classes = array_values(array_unique(array_filter(array_map('intval', (array) ($_GET["classification_id"] ?? [])), function ($v) { return $v > 0; })));
$filter_generos = array_values(array_filter((array) ($_GET["genero"] ?? []), function ($v) { return in_array($v, ["hombre", "mujer"], true); }));
$has_filters = (!empty($filter_brands) || !empty($filter_classes) || !empty($filter_generos));

$conds = [];
$params = [];
$types = "";
if (!empty($filter_brands)) {
    $ph = implode(",", array_fill(0, count($filter_brands), "?"));
    $conds[] = "s.brand_id IN ($ph)";
    foreach ($filter_brands as $v) { $params[] = $v; $types .= "i"; }
}
if (!empty($filter_classes)) {
    $ph = implode(",", array_fill(0, count($filter_classes), "?"));
    $conds[] = "s.classification_id IN ($ph)";
    foreach ($filter_classes as $v) { $params[] = $v; $types .= "i"; }
}
if (!empty($filter_generos)) {
    $ph = implode(",", array_fill(0, count($filter_generos), "?"));
    $conds[] = "s.genero IN ($ph)";
    foreach ($filter_generos as $v) { $params[] = $v; $types .= "s"; }
}
$where = $conds ? (" WHERE " . implode(" AND ", $conds)) : "";

// Lista con totales calculados
$listSql = "SELECT s.id, s.name, s.sim_date, s.created_at, s.kit_quantity, s.image_path, s.genero,
                   s.brand_id, s.classification_id,
                   cl.name AS classification_name, b.name AS brand_name,
                   COALESCE(u.full_name, u.username) AS created_by_name,
                   COUNT(i.id) AS num_items,
                   COALESCE(SUM(i.unit_price * i.quantity), 0) AS subtotal,
                   COALESCE(SUM(i.unit_price * i.quantity * (i.iva_rate/100)), 0) AS iva,
                   COALESCE(SUM(i.unit_price * i.quantity * (1 + i.iva_rate/100)), 0) AS total
            FROM kit_simulations s
            LEFT JOIN client_classifications cl ON cl.id = s.classification_id
            LEFT JOIN brands b ON b.id = s.brand_id
            LEFT JOIN users u ON u.id = s.created_by
            LEFT JOIN kit_simulation_items i ON i.simulation_id = s.id
            $where
            GROUP BY s.id
            ORDER BY s.id DESC";
$lstmt = mysqli_prepare($link, $listSql);
if ($params) { mysqli_stmt_bind_param($lstmt, $types, ...$params); }
mysqli_stmt_execute($lstmt);
$rows = mysqli_stmt_get_result($lstmt);
$sims = [];
$simIds = [];
while ($r = mysqli_fetch_assoc($rows)) { $sims[] = $r; $simIds[] = (int) $r["id"]; }

// Opciones de filtro
$brand_filter = [];
$bf = mysqli_query($link, "SELECT id, name FROM brands ORDER BY name");
while ($x = mysqli_fetch_assoc($bf)) { $brand_filter[] = $x; }
$class_filter = [];
$cf = mysqli_query($link, "SELECT id, name FROM client_classifications ORDER BY id");
while ($x = mysqli_fetch_assoc($cf)) { $class_filter[] = $x; }

// Agrupacion por marca (para la vista de jefes)
$byBrand = [];
foreach ($sims as $s) {
    $bn = $s["brand_name"] !== null && $s["brand_name"] !== "" ? $s["brand_name"] : "Sin marca";
    $byBrand[$bn][] = $s;
}
ksort($byBrand);

// Matriz Marca x Clasificacion: costo por kit en cada celda.
// $sims viene ordenado por id DESC, asi que el primero por combinacion es el mas reciente.
$matrix = [];            // [marca][class_id] = ["value"=>total, "count"=>n, "id"=>sim_id]
$matrix_has_noclass = false;
foreach ($sims as $s) {
    $bn  = $s["brand_name"] !== null && $s["brand_name"] !== "" ? $s["brand_name"] : "Sin marca";
    $cid = $s["classification_id"] !== null ? (int) $s["classification_id"] : 0;
    if ($cid === 0) $matrix_has_noclass = true;
    if (!isset($matrix[$bn][$cid])) {
        $matrix[$bn][$cid] = ["value" => (float) $s["total"], "count" => 1, "id" => (int) $s["id"]];
    } else {
        $matrix[$bn][$cid]["count"]++;
    }
}
ksort($matrix);
// Columnas de clasificacion a mostrar (las existentes en catalogo, + "Sin clasif." si aplica)
$matrix_cols = $class_filter; // [ [id,name], ... ] en orden

// Exportar a Excel (matriz + detalle), respeta los filtros aplicados
if (($_GET["export"] ?? "") === "excel") {
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="presupuesto_kits.xls"');
    echo "\xEF\xBB\xBF";
    // Matriz: costo por kit (Marca x Clasificacion)
    echo "<h3>Costo por kit — Marca x Clasificacion</h3>";
    echo "<table border='1'><tr><th>Marca</th>";
    foreach ($matrix_cols as $mc) { echo "<th>" . htmlspecialchars($mc["name"]) . "</th>"; }
    if ($matrix_has_noclass) echo "<th>Sin clasif.</th>";
    echo "</tr>";
    foreach ($matrix as $bn => $cells) {
        echo "<tr><td>" . htmlspecialchars($bn) . "</td>";
        foreach ($matrix_cols as $mc) {
            $cell = $cells[(int) $mc["id"]] ?? null;
            echo "<td>" . ($cell ? number_format($cell["value"], 2) : "") . "</td>";
        }
        if ($matrix_has_noclass) {
            $cell = $cells[0] ?? null;
            echo "<td>" . ($cell ? number_format($cell["value"], 2) : "") . "</td>";
        }
        echo "</tr>";
    }
    echo "</table><br><br>";
    // Detalle agrupado por marca (igual que la vista en pantalla)
    echo "<h3>Detalle por marca</h3>";
    foreach ($byBrand as $bn => $items) {
        $brandTotal = 0;
        foreach ($items as $it) { $brandTotal += $it["total"] * max(1, (int) $it["kit_quantity"]); }
        echo "<table border='1'>";
        echo "<tr><td colspan='7' style='background:#e9ecf5;font-weight:bold;'>"
            . htmlspecialchars($bn) . " — " . count($items) . " kit(s) · Valor total marca: $" . number_format($brandTotal, 2)
            . "</td></tr>";
        echo "<tr style='background:#f1f3f9;font-weight:bold;'>"
            . "<th>Clasificacion</th><th>Genero</th><th>Presupuesto</th><th>Cant. kits</th>"
            . "<th>Productos</th><th>Valor por kit</th><th>Valor total</th></tr>";
        foreach ($items as $s) {
            $kq = max(1, (int) $s["kit_quantity"]);
            $gen = !empty($s["genero"]) ? ($s["genero"] === 'mujer' ? 'Mujer' : 'Hombre') : '';
            echo "<tr>"
                . "<td>" . htmlspecialchars($s["classification_name"] ?? "") . "</td>"
                . "<td>" . $gen . "</td>"
                . "<td>" . htmlspecialchars($s["name"]) . "</td>"
                . "<td>" . $kq . "</td>"
                . "<td>" . (int) $s["num_items"] . "</td>"
                . "<td>" . number_format($s["total"], 2) . "</td>"
                . "<td>" . number_format($s["total"] * $kq, 2) . "</td></tr>";
        }
        echo "</table><br>";
    }
    exit;
}

// Enlace con los filtros actuales (para Excel/PDF)
$kit_filter_qs = http_build_query(array_filter([
    "brand_id" => $filter_brands, "classification_id" => $filter_classes, "genero" => $filter_generos,
], function ($v) { return $v !== "" && $v !== null && $v !== []; }));

// Detalle de productos por simulacro (para el modal de las tarjetas)
$itemsBySim = [];
if (!empty($simIds)) {
    $idList = implode(",", $simIds);
    $ir = mysqli_query($link, "SELECT simulation_id, product_name, provider_name, unit_price, iva_rate, quantity
                               FROM kit_simulation_items WHERE simulation_id IN ($idList) ORDER BY sort_order, id");
    while ($it = mysqli_fetch_assoc($ir)) {
        $sid = (int) $it["simulation_id"];
        $itemsBySim[$sid][] = [
            "product" => $it["product_name"],
            "provider" => $it["provider_name"],
            "qty" => (float) $it["quantity"],
            "total" => (float) $it["unit_price"] * (float) $it["quantity"] * (1 + (float) $it["iva_rate"] / 100),
        ];
    }
}
?>
<?php include 'layouts/head-main.php'; ?>

<head>
    <title>Presupuesto Kits | Detallia</title>
    <?php include 'layouts/head.php'; ?>
    <?php include 'layouts/head-style.php'; ?>
</head>

<?php include 'layouts/body.php'; ?>

<div id="layout-wrapper">
    <?php include 'layouts/menu.php'; ?>
    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">

                <div class="row">
                    <div class="col-12">
                        <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                            <h4 class="mb-sm-0 font-size-18">Presupuesto Kits</h4>
                            <div class="page-title-right">
                                <ol class="breadcrumb m-0">
                                    <li class="breadcrumb-item"><a href="admin-kits-list.php">Kits</a></li>
                                    <li class="breadcrumb-item active">Presupuesto</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if ($success_msg): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?php echo htmlspecialchars($success_msg); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-body">
                                <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
                                    <div>
                                        <h5 class="card-title mb-1">Presupuestos guardados</h5>
                                        <p class="text-muted mb-0 small">Compara el costo de un kit para distintos tipos de cliente.</p>
                                    </div>
                                    <div class="d-flex gap-2 flex-wrap">
                                        <div class="btn-group" role="group">
                                            <button type="button" class="btn btn-soft-secondary active" id="viewTableBtn" title="Vista tabla"><i class="mdi mdi-table"></i></button>
                                            <button type="button" class="btn btn-soft-secondary" id="viewCardsBtn" title="Vista tarjetas"><i class="mdi mdi-view-grid-outline"></i></button>
                                            <button type="button" class="btn btn-soft-secondary" id="viewBrandBtn" title="Agrupado por marca (vista para jefes)"><i class="mdi mdi-sitemap-outline"></i></button>
                                            <button type="button" class="btn btn-soft-secondary" id="viewMatrixBtn" title="Matriz Marca x Clasificación"><i class="mdi mdi-grid"></i></button>
                                        </div>
                                        <a id="kitExportExcel" href="admin-kit-sim-list.php?<?php echo $kit_filter_qs ? $kit_filter_qs . '&' : ''; ?>export=excel" class="btn btn-soft-success" title="Exportar a Excel"><i class="mdi mdi-file-excel me-1"></i> Excel</a>
                                        <a id="kitReportPdf" href="admin-kit-sim-report.php<?php echo $kit_filter_qs ? ('?' . $kit_filter_qs) : ''; ?>" target="_blank" class="btn btn-soft-secondary" title="Reporte PDF"><i class="mdi mdi-printer me-1"></i> PDF</a>
                                        <button type="button" id="compareBtn" class="btn btn-soft-info" disabled><i class="mdi mdi-compare-horizontal me-1"></i> Comparar seleccionados (<span id="compareCount">0</span>)</button>
                                        <a href="admin-kit-sim-form.php" class="btn btn-primary"><i class="mdi mdi-plus me-1"></i> Nuevo presupuesto</a>
                                    </div>
                                </div>

                                <!-- Filtros (seleccion multiple) -->
                                <form method="get" class="row g-3 mb-3 align-items-start">
                                    <div class="col-12 col-md-4">
                                        <label class="form-label small text-muted mb-1">Marca (marca varias)
                                            <a href="javascript:void(0)" class="ms-1 small chk-all" data-group="fBrand">Todas</a> ·
                                            <a href="javascript:void(0)" class="small chk-none" data-group="fBrand">Ninguna</a></label>
                                        <div class="border rounded p-2 d-flex flex-wrap gap-3" id="fBrand" style="max-height:120px;overflow:auto">
                                            <?php foreach ($brand_filter as $i => $bf): ?>
                                                <div class="form-check mb-0">
                                                    <input class="form-check-input filter-chk" type="checkbox" name="brand_id[]" value="<?php echo (int) $bf['id']; ?>" id="fb<?php echo (int) $bf['id']; ?>" <?php echo in_array((int) $bf['id'], $filter_brands, true) ? "checked" : ""; ?>>
                                                    <label class="form-check-label" for="fb<?php echo (int) $bf['id']; ?>"><?php echo htmlspecialchars($bf['name']); ?></label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label class="form-label small text-muted mb-1">Clasificación (marca varias)
                                            <a href="javascript:void(0)" class="ms-1 small chk-all" data-group="fClass">Todas</a> ·
                                            <a href="javascript:void(0)" class="small chk-none" data-group="fClass">Ninguna</a></label>
                                        <div class="border rounded p-2 d-flex flex-wrap gap-3" id="fClass">
                                            <?php foreach ($class_filter as $cfo): ?>
                                                <div class="form-check mb-0">
                                                    <input class="form-check-input filter-chk" type="checkbox" name="classification_id[]" value="<?php echo (int) $cfo['id']; ?>" id="fc<?php echo (int) $cfo['id']; ?>" <?php echo in_array((int) $cfo['id'], $filter_classes, true) ? "checked" : ""; ?>>
                                                    <label class="form-check-label" for="fc<?php echo (int) $cfo['id']; ?>"><?php echo htmlspecialchars($cfo['name']); ?></label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <div class="col-12 col-md-2">
                                        <label class="form-label small text-muted mb-1">Género</label>
                                        <div class="border rounded p-2 d-flex flex-wrap gap-3">
                                            <div class="form-check mb-0"><input class="form-check-input" type="checkbox" name="genero[]" value="hombre" id="fgh" <?php echo in_array("hombre", $filter_generos, true) ? "checked" : ""; ?>><label class="form-check-label" for="fgh">Hombre</label></div>
                                            <div class="form-check mb-0"><input class="form-check-input" type="checkbox" name="genero[]" value="mujer" id="fgm" <?php echo in_array("mujer", $filter_generos, true) ? "checked" : ""; ?>><label class="form-check-label" for="fgm">Mujer</label></div>
                                        </div>
                                    </div>
                                    <div class="col-12 col-md-2 align-self-end">
                                        <button type="submit" class="btn btn-primary"><i class="mdi mdi-filter-variant me-1"></i>Aplicar</button>
                                        <?php if ($has_filters): ?><a href="admin-kit-sim-list.php" class="btn btn-light"><i class="mdi mdi-close me-1"></i>Limpiar</a><?php endif; ?>
                                    </div>
                                </form>
                                <?php if ($has_filters): ?>
                                    <p class="text-muted small mb-3"><?php echo count($sims); ?> presupuesto(s) con los filtros aplicados.</p>
                                <?php endif; ?>

                                <?php if (empty($sims)): ?>
                                    <div class="alert alert-info mb-0">Aun no hay presupuestos. Crea el primero con "Nuevo presupuesto".</div>
                                <?php else: ?>

                                <!-- Vista tarjetas -->
                                <div id="cardsView" class="row g-3 mb-2" style="display:none;">
                                    <?php foreach ($sims as $s): $totalKits = $s["total"] * max(1, (int) $s["kit_quantity"]); ?>
                                    <div class="col-sm-6 col-xl-3">
                                        <div class="card h-100 border shadow-none mb-0">
                                            <div style="height:150px;background:#f4f5f8;border-top-left-radius:.5rem;border-top-right-radius:.5rem;overflow:hidden;display:flex;align-items:center;justify-content:center;">
                                                <?php if (!empty($s["image_path"])): ?>
                                                    <img src="<?php echo htmlspecialchars($s["image_path"]); ?>" alt="Kit" style="width:100%;height:100%;object-fit:cover;">
                                                <?php else: ?>
                                                    <i class="mdi mdi-gift-outline" style="font-size:3rem;color:#ced4da;"></i>
                                                <?php endif; ?>
                                            </div>
                                            <div class="card-body">
                                                <div class="d-flex justify-content-between align-items-start">
                                                    <h6 class="mb-1"><?php echo htmlspecialchars($s["name"]); ?></h6>
                                                    <?php if ($s["classification_name"]): ?><span class="badge bg-primary-subtle text-primary"><?php echo htmlspecialchars($s["classification_name"]); ?></span><?php endif; ?>
                                                    <?php if (!empty($s["brand_name"])): ?><span class="badge bg-secondary-subtle text-secondary"><?php echo htmlspecialchars($s["brand_name"]); ?></span><?php endif; ?>
<?php if (!empty($s["genero"])): ?><span class="badge bg-info-subtle text-info"><?php echo $s["genero"] === 'mujer' ? 'Mujer' : 'Hombre'; ?></span><?php endif; ?>
                                                </div>
                                                <p class="text-muted small mb-2"><?php echo htmlspecialchars(date("d/m/Y", strtotime($s["sim_date"]))); ?> · <?php echo (int) $s["kit_quantity"]; ?> kit(s)</p>
                                                <div class="d-flex justify-content-between small mb-1">
                                                    <span class="text-muted">Valor por kit</span>
                                                    <span class="fw-medium">$<?php echo number_format($s["total"], 2); ?></span>
                                                </div>
                                                <div class="d-flex justify-content-between mb-2">
                                                    <span class="text-muted small">Valor total</span>
                                                    <span class="fw-bold text-primary">$<?php echo number_format($totalKits, 2); ?></span>
                                                </div>
                                                <button type="button" class="btn btn-sm btn-soft-secondary w-100 mb-2 view-detail" data-id="<?php echo (int) $s['id']; ?>" data-name="<?php echo htmlspecialchars($s['name'], ENT_QUOTES); ?>" data-image="<?php echo htmlspecialchars($s['image_path'] ?? '', ENT_QUOTES); ?>">
                                                    <i class="mdi mdi-format-list-bulleted me-1"></i> Ver <?php echo (int) $s["num_items"]; ?> productos
                                                </button>
                                                <div class="d-flex gap-1">
                                                    <a href="admin-kit-sim-print.php?id=<?php echo (int) $s['id']; ?>" target="_blank" class="btn btn-sm btn-soft-secondary flex-fill" title="Imprimir / PDF"><i class="mdi mdi-printer"></i></a>
                                                    <a href="admin-kit-sim-form.php?id=<?php echo (int) $s['id']; ?>" class="btn btn-sm btn-soft-primary flex-fill" title="Editar"><i class="mdi mdi-pencil"></i></a>
                                                    <form method="post" class="flex-fill m-0">
                                                        <input type="hidden" name="action" value="duplicate">
                                                        <input type="hidden" name="id" value="<?php echo (int) $s['id']; ?>">
                                                        <button type="submit" class="btn btn-sm btn-soft-success w-100" title="Duplicar"><i class="mdi mdi-content-copy"></i></button>
                                                    </form>
                                                    <?php if ($can_make_kit): ?>
                                                    <a href="admin-kit-form.php?from_sim=<?php echo (int) $s['id']; ?>" class="btn btn-sm btn-soft-info flex-fill" title="Convertir a Kit"><i class="mdi mdi-gift-outline"></i></a>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>

                                <!-- Vista tabla -->
                                <div class="table-responsive" id="tableView">
                                    <table class="table table-centered table-nowrap mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width:34px"></th>
                                                <th>#</th>
                                                <th>Simulacro</th>
                                                <th>Fecha</th>
                                                <th>Tipo de cliente</th>
                                                <th class="text-center">Productos</th>
                                                <th class="text-end">Subtotal</th>
                                                <th class="text-end">IVA</th>
                                                <th class="text-end">Total</th>
                                                <th class="text-end">Acciones</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($sims as $s): ?>
                                                <tr>
                                                    <td><input type="checkbox" class="form-check-input sim-check" value="<?php echo (int) $s['id']; ?>"></td>
                                                    <td><?php echo (int) $s["id"]; ?></td>
                                                    <td class="fw-medium"><?php echo htmlspecialchars($s["name"]); ?></td>
                                                    <td><?php echo htmlspecialchars(date("d/m/Y", strtotime($s["sim_date"]))); ?></td>
                                                    <td>
                                                        <?php if ($s["classification_name"]): ?>
                                                            <span class="badge bg-primary-subtle text-primary"><?php echo htmlspecialchars($s["classification_name"]); ?></span>
                                                        <?php else: ?>
                                                            <span class="text-muted">—</span>
                                                        <?php endif; ?>
                                                        <?php if (!empty($s["brand_name"])): ?><span class="badge bg-secondary-subtle text-secondary"><?php echo htmlspecialchars($s["brand_name"]); ?></span><?php endif; ?>
<?php if (!empty($s["genero"])): ?><span class="badge bg-info-subtle text-info"><?php echo $s["genero"] === 'mujer' ? 'Mujer' : 'Hombre'; ?></span><?php endif; ?>
                                                    </td>
                                                    <td class="text-center"><?php echo (int) $s["num_items"]; ?></td>
                                                    <td class="text-end">$<?php echo number_format($s["subtotal"], 2); ?></td>
                                                    <td class="text-end">$<?php echo number_format($s["iva"], 2); ?></td>
                                                    <td class="text-end fw-bold">$<?php echo number_format($s["total"], 2); ?></td>
                                                    <td class="text-end text-nowrap">
                                                        <a href="admin-kit-sim-print.php?id=<?php echo (int) $s['id']; ?>" target="_blank" class="btn btn-sm btn-soft-secondary" title="Imprimir / PDF"><i class="mdi mdi-printer"></i></a>
                                                        <a href="admin-kit-sim-form.php?id=<?php echo (int) $s['id']; ?>" class="btn btn-sm btn-soft-primary" title="Editar"><i class="mdi mdi-pencil"></i></a>
                                                        <form method="post" class="d-inline">
                                                            <input type="hidden" name="action" value="duplicate">
                                                            <input type="hidden" name="id" value="<?php echo (int) $s['id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-soft-success" title="Duplicar"><i class="mdi mdi-content-copy"></i></button>
                                                        </form>
                                                        <?php if ($can_make_kit): ?>
                                                        <a href="admin-kit-form.php?from_sim=<?php echo (int) $s['id']; ?>" class="btn btn-sm btn-soft-info" title="Convertir a Kit"><i class="mdi mdi-gift-outline"></i></a>
                                                        <?php endif; ?>
                                                        <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar este simulacro?');">
                                                            <input type="hidden" name="action" value="delete">
                                                            <input type="hidden" name="id" value="<?php echo (int) $s['id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-soft-danger" title="Eliminar"><i class="mdi mdi-delete"></i></button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- Vista agrupada por marca (para jefes) -->
                                <div id="brandView" style="display:none;">
                                    <?php foreach ($byBrand as $bname => $items): ?>
                                        <?php
                                            $brandTotal = 0;
                                            foreach ($items as $it) { $brandTotal += $it["total"] * max(1, (int) $it["kit_quantity"]); }
                                        ?>
                                        <div class="card border mb-3">
                                            <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                                <h5 class="mb-0"><i class="mdi mdi-tag-outline me-1"></i><?php echo htmlspecialchars($bname); ?>
                                                    <span class="badge bg-secondary-subtle text-secondary ms-2"><?php echo count($items); ?> kit(s)</span>
                                                </h5>
                                                <span class="text-muted small">Valor total marca: <strong class="text-primary">$<?php echo number_format($brandTotal, 2); ?></strong></span>
                                            </div>
                                            <div class="table-responsive">
                                                <table class="table table-sm table-centered mb-0">
                                                    <thead class="table-light">
                                                        <tr>
                                                            <th>Clasificación</th>
                                                            <th>Género</th>
                                                            <th>Presupuesto</th>
                                                            <th class="text-center">Cant. kits</th>
                                                            <th class="text-center">Productos</th>
                                                            <th class="text-end">Valor por kit</th>
                                                            <th class="text-end">Valor total</th>
                                                            <th class="text-end">Acciones</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                    <?php foreach ($items as $s): $kq = max(1, (int) $s["kit_quantity"]); ?>
                                                        <tr>
                                                            <td><?php echo $s["classification_name"] ? '<span class="badge bg-primary-subtle text-primary">' . htmlspecialchars($s["classification_name"]) . '</span>' : '<span class="text-muted">—</span>'; ?></td>
                                                            <td><?php echo !empty($s["genero"]) ? ($s["genero"] === 'mujer' ? 'Mujer' : 'Hombre') : '<span class="text-muted">—</span>'; ?></td>
                                                            <td class="fw-medium"><?php echo htmlspecialchars($s["name"]); ?></td>
                                                            <td class="text-center"><?php echo $kq; ?></td>
                                                            <td class="text-center"><?php echo (int) $s["num_items"]; ?></td>
                                                            <td class="text-end">$<?php echo number_format($s["total"], 2); ?></td>
                                                            <td class="text-end fw-bold text-primary">$<?php echo number_format($s["total"] * $kq, 2); ?></td>
                                                            <td class="text-end text-nowrap">
                                                                <a href="admin-kit-sim-print.php?id=<?php echo (int) $s['id']; ?>" target="_blank" class="btn btn-sm btn-soft-secondary" title="Imprimir / PDF"><i class="mdi mdi-printer"></i></a>
                                                                <a href="admin-kit-sim-form.php?id=<?php echo (int) $s['id']; ?>" class="btn btn-sm btn-soft-primary" title="Editar"><i class="mdi mdi-pencil"></i></a>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <!-- Vista matriz: costo por kit (Marca x Clasificación) -->
                                <div id="matrixView" style="display:none;">
                                    <p class="text-muted small">Costo <strong>por kit</strong> según marca y clasificación. Si hay más de un presupuesto para una combinación, se muestra el más reciente (el número indica cuántos hay).</p>
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-centered mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Marca</th>
                                                    <?php foreach ($matrix_cols as $mc): ?><th class="text-end"><?php echo htmlspecialchars($mc["name"]); ?></th><?php endforeach; ?>
                                                    <?php if ($matrix_has_noclass): ?><th class="text-end">Sin clasif.</th><?php endif; ?>
                                                </tr>
                                            </thead>
                                            <tbody>
                                            <?php foreach ($matrix as $bn => $cells): ?>
                                                <tr>
                                                    <td class="fw-medium"><?php echo htmlspecialchars($bn); ?></td>
                                                    <?php foreach ($matrix_cols as $mc): $cell = $cells[(int) $mc["id"]] ?? null; ?>
                                                        <td class="text-end">
                                                            <?php if ($cell): ?>
                                                                <a href="admin-kit-sim-form.php?id=<?php echo (int) $cell['id']; ?>" class="text-decoration-none">$<?php echo number_format($cell["value"], 2); ?></a>
                                                                <?php if ($cell["count"] > 1): ?><span class="badge bg-light text-muted" title="<?php echo (int) $cell['count']; ?> presupuestos">+<?php echo (int) $cell["count"] - 1; ?></span><?php endif; ?>
                                                            <?php else: ?><span class="text-muted">—</span><?php endif; ?>
                                                        </td>
                                                    <?php endforeach; ?>
                                                    <?php if ($matrix_has_noclass): $cell = $cells[0] ?? null; ?>
                                                        <td class="text-end"><?php echo $cell ? ('$' . number_format($cell["value"], 2)) : '<span class="text-muted">—</span>'; ?></td>
                                                    <?php endif; ?>
                                                </tr>
                                            <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <?php endif; ?>

                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
        <?php include 'layouts/footer.php'; ?>
    </div>
</div>

<?php include 'layouts/right-sidebar.php'; ?>

<!-- Modal detalle de productos -->
<div class="modal fade" id="detailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="detailTitle">Detalle del kit</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="detailImageWrap" class="text-center mb-3" style="display:none;">
                    <img id="detailImage" src="" alt="Kit" style="max-height:220px;max-width:100%;border-radius:8px;border:1px solid #eee;">
                </div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead class="table-light"><tr><th>Producto</th><th>Proveedor</th><th class="text-end">Cant.</th><th class="text-end">Total</th></tr></thead>
                        <tbody id="detailBody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'layouts/vendor-scripts.php'; ?>
<script src="assets/js/app.js"></script>

<script>
var SIM_DETAIL = <?php echo json_encode($itemsBySim, JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

(function () {
    var checks = document.querySelectorAll('.sim-check');
    var btn = document.getElementById('compareBtn');
    var count = document.getElementById('compareCount');

    function selectedIds() {
        return Array.prototype.filter.call(checks, function (c) { return c.checked; })
                    .map(function (c) { return c.value; });
    }
    function update() {
        if (!btn) return;
        var ids = selectedIds();
        count.innerText = ids.length;
        btn.disabled = ids.length < 2;
    }
    checks.forEach(function (c) { c.addEventListener('change', update); });
    if (btn) btn.addEventListener('click', function () {
        var ids = selectedIds();
        if (ids.length >= 2) window.location.href = 'admin-kit-sim-compare.php?ids=' + ids.join(',');
    });
    update();

    // Toggle tabla / tarjetas / agrupado por marca
    var tableView = document.getElementById('tableView');
    var cardsView = document.getElementById('cardsView');
    var brandView = document.getElementById('brandView');
    var matrixView = document.getElementById('matrixView');
    var bT = document.getElementById('viewTableBtn');
    var bC = document.getElementById('viewCardsBtn');
    var bB = document.getElementById('viewBrandBtn');
    var bM = document.getElementById('viewMatrixBtn');
    function setView(v) {
        if (!tableView || !cardsView) return;
        if (tableView) tableView.style.display = v === 'table' ? '' : 'none';
        if (cardsView) cardsView.style.display = v === 'cards' ? '' : 'none';
        if (brandView) brandView.style.display = v === 'brand' ? '' : 'none';
        if (matrixView) matrixView.style.display = v === 'matrix' ? '' : 'none';
        if (bT) bT.classList.toggle('active', v === 'table');
        if (bC) bC.classList.toggle('active', v === 'cards');
        if (bB) bB.classList.toggle('active', v === 'brand');
        if (bM) bM.classList.toggle('active', v === 'matrix');
        try { localStorage.setItem('kitsim_view', v); } catch (e) {}
    }
    if (bT) bT.addEventListener('click', function () { setView('table'); });
    if (bC) bC.addEventListener('click', function () { setView('cards'); });
    if (bB) bB.addEventListener('click', function () { setView('brand'); });
    if (bM) bM.addEventListener('click', function () { setView('matrix'); });
    try { var sv = localStorage.getItem('kitsim_view'); if (['cards', 'brand', 'matrix'].indexOf(sv) !== -1) setView(sv); } catch (e) {}

    // Filtros por casillas: "Todas" / "Ninguna"
    document.querySelectorAll('.chk-all').forEach(function (a) {
        a.addEventListener('click', function (e) { e.preventDefault(); var box = document.getElementById(a.dataset.group); if (box) box.querySelectorAll('.filter-chk').forEach(function (c) { c.checked = true; }); });
    });
    document.querySelectorAll('.chk-none').forEach(function (a) {
        a.addEventListener('click', function (e) { e.preventDefault(); var box = document.getElementById(a.dataset.group); if (box) box.querySelectorAll('.filter-chk').forEach(function (c) { c.checked = false; }); });
    });

    // Modal de detalle
    function money(n) { return (isNaN(n) ? 0 : n).toFixed(2); }
    function esc(s) { return s == null ? '' : String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;'); }
    document.querySelectorAll('.view-detail').forEach(function (b) {
        b.addEventListener('click', function () {
            var id = this.getAttribute('data-id');
            document.getElementById('detailTitle').innerText = this.getAttribute('data-name') || 'Detalle del kit';
            var img = this.getAttribute('data-image');
            var wrap = document.getElementById('detailImageWrap');
            if (img) { document.getElementById('detailImage').src = img; wrap.style.display = ''; }
            else { wrap.style.display = 'none'; }
            var items = SIM_DETAIL[id] || [];
            var html = '';
            if (!items.length) html = '<tr><td colspan="4" class="text-center text-muted">Sin productos</td></tr>';
            items.forEach(function (it) {
                html += '<tr><td>' + esc(it.product) + '</td><td class="text-muted">' + esc(it.provider || '—') + '</td>' +
                        '<td class="text-end">' + (it.qty % 1 === 0 ? it.qty : it.qty.toFixed(2)) + '</td>' +
                        '<td class="text-end">$' + money(it.total) + '</td></tr>';
            });
            document.getElementById('detailBody').innerHTML = html;
            new bootstrap.Modal(document.getElementById('detailModal')).show();
        });
    });
})();
</script>

</body>
</html>
