<?php
/**
 * academico.php · Carga académica del laboratorio.
 * Unidades curriculares (materias) y secciones (Mañana / Tarde / Noche).
 * Solo el Administrador puede crear, modificar o eliminar.
 */
require __DIR__ . '/includes/session.php';
require_auth();
require __DIR__ . '/config/Database.php';

$db = new Database();
csrf_check();

$esAdmin = es_admin();

function aca_post($clave, $defecto = '')
{
    return trim((string) (isset($_POST[$clave]) ? $_POST[$clave] : $defecto));
}

function aca_post_int($clave)
{
    return (int) (isset($_POST[$clave]) ? $_POST[$clave] : 0);
}

function aca_error(Throwable $e)
{
    error_log('[academico] ' . $e->getMessage());
    $texto = strtolower($e->getMessage());
    if (strpos($texto, 'duplicate') !== false || strpos($texto, 'unique') !== false || strpos($texto, 'llave duplicada') !== false) {
        return 'El código o nombre ya está registrado.';
    }
    if (strpos($texto, 'foreign key') !== false || strpos($texto, 'llave foránea') !== false || strpos($texto, 'violates') !== false) {
        return 'El registro está vinculado con prácticas y no puede eliminarse.';
    }
    return $e->getMessage();
}

$turnosValidos = array('Mañana', 'Tarde', 'Noche');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = aca_post('accion');

    try {
        if (!$esAdmin) {
            throw new RuntimeException('Solo el Administrador puede modificar la carga académica.');
        }

        switch ($accion) {
            case 'materia_crear':
            case 'materia_editar':
                $codigo   = strtoupper(aca_post('codigo_materia'));
                $nombre   = aca_post('nombre_materia');
                $trayecto = aca_post('trayecto');

                if (!preg_match('/^[A-Z0-9-]{2,30}$/', $codigo)) {
                    throw new RuntimeException('El código de la unidad curricular debe tener entre 2 y 30 caracteres (A-Z, 0-9 y guiones).');
                }
                if (strlen($nombre) < 3 || strlen($nombre) > 120) {
                    throw new RuntimeException('El nombre de la unidad curricular debe tener entre 3 y 120 caracteres.');
                }
                if (!preg_match('/^[A-Za-zÁÉÍÓÚÜÑáéíóúüñ0-9\s.-]{3,40}$/u', $trayecto)) {
                    throw new RuntimeException('Indique un trayecto válido (por ejemplo, Trayecto I).');
                }

                if ($accion === 'materia_crear') {
                    $db->executeDual(
                        'INSERT INTO materias (codigo_materia, nombre_materia, trayecto) VALUES (?, ?, ?)',
                        array($codigo, $nombre, $trayecto)
                    );
                    flash_set('success', 'Unidad curricular registrada en ambos motores.');
                } else {
                    $idMateria = aca_post_int('id_materia');
                    if ($idMateria <= 0) {
                        throw new RuntimeException('Unidad curricular no válida.');
                    }
                    $db->executeDual(
                        'UPDATE materias SET codigo_materia = ?, nombre_materia = ?, trayecto = ? WHERE id_materia = ?',
                        array($codigo, $nombre, $trayecto, $idMateria)
                    );
                    flash_set('success', 'Unidad curricular actualizada en ambos motores.');
                }
                break;

            case 'materia_eliminar':
                $idMateria = aca_post_int('id_materia');
                if ($idMateria <= 0) {
                    throw new RuntimeException('Unidad curricular no válida.');
                }
                $db->executeDual('DELETE FROM materias WHERE id_materia = ?', array($idMateria));
                flash_set('success', 'Unidad curricular eliminada de ambos motores.');
                break;

            case 'seccion_crear':
            case 'seccion_editar':
                $codigo = strtoupper(aca_post('codigo_seccion'));
                $turno  = aca_post('turno');

                if (!preg_match('/^[A-Z0-9-]{2,20}$/', $codigo)) {
                    throw new RuntimeException('El código de sección debe tener entre 2 y 20 caracteres (A-Z, 0-9 y guiones).');
                }
                if (!in_array($turno, $turnosValidos, true)) {
                    throw new RuntimeException('Seleccione un turno válido: Mañana, Tarde o Noche.');
                }

                if ($accion === 'seccion_crear') {
                    $db->executeDual(
                        'INSERT INTO secciones (codigo_seccion, turno) VALUES (?, ?)',
                        array($codigo, $turno)
                    );
                    flash_set('success', 'Sección registrada en ambos motores.');
                } else {
                    $idSeccion = aca_post_int('id_seccion');
                    if ($idSeccion <= 0) {
                        throw new RuntimeException('Sección no válida.');
                    }
                    $db->executeDual(
                        'UPDATE secciones SET codigo_seccion = ?, turno = ? WHERE id_seccion = ?',
                        array($codigo, $turno, $idSeccion)
                    );
                    flash_set('success', 'Sección actualizada en ambos motores.');
                }
                break;

            case 'seccion_eliminar':
                $idSeccion = aca_post_int('id_seccion');
                if ($idSeccion <= 0) {
                    throw new RuntimeException('Sección no válida.');
                }
                $db->executeDual('DELETE FROM secciones WHERE id_seccion = ?', array($idSeccion));
                flash_set('success', 'Sección eliminada de ambos motores.');
                break;

            default:
                throw new RuntimeException('Acción no reconocida.');
        }
    } catch (Throwable $e) {
        flash_set('error', aca_error($e));
    }

    redirigir('academico.php');
}

/* ------------------------------------------------------------------
 * Indicadores y listados
 * ------------------------------------------------------------------ */
$kpiMaterias   = (int) db_scalar($db, 'SELECT COUNT(*) FROM materias');
$kpiSecciones  = (int) db_scalar($db, 'SELECT COUNT(*) FROM secciones');
$kpiPracticas  = (int) db_scalar($db, 'SELECT COUNT(*) FROM reservas_laboratorio');
$kpiTurnos     = (int) db_scalar($db, 'SELECT COUNT(DISTINCT turno) FROM secciones');

$materias = db_query(
    $db,
    'SELECT m.id_materia, m.codigo_materia, m.nombre_materia, m.trayecto,
            (SELECT COUNT(*) FROM reservas_laboratorio r WHERE r.id_materia = m.id_materia) AS total_practicas
     FROM materias m
     ORDER BY m.trayecto, m.nombre_materia'
);

$secciones = db_query(
    $db,
    'SELECT s.id_seccion, s.codigo_seccion, s.turno,
            (SELECT COUNT(*) FROM reservas_laboratorio r WHERE r.id_seccion = s.id_seccion) AS total_practicas
     FROM secciones s
     ORDER BY s.codigo_seccion'
);

$pageTitle  = 'Carga Académica';
$activePage = 'academico';
require __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <div>
        <h1 class="page-title">Carga Académica</h1>
        <p class="page-meta">Unidades curriculares y secciones disponibles para la asignación de prácticas.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary btn-sm" href="academico_export.php?formato=excel"
           title="Descargar la carga académica en Excel">
            <i class="bi bi-file-earmark-excel me-1"></i>Excel
        </a>
        <a class="btn btn-outline-secondary btn-sm" href="academico_export.php?formato=pdf"
           title="Descargar la carga académica en PDF">
            <i class="bi bi-file-earmark-pdf me-1"></i>PDF
        </a>
        <?php if ($esAdmin): ?>
            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#modalSeccion">
                <i class="bi bi-people me-1"></i>Nueva sección
            </button>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalMateria">
                <i class="bi bi-plus-lg me-1"></i>Nueva unidad curricular
            </button>
        <?php endif; ?>
    </div>
</div>

<div class="stat-grid">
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
            <div class="stat-value"><?php echo $kpiSecciones; ?></div>
            <div class="stat-label">Secciones registradas</div>
        </div>
    </div>
    <div class="stat">
        <span class="stat-icon"><i class="bi bi-clipboard2-check"></i></span>
        <div class="stat-body">
            <div class="stat-value"><?php echo $kpiPracticas; ?></div>
            <div class="stat-label">Prácticas asignadas</div>
        </div>
    </div>
    <div class="stat">
        <span class="stat-icon"><i class="bi bi-clock-history"></i></span>
        <div class="stat-body">
            <div class="stat-value"><?php echo $kpiTurnos; ?></div>
            <div class="stat-label">Turnos cubiertos</div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-xl-7">
        <div class="panel h-100">
            <div class="panel-head">
                <h2 class="panel-title"><i class="bi bi-journal-bookmark"></i>Unidades curriculares</h2>
                <span class="count-badge"><?php echo count($materias); ?></span>
            </div>
            <div class="table-wrap">
                <table class="table-grid">
                    <thead>
                        <tr>
                            <th>Código</th>
                            <th>Unidad curricular</th>
                            <th>Trayecto</th>
                            <th>Prácticas</th>
                            <?php if ($esAdmin): ?><th class="text-end">Acciones</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!count($materias)): ?>
                            <tr><td class="table-empty" colspan="<?php echo $esAdmin ? 5 : 4; ?>">Sin unidades curriculares registradas.</td></tr>
                        <?php else: ?>
                            <?php foreach ($materias as $materia): ?>
                                <tr>
                                    <td class="num"><?php echo e($materia['codigo_materia']); ?></td>
                                    <td class="cell-main"><?php echo e($materia['nombre_materia']); ?></td>
                                    <td><span class="tag tag-muted"><?php echo e($materia['trayecto']); ?></span></td>
                                    <td><span class="count-badge"><?php echo (int) $materia['total_practicas']; ?></span></td>
                                    <?php if ($esAdmin): ?>
                                        <td class="text-end">
                                            <div class="act">
                                                <button type="button" class="btn-ico btn-editar-materia"
                                                        title="Modificar"
                                                        data-bs-toggle="modal" data-bs-target="#modalMateria"
                                                        data-id="<?php echo (int) $materia['id_materia']; ?>"
                                                        data-codigo="<?php echo e($materia['codigo_materia']); ?>"
                                                        data-nombre="<?php echo e($materia['nombre_materia']); ?>"
                                                        data-trayecto="<?php echo e($materia['trayecto']); ?>">
                                                    <i class="bi bi-pencil-square"></i>
                                                </button>
                                                <form method="post" class="d-inline"
                                                      data-confirm="¿Eliminar la unidad curricular <?php echo e($materia['nombre_materia']); ?>?">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="accion" value="materia_eliminar">
                                                    <input type="hidden" name="id_materia" value="<?php echo (int) $materia['id_materia']; ?>">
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
                    <i class="bi bi-lock me-1"></i>Solo el Administrador puede modificar la carga académica.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="panel h-100">
            <div class="panel-head">
                <h2 class="panel-title"><i class="bi bi-people"></i>Secciones y turnos</h2>
                <span class="count-badge"><?php echo count($secciones); ?></span>
            </div>
            <div class="table-wrap">
                <table class="table-grid">
                    <thead>
                        <tr>
                            <th>Sección</th>
                            <th>Turno</th>
                            <th>Prácticas</th>
                            <?php if ($esAdmin): ?><th class="text-end">Acciones</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!count($secciones)): ?>
                            <tr><td class="table-empty" colspan="<?php echo $esAdmin ? 4 : 3; ?>">Sin secciones registradas.</td></tr>
                        <?php else: ?>
                            <?php foreach ($secciones as $seccion): ?>
                                <tr>
                                    <td class="cell-main"><?php echo e($seccion['codigo_seccion']); ?></td>
                                    <td><?php echo e($seccion['turno']); ?></td>
                                    <td><span class="count-badge"><?php echo (int) $seccion['total_practicas']; ?></span></td>
                                    <?php if ($esAdmin): ?>
                                        <td class="text-end">
                                            <div class="act">
                                                <button type="button" class="btn-ico btn-editar-seccion"
                                                        title="Modificar"
                                                        data-bs-toggle="modal" data-bs-target="#modalSeccion"
                                                        data-id="<?php echo (int) $seccion['id_seccion']; ?>"
                                                        data-codigo="<?php echo e($seccion['codigo_seccion']); ?>"
                                                        data-turno="<?php echo e($seccion['turno']); ?>">
                                                    <i class="bi bi-pencil-square"></i>
                                                </button>
                                                <form method="post" class="d-inline"
                                                      data-confirm="¿Eliminar la sección <?php echo e($seccion['codigo_seccion']); ?>?">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="accion" value="seccion_eliminar">
                                                    <input type="hidden" name="id_seccion" value="<?php echo (int) $seccion['id_seccion']; ?>">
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
                <i class="bi bi-info-circle me-1"></i>Los turnos disponibles son Mañana, Tarde y Noche.
            </div>
        </div>
    </div>
</div>

<?php if ($esAdmin): ?>
<div class="modal fade" id="modalMateria" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" id="formMateria">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="accion" id="materiaAccion" value="materia_crear">
                <input type="hidden" name="id_materia" id="materiaId" value="">
                <div class="modal-header">
                    <h5 class="modal-title" id="materiaTitulo">Nueva unidad curricular</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label" for="ma_codigo">Código</label>
                            <input type="text" class="form-control" id="ma_codigo" name="codigo_materia"
                                   data-rule="codigo" pattern="[A-Z0-9-]{2,30}" minlength="2" maxlength="30"
                                   placeholder="PRG-I" required>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label" for="ma_nombre">Unidad curricular</label>
                            <input type="text" class="form-control" id="ma_nombre" name="nombre_materia"
                                   minlength="3" maxlength="120" placeholder="Programación I" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="ma_trayecto">Trayecto</label>
                            <input type="text" class="form-control" id="ma_trayecto" name="trayecto"
                                   list="trayectosLista" minlength="3" maxlength="40"
                                   placeholder="Trayecto I" required>
                            <datalist id="trayectosLista">
                                <option value="Trayecto I"></option>
                                <option value="Trayecto II"></option>
                                <option value="Trayecto III"></option>
                                <option value="Trayecto IV"></option>
                            </datalist>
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

<div class="modal fade" id="modalSeccion" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <form method="post" id="formSeccion">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="accion" id="seccionAccion" value="seccion_crear">
                <input type="hidden" name="id_seccion" id="seccionId" value="">
                <div class="modal-header">
                    <h5 class="modal-title" id="seccionTitulo">Nueva sección</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label" for="se_codigo">Código de sección</label>
                        <input type="text" class="form-control" id="se_codigo" name="codigo_seccion"
                               data-rule="codigo" pattern="[A-Z0-9-]{2,20}" minlength="2" maxlength="20"
                               placeholder="SEC-01" required>
                    </div>
                    <div>
                        <label class="form-label" for="se_turno">Turno</label>
                        <select class="form-select" id="se_turno" name="turno" required>
                            <?php foreach ($turnosValidos as $turno): ?>
                                <option value="<?php echo e($turno); ?>"><?php echo e($turno); ?></option>
                            <?php endforeach; ?>
                        </select>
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

<script>
document.addEventListener('DOMContentLoaded', function () {
    var modalMateriaElemento = document.getElementById('modalMateria');
    var modalMateria = new bootstrap.Modal(modalMateriaElemento);
    var formularioMateria = document.getElementById('formMateria');

    modalMateriaElemento.addEventListener('show.bs.modal', function (evento) {
        var disparador = evento.relatedTarget;
        formularioMateria.reset();
        document.getElementById('materiaAccion').value = 'materia_crear';
        document.getElementById('materiaId').value = '';
        document.getElementById('materiaTitulo').textContent = 'Nueva unidad curricular';

        if (disparador && disparador.classList.contains('btn-editar-materia')) {
            document.getElementById('materiaAccion').value = 'materia_editar';
            document.getElementById('materiaId').value = disparador.dataset.id;
            document.getElementById('ma_codigo').value = disparador.dataset.codigo;
            document.getElementById('ma_nombre').value = disparador.dataset.nombre;
            document.getElementById('ma_trayecto').value = disparador.dataset.trayecto;
            document.getElementById('materiaTitulo').textContent = 'Modificar unidad curricular';
        }
    });

    var modalSeccionElemento = document.getElementById('modalSeccion');
    var modalSeccion = new bootstrap.Modal(modalSeccionElemento);
    var formularioSeccion = document.getElementById('formSeccion');

    modalSeccionElemento.addEventListener('show.bs.modal', function (evento) {
        var disparador = evento.relatedTarget;
        formularioSeccion.reset();
        document.getElementById('seccionAccion').value = 'seccion_crear';
        document.getElementById('seccionId').value = '';
        document.getElementById('seccionTitulo').textContent = 'Nueva sección';

        if (disparador && disparador.classList.contains('btn-editar-seccion')) {
            document.getElementById('seccionAccion').value = 'seccion_editar';
            document.getElementById('seccionId').value = disparador.dataset.id;
            document.getElementById('se_codigo').value = disparador.dataset.codigo;
            document.getElementById('se_turno').value = disparador.dataset.turno;
            document.getElementById('seccionTitulo').textContent = 'Modificar sección';
        }
    });
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
