<?php
include 'layouts/session.php';
require_once 'layouts/config.php';
require_once 'layouts/auth-guard.php';
require_once 'layouts/helpers.php';
require_role([1, 2, 6, 3, 5]);

$can_edit = in_array((int) $_SESSION["role_id"], [1, 2, 5, 6], true);
$can_delete = in_array((int) $_SESSION["role_id"], [1, 2, 5], true); // Editor (6) NO puede eliminar

// AJAX: confirmar/desconfirmar la direccion de un cliente (revisión)
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "confirm_address") {
    header('Content-Type: application/json');
    $cid = (int) ($_POST["id"] ?? 0);
    $val = !empty($_POST["confirmed"]) ? 1 : 0;
    if ($cid > 0 && $can_edit) {
        if ($val) {
            $stmt = mysqli_prepare($link, "UPDATE clients SET address_confirmed=1, address_confirmed_at=NOW() WHERE id=?");
        } else {
            $stmt = mysqli_prepare($link, "UPDATE clients SET address_confirmed=0, address_confirmed_at=NULL WHERE id=?");
        }
        mysqli_stmt_bind_param($stmt, "i", $cid);
        $ok = mysqli_stmt_execute($stmt);
        if ($ok) { log_activity($link, "actualizo", "Clientes", "Dirección " . ($val ? "confirmada" : "sin confirmar") . " del cliente #" . $cid); }
        echo json_encode(["ok" => (bool) $ok]);
    } else {
        echo json_encode(["ok" => false]);
    }
    exit;
}

$success_msg = "";
$error_msg = "";

// ---------------------------------------------------------------
// CREAR / EDITAR cliente
// ---------------------------------------------------------------
if ($can_edit && $_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["action"]) && $_POST["action"] === "save") {
    $client_id    = isset($_POST["id"]) ? (int) $_POST["id"] : 0;
    $name         = trim($_POST["name"] ?? "");
    $contact_name = trim($_POST["contact_name"] ?? "");
    $genero       = trim($_POST["genero"] ?? "");
    $cargo        = trim($_POST["cargo"] ?? "");
    $account_exec = trim($_POST["account_executive"] ?? "");
    $address      = trim($_POST["address"] ?? "");
    $ciudad       = trim($_POST["ciudad"] ?? "");
    $zona         = trim($_POST["zona"] ?? "");
    $provincia    = trim($_POST["provincia"] ?? "");
    $phone        = trim($_POST["phone"] ?? "");
    $email        = trim($_POST["email"] ?? "");
    $notes        = trim($_POST["notes"] ?? "");
    $status       = ($_POST["status"] ?? "activo") === "inactivo" ? "inactivo" : "activo";
    $brand_id          = (int) ($_POST["brand_id"] ?? 0);
    $classification_id = (int) ($_POST["classification_id"] ?? 0);
    $brand_id          = $brand_id > 0 ? $brand_id : null;
    $classification_id = $classification_id > 0 ? $classification_id : null;

    if ($name === "") {
        $error_msg = "El nombre de la empresa es obligatorio.";
    } else {
        if ($client_id > 0) {
            $sql  = "UPDATE clients SET name=?, contact_name=?, genero=?, cargo=?, account_executive=?, address=?, ciudad=?, zona=?, provincia=?, phone=?, email=?, notes=?, status=?, brand_id=?, classification_id=? WHERE id=?";
            $stmt = mysqli_prepare($link, $sql);
            mysqli_stmt_bind_param($stmt, "sssssssssssssiii", $name, $contact_name, $genero, $cargo, $account_exec, $address, $ciudad, $zona, $provincia, $phone, $email, $notes, $status, $brand_id, $classification_id, $client_id);
        } else {
            $sql  = "INSERT INTO clients (name, contact_name, genero, cargo, account_executive, address, ciudad, zona, provincia, phone, email, notes, status, brand_id, classification_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = mysqli_prepare($link, $sql);
            mysqli_stmt_bind_param($stmt, "sssssssssssssii", $name, $contact_name, $genero, $cargo, $account_exec, $address, $ciudad, $zona, $provincia, $phone, $email, $notes, $status, $brand_id, $classification_id);
        }

        if ($stmt && mysqli_stmt_execute($stmt)) {
            $success_msg = $client_id > 0 ? "Cliente actualizado correctamente." : "Cliente creado correctamente.";
            $ref = $name . ($contact_name ? " / " . $contact_name : "");
            if ($client_id > 0) {
                log_activity($link, "edito", "Clientes", "Edito cliente #" . $client_id, $ref);
            } else {
                $newId = mysqli_insert_id($link);
                log_activity($link, "creo", "Clientes", "Creo cliente #" . $newId, $ref);
            }
        } else {
            if (mysqli_errno($link) == 1062) {
                $error_msg = "Ya existe un cliente registrado con ese nombre de empresa.";
            } else {
                $error_msg = "No se pudo guardar el cliente: " . mysqli_error($link);
            }
        }
    }
}

// ---------------------------------------------------------------
// ELIMINAR cliente
// ---------------------------------------------------------------
if ($can_delete && $_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["action"]) && $_POST["action"] === "delete") {
    $client_id = (int) ($_POST["id"] ?? 0);
    if ($client_id > 0) {
        $snap = snapshot_record($link, "clients", $client_id);
        $lbl  = $snap ? trim(($snap['parent']['name'] ?? '') . ' / ' . ($snap['parent']['contact_name'] ?? '')) : ('#' . $client_id);
        $sql  = "DELETE FROM clients WHERE id = ?";
        $stmt = mysqli_prepare($link, $sql);
        mysqli_stmt_bind_param($stmt, "i", $client_id);
        if (mysqli_stmt_execute($stmt)) {
            archive_snapshot($link, "Clientes", "clients", $client_id, $lbl, $snap);
            $success_msg = "Cliente eliminado correctamente. Puedes recuperarlo desde la Papelera.";
            log_activity($link, "elimino", "Clientes", "Elimino cliente #" . $client_id);
        } else {
            if (mysqli_errno($link) == 1451) {
                $error_msg = "No se puede eliminar: este cliente tiene entregas registradas.";
            } else {
                $error_msg = "No se pudo eliminar el cliente: " . mysqli_error($link);
            }
        }
    }
}

// ---------------------------------------------------------------
// Filtro por provincia
// ---------------------------------------------------------------
// Todos los filtros admiten seleccion multiple (campo[])
$filter_classes = array_values(array_unique(array_filter(array_map('intval', (array) ($_GET["classification_id"] ?? [])), function ($v) { return $v > 0; })));
$filter_brands  = array_values(array_unique(array_filter(array_map('intval', (array) ($_GET["brand_id"] ?? [])), function ($v) { return $v > 0; })));
$filter_ciudades = array_values(array_unique(array_filter(array_map(function ($v) { return trim((string) $v); }, (array) ($_GET["ciudad"] ?? [])), function ($v) { return $v !== ""; })));
$filter_provincias = array_values(array_unique(array_filter(array_map(function ($v) { return trim((string) $v); }, (array) ($_GET["provincia"] ?? [])), function ($v) { return $v !== ""; })));
$filter_zonas = array_values(array_unique(array_filter(array_map(function ($v) { return trim((string) $v); }, (array) ($_GET["zona"] ?? [])), function ($v) { return $v !== ""; })));
$filter_execs = array_values(array_unique(array_filter(array_map(function ($v) { return trim((string) $v); }, (array) ($_GET["account_executive"] ?? [])), function ($v) { return $v !== ""; })));
$filter_confirmed = $_GET["confirmed"] ?? ""; // "", "1" (confirmados), "0" (no confirmados)

$clientsSql = "SELECT c.id, c.name, c.contact_name, c.account_executive, c.genero, c.cargo, c.phone, c.email, c.address, c.address_confirmed, c.ciudad, c.zona, c.provincia, c.status,
                      c.brand_id, c.classification_id, b.name AS brand_name, cl.name AS classification_name
               FROM clients c
               LEFT JOIN brands b ON b.id = c.brand_id
               LEFT JOIN client_classifications cl ON cl.id = c.classification_id";

$conds  = [];
$params = [];
$types  = "";
if (!empty($filter_provincias)) {
    $ph = implode(",", array_fill(0, count($filter_provincias), "?"));
    $conds[] = "c.provincia IN ($ph)";
    foreach ($filter_provincias as $fp) { $params[] = $fp; $types .= "s"; }
}
if (!empty($filter_ciudades)) {
    $ph = implode(",", array_fill(0, count($filter_ciudades), "?"));
    $conds[] = "c.ciudad IN ($ph)";
    foreach ($filter_ciudades as $fc) { $params[] = $fc; $types .= "s"; }
}
if (!empty($filter_zonas)) {
    $ph = implode(",", array_fill(0, count($filter_zonas), "?"));
    $conds[] = "c.zona IN ($ph)";
    foreach ($filter_zonas as $fz) { $params[] = $fz; $types .= "s"; }
}
if (!empty($filter_execs)) {
    $ph = implode(",", array_fill(0, count($filter_execs), "?"));
    $conds[] = "c.account_executive IN ($ph)";
    foreach ($filter_execs as $fe) { $params[] = $fe; $types .= "s"; }
}
if (!empty($filter_brands)) {
    $ph = implode(",", array_fill(0, count($filter_brands), "?"));
    $conds[] = "c.brand_id IN ($ph)";
    foreach ($filter_brands as $fb) { $params[] = $fb; $types .= "i"; }
}
if (!empty($filter_classes)) {
    $ph = implode(",", array_fill(0, count($filter_classes), "?"));
    $conds[] = "c.classification_id IN ($ph)";
    foreach ($filter_classes as $fc) { $params[] = $fc; $types .= "i"; }
}
if ($filter_confirmed === "1") { $conds[] = "c.address_confirmed = 1"; }
elseif ($filter_confirmed === "0") { $conds[] = "c.address_confirmed = 0"; }

// Busqueda por columna (cs1..cs12). En pantalla filtra por JS; al exportar se
// mandan estos textos para que el Excel salga con lo mismo que se ve.
$col_search_map = [
    "cs1" => "c.name", "cs2" => "c.genero", "cs3" => "c.cargo", "cs4" => "c.contact_name",
    "cs5" => "c.account_executive", "cs6" => "b.name", "cs7" => "cl.name", "cs8" => "c.phone",
    "cs9" => "c.address", "cs10" => "c.ciudad", "cs11" => "c.zona", "cs12" => "c.provincia",
];
foreach ($col_search_map as $p => $expr) {
    $v = trim($_GET[$p] ?? "");
    if ($v !== "") { $conds[] = "$expr LIKE ?"; $params[] = "%" . $v . "%"; $types .= "s"; }
}

if (!empty($conds)) {
    $clientsSql .= " WHERE " . implode(" AND ", $conds);
}
$stmt_c = mysqli_prepare($link, $clientsSql . " ORDER BY c.contact_name ASC, c.name ASC");
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt_c, $types, ...$params);
}
mysqli_stmt_execute($stmt_c);
$clients = mysqli_stmt_get_result($stmt_c);

// Exportar a Excel (respeta filtros y el mismo orden)
if (($_GET["export"] ?? "") === "excel") {
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="clientes_detallia.xls"');
    echo "\xEF\xBB\xBF";
    echo "<table border='1'><tr>"
        . "<th>#</th><th>Contacto</th><th>Genero</th><th>Cargo</th><th>Empresa</th><th>Ejecutivo de cuenta</th>"
        . "<th>Marca</th><th>Clasificacion</th><th>Telefono</th><th>Email</th><th>Direccion</th><th>Direccion confirmada</th>"
        . "<th>Ciudad</th><th>Zona</th><th>Provincia</th><th>Estado</th></tr>";
    while ($c = mysqli_fetch_assoc($clients)) {
        $vals = [
            $c["id"], $c["name"], $c["genero"], $c["cargo"], $c["contact_name"], $c["account_executive"],
            $c["brand_name"], $c["classification_name"], $c["phone"], $c["email"], $c["address"],
            (!empty($c["address_confirmed"]) ? "SI" : "NO"),
            $c["ciudad"], $c["zona"], $c["provincia"], $c["status"],
        ];
        echo "<tr>";
        foreach ($vals as $v) { echo "<td>" . htmlspecialchars((string) $v) . "</td>"; }
        echo "</tr>";
    }
    echo "</table>";
    exit;
}

$has_filters = (!empty($filter_provincias) || !empty($filter_ciudades) || !empty($filter_zonas) || !empty($filter_execs) || !empty($filter_brands) || !empty($filter_classes) || $filter_confirmed !== "");

// Opciones para los selectores de filtro
$ciudades_res = mysqli_query($link, "SELECT DISTINCT ciudad FROM clients WHERE ciudad IS NOT NULL AND ciudad <> '' ORDER BY ciudad");
$ciudades = [];
while ($cc = mysqli_fetch_row($ciudades_res)) { $ciudades[] = $cc[0]; }

$zonas_res = mysqli_query($link, "SELECT DISTINCT zona FROM clients WHERE zona IS NOT NULL AND zona <> '' ORDER BY zona");
$zonas = [];
while ($zz = mysqli_fetch_row($zonas_res)) { $zonas[] = $zz[0]; }

$execs_res = mysqli_query($link, "SELECT DISTINCT account_executive FROM clients WHERE account_executive IS NOT NULL AND account_executive <> '' ORDER BY account_executive");
$execs = [];
while ($ee = mysqli_fetch_row($execs_res)) { $execs[] = $ee[0]; }

$brands_filter_res = mysqli_query($link, "SELECT id, name FROM brands ORDER BY name");
$brands_filter = [];
while ($bb = mysqli_fetch_assoc($brands_filter_res)) { $brands_filter[] = $bb; }

$class_filter_res = mysqli_query($link, "SELECT id, name FROM client_classifications ORDER BY name");
$class_filter = [];
while ($ccl = mysqli_fetch_assoc($class_filter_res)) { $class_filter[] = $ccl; }

$provincias_res = mysqli_query($link, "SELECT DISTINCT provincia FROM clients WHERE provincia IS NOT NULL AND provincia <> '' ORDER BY provincia");
$provincias = [];
while ($p = mysqli_fetch_row($provincias_res)) {
    $provincias[] = $p[0];
}

$brands_list = mysqli_query($link, "SELECT id, name FROM brands ORDER BY name");
$classifications_list = mysqli_query($link, "SELECT id, name FROM client_classifications ORDER BY name");
?>
<?php include 'layouts/head-main.php'; ?>

<head>

    <title>Clientes | Detallia</title>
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
                            <h4 class="mb-sm-0 font-size-18">Clientes</h4>
                            <div class="page-title-right">
                                <ol class="breadcrumb m-0">
                                    <li class="breadcrumb-item"><a href="index.php">Detallia</a></li>
                                    <li class="breadcrumb-item active">Clientes</li>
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
                <?php if ($error_msg): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?php echo htmlspecialchars($error_msg); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-body">
                                <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
                                    <h5 class="card-title mb-0">Listado de clientes</h5>
                                    <div class="d-flex gap-2 flex-wrap">
                                        <a href="admin-clients-dashboard.php" class="btn btn-soft-info waves-effect waves-light">
                                            <i class="mdi mdi-chart-donut me-1"></i> Ver dashboard
                                        </a>
                                        <a id="exportExcelBtn" href="admin-clients-list.php?<?php echo http_build_query(array_filter(["provincia" => $filter_provincias, "ciudad" => $filter_ciudades, "zona" => $filter_zonas, "account_executive" => $filter_execs, "brand_id" => $filter_brands, "classification_id" => $filter_classes, "confirmed" => $filter_confirmed, "export" => "excel"], function ($v) { return $v !== "" && $v !== null && $v !== []; })); ?>" class="btn btn-soft-success waves-effect waves-light">
                                            <i class="mdi mdi-file-excel me-1"></i> Exportar Excel
                                        </a>
                                    <?php if ($can_edit): ?>
                                            <?php if (in_array((int) $_SESSION["role_id"], [1, 2], true)): ?>
                                                <a href="admin-clients-import.php" class="btn btn-soft-primary waves-effect waves-light">
                                                    <i class="mdi mdi-file-excel-outline me-1"></i> Importar desde Excel
                                                </a>
                                                <a href="admin-clients-enrich.php" class="btn btn-soft-success waves-effect waves-light">
                                                    <i class="mdi mdi-account-details-outline me-1"></i> Completar genero/cargo
                                                </a>
                                            <?php endif; ?>
                                            <button type="button" class="btn btn-primary waves-effect waves-light" data-bs-toggle="modal" data-bs-target="#clientModal" onclick="openCreateModal()">
                                                <i class="mdi mdi-plus me-1"></i> Nuevo cliente
                                            </button>
                                    <?php endif; ?>
                                    </div>
                                </div>

                                <form method="get" class="row g-2 mb-3 align-items-end">
                                    <div class="col-12 col-md-3">
                                        <label class="form-label small text-muted mb-1">
                                            Marca (marca varias)
                                            <a href="javascript:void(0)" class="ms-2 small chk-all" data-group="brandChecks">Todas</a> ·
                                            <a href="javascript:void(0)" class="small chk-none" data-group="brandChecks">Ninguna</a>
                                        </label>
                                        <div class="border rounded p-2 d-flex flex-wrap gap-3" id="brandChecks">
                                            <?php foreach ($brands_filter as $bf): ?>
                                                <div class="form-check mb-0">
                                                    <input class="form-check-input filter-chk" type="checkbox" name="brand_id[]" value="<?php echo (int) $bf['id']; ?>" id="bf<?php echo (int) $bf['id']; ?>" <?php echo in_array((int) $bf['id'], $filter_brands, true) ? "checked" : ""; ?>>
                                                    <label class="form-check-label" for="bf<?php echo (int) $bf['id']; ?>"><?php echo htmlspecialchars($bf['name']); ?></label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label class="form-label small text-muted mb-1">
                                            Clasificación (marca varias)
                                            <a href="javascript:void(0)" class="ms-2 small chk-all" data-group="classChecks">Todas</a> ·
                                            <a href="javascript:void(0)" class="small chk-none" data-group="classChecks">Ninguna</a>
                                        </label>
                                        <div class="border rounded p-2 d-flex flex-wrap gap-3" id="classChecks">
                                            <?php foreach ($class_filter as $cf): ?>
                                                <div class="form-check mb-0">
                                                    <input class="form-check-input filter-chk" type="checkbox" name="classification_id[]" value="<?php echo (int) $cf['id']; ?>" id="cf<?php echo (int) $cf['id']; ?>" <?php echo in_array((int) $cf['id'], $filter_classes, true) ? "checked" : ""; ?>>
                                                    <label class="form-check-label" for="cf<?php echo (int) $cf['id']; ?>"><?php echo htmlspecialchars($cf['name']); ?></label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <div class="col-12 col-md-3">
                                        <label class="form-label small text-muted mb-1">
                                            Ciudad (marca varias)
                                            <a href="javascript:void(0)" class="ms-2 small chk-all" data-group="ciudadChecks">Todas</a> ·
                                            <a href="javascript:void(0)" class="small chk-none" data-group="ciudadChecks">Ninguna</a>
                                        </label>
                                        <div class="border rounded p-2 d-flex flex-wrap gap-3" id="ciudadChecks" style="max-height:120px;overflow:auto">
                                            <?php foreach ($ciudades as $i => $ciu): ?>
                                                <div class="form-check mb-0">
                                                    <input class="form-check-input filter-chk" type="checkbox" name="ciudad[]" value="<?php echo htmlspecialchars($ciu); ?>" id="ciu<?php echo $i; ?>" <?php echo in_array($ciu, $filter_ciudades, true) ? "checked" : ""; ?>>
                                                    <label class="form-check-label" for="ciu<?php echo $i; ?>"><?php echo htmlspecialchars($ciu); ?></label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <?php if (!empty($provincias)): ?>
                                    <div class="col-12 col-md-3">
                                        <label class="form-label small text-muted mb-1">
                                            Provincia (marca varias)
                                            <a href="javascript:void(0)" class="ms-2 small chk-all" data-group="provChecks">Todas</a> ·
                                            <a href="javascript:void(0)" class="small chk-none" data-group="provChecks">Ninguna</a>
                                        </label>
                                        <div class="border rounded p-2 d-flex flex-wrap gap-3" id="provChecks" style="max-height:120px;overflow:auto">
                                            <?php foreach ($provincias as $i => $prov): ?>
                                                <div class="form-check mb-0">
                                                    <input class="form-check-input filter-chk" type="checkbox" name="provincia[]" value="<?php echo htmlspecialchars($prov); ?>" id="prov<?php echo $i; ?>" <?php echo in_array($prov, $filter_provincias, true) ? "checked" : ""; ?>>
                                                    <label class="form-check-label" for="prov<?php echo $i; ?>"><?php echo htmlspecialchars($prov); ?></label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($zonas)): ?>
                                    <div class="col-12 col-md-3">
                                        <label class="form-label small text-muted mb-1">
                                            Zona (marca varias)
                                            <a href="javascript:void(0)" class="ms-2 small chk-all" data-group="zonaChecks">Todas</a> ·
                                            <a href="javascript:void(0)" class="small chk-none" data-group="zonaChecks">Ninguna</a>
                                        </label>
                                        <div class="border rounded p-2 d-flex flex-wrap gap-3" id="zonaChecks" style="max-height:120px;overflow:auto">
                                            <?php foreach ($zonas as $i => $zn): ?>
                                                <div class="form-check mb-0">
                                                    <input class="form-check-input filter-chk" type="checkbox" name="zona[]" value="<?php echo htmlspecialchars($zn); ?>" id="zona<?php echo $i; ?>" <?php echo in_array($zn, $filter_zonas, true) ? "checked" : ""; ?>>
                                                    <label class="form-check-label" for="zona<?php echo $i; ?>"><?php echo htmlspecialchars($zn); ?></label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($execs)): ?>
                                    <div class="col-12 col-md-3">
                                        <label class="form-label small text-muted mb-1">
                                            Ejecutivo de cuenta (marca varias)
                                            <a href="javascript:void(0)" class="ms-2 small chk-all" data-group="execChecks">Todas</a> ·
                                            <a href="javascript:void(0)" class="small chk-none" data-group="execChecks">Ninguna</a>
                                        </label>
                                        <div class="border rounded p-2 d-flex flex-wrap gap-3" id="execChecks" style="max-height:120px;overflow:auto">
                                            <?php foreach ($execs as $i => $ex): ?>
                                                <div class="form-check mb-0">
                                                    <input class="form-check-input filter-chk" type="checkbox" name="account_executive[]" value="<?php echo htmlspecialchars($ex); ?>" id="exec<?php echo $i; ?>" <?php echo in_array($ex, $filter_execs, true) ? "checked" : ""; ?>>
                                                    <label class="form-check-label" for="exec<?php echo $i; ?>"><?php echo htmlspecialchars($ex); ?></label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                    <div class="col-6 col-md-2">
                                        <label class="form-label small text-muted mb-1">Dirección</label>
                                        <select name="confirmed" class="form-select" onchange="this.form.submit()">
                                            <option value="">Todas</option>
                                            <option value="1" <?php echo $filter_confirmed === "1" ? "selected" : ""; ?>>Confirmadas</option>
                                            <option value="0" <?php echo $filter_confirmed === "0" ? "selected" : ""; ?>>No confirmadas</option>
                                        </select>
                                    </div>
                                    <div class="col-auto align-self-end">
                                        <button type="submit" class="btn btn-primary"><i class="mdi mdi-filter-variant me-1"></i>Aplicar</button>
                                        <?php if ($has_filters): ?>
                                            <a href="admin-clients-list.php" class="btn btn-light"><i class="mdi mdi-close me-1"></i>Limpiar</a>
                                        <?php endif; ?>
                                    </div>
                                </form>
                                <?php if ($has_filters): ?>
                                    <p class="text-muted small mb-3"><?php echo mysqli_num_rows($clients); ?> cliente(s) con los filtros aplicados.</p>
                                <?php endif; ?>

                                <div class="table-responsive">
                                    <table class="table table-centered table-nowrap mb-0" id="clientsTable">
                                        <thead class="table-light">
                                            <tr>
                                                <th>#</th>
                                                <th>Contacto</th>
                                                <th>Genero</th>
                                                <th>Cargo</th>
                                                <th>Empresa</th>
                                                <th>Ejecutivo de cuenta</th>
                                                <th>Marca</th>
                                                <th>Clasificacion</th>
                                                <th>Telefono</th>
                                                <th>Dirección</th>
                                                <th>Ciudad</th>
                                                <th>Zona</th>
                                                <th>Provincia</th>
                                                <th>Estado</th>
                                                <th>Confirmado</th>
                                                <?php if ($can_edit): ?><th class="text-end">Acciones</th><?php endif; ?>
                                            </tr>
                                            <tr class="col-search">
                                                <th></th>
                                                <?php for ($i = 1; $i <= 12; $i++): ?>
                                                    <th><input type="text" class="form-control form-control-sm colf" data-col="<?php echo $i; ?>" data-param="cs<?php echo $i; ?>" value="<?php echo htmlspecialchars($_GET['cs' . $i] ?? ''); ?>" placeholder="Buscar..."></th>
                                                <?php endfor; ?>
                                                <th></th>
                                                <th></th>
                                                <?php if ($can_edit): ?><th></th><?php endif; ?>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php while ($c = mysqli_fetch_assoc($clients)): ?>
                                                <tr>
                                                    <td><?php echo (int) $c["id"]; ?></td>
                                                    <td><?php echo htmlspecialchars($c["name"]); ?></td>
                                                    <td><?php echo htmlspecialchars($c["genero"] ?? ""); ?></td>
                                                    <td><?php echo htmlspecialchars($c["cargo"] ?? ""); ?></td>
                                                    <td><?php echo htmlspecialchars($c["contact_name"] ?? ""); ?></td>
                                                    <td><?php echo htmlspecialchars($c["account_executive"] ?? ""); ?></td>
                                                    <td><?php echo htmlspecialchars($c["brand_name"] ?? "—"); ?></td>
                                                    <td>
                                                        <?php if ($c["classification_name"]): ?>
                                                            <span class="badge bg-primary-subtle text-primary"><?php echo htmlspecialchars($c["classification_name"]); ?></span>
                                                        <?php else: ?>
                                                            —
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?php echo htmlspecialchars($c["phone"] ?? ""); ?></td>
                                                    <td><?php echo htmlspecialchars($c["address"] ?? ""); ?></td>
                                                    <td><?php echo htmlspecialchars($c["ciudad"] ?? ""); ?></td>
                                                    <td><?php echo htmlspecialchars($c["zona"] ?? ""); ?></td>
                                                    <td><?php echo htmlspecialchars($c["provincia"] ?? ""); ?></td>
                                                    <td>
                                                        <span class="badge bg-<?php echo $c["status"] === 'activo' ? 'success' : 'secondary'; ?>">
                                                            <?php echo htmlspecialchars($c["status"]); ?>
                                                        </span>
                                                    </td>
                                                    <td class="text-center">
                                                        <?php if ($can_edit): ?>
                                                            <input type="checkbox" class="form-check-input confirm-addr" data-id="<?php echo (int) $c["id"]; ?>" <?php echo !empty($c["address_confirmed"]) ? "checked" : ""; ?> title="Marcar dirección confirmada">
                                                            <span class="confirm-saved text-success" data-id="<?php echo (int) $c["id"]; ?>" style="display:none;"><i class="mdi mdi-check"></i></span>
                                                        <?php else: ?>
                                                            <?php echo !empty($c["address_confirmed"]) ? '<span class="badge bg-success">Sí</span>' : '<span class="text-muted">—</span>'; ?>
                                                        <?php endif; ?>
                                                    </td>
                                                    <?php if ($can_edit): ?>
                                                    <td class="text-end">
                                                        <button type="button" class="btn btn-sm btn-soft-primary"
                                                            onclick='openEditModal(<?php echo json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>
                                                            <i class="mdi mdi-pencil"></i>
                                                        </button>
                                                        <?php if ($can_delete): ?>
                                                        <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar este cliente?');">
                                                            <input type="hidden" name="action" value="delete">
                                                            <input type="hidden" name="id" value="<?php echo (int) $c["id"]; ?>">
                                                            <button type="submit" class="btn btn-sm btn-soft-danger">
                                                                <i class="mdi mdi-delete"></i>
                                                            </button>
                                                        </form>
                                                        <?php endif; ?>
                                                    </td>
                                                    <?php endif; ?>
                                                </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>

                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>

        <?php include 'layouts/footer.php'; ?>
    </div>
</div>

<?php if ($can_edit): ?>
<div class="modal fade" id="clientModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="clientModalLabel">Nuevo cliente</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" id="client_id" value="">

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Empresa</label>
                        <input type="text" name="contact_name" id="client_contact_name" class="form-control">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Contacto (persona que recibe) <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="client_name" class="form-control" required>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Genero del contacto</label>
                        <select name="genero" id="client_genero" class="form-select">
                            <option value="">Sin especificar</option>
                            <option value="HOMBRE">Hombre</option>
                            <option value="MUJER">Mujer</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Cargo del contacto</label>
                        <input type="text" name="cargo" id="client_cargo" class="form-control" placeholder="Ej. Gerente General">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Ejecutivo de cuenta</label>
                        <input type="text" name="account_executive" id="client_account_exec" class="form-control" placeholder="Nombre del ejecutivo">
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Marca / Empresa que obsequia</label>
                        <select name="brand_id" id="client_brand_id" class="form-select">
                            <option value="">Sin marca</option>
                            <?php mysqli_data_seek($brands_list, 0); while ($bl = mysqli_fetch_assoc($brands_list)): ?>
                                <option value="<?php echo (int) $bl["id"]; ?>"><?php echo htmlspecialchars($bl["name"]); ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Clasificacion</label>
                        <select name="classification_id" id="client_classification_id" class="form-select">
                            <option value="">Sin clasificacion</option>
                            <?php mysqli_data_seek($classifications_list, 0); while ($cl = mysqli_fetch_assoc($classifications_list)): ?>
                                <option value="<?php echo (int) $cl["id"]; ?>"><?php echo htmlspecialchars($cl["name"]); ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Direccion</label>
                    <input type="text" name="address" id="client_address" class="form-control">
                </div>

                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Ciudad</label>
                        <input type="text" name="ciudad" id="client_ciudad" class="form-control">
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Zona</label>
                        <input type="text" name="zona" id="client_zona" class="form-control">
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Provincia</label>
                        <input type="text" name="provincia" id="client_provincia" class="form-control">
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Telefono</label>
                        <input type="text" name="phone" id="client_phone" class="form-control">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" id="client_email" class="form-control">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Notas</label>
                    <textarea name="notes" id="client_notes" class="form-control" rows="2"></textarea>
                </div>

                <div class="mb-3">
                    <label class="form-label">Estado</label>
                    <select name="status" id="client_status" class="form-select">
                        <option value="activo">Activo</option>
                        <option value="inactivo">Inactivo</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Guardar</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php include 'layouts/right-sidebar.php'; ?>

<?php include 'layouts/vendor-scripts.php'; ?>
<script src="assets/js/app.js"></script>
<script>
// Filtros por casillas: enlaces "Todas" / "Ninguna" para cada grupo
(function () {
    function toggleGroup(id, v) {
        var box = document.getElementById(id);
        if (!box) return;
        box.querySelectorAll('.filter-chk').forEach(function (c) { c.checked = v; });
    }
    document.querySelectorAll('.chk-all').forEach(function (a) {
        a.addEventListener('click', function (e) { e.preventDefault(); toggleGroup(a.dataset.group, true); });
    });
    document.querySelectorAll('.chk-none').forEach(function (a) {
        a.addEventListener('click', function (e) { e.preventDefault(); toggleGroup(a.dataset.group, false); });
    });
})();
</script>

<?php if ($can_edit): ?>
<script>
function openCreateModal() {
    document.getElementById('clientModalLabel').innerText = 'Nuevo cliente';
    document.getElementById('client_id').value = '';
    document.getElementById('client_name').value = '';
    document.getElementById('client_contact_name').value = '';
    document.getElementById('client_genero').value = '';
    document.getElementById('client_cargo').value = '';
    document.getElementById('client_account_exec').value = '';
    document.getElementById('client_brand_id').value = '';
    document.getElementById('client_classification_id').value = '';
    document.getElementById('client_address').value = '';
    document.getElementById('client_ciudad').value = '';
    document.getElementById('client_zona').value = '';
    document.getElementById('client_provincia').value = '';
    document.getElementById('client_phone').value = '';
    document.getElementById('client_email').value = '';
    document.getElementById('client_notes').value = '';
    document.getElementById('client_status').value = 'activo';
}

function openEditModal(c) {
    document.getElementById('clientModalLabel').innerText = 'Editar cliente';
    document.getElementById('client_id').value = c.id;
    document.getElementById('client_name').value = c.name;
    document.getElementById('client_contact_name').value = c.contact_name || '';
    document.getElementById('client_genero').value = (c.genero || '').toUpperCase();
    document.getElementById('client_cargo').value = c.cargo || '';
    document.getElementById('client_account_exec').value = c.account_executive || '';
    document.getElementById('client_brand_id').value = c.brand_id || '';
    document.getElementById('client_classification_id').value = c.classification_id || '';
    document.getElementById('client_address').value = c.address || '';
    document.getElementById('client_ciudad').value = c.ciudad || '';
    document.getElementById('client_zona').value = c.zona || '';
    document.getElementById('client_provincia').value = c.provincia || '';
    document.getElementById('client_phone').value = c.phone || '';
    document.getElementById('client_email').value = c.email || '';
    document.getElementById('client_notes').value = c.notes || '';
    document.getElementById('client_status').value = c.status;

    var modal = new bootstrap.Modal(document.getElementById('clientModal'));
    modal.show();
}
</script>
<?php endif; ?>

<script>
// Busqueda por columna: filtra la tabla al instante (cliente)
(function () {
    var table = document.getElementById('clientsTable');
    if (!table) return;
    var inputs = table.querySelectorAll('.colf');
    var rows = table.querySelectorAll('tbody tr');
    function apply() {
        var filters = [];
        inputs.forEach(function (inp) {
            var v = inp.value.trim().toLowerCase();
            if (v) filters.push({ col: parseInt(inp.getAttribute('data-col')), val: v });
        });
        rows.forEach(function (row) {
            var cells = row.children;
            var show = filters.every(function (f) {
                var cell = cells[f.col];
                return cell && (cell.innerText || cell.textContent || '').toLowerCase().indexOf(f.val) !== -1;
            });
            row.style.display = show ? '' : 'none';
        });
    }
    inputs.forEach(function (inp) { inp.addEventListener('input', apply); });
    apply();

    // Al exportar a Excel, pasar los textos de columna para que el servidor
    // genere el reporte con el mismo filtro que se ve en pantalla.
    var expBtn = document.getElementById('exportExcelBtn');
    if (expBtn) {
        expBtn.addEventListener('click', function (e) {
            var base = expBtn.getAttribute('href').split('#')[0];
            var url = new URL(base, window.location.href);
            inputs.forEach(function (inp) {
                var v = inp.value.trim();
                var p = inp.getAttribute('data-param');
                if (v && p) { url.searchParams.set(p, v); } else if (p) { url.searchParams.delete(p); }
            });
            e.preventDefault();
            window.location.href = url.toString();
        });
    }
})();

// Confirmacion de direccion (revisión) con guardado automatico
document.querySelectorAll('.confirm-addr').forEach(function (chk) {
    chk.addEventListener('change', function () {
        var id = chk.dataset.id;
        var body = new URLSearchParams();
        body.set('action', 'confirm_address');
        body.set('id', id);
        if (chk.checked) body.set('confirmed', '1');
        fetch('admin-clients-list.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                var s = document.querySelector('.confirm-saved[data-id="' + id + '"]');
                if (d && d.ok && s) { s.style.display = ''; setTimeout(function () { s.style.display = 'none'; }, 1200); }
            }).catch(function () {});
    });
});
</script>

</body>

</html>
