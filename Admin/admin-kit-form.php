<?php
include 'layouts/session.php';
require_once 'layouts/config.php';
require_once 'layouts/auth-guard.php';
require_once 'layouts/helpers.php';
require_role([1, 2, 6]);

$kit_id    = isset($_GET["id"]) ? (int) $_GET["id"] : 0;
$error_msg = "";

$upload_dir    = __DIR__ . '/assets/images/kits/';
$allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$max_size      = 2 * 1024 * 1024;

// ---------------------------------------------------------------
// GUARDAR kit (crear o editar)
// ---------------------------------------------------------------
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $form_id            = isset($_POST["id"]) ? (int) $_POST["id"] : 0;
    $name               = trim($_POST["name"] ?? "");
    $brand_id           = (int) ($_POST["brand_id"] ?? 0);
    $management_type_id = (int) ($_POST["management_type_id"] ?? 0);
    $classification_id  = (int) ($_POST["classification_id"] ?? 0);
    $genero             = in_array($_POST["genero"] ?? "", ["hombre", "mujer"], true) ? $_POST["genero"] : null;
    $description        = trim($_POST["description"] ?? "");
    $status             = ($_POST["status"] ?? "activo") === "inactivo" ? "inactivo" : "activo";

    $items_article = $_POST["item_article_id"] ?? [];
    $items_qty     = $_POST["item_quantity"] ?? [];

    $brand_id           = $brand_id > 0 ? $brand_id : null;
    $management_type_id = $management_type_id > 0 ? $management_type_id : null;
    $classification_id  = $classification_id > 0 ? $classification_id : null;

    $valid_items = [];
    foreach ($items_article as $idx => $aid) {
        $aid = (int) $aid;
        $qty = (float) ($items_qty[$idx] ?? 0);
        if ($aid > 0 && $qty > 0) {
            $valid_items[$aid] = $qty;
        }
    }

    // Manejo de imagen
    $new_image_path = null;
    $image_error    = "";

    if (!empty($_FILES["image"]["name"])) {
        $file  = $_FILES["image"];
        $ftype = mime_content_type($file["tmp_name"]);
        $fsize = $file["size"];
        $ext   = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));

        if (!in_array($ftype, $allowed_types)) {
            $image_error = "Solo se permiten imagenes JPG, PNG, GIF o WEBP.";
        } elseif ($fsize > $max_size) {
            $image_error = "La imagen no puede superar 2 MB.";
        } else {
            $filename = 'kit_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (move_uploaded_file($file["tmp_name"], $upload_dir . $filename)) {
                $new_image_path = 'assets/images/kits/' . $filename;
            } else {
                $image_error = "No se pudo guardar la imagen. Verifica permisos del directorio.";
            }
        }
    }

    if ($image_error !== "") {
        $error_msg = $image_error;
    } elseif ($name === "") {
        $error_msg = "El nombre del kit es obligatorio.";
    } elseif (empty($valid_items)) {
        $error_msg = "Agrega al menos un articulo al kit.";
    } else {
        mysqli_begin_transaction($link);
        try {
            if ($form_id > 0) {
                if ($new_image_path !== null) {
                    // Borrar imagen anterior
                    $old = mysqli_query($link, "SELECT image_path FROM kits WHERE id = " . $form_id);
                    if ($old && ($oldrow = mysqli_fetch_assoc($old)) && $oldrow["image_path"]) {
                        $oldfile = __DIR__ . '/' . $oldrow["image_path"];
                        if (file_exists($oldfile)) @unlink($oldfile);
                    }
                    $sql  = "UPDATE kits SET name=?, brand_id=?, management_type_id=?, classification_id=?, genero=?, description=?, status=?, image_path=? WHERE id=?";
                    $stmt = mysqli_prepare($link, $sql);
                    mysqli_stmt_bind_param($stmt, "siiissssi", $name, $brand_id, $management_type_id, $classification_id, $genero, $description, $status, $new_image_path, $form_id);
                } else {
                    $sql  = "UPDATE kits SET name=?, brand_id=?, management_type_id=?, classification_id=?, genero=?, description=?, status=? WHERE id=?";
                    $stmt = mysqli_prepare($link, $sql);
                    mysqli_stmt_bind_param($stmt, "siiisssi", $name, $brand_id, $management_type_id, $classification_id, $genero, $description, $status, $form_id);
                }
                if (!mysqli_stmt_execute($stmt)) throw new Exception(mysqli_error($link));

                $del = mysqli_prepare($link, "DELETE FROM kit_items WHERE kit_id = ?");
                mysqli_stmt_bind_param($del, "i", $form_id);
                mysqli_stmt_execute($del);

                $target_id = $form_id;
            } else {
                $registered_by = (int) $_SESSION["id"];
                $sql  = "INSERT INTO kits (name, brand_id, management_type_id, classification_id, genero, description, status, image_path, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = mysqli_prepare($link, $sql);
                mysqli_stmt_bind_param($stmt, "siiissssi", $name, $brand_id, $management_type_id, $classification_id, $genero, $description, $status, $new_image_path, $registered_by);
                if (!mysqli_stmt_execute($stmt)) throw new Exception(mysqli_error($link));
                $target_id = mysqli_insert_id($link);
            }

            $itemStmt = mysqli_prepare($link, "INSERT INTO kit_items (kit_id, article_id, quantity) VALUES (?, ?, ?)");
            foreach ($valid_items as $aid => $qty) {
                mysqli_stmt_bind_param($itemStmt, "iid", $target_id, $aid, $qty);
                if (!mysqli_stmt_execute($itemStmt)) throw new Exception(mysqli_error($link));
            }

            mysqli_commit($link);
            $_SESSION["flash_success"] = $form_id > 0 ? "Kit actualizado correctamente." : "Kit creado correctamente.";
            log_activity($link, $form_id > 0 ? "edito" : "creo", "Kits", ($form_id > 0 ? "Edito" : "Creo") . " kit #" . $target_id, $name);
            header("location: admin-kits-list.php");
            exit;
        } catch (Exception $e) {
            mysqli_rollback($link);
            $error_msg = "No se pudo guardar el kit: " . $e->getMessage();
        }
    }

    $kit = [
        "id" => $form_id, "name" => $name, "image_path" => null,
        "brand_id" => $brand_id, "management_type_id" => $management_type_id,
        "classification_id" => $classification_id, "genero" => $genero, "description" => $description, "status" => $status,
    ];
    $kit_items_data = [];
    foreach ($valid_items as $aid => $qty) {
        $kit_items_data[] = ["article_id" => $aid, "quantity" => $qty];
    }
} else {
    $kit = ["id" => 0, "name" => "", "image_path" => null, "brand_id" => null, "management_type_id" => null, "classification_id" => null, "genero" => null, "description" => "", "status" => "activo"];
    $kit_items_data = [];
    $sim_unmatched  = [];   // productos del presupuesto que no coinciden con ningun articulo
    $from_sim_id    = isset($_GET["from_sim"]) ? (int) $_GET["from_sim"] : 0;

    if ($from_sim_id > 0) {
        // Precargar el formulario a partir de un presupuesto (kit_simulations)
        $sstmt = mysqli_prepare($link, "SELECT name, classification_id, brand_id, genero, notes FROM kit_simulations WHERE id = ?");
        mysqli_stmt_bind_param($sstmt, "i", $from_sim_id);
        mysqli_stmt_execute($sstmt);
        $sim = mysqli_fetch_assoc(mysqli_stmt_get_result($sstmt));
        if ($sim) {
            $kit["name"]              = mb_substr($sim["name"], 0, 150);
            $kit["classification_id"] = $sim["classification_id"] !== null ? (int) $sim["classification_id"] : null;
            $kit["brand_id"]          = $sim["brand_id"] !== null ? (int) $sim["brand_id"] : null;
            $kit["genero"]            = in_array($sim["genero"] ?? "", ["hombre", "mujer"], true) ? $sim["genero"] : null;
            $kit["description"]       = $sim["notes"] ?? "";

            // Emparejar cada producto del presupuesto con un articulo del inventario.
            // Se usa el article_id guardado en el item; si falta (presupuestos antiguos),
            // se intenta por coincidencia exacta de nombre.
            $istmt = mysqli_prepare($link, "SELECT product_name, article_id, quantity FROM kit_simulation_items WHERE simulation_id = ? ORDER BY sort_order, id");
            mysqli_stmt_bind_param($istmt, "i", $from_sim_id);
            mysqli_stmt_execute($istmt);
            $ires = mysqli_stmt_get_result($istmt);

            $matchStmt = mysqli_prepare($link, "SELECT id FROM articles WHERE status = 'activo' AND LOWER(TRIM(name)) = LOWER(TRIM(?)) ORDER BY id LIMIT 1");
            $chkStmt   = mysqli_prepare($link, "SELECT id FROM articles WHERE id = ? AND status = 'activo' LIMIT 1");
            $byArticle = [];  // article_id => quantity acumulada
            while ($si = mysqli_fetch_assoc($ires)) {
                $pname = $si["product_name"];
                $qty   = (float) $si["quantity"];
                $aid   = 0;

                if ($si["article_id"] !== null && (int) $si["article_id"] > 0) {
                    $cid = (int) $si["article_id"];
                    mysqli_stmt_bind_param($chkStmt, "i", $cid);
                    mysqli_stmt_execute($chkStmt);
                    if (mysqli_fetch_assoc(mysqli_stmt_get_result($chkStmt))) $aid = $cid;
                }
                if ($aid === 0) {
                    mysqli_stmt_bind_param($matchStmt, "s", $pname);
                    mysqli_stmt_execute($matchStmt);
                    $m = mysqli_fetch_assoc(mysqli_stmt_get_result($matchStmt));
                    if ($m) $aid = (int) $m["id"];
                }

                if ($aid > 0) {
                    $byArticle[$aid] = ($byArticle[$aid] ?? 0) + $qty;
                } else {
                    $sim_unmatched[] = $pname;
                }
            }
            foreach ($byArticle as $aid => $qty) {
                $kit_items_data[] = ["article_id" => $aid, "quantity" => $qty];
            }
        }
    }

    if ($kit_id > 0) {
        $stmt = mysqli_prepare($link, "SELECT id, name, brand_id, management_type_id, classification_id, genero, description, status, image_path FROM kits WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $kit_id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        if ($row) {
            $kit = $row;
            $itemsRes = mysqli_query($link, "SELECT ki.article_id, ki.quantity, a.name AS article_name
                                             FROM kit_items ki
                                             JOIN articles a ON a.id = ki.article_id
                                             WHERE ki.kit_id = " . (int) $kit_id);
            while ($it = mysqli_fetch_assoc($itemsRes)) {
                $kit_items_data[] = $it;
            }
        }
    }
}

$brands           = mysqli_query($link, "SELECT id, name FROM brands WHERE status = 'activo' ORDER BY name");
$management_types = mysqli_query($link, "SELECT id, name FROM management_types ORDER BY id");
$classifications  = mysqli_query($link, "SELECT id, name FROM client_classifications ORDER BY id");
$articles         = mysqli_query($link, "SELECT a.id, a.name, a.unit, b.name AS brand_name
                                          FROM articles a
                                          LEFT JOIN brands b ON b.id = a.brand_id
                                          WHERE a.status = 'activo'
                                          ORDER BY a.name");
?>
<?php include 'layouts/head-main.php'; ?>

<head>

    <title><?php echo $kit["id"] ? "Editar kit" : "Nuevo kit"; ?> | Detallia</title>
    <?php include 'layouts/head.php'; ?>
    <?php include 'layouts/head-style.php'; ?>
    <link rel="stylesheet" href="assets/libs/choices.js/public/assets/styles/choices.min.css">
    <style>
        /* Que el buscador del select no se recorte dentro de la tabla */
        .kit-items-wrap { overflow: visible; }
        .kit-items-wrap td { overflow: visible; }
        .kit-items-wrap .choices { margin-bottom: 0; }
        .kit-items-wrap .choices__list--dropdown,
        .kit-items-wrap .choices__list[aria-expanded] { z-index: 1060; }
        .kit-items-wrap .choices.is-open { position: relative; z-index: 1060; }
    </style>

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
                            <h4 class="mb-sm-0 font-size-18"><?php echo $kit["id"] ? "Editar kit" : "Nuevo kit"; ?></h4>
                            <div class="page-title-right">
                                <ol class="breadcrumb m-0">
                                    <li class="breadcrumb-item"><a href="admin-kits-list.php">Kits</a></li>
                                    <li class="breadcrumb-item active">Formulario</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if ($error_msg): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($error_msg); ?></div>
                <?php endif; ?>

                <?php
                $from_sim_id = $from_sim_id ?? 0;
                $sim_unmatched = $sim_unmatched ?? [];
                $sim_block = ($from_sim_id > 0 && !empty($sim_unmatched));
                ?>

                <?php if ($sim_block): ?>
                    <div class="row">
                        <div class="col-12">
                            <div class="card border-warning">
                                <div class="card-body">
                                    <h5 class="text-warning"><i class="mdi mdi-alert-outline me-1"></i> No se puede convertir todavía</h5>
                                    <p class="mb-2">Para pasar este presupuesto a <strong>Kit oficial</strong>, todos sus productos deben existir en el inventario. Estos <strong><?php echo count($sim_unmatched); ?></strong> aún no están vinculados a ningún artículo:</p>
                                    <ul>
                                        <?php foreach ($sim_unmatched as $un): ?>
                                            <li><?php echo htmlspecialchars($un); ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                    <p class="text-muted small mb-3">Crea esos productos como artículos en el inventario y luego, en el presupuesto, vuelve a seleccionarlos para que queden "En inventario".</p>
                                    <a href="admin-articles-list.php" class="btn btn-soft-primary"><i class="mdi mdi-package-variant-closed me-1"></i> Ir a Artículos</a>
                                    <a href="admin-kit-sim-form.php?id=<?php echo (int) $from_sim_id; ?>" class="btn btn-soft-secondary"><i class="mdi mdi-pencil me-1"></i> Editar presupuesto</a>
                                    <a href="admin-kit-sim-list.php" class="btn btn-light">Volver</a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($from_sim_id > 0 && !$sim_block): ?>
                    <div class="alert alert-info">
                        <i class="mdi mdi-information-outline me-1"></i>
                        Estás creando un kit a partir de un <strong>presupuesto</strong>. Todos los productos coinciden con el inventario y se precargaron. Revisa y pulsa <strong>Guardar kit</strong>.
                    </div>
                <?php endif; ?>

                <?php if (!$sim_block): ?>
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-body">
                                <form method="post" enctype="multipart/form-data" id="kitForm">
                                    <input type="hidden" name="id" value="<?php echo (int) $kit["id"]; ?>">

                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Nombre del kit</label>
                                            <input type="text" name="name" class="form-control" required value="<?php echo htmlspecialchars($kit["name"]); ?>">
                                        </div>
                                        <div class="col-md-3 mb-3">
                                            <label class="form-label">Estado</label>
                                            <select name="status" class="form-select">
                                                <option value="activo" <?php echo $kit["status"] === "activo" ? "selected" : ""; ?>>Activo</option>
                                                <option value="inactivo" <?php echo $kit["status"] === "inactivo" ? "selected" : ""; ?>>Inactivo</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="row">
                                        <div class="col-md-4 mb-3">
                                            <label class="form-label">Marca / Empresa</label>
                                            <select name="brand_id" class="form-select">
                                                <option value="">Todas las marcas</option>
                                                <?php while ($br = mysqli_fetch_assoc($brands)): ?>
                                                    <option value="<?php echo (int) $br["id"]; ?>" <?php echo (int) $kit["brand_id"] === (int) $br["id"] ? "selected" : ""; ?>>
                                                        <?php echo htmlspecialchars($br["name"]); ?>
                                                    </option>
                                                <?php endwhile; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-4 mb-3">
                                            <label class="form-label">Tipo de gestion</label>
                                            <select name="management_type_id" class="form-select">
                                                <option value="">Cualquier tipo</option>
                                                <?php while ($mt = mysqli_fetch_assoc($management_types)): ?>
                                                    <option value="<?php echo (int) $mt["id"]; ?>" <?php echo (int) $kit["management_type_id"] === (int) $mt["id"] ? "selected" : ""; ?>>
                                                        <?php echo htmlspecialchars($mt["name"]); ?>
                                                    </option>
                                                <?php endwhile; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-4 mb-3">
                                            <label class="form-label">Clasificacion de cliente</label>
                                            <select name="classification_id" class="form-select">
                                                <option value="">Cualquier clasificacion</option>
                                                <?php while ($cl = mysqli_fetch_assoc($classifications)): ?>
                                                    <option value="<?php echo (int) $cl["id"]; ?>" <?php echo (int) $kit["classification_id"] === (int) $cl["id"] ? "selected" : ""; ?>>
                                                        <?php echo htmlspecialchars($cl["name"]); ?>
                                                    </option>
                                                <?php endwhile; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-4 mb-3">
                                            <label class="form-label">Género</label>
                                            <select name="genero" class="form-select">
                                                <option value="">Sin género (cualquiera)</option>
                                                <option value="hombre" <?php echo ($kit["genero"] ?? '') === 'hombre' ? 'selected' : ''; ?>>Hombre</option>
                                                <option value="mujer" <?php echo ($kit["genero"] ?? '') === 'mujer' ? 'selected' : ''; ?>>Mujer</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label">Descripcion</label>
                                        <textarea name="description" class="form-control" rows="2"><?php echo htmlspecialchars($kit["description"]); ?></textarea>
                                    </div>

                                    <!-- Imagen de referencia del kit -->
                                    <div class="mb-3">
                                        <label class="form-label">Foto de referencia del kit</label>
                                        <?php if (!empty($kit["image_path"])): ?>
                                            <div class="mb-2" id="currentImageWrapper">
                                                <img id="currentImage" src="<?php echo htmlspecialchars($kit["image_path"]); ?>"
                                                     alt="Imagen actual" style="height:100px;border-radius:6px;object-fit:cover;">
                                                <p class="text-muted mt-1 mb-0" style="font-size:0.8rem;">Imagen actual — sube una nueva para reemplazarla</p>
                                            </div>
                                        <?php else: ?>
                                            <div id="currentImageWrapper" style="display:none;">
                                                <img id="currentImage" src="" alt="" style="height:100px;border-radius:6px;object-fit:cover;">
                                            </div>
                                        <?php endif; ?>
                                        <input type="file" name="image" id="kit_image" class="form-control" accept="image/*">
                                        <div class="form-text">JPG, PNG, GIF o WEBP · max 2 MB</div>
                                        <div id="imagePreviewWrapper" class="mt-2" style="display:none;">
                                            <img id="imagePreview" src="" alt="" style="height:100px;border-radius:6px;object-fit:cover;">
                                        </div>
                                    </div>

                                    <hr>
                                    <h5 class="mb-3">Articulos del kit</h5>

                                    <div class="table-responsive kit-items-wrap">
                                        <table class="table table-bordered align-middle" id="itemsTable">
                                            <thead class="table-light">
                                                <tr>
                                                    <th style="min-width:250px">Articulo</th>
                                                    <th style="width:150px">Marca</th>
                                                    <th style="width:140px">Cantidad</th>
                                                    <th style="width:50px"></th>
                                                </tr>
                                            </thead>
                                            <tbody id="itemsBody">
                                            </tbody>
                                        </table>
                                    </div>

                                    <button type="button" class="btn btn-soft-primary mb-3" id="addItemBtn">
                                        <i class="mdi mdi-plus me-1"></i> Agregar articulo
                                    </button>

                                    <div class="mt-3">
                                        <button type="submit" class="btn btn-primary">Guardar kit</button>
                                        <a href="admin-kits-list.php" class="btn btn-light">Cancelar</a>
                                    </div>
                                </form>
                            </div>
                        </div>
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
<script src="assets/libs/choices.js/public/assets/scripts/choices.min.js"></script>

<?php if (!$sim_block): ?>
<script>
// Vista previa de imagen
document.getElementById('kit_image').addEventListener('change', function () {
    var wrap    = document.getElementById('imagePreviewWrapper');
    var preview = document.getElementById('imagePreview');
    if (this.files && this.files[0]) {
        var reader = new FileReader();
        reader.onload = function (e) {
            preview.src = e.target.result;
            wrap.style.display = 'block';
        };
        reader.readAsDataURL(this.files[0]);
    } else {
        wrap.style.display = 'none';
    }
});

var ARTICLES = <?php
    $articleList = [];
    mysqli_data_seek($articles, 0);
    while ($a = mysqli_fetch_assoc($articles)) {
        $articleList[] = ["id" => (int) $a["id"], "name" => $a["name"], "unit" => $a["unit"], "brand_name" => $a["brand_name"] ?: "—"];
    }
    echo json_encode($articleList, JSON_HEX_APOS | JSON_HEX_QUOT);
?>;
var ARTICLES_BY_ID = {};
ARTICLES.forEach(function (a) { ARTICLES_BY_ID[a.id] = a; });

var EXISTING_ITEMS = <?php echo json_encode($kit_items_data, JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

var itemsBody = document.getElementById('itemsBody');

function buildArticleOptions(selectedId) {
    var html = '<option value="">Selecciona...</option>';
    ARTICLES.forEach(function (a) {
        var sel = (selectedId && parseInt(selectedId) === a.id) ? 'selected' : '';
        html += '<option value="' + a.id + '" ' + sel + '>' + a.name + ' (' + a.brand_name + ' / ' + a.unit + ')</option>';
    });
    return html;
}

function addRow(item) {
    item = item || {};
    var tr = document.createElement('tr');
    tr.innerHTML =
        '<td><select name="item_article_id[]" class="form-select article-select" required>' + buildArticleOptions(item.article_id) + '</select></td>' +
        '<td class="item-brand text-muted"></td>' +
        '<td><input type="number" step="0.01" min="0.01" name="item_quantity[]" class="form-control" value="' + (item.quantity || 1) + '" required></td>' +
        '<td><button type="button" class="btn btn-sm btn-soft-danger remove-row"><i class="mdi mdi-delete"></i></button></td>';
    itemsBody.appendChild(tr);

    var select = tr.querySelector('.article-select');
    var brandCell = tr.querySelector('.item-brand');

    function updateBrand() {
        var a = ARTICLES_BY_ID[select.value];
        brandCell.innerText = a ? a.brand_name : '';
    }
    updateBrand();
    select.addEventListener('change', updateBrand);

    // Busqueda rapida en el select de articulo
    if (window.Choices) {
        new Choices(select, {
            searchEnabled: true,
            shouldSort: false,
            itemSelectText: '',
            searchResultLimit: 50,
            noResultsText: 'Sin resultados',
            searchPlaceholderValue: 'Buscar articulo...'
        });
    }

    tr.querySelector('.remove-row').addEventListener('click', function () { tr.remove(); });
}

document.getElementById('addItemBtn').addEventListener('click', function () { addRow(); });

if (EXISTING_ITEMS.length > 0) {
    EXISTING_ITEMS.forEach(function (it) { addRow(it); });
} else {
    addRow();
}
</script>
<?php endif; ?>

</body>

</html>
