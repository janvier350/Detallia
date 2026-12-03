<?php
include 'layouts/session.php';
require_once 'layouts/config.php';
require_once 'layouts/auth-guard.php';
require_once 'layouts/helpers.php';
require_role([1, 2, 6, 3, 5]);

$q = trim($_GET["q"] ?? "");
$did_search = ($q !== "");
$like = "%" . $q . "%";

$res_clients = [];
$res_pending = [];
$res_deleted = [];
$res_log     = [];
$deleted_table_exists = false;

if ($did_search) {
    // 1) Clientes activos/inactivos
    $st = mysqli_prepare($link, "SELECT id, name, contact_name, status, phone, email, ciudad, provincia, created_at, updated_at
                                 FROM clients
                                 WHERE contact_name LIKE ? OR name LIKE ?
                                 ORDER BY name LIMIT 100");
    mysqli_stmt_bind_param($st, "ss", $like, $like);
    mysqli_stmt_execute($st);
    $r = mysqli_stmt_get_result($st);
    while ($row = mysqli_fetch_assoc($r)) { $res_clients[] = $row; }

    // 2) En aprobacion (pending_clients)
    $st = mysqli_prepare($link, "SELECT id, name, contact_name, status, estatus_excel, validated_by_email, validated_at, imported, created_at
                                 FROM pending_clients
                                 WHERE contact_name LIKE ? OR name LIKE ?
                                 ORDER BY created_at DESC LIMIT 100");
    mysqli_stmt_bind_param($st, "ss", $like, $like);
    mysqli_stmt_execute($st);
    $r = mysqli_stmt_get_result($st);
    while ($row = mysqli_fetch_assoc($r)) { $res_pending[] = $row; }

    // 3) Papelera (deleted_records) — solo si la tabla existe
    $chk = mysqli_query($link, "SHOW TABLES LIKE 'deleted_records'");
    $deleted_table_exists = $chk && mysqli_num_rows($chk) > 0;
    if ($deleted_table_exists) {
        $st = mysqli_prepare($link, "SELECT id, module, table_name, record_id, label, deleted_by_name, deleted_at, restored, restored_at
                                     FROM deleted_records
                                     WHERE label LIKE ? OR data LIKE ?
                                     ORDER BY deleted_at DESC LIMIT 100");
        mysqli_stmt_bind_param($st, "ss", $like, $like);
        mysqli_stmt_execute($st);
        $r = mysqli_stmt_get_result($st);
        while ($row = mysqli_fetch_assoc($r)) { $res_deleted[] = $row; }
    }

    // 4) Bitacora (activity_log)
    $st = mysqli_prepare($link, "SELECT created_at, username, role_name, module, action, reference, detail
                                 FROM activity_log
                                 WHERE reference LIKE ? OR detail LIKE ?
                                 ORDER BY created_at DESC LIMIT 100");
    mysqli_stmt_bind_param($st, "ss", $like, $like);
    mysqli_stmt_execute($st);
    $r = mysqli_stmt_get_result($st);
    while ($row = mysqli_fetch_assoc($r)) { $res_log[] = $row; }
}

function pend_badge($s)
{
    switch ($s) {
        case 'confirmado': return '<span class="badge bg-success">Confirmado</span>';
        case 'rechazado':  return '<span class="badge bg-danger">Rechazado</span>';
        default:           return '<span class="badge bg-warning text-dark">Pendiente</span>';
    }
}
function fdate($d) { return $d ? htmlspecialchars(date("d/m/Y H:i", strtotime($d))) : '—'; }
?>
<?php include 'layouts/head-main.php'; ?>

<head>
    <title>Buscar contacto | Detallia</title>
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
                            <h4 class="mb-sm-0 font-size-18">Buscar contacto</h4>
                            <div class="page-title-right">
                                <ol class="breadcrumb m-0">
                                    <li class="breadcrumb-item"><a href="admin-clients-list.php">Clientes</a></li>
                                    <li class="breadcrumb-item active">Buscar</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-body">
                        <p class="text-muted">Busca un contacto o empresa en <strong>todo el sistema</strong>: clientes activos, contactos en aprobación, papelera y bitácora. Útil para saber si un contacto fue rechazado, aún no está aprobado, fue eliminado o nunca se registró.</p>
                        <form method="get" class="row g-2 align-items-end">
                            <div class="col-md-8">
                                <label class="form-label small text-muted mb-1">Nombre del contacto o empresa (puedes escribir solo una parte)</label>
                                <input type="text" name="q" class="form-control" value="<?php echo htmlspecialchars($q); ?>" placeholder="Ej. LIUK, Zambrano, Buadnet..." autofocus>
                            </div>
                            <div class="col-auto">
                                <button type="submit" class="btn btn-primary"><i class="mdi mdi-magnify me-1"></i> Buscar</button>
                            </div>
                        </form>
                    </div>
                </div>

                <?php if ($did_search): ?>
                <?php
                    $total = count($res_clients) + count($res_pending) + count($res_deleted) + count($res_log);
                ?>

                <?php if ($total === 0): ?>
                    <div class="alert alert-warning">
                        <i class="mdi mdi-alert-outline me-1"></i>
                        No se encontró <strong>"<?php echo htmlspecialchars($q); ?>"</strong> en clientes, aprobación, papelera ni bitácora.
                        Lo más probable es que ese contacto <strong>nunca se registró en el sistema</strong> (no se importó del Excel).
                        <?php if (!$deleted_table_exists): ?>
                            <br><small class="text-muted">Nota: la papelera (deleted_records) aún no está creada en esta base, así que no se pudo revisar si fue eliminado antes.</small>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <p class="text-muted">Resultados para <strong>"<?php echo htmlspecialchars($q); ?>"</strong>: <?php echo $total; ?> coincidencia(s).</p>
                <?php endif; ?>

                <!-- Clientes -->
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title"><i class="mdi mdi-account-check-outline me-1"></i> Clientes (activos/inactivos) <span class="badge bg-light text-dark"><?php echo count($res_clients); ?></span></h5>
                        <?php if (empty($res_clients)): ?>
                            <p class="text-muted mb-0">Sin resultados en clientes.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-sm table-centered mb-0">
                                    <thead class="table-light"><tr><th>#</th><th>Empresa</th><th>Contacto</th><th>Estado</th><th>Ciudad</th><th>Teléfono</th><th>Email</th><th>Creado</th></tr></thead>
                                    <tbody>
                                    <?php foreach ($res_clients as $c): ?>
                                        <tr>
                                            <td><?php echo (int) $c["id"]; ?></td>
                                            <td class="fw-medium"><?php echo htmlspecialchars($c["name"]); ?></td>
                                            <td><?php echo htmlspecialchars($c["contact_name"] ?? '—'); ?></td>
                                            <td><span class="badge <?php echo $c["status"] === 'activo' ? 'bg-success' : 'bg-secondary'; ?>"><?php echo htmlspecialchars($c["status"]); ?></span></td>
                                            <td><?php echo htmlspecialchars($c["ciudad"] ?? '—'); ?></td>
                                            <td><?php echo htmlspecialchars($c["phone"] ?? '—'); ?></td>
                                            <td><?php echo htmlspecialchars($c["email"] ?? '—'); ?></td>
                                            <td><?php echo fdate($c["created_at"]); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Aprobacion -->
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title"><i class="mdi mdi-clipboard-check-outline me-1"></i> En aprobación / validación <span class="badge bg-light text-dark"><?php echo count($res_pending); ?></span></h5>
                        <?php if (empty($res_pending)): ?>
                            <p class="text-muted mb-0">Sin resultados en el flujo de aprobación.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-sm table-centered mb-0">
                                    <thead class="table-light"><tr><th>#</th><th>Empresa</th><th>Contacto</th><th>Estado</th><th>Validado por</th><th>Fecha validación</th><th>¿Importado?</th><th>Creado</th></tr></thead>
                                    <tbody>
                                    <?php foreach ($res_pending as $p): ?>
                                        <tr>
                                            <td><?php echo (int) $p["id"]; ?></td>
                                            <td class="fw-medium"><?php echo htmlspecialchars($p["name"]); ?></td>
                                            <td><?php echo htmlspecialchars($p["contact_name"] ?? '—'); ?></td>
                                            <td><?php echo pend_badge($p["status"]); ?></td>
                                            <td><?php echo htmlspecialchars($p["validated_by_email"] ?? '—'); ?></td>
                                            <td><?php echo fdate($p["validated_at"]); ?></td>
                                            <td><?php echo !empty($p["imported"]) ? '<span class="badge bg-success">Sí</span>' : '<span class="badge bg-secondary">No</span>'; ?></td>
                                            <td><?php echo fdate($p["created_at"]); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Papelera -->
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title"><i class="mdi mdi-delete-clock-outline me-1"></i> Papelera (eliminados) <span class="badge bg-light text-dark"><?php echo count($res_deleted); ?></span></h5>
                        <?php if (!$deleted_table_exists): ?>
                            <p class="text-muted mb-0">La papelera (tabla <code>deleted_records</code>) no está creada en esta base, así que no se puede revisar aquí.</p>
                        <?php elseif (empty($res_deleted)): ?>
                            <p class="text-muted mb-0">Sin resultados en la papelera.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-sm table-centered mb-0">
                                    <thead class="table-light"><tr><th>Módulo</th><th>Etiqueta</th><th>Eliminado por</th><th>Fecha eliminación</th><th>¿Restaurado?</th></tr></thead>
                                    <tbody>
                                    <?php foreach ($res_deleted as $d): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($d["module"]); ?></td>
                                            <td class="fw-medium"><?php echo htmlspecialchars($d["label"] ?? '—'); ?></td>
                                            <td class="text-danger"><?php echo htmlspecialchars($d["deleted_by_name"] ?? '—'); ?></td>
                                            <td><?php echo fdate($d["deleted_at"]); ?></td>
                                            <td><?php echo !empty($d["restored"]) ? 'Sí (' . fdate($d["restored_at"]) . ')' : 'No'; ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Bitacora -->
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title"><i class="mdi mdi-history me-1"></i> Bitácora (acciones registradas) <span class="badge bg-light text-dark"><?php echo count($res_log); ?></span></h5>
                        <?php if (empty($res_log)): ?>
                            <p class="text-muted mb-0">Sin resultados en la bitácora.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-sm table-centered mb-0">
                                    <thead class="table-light"><tr><th>Fecha</th><th>Usuario</th><th>Rol</th><th>Módulo</th><th>Acción</th><th>Referencia</th><th>Detalle</th></tr></thead>
                                    <tbody>
                                    <?php foreach ($res_log as $l): ?>
                                        <tr>
                                            <td><?php echo fdate($l["created_at"]); ?></td>
                                            <td><?php echo htmlspecialchars($l["username"] ?? '—'); ?></td>
                                            <td><?php echo htmlspecialchars($l["role_name"] ?? '—'); ?></td>
                                            <td><?php echo htmlspecialchars($l["module"]); ?></td>
                                            <td><?php echo htmlspecialchars($l["action"]); ?></td>
                                            <td><?php echo htmlspecialchars($l["reference"] ?? '—'); ?></td>
                                            <td class="small text-muted"><?php echo htmlspecialchars($l["detail"] ?? '—'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php endif; ?>

            </div>
        </div>
        <?php include 'layouts/footer.php'; ?>
    </div>
</div>

<?php include 'layouts/right-sidebar.php'; ?>
<?php include 'layouts/vendor-scripts.php'; ?>
<script src="assets/js/app.js"></script>

</body>
</html>
