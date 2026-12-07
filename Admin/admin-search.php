<?php
include 'layouts/session.php';
require_once 'layouts/config.php';
require_once 'layouts/auth-guard.php';
require_once 'layouts/helpers.php';
require_role([1, 2, 3, 5, 6]);

$q = trim($_GET["q"] ?? "");
$did = ($q !== "");
$like = "%" . $q . "%";

$R = ["clientes" => [], "articulos" => [], "kits" => [], "presupuestos" => [], "proveedores" => [], "marcas" => []];

function run_search($link, $sql, $like, $n = 2)
{
    $out = [];
    $st = mysqli_prepare($link, $sql);
    $types = str_repeat("s", $n);
    $args = array_fill(0, $n, $like);
    mysqli_stmt_bind_param($st, $types, ...$args);
    mysqli_stmt_execute($st);
    $res = mysqli_stmt_get_result($st);
    while ($row = mysqli_fetch_assoc($res)) { $out[] = $row; }
    return $out;
}

if ($did) {
    $R["clientes"] = run_search($link, "SELECT id, name, contact_name, ciudad, provincia FROM clients WHERE name LIKE ? OR contact_name LIKE ? ORDER BY name LIMIT 50", $like, 2);
    $R["articulos"] = run_search($link, "SELECT a.id, a.name, a.sku, b.name AS brand_name FROM articles a LEFT JOIN brands b ON b.id=a.brand_id WHERE a.name LIKE ? OR a.sku LIKE ? ORDER BY a.name LIMIT 50", $like, 2);
    $R["kits"] = run_search($link, "SELECT id, name, status FROM kits WHERE name LIKE ? OR description LIKE ? ORDER BY name LIMIT 50", $like, 2);
    $R["presupuestos"] = run_search($link, "SELECT s.id, s.name, s.sim_date, b.name AS brand_name FROM kit_simulations s LEFT JOIN brands b ON b.id=s.brand_id WHERE s.name LIKE ? OR s.notes LIKE ? ORDER BY s.id DESC LIMIT 50", $like, 2);
    $R["proveedores"] = run_search($link, "SELECT id, name, phone FROM providers WHERE name LIKE ? OR COALESCE(contact_name,'') LIKE ? ORDER BY name LIMIT 50", $like, 2);
    $R["marcas"] = run_search($link, "SELECT id, name FROM brands WHERE name LIKE ? OR name LIKE ? ORDER BY name LIMIT 50", $like, 2);
}
$total = array_sum(array_map('count', $R));

function esc($s) { return htmlspecialchars((string) $s); }
?>
<?php include 'layouts/head-main.php'; ?>

<head>
    <title>Búsqueda | Detallia</title>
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
                            <h4 class="mb-sm-0 font-size-18">Búsqueda global</h4>
                            <div class="page-title-right">
                                <ol class="breadcrumb m-0"><li class="breadcrumb-item active">Búsqueda</li></ol>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-body">
                        <form method="get" class="row g-2 align-items-end">
                            <div class="col-md-9">
                                <label class="form-label small text-muted mb-1">Buscar en clientes, artículos, kits, presupuestos, proveedores y marcas</label>
                                <input type="text" name="q" class="form-control" value="<?php echo esc($q); ?>" placeholder="Escribe un nombre, empresa, artículo..." autofocus>
                            </div>
                            <div class="col-auto">
                                <button type="submit" class="btn btn-primary"><i class="mdi mdi-magnify me-1"></i> Buscar</button>
                            </div>
                        </form>
                    </div>
                </div>

                <?php if ($did): ?>
                    <?php if ($total === 0): ?>
                        <div class="alert alert-warning"><i class="mdi mdi-alert-outline me-1"></i> No se encontró <strong>"<?php echo esc($q); ?>"</strong> en ningún módulo.</div>
                    <?php else: ?>
                        <p class="text-muted">Resultados para <strong>"<?php echo esc($q); ?>"</strong>: <?php echo $total; ?> coincidencia(s).</p>

                        <?php if ($R["clientes"]): ?>
                        <div class="card"><div class="card-body">
                            <h5 class="card-title"><i class="mdi mdi-account-group-outline me-1"></i> Clientes <span class="badge bg-light text-dark"><?php echo count($R["clientes"]); ?></span></h5>
                            <div class="table-responsive"><table class="table table-sm table-hover mb-0">
                                <thead class="table-light"><tr><th>Empresa</th><th>Contacto</th><th>Ciudad</th><th>Provincia</th><th></th></tr></thead>
                                <tbody>
                                <?php foreach ($R["clientes"] as $c): ?>
                                    <tr>
                                        <td class="fw-medium"><?php echo esc($c["name"]); ?></td>
                                        <td><?php echo esc($c["contact_name"] ?? "—"); ?></td>
                                        <td><?php echo esc($c["ciudad"] ?? "—"); ?></td>
                                        <td><?php echo esc($c["provincia"] ?? "—"); ?></td>
                                        <td class="text-end"><a class="btn btn-sm btn-soft-primary" href="admin-clients-list.php?cs1=<?php echo urlencode($c["name"]); ?>">Abrir en Clientes</a></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table></div>
                        </div></div>
                        <?php endif; ?>

                        <?php if ($R["articulos"]): ?>
                        <div class="card"><div class="card-body">
                            <h5 class="card-title"><i class="mdi mdi-package-variant-closed me-1"></i> Artículos <span class="badge bg-light text-dark"><?php echo count($R["articulos"]); ?></span></h5>
                            <div class="table-responsive"><table class="table table-sm table-hover mb-0">
                                <thead class="table-light"><tr><th>Artículo</th><th>SKU</th><th>Marca</th><th></th></tr></thead>
                                <tbody>
                                <?php foreach ($R["articulos"] as $a): ?>
                                    <tr>
                                        <td class="fw-medium"><?php echo esc($a["name"]); ?></td>
                                        <td><?php echo esc($a["sku"] ?? "—"); ?></td>
                                        <td><?php echo esc($a["brand_name"] ?? "—"); ?></td>
                                        <td class="text-end"><a class="btn btn-sm btn-soft-primary" href="admin-articles-list.php">Ver en Artículos</a></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table></div>
                        </div></div>
                        <?php endif; ?>

                        <?php if ($R["kits"]): ?>
                        <div class="card"><div class="card-body">
                            <h5 class="card-title"><i class="mdi mdi-gift-outline me-1"></i> Kits <span class="badge bg-light text-dark"><?php echo count($R["kits"]); ?></span></h5>
                            <div class="table-responsive"><table class="table table-sm table-hover mb-0">
                                <thead class="table-light"><tr><th>Kit</th><th>Estado</th><th></th></tr></thead>
                                <tbody>
                                <?php foreach ($R["kits"] as $k): ?>
                                    <tr>
                                        <td class="fw-medium"><?php echo esc($k["name"]); ?></td>
                                        <td><?php echo esc($k["status"]); ?></td>
                                        <td class="text-end"><a class="btn btn-sm btn-soft-primary" href="admin-kit-form.php?id=<?php echo (int) $k["id"]; ?>">Abrir</a></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table></div>
                        </div></div>
                        <?php endif; ?>

                        <?php if ($R["presupuestos"]): ?>
                        <div class="card"><div class="card-body">
                            <h5 class="card-title"><i class="mdi mdi-cash-multiple me-1"></i> Presupuestos <span class="badge bg-light text-dark"><?php echo count($R["presupuestos"]); ?></span></h5>
                            <div class="table-responsive"><table class="table table-sm table-hover mb-0">
                                <thead class="table-light"><tr><th>Presupuesto</th><th>Marca</th><th>Fecha</th><th></th></tr></thead>
                                <tbody>
                                <?php foreach ($R["presupuestos"] as $p): ?>
                                    <tr>
                                        <td class="fw-medium"><?php echo esc($p["name"]); ?></td>
                                        <td><?php echo esc($p["brand_name"] ?? "—"); ?></td>
                                        <td><?php echo $p["sim_date"] ? esc(date("d/m/Y", strtotime($p["sim_date"]))) : "—"; ?></td>
                                        <td class="text-end"><a class="btn btn-sm btn-soft-primary" href="admin-kit-sim-form.php?id=<?php echo (int) $p["id"]; ?>">Abrir</a></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table></div>
                        </div></div>
                        <?php endif; ?>

                        <?php if ($R["proveedores"]): ?>
                        <div class="card"><div class="card-body">
                            <h5 class="card-title"><i class="mdi mdi-truck-outline me-1"></i> Proveedores <span class="badge bg-light text-dark"><?php echo count($R["proveedores"]); ?></span></h5>
                            <div class="table-responsive"><table class="table table-sm table-hover mb-0">
                                <thead class="table-light"><tr><th>Proveedor</th><th>Teléfono</th><th></th></tr></thead>
                                <tbody>
                                <?php foreach ($R["proveedores"] as $pr): ?>
                                    <tr>
                                        <td class="fw-medium"><?php echo esc($pr["name"]); ?></td>
                                        <td><?php echo esc($pr["phone"] ?? "—"); ?></td>
                                        <td class="text-end"><a class="btn btn-sm btn-soft-primary" href="admin-providers-list.php">Ver en Proveedores</a></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table></div>
                        </div></div>
                        <?php endif; ?>

                        <?php if ($R["marcas"]): ?>
                        <div class="card"><div class="card-body">
                            <h5 class="card-title"><i class="mdi mdi-tag-outline me-1"></i> Marcas <span class="badge bg-light text-dark"><?php echo count($R["marcas"]); ?></span></h5>
                            <div class="d-flex flex-wrap gap-2">
                                <?php foreach ($R["marcas"] as $m): ?>
                                    <a class="btn btn-sm btn-soft-secondary" href="admin-brands-list.php"><?php echo esc($m["name"]); ?></a>
                                <?php endforeach; ?>
                            </div>
                        </div></div>
                        <?php endif; ?>

                    <?php endif; ?>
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
