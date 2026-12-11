<?php
/**
 * inventario.php · Inventario técnico del laboratorio.
 * Catálogo de equipos y categorías. Solo el Administrador puede
 * crear, modificar o eliminar; el resto de roles solo consulta.
 */
require __DIR__ . '/includes/session.php';
require_auth();
require __DIR__ . '/config/Database.php';

$db = new Database();
csrf_check();

$esAdmin = es_admin();

function inv_post($clave, $defecto = '')
{
    return trim((string) (isset($_POST[$clave]) ? $_POST[$clave] : $defecto));
}

function inv_post_int($clave)
{
    return (int) (isset($_POST[$clave]) ? $_POST[$clave] : 0);
}

function inv_error(Throwable $e)
{
    error_log('[inventario] ' . $e->getMessage());
    $texto = strtolower($e->getMessage());
    if (strpos($texto, 'duplicate') !== false || strpos($texto, 'unique') !== false || strpos($texto, 'llave duplicada') !== false) {
        return 'El código o nombre ya está registrado.';
    }
    if (strpos($texto, 'foreign key') !== false || strpos($texto, 'llave foránea') !== false || strpos($texto, 'violates') !== false) {
        return 'El registro está vinculado con prácticas u otros datos.';
    }
    return $e->getMessage();
}

$estadosValidos = array('Operativo', 'En mantenimiento', 'Desincorporado');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = inv_post('accion');

    try {
        if (!$esAdmin) {
            throw new RuntimeException('Solo el Administrador puede modificar el inventario.');
        }

        switch ($accion) {
            case 'equipo_crear':
            case 'equipo_editar':
                $codigo    = strtoupper(inv_post('codigo_inventario'));
                $nombre    = inv_post('nombre_equipo');
                $estado    = inv_post('estado', 'Operativo');
                $idCat     = inv_post_int('id_categoria');

                if (!preg_match('/^[A-Z0-9-]{3,20}$/', $codigo)) {
                    throw new RuntimeException('El código de bien debe tener entre 3 y 20 caracteres (A-Z, 0-9 y guiones).');
                }
                if (strlen($nombre) < 3 || strlen($nombre) > 120) {
                    throw new RuntimeException('El nombre del equipo debe tener entre 3 y 120 caracteres.');
                }
                if (!in_array($estado, $estadosValidos, true)) {
                    throw new RuntimeException('Estado técnico no válido.');
                }
                $categoria = null;
                if ($idCat > 0) {
                    $existe = db_one($db, 'SELECT id_categoria FROM categorias_equipo WHERE id_categoria = ?', array($idCat));
                    if (!$existe) {
                        throw new RuntimeException('La categoría seleccionada no existe.');
                    }
                    $categoria = $idCat;
                }

                if ($accion === 'equipo_crear') {
                    $db->executeDual(
                        'INSERT INTO equipos (codigo_inventario, nombre_equipo, estado, id_categoria) VALUES (?, ?, ?, ?)',
                        array($codigo, $nombre, $estado, $categoria)
                    );
                    flash_set('success', 'Equipo incorporado al inventario en ambos motores.');
                } else {
                    $idEquipo = inv_post_int('id_equipo');
                    if ($idEquipo <= 0) {
                        throw new RuntimeException('Equipo no válido.');
                    }
                    $db->executeDual(
                        'UPDATE equipos SET codigo_inventario = ?, nombre_equipo = ?, estado = ?, id_categoria = ? WHERE id_equipo = ?',
                        array($codigo, $nombre, $estado, $categoria, $idEquipo)
                    );
                    flash_set('success', 'Equipo actualizado en ambos motores.');
                }
                break;

            case 'equipo_eliminar':
                $idEquipo = inv_post_int('id_equipo');
                if ($idEquipo <= 0) {
                    throw new RuntimeException('Equipo no válido.');
                }
                $db->executeDual('DELETE FROM equipos WHERE id_equipo = ?', array($idEquipo));
                flash_set('success', 'Equipo eliminado del inventario en ambos motores.');
                break;

            case 'categoria_crear':
            case 'categoria_editar':
                $nombreCat = inv_post('nombre_categoria');
                if (strlen($nombreCat) < 3 || strlen($nombreCat) > 80) {
                    throw new RuntimeException('El nombre de la categoría debe tener entre 3 y 80 caracteres.');
                }
                if ($accion === 'categoria_crear') {
                    $db->executeDual(
                        'INSERT INTO categorias_equipo (nombre_categoria) VALUES (?)',
                        array($nombreCat)
                    );
                    flash_set('success', 'Categoría creada en ambos motores.');
                } else {
                    $idCategoria = inv_post_int('id_categoria');
                    if ($idCategoria <= 0) {
                        throw new RuntimeException('Categoría no válida.');
                    }
                    $db->executeDual(
                        'UPDATE categorias_equipo SET nombre_categoria = ? WHERE id_categoria = ?',
                        array($nombreCat, $idCategoria)
                    );
                    flash_set('success', 'Categoría actualizada en ambos motores.');
                }
                break;

            case 'categoria_eliminar':
                $idCategoria = inv_post_int('id_categoria');
                if ($idCategoria <= 0) {
                    throw new RuntimeException('Categoría no válida.');
                }
                $db->executeDual('DELETE FROM categorias_equipo WHERE id_categoria = ?', array($idCategoria));
                flash_set('success', 'Categoría eliminada. Los equipos asociados quedaron sin categoría.');
                break;

            default:
                throw new RuntimeException('Acción no reconocida.');
        }
    } catch (Throwable $e) {
        flash_set('error', inv_error($e));
    }

    redirigir('inventario.php');
}

/* ------------------------------------------------------------------
 * Consultas de la vista
 * ------------------------------------------------------------------ */
$kpiTotal      = (int) db_scalar($db, 'SELECT COUNT(*) FROM equipos');
$kpiOperativos = (int) db_scalar($db, "SELECT COUNT(*) FROM equipos WHERE estado = 'Operativo'");
$kpiManteni    = (int) db_scalar($db, "SELECT COUNT(*) FROM equipos WHERE estado = 'En mantenimiento'");
$kpiBaja       = (int) db_scalar($db, "SELECT COUNT(*) FROM equipos WHERE estado = 'Desincorporado'");

$qEquipo   = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
$fEstado   = isset($_GET['estado']) ? (string) $_GET['estado'] : '';
$fCategoria = isset($_GET['categoria']) ? (int) $_GET['categoria'] : 0;

if (!in_array($fEstado, $estadosValidos, true)) {
    $fEstado = '';
}

$condiciones = array();
$parametros = array();

if ($qEquipo !== '') {
    $condiciones[] = '(LOWER(e.codigo_inventario) LIKE LOWER(?) OR LOWER(e.nombre_equipo) LIKE LOWER(?))';
    $parametros[] = '%' . $qEquipo . '%';
    $parametros[] = '%' . $qEquipo . '%';
}
if ($fEstado !== '') {
    $condiciones[] = 'e.estado = ?';
    $parametros[] = $fEstado;
}
if ($fCategoria > 0) {
    $condiciones[] = 'e.id_categoria = ?';
    $parametros[] = $fCategoria;
}

$where = count($condiciones) ? ' WHERE ' . implode(' AND ', $condiciones) : '';

$equipos = db_query(
    $db,
    'SELECT e.id_equipo, e.codigo_inventario, e.nombre_equipo, e.estado, e.id_categoria,
            c.nombre_categoria,
            (SELECT COUNT(*) FROM reservas_laboratorio r WHERE r.id_equipo = e.id_equipo) AS total_practicas
     FROM equipos e
     LEFT JOIN categorias_equipo c ON c.id_categoria = e.id_categoria'
    . $where .
    ' ORDER BY e.codigo_inventario',
    $parametros
);

$categorias = db_query(
    $db,
    'SELECT c.id_categoria, c.nombre_categoria,
            (SELECT COUNT(*) FROM equipos e WHERE e.id_categoria = c.id_categoria) AS total_equipos
     FROM categorias_equipo c
     ORDER BY c.nombre_categoria'
);

$pageTitle  = 'Inventario de Equipos';
$activePage = 'inventario';
require __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <div>
        <h1 class="page-title">Inventario de Equipos</h1>
    </div>
    <?php if ($esAdmin): ?>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#modalCategoria">
                <i class="bi bi-tags me-1"></i>Nueva categoría
            </button>
            <button type="button" class="btn btn-primary btn-sm" id="btnNuevoEquipo">
                <i class="bi bi-plus-lg me-1"></i>Incorporar equipo
            </button>
        </div>
    <?php endif; ?>
</div>

<div class="stat-grid">
    <div class="stat">
        <span class="stat-icon"><i class="bi bi-box-seam"></i></span>
        <div class="stat-body">
            <div class="stat-value"><?php echo $kpiTotal; ?></div>
            <div class="stat-label">Equipos registrados</div>
        </div>
    </div>
    <div class="stat">
        <span class="stat-icon"><i class="bi bi-check2-circle"></i></span>
        <div class="stat-body">
            <div class="stat-value"><?php echo $kpiOperativos; ?></div>
            <div class="stat-label">Operativos</div>
        </div>
    </div>
    <div class="stat">
        <span class="stat-icon"><i class="bi bi-tools"></i></span>
        <div class="stat-body">
            <div class="stat-value"><?php echo $kpiManteni; ?></div>
            <div class="stat-label">En mantenimiento</div>
        </div>
    </div>
    <div class="stat">
        <span class="stat-icon"><i class="bi bi-archive"></i></span>
        <div class="stat-body">
            <div class="stat-value"><?php echo $kpiBaja; ?></div>
            <div class="stat-label">Desincorporados</div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-xl-8">
        <div class="panel h-100">
            <div class="panel-head">
                <h2 class="panel-title"><i class="bi bi-pc-display"></i>Catálogo técnico</h2>
                <span class="count-badge"><?php echo count($equipos); ?></span>
            </div>

            <form method="get" class="filter-bar">
                <div class="row g-2 align-items-end">
                    <div class="col-12 col-md-5">
                        <label class="form-label" for="q">Código o equipo</label>
                        <input type="text" class="form-control form-control-sm" id="q" name="q"
                               value="<?php echo e($qEquipo); ?>" maxlength="40" placeholder="LAB-PC-001">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label" for="categoria">Categoría</label>
                        <select class="form-select form-select-sm" id="categoria" name="categoria">
                            <option value="0">Todas</option>
                            <?php foreach ($categorias as $categoria): ?>
                                <option value="<?php echo (int) $categoria['id_categoria']; ?>"
                                    <?php echo $fCategoria === (int) $categoria['id_categoria'] ? 'selected' : ''; ?>>
                                    <?php echo e($categoria['nombre_categoria']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label" for="estado">Estado</label>
                        <select class="form-select form-select-sm" id="estado" name="estado">
                            <option value="">Todos</option>
                            <?php foreach ($estadosValidos as $estado): ?>
                                <option value="<?php echo e($estado); ?>" <?php echo $fEstado === $estado ? 'selected' : ''; ?>>
                                    <?php echo e($estado); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm flex-fill"><i class="bi bi-search"></i></button>
                        <a href="inventario.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-x-lg"></i></a>
                    </div>
                </div>
            </form>

            <div class="table-wrap">
                <table class="table-grid">
                    <thead>
                        <tr>
                            <th>Código</th>
                            <th>Equipo</th>
                            <th>Categoría</th>
                            <th>Estado técnico</th>
                            <th>Prácticas</th>
                            <?php if ($esAdmin): ?><th class="text-end">Acciones</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!count($equipos)): ?>
                            <tr><td class="table-empty" colspan="<?php echo $esAdmin ? 6 : 5; ?>">Sin equipos registrados.</td></tr>
                        <?php else: ?>
                            <?php foreach ($equipos as $equipo): ?>
                                <tr>
                                    <td class="num"><?php echo e($equipo['codigo_inventario']); ?></td>
                                    <td class="cell-main"><?php echo e($equipo['nombre_equipo']); ?></td>
                                    <td>
                                        <?php if ($equipo['nombre_categoria'] !== null): ?>
                                            <?php echo e($equipo['nombre_categoria']); ?>
                                        <?php else: ?>
                                            <span class="tag tag-null">Sin categoría</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        $claseEstado = 'tag-muted';
                                        if ($equipo['estado'] === 'Operativo') {
                                            $claseEstado = 'tag-ok';
                                        } elseif ($equipo['estado'] === 'En mantenimiento') {
                                            $claseEstado = 'tag-warn';
                                        }
                                        ?>
                                        <span class="tag <?php echo $claseEstado; ?>"><?php echo e($equipo['estado']); ?></span>
                                    </td>
                                    <td><span class="count-badge"><?php echo (int) $equipo['total_practicas']; ?></span></td>
                                    <?php if ($esAdmin): ?>
                                        <td class="text-end">
                                            <div class="act">
                                                <button type="button" class="btn-ico btn-editar-equipo"
                                                        title="Modificar"
                                                        data-id="<?php echo (int) $equipo['id_equipo']; ?>"
                                                        data-codigo="<?php echo e($equipo['codigo_inventario']); ?>"
                                                        data-nombre="<?php echo e($equipo['nombre_equipo']); ?>"
                                                        data-estado="<?php echo e($equipo['estado']); ?>"
                                                        data-categoria="<?php echo (int) $equipo['id_categoria']; ?>">
                                                    <i class="bi bi-pencil-square"></i>
                                                </button>
                                                <form method="post" class="d-inline"
                                                      data-confirm="¿Eliminar el equipo <?php echo e($equipo['codigo_inventario']); ?>? También se eliminarán sus prácticas asignadas.">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="accion" value="equipo_eliminar">
                                                    <input type="hidden" name="id_equipo" value="<?php echo (int) $equipo['id_equipo']; ?>">
                                                    <button type="submit" class="btn-ico is-danger" title="Eliminar">
                                                        <i class="bi bi-trash3"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if (!$esAdmin): ?>
                <div class="panel-foot">
                    <i class="bi bi-lock me-1"></i>Solo el Administrador puede incorporar, modificar o eliminar equipos.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="panel h-100">
            <div class="panel-head">
                <h2 class="panel-title"><i class="bi bi-tags"></i>Categorías de recurso</h2>
                <span class="count-badge"><?php echo count($categorias); ?></span>
            </div>
            <div class="table-wrap">
                <table class="table-grid">
                    <thead>
                        <tr>
                            <th>Categoría</th>
                            <th>Equipos</th>
                            <?php if ($esAdmin): ?><th class="text-end">Acciones</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!count($categorias)): ?>
                            <tr><td class="table-empty" colspan="<?php echo $esAdmin ? 3 : 2; ?>">Sin categorías.</td></tr>
                        <?php else: ?>
                            <?php foreach ($categorias as $categoria): ?>
                                <tr>
                                    <td class="cell-main"><?php echo e($categoria['nombre_categoria']); ?></td>
                                    <td><span class="count-badge"><?php echo (int) $categoria['total_equipos']; ?></span></td>
                                    <?php if ($esAdmin): ?>
                                        <td class="text-end">
                                            <div class="act">
                                                <button type="button" class="btn-ico btn-editar-categoria"
                                                        title="Renombrar"
                                                        data-id="<?php echo (int) $categoria['id_categoria']; ?>"
                                                        data-nombre="<?php echo e($categoria['nombre_categoria']); ?>">
                                                    <i class="bi bi-pencil-square"></i>
                                                </button>
                                                <form method="post" class="d-inline"
                                                      data-confirm="¿Eliminar la categoría <?php echo e($categoria['nombre_categoria']); ?>? Los equipos quedarán sin categoría.">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="accion" value="categoria_eliminar">
                                                    <input type="hidden" name="id_categoria" value="<?php echo (int) $categoria['id_categoria']; ?>">
                                                    <button type="submit" class="btn-ico is-danger" title="Eliminar">
                                                        <i class="bi bi-trash3"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="panel-foot">
                <i class="bi bi-info-circle me-1"></i>Las categorías agrupan estaciones de computación, redes, servidores y periféricos.
            </div>
        </div>
    </div>
</div>

<?php if ($esAdmin): ?>
<div class="modal fade" id="modalEquipo" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" id="formEquipo">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="accion" id="equipoAccion" value="equipo_crear">
                <input type="hidden" name="id_equipo" id="equipoId" value="">
                <div class="modal-header">
                    <h5 class="modal-title" id="equipoTitulo">Incorporar equipo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="e_codigo">Código de bien</label>
                            <input type="text" class="form-control" id="e_codigo" name="codigo_inventario"
                                   data-rule="codigo" pattern="[A-Z0-9-]{3,20}" minlength="3" maxlength="20"
                                   placeholder="LAB-PC-001" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="e_nombre">Nombre del equipo</label>
                            <input type="text" class="form-control" id="e_nombre" name="nombre_equipo"
                                   minlength="3" maxlength="120" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="e_estado">Estado técnico</label>
                            <select class="form-select" id="e_estado" name="estado" required>
                                <?php foreach ($estadosValidos as $estado): ?>
                                    <option value="<?php echo e($estado); ?>"><?php echo e($estado); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="e_categoria">Categoría</label>
                            <select class="form-select" id="e_categoria" name="id_categoria">
                                <option value="0">Sin categoría</option>
                                <?php foreach ($categorias as $categoria): ?>
                                    <option value="<?php echo (int) $categoria['id_categoria']; ?>">
                                        <?php echo e($categoria['nombre_categoria']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="modalCategoria" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <form method="post" id="formCategoria">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="accion" id="categoriaAccion" value="categoria_crear">
                <input type="hidden" name="id_categoria" id="categoriaId" value="">
                <div class="modal-header">
                    <h5 class="modal-title" id="categoriaTitulo">Nueva categoría</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label" for="c_nombre">Nombre de la categoría</label>
                    <input type="text" class="form-control" id="c_nombre" name="nombre_categoria"
                           minlength="3" maxlength="80" placeholder="Computación" required>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var modalEquipoElemento = document.getElementById('modalEquipo');
    var modalEquipo = new bootstrap.Modal(modalEquipoElemento);
    var formularioEquipo = document.getElementById('formEquipo');

    function reiniciarEquipo() {
        formularioEquipo.reset();
        document.getElementById('equipoAccion').value = 'equipo_crear';
        document.getElementById('equipoId').value = '';
        document.getElementById('equipoTitulo').textContent = 'Incorporar equipo';
    }

    document.getElementById('btnNuevoEquipo').addEventListener('click', function () {
        reiniciarEquipo();
        modalEquipo.show();
    });

    document.querySelectorAll('.btn-editar-equipo').forEach(function (boton) {
        boton.addEventListener('click', function () {
            reiniciarEquipo();
            var datos = boton.dataset;
            document.getElementById('equipoAccion').value = 'equipo_editar';
            document.getElementById('equipoId').value = datos.id;
            document.getElementById('e_codigo').value = datos.codigo;
            document.getElementById('e_nombre').value = datos.nombre;
            document.getElementById('e_estado').value = datos.estado;
            document.getElementById('e_categoria').value = datos.categoria;
            document.getElementById('equipoTitulo').textContent = 'Modificar equipo';
            modalEquipo.show();
        });
    });

    var modalCategoriaElemento = document.getElementById('modalCategoria');
    var modalCategoria = new bootstrap.Modal(modalCategoriaElemento);
    var formularioCategoria = document.getElementById('formCategoria');

    function reiniciarCategoria() {
        formularioCategoria.reset();
        document.getElementById('categoriaAccion').value = 'categoria_crear';
        document.getElementById('categoriaId').value = '';
        document.getElementById('categoriaTitulo').textContent = 'Nueva categoría';
    }

    modalCategoriaElemento.addEventListener('show.bs.modal', function (evento) {
        var disparador = evento.relatedTarget;
        if (disparador && disparador.classList.contains('btn-editar-categoria')) {
            reiniciarCategoria();
            document.getElementById('categoriaAccion').value = 'categoria_editar';
            document.getElementById('categoriaId').value = disparador.dataset.id;
            document.getElementById('c_nombre').value = disparador.dataset.nombre;
            document.getElementById('categoriaTitulo').textContent = 'Renombrar categoría';
        } else {
            reiniciarCategoria();
        }
    });
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
