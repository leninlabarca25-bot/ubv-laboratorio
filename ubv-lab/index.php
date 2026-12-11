<?php
/**
 * index.php · Control de Prácticas Académicas y Asignaciones
 * Registro central del laboratorio. CRUD replicado en MySQL y PostgreSQL.
 */
require __DIR__ . '/includes/session.php';
require_auth();
require __DIR__ . '/config/Database.php';

$db = new Database();
csrf_check();

$puedeGestionar = puede_gestionar_practicas();

/* ------------------------------------------------------------------
 * Helpers locales
 * ------------------------------------------------------------------ */
function idx_post($clave, $defecto = '')
{
    return trim((string) (isset($_POST[$clave]) ? $_POST[$clave] : $defecto));
}

function idx_post_int($clave)
{
    return (int) (isset($_POST[$clave]) ? $_POST[$clave] : 0);
}

function idx_error(Throwable $e)
{
    error_log('[practicas] ' . $e->getMessage());
    $texto = strtolower($e->getMessage());
    if (strpos($texto, 'duplicate') !== false || strpos($texto, 'unique') !== false || strpos($texto, 'llave duplicada') !== false) {
        return 'El registro ya existe.';
    }
    if (strpos($texto, 'foreign key') !== false || strpos($texto, 'llave foránea') !== false || strpos($texto, 'violates') !== false) {
        return 'El registro está vinculado con otros datos y no puede modificarse de esa forma.';
    }
    if (strpos($texto, 'conexión') !== false || strpos($texto, 'connection') !== false || strpos($texto, 'postgresql') !== false || strpos($texto, 'mysql') !== false) {
        return 'Se requieren ambos motores activos para registrar cambios.';
    }
    return $e->getMessage();
}

/* ------------------------------------------------------------------
 * Procesamiento de formularios (POST)
 * ------------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = idx_post('accion');

    try {
        if (in_array($accion, array('practica_crear', 'practica_editar'), true)) {
            if (!$puedeGestionar) {
                throw new RuntimeException('Su rol no permite registrar ni modificar prácticas.');
            }

            $idUsuario = idx_post_int('id_usuario');
            $idEquipo  = idx_post_int('id_equipo');
            $idMateria = idx_post_int('id_materia');
            $idSeccion = idx_post_int('id_seccion');
            $idDia     = idx_post_int('id_dia');
            $inicio    = idx_post('hora_inicio');
            $fin       = idx_post('hora_fin');

            if ($idUsuario <= 0 || $idEquipo <= 0 || $idMateria <= 0 || $idSeccion <= 0 || $idDia <= 0) {
                throw new RuntimeException('Seleccione responsable, estación, unidad curricular, sección y día.');
            }
            if (!preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $inicio) || !preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $fin)) {
                throw new RuntimeException('Indique un bloque horario válido (HH:MM).');
            }
            if ($fin <= $inicio) {
                throw new RuntimeException('La hora final debe ser mayor que la hora inicial.');
            }

            $responsable = db_one($db, 'SELECT id_usuario FROM usuarios WHERE id_usuario = ?', array($idUsuario));
            if (!$responsable) {
                throw new RuntimeException('El responsable seleccionado no existe.');
            }

            $estacion = db_one($db, 'SELECT id_equipo, estado FROM equipos WHERE id_equipo = ?', array($idEquipo));
            if (!$estacion) {
                throw new RuntimeException('La estación seleccionada no existe en el inventario.');
            }
            if ($estacion['estado'] !== 'Operativo') {
                throw new RuntimeException('Solo pueden asignarse estaciones con estado Operativo.');
            }

            if (!db_one($db, 'SELECT id_materia FROM materias WHERE id_materia = ?', array($idMateria))) {
                throw new RuntimeException('La unidad curricular seleccionada no existe.');
            }
            if (!db_one($db, 'SELECT id_seccion FROM secciones WHERE id_seccion = ?', array($idSeccion))) {
                throw new RuntimeException('La sección seleccionada no existe.');
            }
            if (!db_one($db, 'SELECT id_dia FROM dias_semana WHERE id_dia = ?', array($idDia))) {
                throw new RuntimeException('El día seleccionado no existe.');
            }

            // Solapamiento: (inicio_existente < fin_nuevo) AND (fin_existente > inicio_nuevo)
            $sqlChoque = 'SELECT COUNT(*) FROM reservas_laboratorio
                          WHERE id_equipo = ? AND id_dia = ? AND hora_inicio < ? AND hora_fin > ?';
            $paramsChoque = array($idEquipo, $idDia, $fin, $inicio);

            if ($accion === 'practica_editar') {
                $idPractica = idx_post_int('id_reserva');
                if ($idPractica <= 0) {
                    throw new RuntimeException('Registro de práctica no válido.');
                }
                $sqlChoque .= ' AND id_reserva <> ?';
                $paramsChoque[] = $idPractica;
            }

            $choque = (int) db_scalar($db, $sqlChoque, $paramsChoque);
            if ($choque > 0) {
                throw new RuntimeException('La estación ya está asignada en ese día y bloque horario.');
            }

            if ($accion === 'practica_crear') {
                $db->executeDual(
                    'INSERT INTO reservas_laboratorio
                        (id_usuario, id_equipo, id_materia, id_seccion, id_dia, hora_inicio, hora_fin, estado_reserva)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    array($idUsuario, $idEquipo, $idMateria, $idSeccion, $idDia, $inicio, $fin, 'Asignada')
                );
                flash_set('success', 'Práctica registrada en MySQL y PostgreSQL.');
            } else {
                $db->executeDual(
                    'UPDATE reservas_laboratorio
                     SET id_usuario = ?, id_equipo = ?, id_materia = ?, id_seccion = ?, id_dia = ?,
                         hora_inicio = ?, hora_fin = ?
                     WHERE id_reserva = ?',
                    array($idUsuario, $idEquipo, $idMateria, $idSeccion, $idDia, $inicio, $fin, $idPractica)
                );
                flash_set('success', 'Práctica actualizada en ambos motores.');
            }
        } elseif ($accion === 'practica_eliminar') {
            if (!$puedeGestionar) {
                throw new RuntimeException('Su rol no permite eliminar prácticas.');
            }
            $idPractica = idx_post_int('id_reserva');
            if ($idPractica <= 0) {
                throw new RuntimeException('Registro de práctica no válido.');
            }
            $db->executeDual('DELETE FROM reservas_laboratorio WHERE id_reserva = ?', array($idPractica));
            flash_set('success', 'Práctica eliminada de ambos motores.');
        } else {
            throw new RuntimeException('Acción no reconocida.');
        }
    } catch (Throwable $e) {
        flash_set('error', idx_error($e));
    }

    redirigir('index.php');
}

/* ------------------------------------------------------------------
 * Indicadores
 * ------------------------------------------------------------------ */
$kpiPracticas  = (int) db_scalar($db, 'SELECT COUNT(*) FROM reservas_laboratorio');
$kpiOperativas = (int) db_scalar($db, "SELECT COUNT(*) FROM equipos WHERE estado = 'Operativo'");
$kpiMaterias   = (int) db_scalar($db, 'SELECT COUNT(*) FROM materias');
$kpiUsuarios   = (int) db_scalar($db, 'SELECT COUNT(*) FROM usuarios');

/* ------------------------------------------------------------------
 * Listas para formularios
 * ------------------------------------------------------------------ */
$usuariosLista = db_query(
    $db,
    'SELECT u.id_usuario, u.cedula, u.nombre, u.apellido, r.nombre_rol
     FROM usuarios u
     INNER JOIN roles r ON r.id_rol = u.id_rol
     ORDER BY u.nombre, u.apellido'
);

$equiposLista = db_query(
    $db,
    "SELECT e.id_equipo, e.codigo_inventario, e.nombre_equipo, e.estado,
            COALESCE(c.nombre_categoria, '') AS nombre_categoria
     FROM equipos e
     LEFT JOIN categorias_equipo c ON c.id_categoria = e.id_categoria
     ORDER BY e.nombre_equipo"
);

$materiasLista = db_query($db, 'SELECT id_materia, codigo_materia, nombre_materia FROM materias ORDER BY nombre_materia');
$seccionesLista = db_query($db, 'SELECT id_seccion, codigo_seccion, turno FROM secciones ORDER BY codigo_seccion');
$diasLista = db_query($db, 'SELECT id_dia, nombre_dia FROM dias_semana ORDER BY id_dia');
$categoriasLista = db_query($db, 'SELECT id_categoria, nombre_categoria FROM categorias_equipo ORDER BY nombre_categoria');

/* ------------------------------------------------------------------
 * Búsqueda multicriterio
 * ------------------------------------------------------------------ */
$f = array(
    'cedula'    => isset($_GET['f_cedula']) ? trim((string) $_GET['f_cedula']) : '',
    'nombre'    => isset($_GET['f_nombre']) ? trim((string) $_GET['f_nombre']) : '',
    'categoria' => isset($_GET['f_categoria']) ? (int) $_GET['f_categoria'] : 0,
    'materia'   => isset($_GET['f_materia']) ? (int) $_GET['f_materia'] : 0,
    'dia'       => isset($_GET['f_dia']) ? (int) $_GET['f_dia'] : 0,
    'seccion'   => isset($_GET['f_seccion']) ? (int) $_GET['f_seccion'] : 0,
);

$condiciones = array();
$parametros  = array();

if ($f['cedula'] !== '') {
    $condiciones[] = 'LOWER(u.cedula) LIKE LOWER(?)';
    $parametros[]  = '%' . $f['cedula'] . '%';
}
if ($f['nombre'] !== '') {
    $condiciones[] = '(LOWER(u.nombre) LIKE LOWER(?) OR LOWER(u.apellido) LIKE LOWER(?))';
    $parametros[]  = '%' . $f['nombre'] . '%';
    $parametros[]  = '%' . $f['nombre'] . '%';
}
if ($f['categoria'] > 0) {
    $condiciones[] = 'e.id_categoria = ?';
    $parametros[]  = $f['categoria'];
}
if ($f['materia'] > 0) {
    $condiciones[] = 'r.id_materia = ?';
    $parametros[]  = $f['materia'];
}
if ($f['dia'] > 0) {
    $condiciones[] = 'r.id_dia = ?';
    $parametros[]  = $f['dia'];
}
if ($f['seccion'] > 0) {
    $condiciones[] = 'r.id_seccion = ?';
    $parametros[]  = $f['seccion'];
}

$where = count($condiciones) ? ' WHERE ' . implode(' AND ', $condiciones) : '';

$practicas = db_query(
    $db,
    'SELECT r.id_reserva, r.id_usuario, r.id_equipo, r.id_materia, r.id_seccion, r.id_dia,
            r.hora_inicio, r.hora_fin,
            u.cedula, u.nombre AS usuario_nombre, u.apellido AS usuario_apellido,
            ro.nombre_rol,
            e.codigo_inventario, e.nombre_equipo, e.id_categoria,
            cat.nombre_categoria,
            m.codigo_materia, m.nombre_materia,
            s.codigo_seccion, s.turno,
            d.nombre_dia
     FROM reservas_laboratorio r
     INNER JOIN usuarios u ON u.id_usuario = r.id_usuario
     INNER JOIN roles ro ON ro.id_rol = u.id_rol
     INNER JOIN equipos e ON e.id_equipo = r.id_equipo
     LEFT JOIN categorias_equipo cat ON cat.id_categoria = e.id_categoria
     INNER JOIN materias m ON m.id_materia = r.id_materia
     INNER JOIN secciones s ON s.id_seccion = r.id_seccion
     INNER JOIN dias_semana d ON d.id_dia = r.id_dia'
    . $where .
    ' ORDER BY d.id_dia, r.hora_inicio, e.codigo_inventario',
    $parametros
);

$pageTitle  = 'Control de Prácticas';
$activePage = 'index';
require __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <div>
        <h1 class="page-title">Control de Prácticas</h1>
    </div>
    <?php if ($puedeGestionar): ?>
        <button type="button" class="btn btn-primary btn-sm" id="btnNuevaPractica">
            <i class="bi bi-plus-lg me-1"></i>Registrar práctica
        </button>
    <?php endif; ?>
</div>

<div class="stat-grid">
    <div class="stat">
        <span class="stat-icon"><i class="bi bi-clipboard2-check"></i></span>
        <div class="stat-body">
            <div class="stat-value"><?php echo $kpiPracticas; ?></div>
            <div class="stat-label">Prácticas registradas</div>
        </div>
    </div>
    <div class="stat">
        <span class="stat-icon"><i class="bi bi-pc-display"></i></span>
        <div class="stat-body">
            <div class="stat-value"><?php echo $kpiOperativas; ?></div>
            <div class="stat-label">Estaciones operativas</div>
        </div>
    </div>
    <div class="stat">
        <span class="stat-icon"><i class="bi bi-journal-bookmark"></i></span>
        <div class="stat-body">
            <div class="stat-value"><?php echo $kpiMaterias; ?></div>
            <div class="stat-label">Unidades curriculares</div>
        </div>
    </div>
    <div class="stat">
        <span class="stat-icon"><i class="bi bi-people"></i></span>
        <div class="stat-body">
            <div class="stat-value"><?php echo $kpiUsuarios; ?></div>
            <div class="stat-label">Responsables registrados</div>
        </div>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <h2 class="panel-title"><i class="bi bi-table"></i>Registro de prácticas y asignaciones</h2>
        <span class="count-badge"><?php echo count($practicas); ?></span>
    </div>

    <form method="get" class="filter-bar">
        <div class="row g-2 align-items-end">
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label" for="f_cedula">Cédula</label>
                <input type="text" class="form-control form-control-sm" id="f_cedula" name="f_cedula"
                       value="<?php echo e($f['cedula']); ?>" data-rule="cedula"
                       inputmode="numeric" maxlength="10" placeholder="12345678">
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label" for="f_nombre">Nombre</label>
                <input type="text" class="form-control form-control-sm" id="f_nombre" name="f_nombre"
                       value="<?php echo e($f['nombre']); ?>" data-rule="nombre"
                       maxlength="60" placeholder="Nombre o apellido">
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label" for="f_categoria">Categoría</label>
                <select class="form-select form-select-sm" id="f_categoria" name="f_categoria">
                    <option value="0">Todas</option>
                    <?php foreach ($categoriasLista as $categoria): ?>
                        <option value="<?php echo (int) $categoria['id_categoria']; ?>"
                            <?php echo $f['categoria'] === (int) $categoria['id_categoria'] ? 'selected' : ''; ?>>
                            <?php echo e($categoria['nombre_categoria']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label" for="f_materia">Unidad curricular</label>
                <select class="form-select form-select-sm" id="f_materia" name="f_materia">
                    <option value="0">Todas</option>
                    <?php foreach ($materiasLista as $materia): ?>
                        <option value="<?php echo (int) $materia['id_materia']; ?>"
                            <?php echo $f['materia'] === (int) $materia['id_materia'] ? 'selected' : ''; ?>>
                            <?php echo e($materia['nombre_materia']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-1">
                <label class="form-label" for="f_dia">Día</label>
                <select class="form-select form-select-sm" id="f_dia" name="f_dia">
                    <option value="0">Todos</option>
                    <?php foreach ($diasLista as $dia): ?>
                        <option value="<?php echo (int) $dia['id_dia']; ?>"
                            <?php echo $f['dia'] === (int) $dia['id_dia'] ? 'selected' : ''; ?>>
                            <?php echo e($dia['nombre_dia']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-1">
                <label class="form-label" for="f_seccion">Sección</label>
                <select class="form-select form-select-sm" id="f_seccion" name="f_seccion">
                    <option value="0">Todas</option>
                    <?php foreach ($seccionesLista as $seccion): ?>
                        <option value="<?php echo (int) $seccion['id_seccion']; ?>"
                            <?php echo $f['seccion'] === (int) $seccion['id_seccion'] ? 'selected' : ''; ?>>
                            <?php echo e($seccion['codigo_seccion']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-4 col-xl-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-fill" title="Buscar">
                    <i class="bi bi-search me-1"></i>Filtrar
                </button>
                <a href="index.php" class="btn btn-outline-secondary btn-sm" title="Limpiar filtros">
                    <i class="bi bi-x-lg"></i>
                </a>
            </div>
        </div>
    </form>

    <div class="table-wrap">
        <table class="table-grid">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Cédula</th>
                    <th>Responsable</th>
                    <th>Categoría</th>
                    <th>Estación / Recurso</th>
                    <th>Unidad Curricular</th>
                    <th>Sección / Turno</th>
                    <th>Día</th>
                    <th>Bloque</th>
                    <?php if ($puedeGestionar): ?><th class="text-end">Acciones</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (!count($practicas)): ?>
                    <tr>
                        <td class="table-empty" colspan="<?php echo $puedeGestionar ? 10 : 9; ?>">
                            No hay prácticas registradas con los criterios seleccionados.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($practicas as $practica): ?>
                        <tr>
                            <td class="num">#<?php echo (int) $practica['id_reserva']; ?></td>
                            <td class="num"><?php echo e($practica['cedula']); ?></td>
                            <td>
                                <span class="cell-main"><?php echo e($practica['usuario_nombre'] . ' ' . $practica['usuario_apellido']); ?></span>
                                <span class="cell-sub"><?php echo e($practica['nombre_rol']); ?></span>
                            </td>
                            <td>
                                <?php if ($practica['nombre_categoria'] !== null && $practica['nombre_categoria'] !== ''): ?>
                                    <span class="tag tag-info"><?php echo e($practica['nombre_categoria']); ?></span>
                                <?php else: ?>
                                    <span class="tag tag-null">Sin categoría</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="cell-main"><?php echo e($practica['nombre_equipo']); ?></span>
                                <span class="cell-sub"><?php echo e($practica['codigo_inventario']); ?></span>
                            </td>
                            <td>
                                <span class="cell-main"><?php echo e($practica['nombre_materia']); ?></span>
                                <span class="cell-sub"><?php echo e($practica['codigo_materia']); ?></span>
                            </td>
                            <td>
                                <span class="cell-main"><?php echo e($practica['codigo_seccion']); ?></span>
                                <span class="cell-sub"><?php echo e($practica['turno']); ?></span>
                            </td>
                            <td><?php echo e($practica['nombre_dia']); ?></td>
                            <td class="num">
                                <i class="bi bi-clock me-1"></i><?php echo e(bloque_horario($practica['hora_inicio'], $practica['hora_fin'])); ?>
                            </td>
                            <?php if ($puedeGestionar): ?>
                                <td class="text-end">
                                    <div class="act">
                                        <button type="button" class="btn-ico btn-editar-practica"
                                                title="Modificar"
                                                data-id="<?php echo (int) $practica['id_reserva']; ?>"
                                                data-usuario="<?php echo (int) $practica['id_usuario']; ?>"
                                                data-equipo="<?php echo (int) $practica['id_equipo']; ?>"
                                                data-materia="<?php echo (int) $practica['id_materia']; ?>"
                                                data-seccion="<?php echo (int) $practica['id_seccion']; ?>"
                                                data-dia="<?php echo (int) $practica['id_dia']; ?>"
                                                data-inicio="<?php echo e(hora_corta($practica['hora_inicio'])); ?>"
                                                data-fin="<?php echo e(hora_corta($practica['hora_fin'])); ?>">
                                            <i class="bi bi-pencil-square"></i>
                                        </button>
                                        <form method="post" class="d-inline"
                                              data-confirm="¿Eliminar la práctica #<?php echo (int) $practica['id_reserva']; ?> del registro?">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="accion" value="practica_eliminar">
                                            <input type="hidden" name="id_reserva" value="<?php echo (int) $practica['id_reserva']; ?>">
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
        <i class="bi bi-info-circle me-1"></i>
        Cada fila representa una práctica asignada a un responsable, estación, unidad curricular, sección y bloque horario.
    </div>
</div>

<?php if ($puedeGestionar): ?>
<div class="modal fade" id="modalPractica" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="post" id="formPractica">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="accion" id="practicaAccion" value="practica_crear">
                <input type="hidden" name="id_reserva" id="practicaId" value="">
                <div class="modal-header">
                    <h5 class="modal-title" id="practicaTitulo">Registrar práctica</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="p_usuario">Docente o estudiante responsable</label>
                            <select class="form-select" id="p_usuario" name="id_usuario" required>
                                <?php foreach ($usuariosLista as $usuario): ?>
                                    <option value="<?php echo (int) $usuario['id_usuario']; ?>">
                                        <?php echo e($usuario['cedula'] . ' · ' . $usuario['nombre'] . ' ' . $usuario['apellido'] . ' (' . $usuario['nombre_rol'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="p_equipo">Estación o recurso</label>
                            <select class="form-select" id="p_equipo" name="id_equipo" required>
                                <?php foreach ($equiposLista as $equipo): ?>
                                    <option value="<?php echo (int) $equipo['id_equipo']; ?>">
                                        <?php
                                        echo e(
                                            $equipo['codigo_inventario'] . ' · ' . $equipo['nombre_equipo'] .
                                            ($equipo['nombre_categoria'] !== '' ? ' (' . $equipo['nombre_categoria'] . ')' : '') .
                                            ' — ' . $equipo['estado']
                                        );
                                        ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="p_materia">Unidad curricular</label>
                            <select class="form-select" id="p_materia" name="id_materia" required>
                                <?php foreach ($materiasLista as $materia): ?>
                                    <option value="<?php echo (int) $materia['id_materia']; ?>">
                                        <?php echo e($materia['nombre_materia'] . ' (' . $materia['codigo_materia'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="p_seccion">Sección</label>
                            <select class="form-select" id="p_seccion" name="id_seccion" required>
                                <?php foreach ($seccionesLista as $seccion): ?>
                                    <option value="<?php echo (int) $seccion['id_seccion']; ?>">
                                        <?php echo e($seccion['codigo_seccion'] . ' · ' . $seccion['turno']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="p_dia">Día</label>
                            <select class="form-select" id="p_dia" name="id_dia" required>
                                <?php foreach ($diasLista as $dia): ?>
                                    <option value="<?php echo (int) $dia['id_dia']; ?>"><?php echo e($dia['nombre_dia']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="p_inicio">Hora inicio</label>
                            <input type="time" class="form-control" id="p_inicio" name="hora_inicio" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="p_fin">Hora fin</label>
                            <input type="time" class="form-control" id="p_fin" name="hora_fin" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="bi bi-save me-1"></i>Guardar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var modalElemento = document.getElementById('modalPractica');
    var modal = new bootstrap.Modal(modalElemento);
    var formulario = document.getElementById('formPractica');

    function reiniciar() {
        formulario.reset();
        document.getElementById('practicaAccion').value = 'practica_crear';
        document.getElementById('practicaId').value = '';
        document.getElementById('practicaTitulo').textContent = 'Registrar práctica';
    }

    document.getElementById('btnNuevaPractica').addEventListener('click', function () {
        reiniciar();
        modal.show();
    });

    document.querySelectorAll('.btn-editar-practica').forEach(function (boton) {
        boton.addEventListener('click', function () {
            reiniciar();
            var datos = boton.dataset;
            document.getElementById('practicaAccion').value = 'practica_editar';
            document.getElementById('practicaId').value = datos.id;
            document.getElementById('p_usuario').value = datos.usuario;
            document.getElementById('p_equipo').value = datos.equipo;
            document.getElementById('p_materia').value = datos.materia;
            document.getElementById('p_seccion').value = datos.seccion;
            document.getElementById('p_dia').value = datos.dia;
            document.getElementById('p_inicio').value = datos.inicio;
            document.getElementById('p_fin').value = datos.fin;
            document.getElementById('practicaTitulo').textContent = 'Modificar práctica';
            modal.show();
        });
    });
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
