<?php
/**
 * usuarios.php · Padrón de responsables del laboratorio.
 * CRUD exclusivo del Administrador. Conserva la pregunta de
 * seguridad, el control de bloqueo y la réplica dual.
 */
require __DIR__ . '/includes/session.php';
require_admin();
require __DIR__ . '/config/Database.php';

$db = new Database();
csrf_check();

function usr_post($clave, $defecto = '')
{
    return trim((string) (isset($_POST[$clave]) ? $_POST[$clave] : $defecto));
}

function usr_post_int($clave)
{
    return (int) (isset($_POST[$clave]) ? $_POST[$clave] : 0);
}

function usr_error(Throwable $e)
{
    error_log('[usuarios] ' . $e->getMessage());
    $texto = strtolower($e->getMessage());
    if (strpos($texto, 'duplicate') !== false || strpos($texto, 'unique') !== false || strpos($texto, 'llave duplicada') !== false) {
        return 'La cédula o el correo ya están registrados por otro usuario.';
    }
    if (strpos($texto, 'foreign key') !== false || strpos($texto, 'llave foránea') !== false || strpos($texto, 'violates') !== false) {
        return 'El usuario está vinculado con prácticas u otros registros.';
    }
    return $e->getMessage();
}

$roles = db_query($db, 'SELECT id_rol, nombre_rol FROM roles ORDER BY id_rol');
$rolesValidos = array();
foreach ($roles as $rol) {
    $rolesValidos[(int) $rol['id_rol']] = $rol['nombre_rol'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = usr_post('accion');

    try {
        if ($accion === 'usuario_crear' || $accion === 'usuario_editar') {
            $esEdicion = $accion === 'usuario_editar';
            $idUsuario = $esEdicion ? usr_post_int('id_usuario') : 0;

            $cedula   = usr_post('cedula');
            $nombre   = usr_post('nombre');
            $apellido = usr_post('apellido');
            $correo   = usr_post('correo');
            $telefono = usr_post('telefono');
            $idRol    = usr_post_int('id_rol');
            $clave    = (string) (isset($_POST['clave']) ? $_POST['clave'] : '');
            $pregunta = usr_post('pregunta');
            $respuesta = trim((string) (isset($_POST['respuesta']) ? $_POST['respuesta'] : ''));

            if ($esEdicion) {
                if ($idUsuario <= 0) {
                    throw new RuntimeException('Usuario no válido.');
                }
                $actual = db_one($db, 'SELECT id_usuario, id_rol FROM usuarios WHERE id_usuario = ?', array($idUsuario));
                if (!$actual) {
                    throw new RuntimeException('El usuario no existe.');
                }
                // El administrador no puede quitarse a sí mismo el rol.
                if ($idUsuario === (int) $_SESSION['usuario_id']) {
                    $idRol = (int) $actual['id_rol'];
                }
            }

            if (!preg_match('/^[0-9]{6,10}$/', $cedula)) {
                throw new RuntimeException('La cédula debe contener entre 6 y 10 dígitos.');
            }
            if (!preg_match('/^[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s\'.-]{2,60}$/u', $nombre)) {
                throw new RuntimeException('El nombre contiene caracteres no permitidos.');
            }
            if (!preg_match('/^[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s\'.-]{2,60}$/u', $apellido)) {
                throw new RuntimeException('El apellido contiene caracteres no permitidos.');
            }
            if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || strlen($correo) > 120) {
                throw new RuntimeException('El correo electrónico no es válido.');
            }
            if (!preg_match('/^0[0-9]{3}-?[0-9]{7}$/', $telefono)) {
                throw new RuntimeException('El teléfono debe tener el formato 0414-0000000.');
            }
            if (!isset($rolesValidos[$idRol])) {
                throw new RuntimeException('Seleccione un rol válido.');
            }
            if ($clave !== '' && (strlen($clave) < 6 || strlen($clave) > 60)) {
                throw new RuntimeException('La contraseña debe tener entre 6 y 60 caracteres.');
            }
            if (!$esEdicion && $clave === '') {
                throw new RuntimeException('Defina la contraseña inicial del usuario.');
            }
            if ($pregunta !== '' && (strlen($pregunta) < 6 || strlen($pregunta) > 180)) {
                throw new RuntimeException('La pregunta de seguridad debe tener entre 6 y 180 caracteres.');
            }
            if ($respuesta !== '' && strlen($respuesta) > 120) {
                throw new RuntimeException('La respuesta de seguridad no puede exceder 120 caracteres.');
            }
            if (!$esEdicion && ($pregunta === '' || $respuesta === '')) {
                throw new RuntimeException('Defina la pregunta y la respuesta de seguridad.');
            }
            if ($respuesta !== '' && $pregunta === '') {
                throw new RuntimeException('Indique la pregunta asociada a la respuesta de seguridad.');
            }

            $duplicado = db_one(
                $db,
                'SELECT id_usuario FROM usuarios
                 WHERE (LOWER(cedula) = LOWER(?) OR LOWER(correo) = LOWER(?)) AND id_usuario <> ? LIMIT 1',
                array($cedula, $correo, $idUsuario)
            );
            if ($duplicado) {
                throw new RuntimeException('La cédula o el correo ya están registrados por otro usuario.');
            }

            if (!$esEdicion) {
                $db->beginDual();
                try {
                    $db->runDual(
                        'INSERT INTO usuarios (cedula, nombre, apellido, correo, telefono, clave_hash, id_rol, intentos_fallidos, bloqueado)
                         VALUES (?, ?, ?, ?, ?, ?, ?, 0, FALSE)',
                        array($cedula, $nombre, $apellido, $correo, $telefono, password_hash($clave, PASSWORD_DEFAULT), $idRol)
                    );
                    $nuevoId = $db->lastId();

                    $db->runDual(
                        'INSERT INTO preguntas_seguridad (id_usuario, pregunta, respuesta_hash) VALUES (?, ?, ?)',
                        array($nuevoId, $pregunta, password_hash($respuesta, PASSWORD_DEFAULT))
                    );
                    $db->runDual(
                        'INSERT INTO configuracion_usuario (id_usuario, color_tema) VALUES (?, ?)',
                        array($nuevoId, COLOR_DEFECTO)
                    );
                    $db->commitDual();
                } catch (Throwable $e) {
                    $db->rollbackDual();
                    throw $e;
                }
                flash_set('success', 'Usuario incorporado al padrón en ambos motores.');
            } else {
                $db->beginDual();
                try {
                    if ($clave !== '') {
                        $db->runDual(
                            'UPDATE usuarios
                             SET cedula = ?, nombre = ?, apellido = ?, correo = ?, telefono = ?, id_rol = ?,
                                 clave_hash = ?, intentos_fallidos = 0, bloqueado = FALSE
                             WHERE id_usuario = ?',
                            array($cedula, $nombre, $apellido, $correo, $telefono, $idRol, password_hash($clave, PASSWORD_DEFAULT), $idUsuario)
                        );
                    } else {
                        $db->runDual(
                            'UPDATE usuarios
                             SET cedula = ?, nombre = ?, apellido = ?, correo = ?, telefono = ?, id_rol = ?
                             WHERE id_usuario = ?',
                            array($cedula, $nombre, $apellido, $correo, $telefono, $idRol, $idUsuario)
                        );
                    }

                    if ($pregunta !== '' && $respuesta !== '') {
                        $existePregunta = db_one($db, 'SELECT id_pregunta FROM preguntas_seguridad WHERE id_usuario = ?', array($idUsuario));
                        if ($existePregunta) {
                            $db->runDual(
                                'UPDATE preguntas_seguridad SET pregunta = ?, respuesta_hash = ? WHERE id_usuario = ?',
                                array($pregunta, password_hash($respuesta, PASSWORD_DEFAULT), $idUsuario)
                            );
                        } else {
                            $db->runDual(
                                'INSERT INTO preguntas_seguridad (id_usuario, pregunta, respuesta_hash) VALUES (?, ?, ?)',
                                array($idUsuario, $pregunta, password_hash($respuesta, PASSWORD_DEFAULT))
                            );
                        }
                    }

                    if ($idUsuario === (int) $_SESSION['usuario_id']) {
                        $_SESSION['nombre']     = $nombre;
                        $_SESSION['apellido']   = $apellido;
                        $_SESSION['nombre_rol'] = $rolesValidos[$idRol];
                    }
                    $db->commitDual();
                } catch (Throwable $e) {
                    $db->rollbackDual();
                    throw $e;
                }
                flash_set('success', 'Usuario actualizado en ambos motores.');
            }
        } elseif ($accion === 'usuario_desbloquear') {
            $idUsuario = usr_post_int('id_usuario');
            if ($idUsuario <= 0) {
                throw new RuntimeException('Usuario no válido.');
            }
            $db->executeDual(
                'UPDATE usuarios SET intentos_fallidos = 0, bloqueado = FALSE WHERE id_usuario = ?',
                array($idUsuario)
            );
            flash_set('success', 'Cuenta desbloqueada en ambos motores.');
        } elseif ($accion === 'usuario_eliminar') {
            $idUsuario = usr_post_int('id_usuario');
            if ($idUsuario <= 0) {
                throw new RuntimeException('Usuario no válido.');
            }
            if ($idUsuario === (int) $_SESSION['usuario_id']) {
                throw new RuntimeException('No puede eliminar su propia cuenta.');
            }
            $db->executeDual('DELETE FROM usuarios WHERE id_usuario = ?', array($idUsuario));
            flash_set('success', 'Usuario eliminado del padrón en ambos motores.');
        } else {
            throw new RuntimeException('Acción no reconocida.');
        }
    } catch (Throwable $e) {
        flash_set('error', usr_error($e));
    }

    redirigir('usuarios.php');
}

/* ------------------------------------------------------------------
 * Indicadores
 * ------------------------------------------------------------------ */
$kpiUsuarios   = (int) db_scalar($db, 'SELECT COUNT(*) FROM usuarios');
$kpiDocentes   = (int) db_scalar($db, "SELECT COUNT(*) FROM usuarios u INNER JOIN roles r ON r.id_rol = u.id_rol WHERE r.nombre_rol = 'Docente'");
$kpiEstudiantes = (int) db_scalar($db, "SELECT COUNT(*) FROM usuarios u INNER JOIN roles r ON r.id_rol = u.id_rol WHERE r.nombre_rol = 'Estudiante'");
$kpiBloqueados = (int) db_scalar($db, 'SELECT COUNT(*) FROM usuarios WHERE bloqueado = TRUE');

/* ------------------------------------------------------------------
 * Filtros
 * ------------------------------------------------------------------ */
$qUsuario = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
$fRol     = isset($_GET['rol']) ? (int) $_GET['rol'] : 0;
$fEstado  = isset($_GET['estado']) ? (string) $_GET['estado'] : '';

if (!in_array($fEstado, array('', 'activo', 'bloqueado'), true)) {
    $fEstado = '';
}

$condiciones = array();
$parametros = array();

if ($qUsuario !== '') {
    $condiciones[] = '(LOWER(u.cedula) LIKE LOWER(?) OR LOWER(u.nombre) LIKE LOWER(?)
                        OR LOWER(u.apellido) LIKE LOWER(?) OR LOWER(u.correo) LIKE LOWER(?))';
    $parametros[] = '%' . $qUsuario . '%';
    $parametros[] = '%' . $qUsuario . '%';
    $parametros[] = '%' . $qUsuario . '%';
    $parametros[] = '%' . $qUsuario . '%';
}
if ($fRol > 0) {
    $condiciones[] = 'u.id_rol = ?';
    $parametros[] = $fRol;
}
if ($fEstado === 'activo') {
    $condiciones[] = 'u.bloqueado = FALSE';
} elseif ($fEstado === 'bloqueado') {
    $condiciones[] = 'u.bloqueado = TRUE';
}

$where = count($condiciones) ? ' WHERE ' . implode(' AND ', $condiciones) : '';

$usuarios = db_query(
    $db,
    'SELECT u.id_usuario, u.cedula, u.nombre, u.apellido, u.correo, u.telefono, u.id_rol,
            u.intentos_fallidos, u.bloqueado, r.nombre_rol,
            (SELECT COUNT(*) FROM reservas_laboratorio p WHERE p.id_usuario = u.id_usuario) AS total_practicas,
            (SELECT COUNT(*) FROM preguntas_seguridad ps WHERE ps.id_usuario = u.id_usuario) AS total_preguntas
     FROM usuarios u
     INNER JOIN roles r ON r.id_rol = u.id_rol'
    . $where .
    ' ORDER BY u.nombre, u.apellido',
    $parametros
);

$pageTitle  = 'Usuarios';
$activePage = 'usuarios';
require __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <div>
        <h1 class="page-title">Usuarios y Responsables</h1>
        <p class="page-meta">Padrón de docentes y estudiantes habilitados para asumir prácticas.</p>
    </div>
    <button type="button" class="btn btn-primary btn-sm" id="btnNuevoUsuario"
            data-bs-toggle="modal" data-bs-target="#modalUsuario">
        <i class="bi bi-person-plus me-1"></i>Nuevo usuario
    </button>
</div>

<div class="stat-grid">
    <div class="stat">
        <span class="stat-icon"><i class="bi bi-people"></i></span>
        <div class="stat-body">
            <div class="stat-value"><?php echo $kpiUsuarios; ?></div>
            <div class="stat-label">Usuarios registrados</div>
        </div>
    </div>
    <div class="stat">
        <span class="stat-icon"><i class="bi bi-person-workspace"></i></span>
        <div class="stat-body">
            <div class="stat-value"><?php echo $kpiDocentes; ?></div>
            <div class="stat-label">Docentes</div>
        </div>
    </div>
    <div class="stat">
        <span class="stat-icon"><i class="bi bi-mortarboard"></i></span>
        <div class="stat-body">
            <div class="stat-value"><?php echo $kpiEstudiantes; ?></div>
            <div class="stat-label">Estudiantes</div>
        </div>
    </div>
    <div class="stat">
        <span class="stat-icon"><i class="bi bi-shield-lock"></i></span>
        <div class="stat-body">
            <div class="stat-value"><?php echo $kpiBloqueados; ?></div>
            <div class="stat-label">Cuentas bloqueadas</div>
        </div>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <h2 class="panel-title"><i class="bi bi-person-vcard"></i>Padrón de usuarios</h2>
        <span class="count-badge"><?php echo count($usuarios); ?></span>
    </div>

    <form method="get" class="filter-bar">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-5 col-xl-4">
                <label class="form-label" for="q">Cédula, nombre o correo</label>
                <input type="text" class="form-control form-control-sm" id="q" name="q"
                       value="<?php echo e($qUsuario); ?>" maxlength="120" placeholder="Buscar responsable">
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label" for="rol">Rol</label>
                <select class="form-select form-select-sm" id="rol" name="rol">
                    <option value="0">Todos</option>
                    <?php foreach ($roles as $rol): ?>
                        <option value="<?php echo (int) $rol['id_rol']; ?>"
                            <?php echo $fRol === (int) $rol['id_rol'] ? 'selected' : ''; ?>>
                            <?php echo e($rol['nombre_rol']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2 col-xl-2">
                <label class="form-label" for="estado">Estado</label>
                <select class="form-select form-select-sm" id="estado" name="estado">
                    <option value="">Todos</option>
                    <option value="activo" <?php echo $fEstado === 'activo' ? 'selected' : ''; ?>>Activo</option>
                    <option value="bloqueado" <?php echo $fEstado === 'bloqueado' ? 'selected' : ''; ?>>Bloqueado</option>
                </select>
            </div>
            <div class="col-12 col-md-2 col-xl-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-fill"><i class="bi bi-search me-1"></i>Filtrar</button>
                <a href="usuarios.php" class="btn btn-outline-secondary btn-sm" title="Limpiar filtros"><i class="bi bi-x-lg"></i></a>
            </div>
        </div>
    </form>

    <div class="table-wrap">
        <table class="table-grid">
            <thead>
                <tr>
                    <th>Cédula</th>
                    <th>Responsable</th>
                    <th>Correo</th>
                    <th>Teléfono</th>
                    <th>Rol</th>
                    <th>Prácticas</th>
                    <th>Estado</th>
                    <th class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!count($usuarios)): ?>
                    <tr><td class="table-empty" colspan="8">Sin usuarios que coincidan con los criterios.</td></tr>
                <?php else: ?>
                    <?php foreach ($usuarios as $usuario): ?>
                        <?php $bloqueado = bool_val($usuario['bloqueado']); ?>
                        <tr>
                            <td class="num"><?php echo e($usuario['cedula']); ?></td>
                            <td>
                                <span class="cell-main"><?php echo e($usuario['nombre'] . ' ' . $usuario['apellido']); ?></span>
                                <?php if ((int) $usuario['total_preguntas'] === 0): ?>
                                    <span class="cell-sub">Sin pregunta de seguridad</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo e($usuario['correo']); ?></td>
                            <td class="num"><?php echo e($usuario['telefono']); ?></td>
                            <td>
                                <span class="tag <?php echo $usuario['nombre_rol'] === 'Administrador' ? 'tag-info' : ($usuario['nombre_rol'] === 'Docente' ? 'tag-ok' : 'tag-muted'); ?>">
                                    <?php echo e($usuario['nombre_rol']); ?>
                                </span>
                            </td>
                            <td><span class="count-badge"><?php echo (int) $usuario['total_practicas']; ?></span></td>
                            <td>
                                <?php if ($bloqueado): ?>
                                    <span class="tag tag-danger">Bloqueado</span>
                                    <span class="cell-sub"><?php echo (int) $usuario['intentos_fallidos']; ?> intento(s)</span>
                                <?php else: ?>
                                    <span class="tag tag-ok">Activo</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="act">
                                    <?php if ($bloqueado): ?>
                                        <form method="post" class="d-inline"
                                              data-confirm="¿Desbloquear la cuenta de <?php echo e($usuario['nombre'] . ' ' . $usuario['apellido']); ?>?">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="accion" value="usuario_desbloquear">
                                            <input type="hidden" name="id_usuario" value="<?php echo (int) $usuario['id_usuario']; ?>">
                                            <button type="submit" class="btn-ico" title="Desbloquear">
                                                <i class="bi bi-unlock"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <button type="button" class="btn-ico btn-editar-usuario"
                                            title="Modificar"
                                            data-bs-toggle="modal" data-bs-target="#modalUsuario"
                                            data-id="<?php echo (int) $usuario['id_usuario']; ?>"
                                            data-cedula="<?php echo e($usuario['cedula']); ?>"
                                            data-nombre="<?php echo e($usuario['nombre']); ?>"
                                            data-apellido="<?php echo e($usuario['apellido']); ?>"
                                            data-correo="<?php echo e($usuario['correo']); ?>"
                                            data-telefono="<?php echo e($usuario['telefono']); ?>"
                                            data-rol="<?php echo (int) $usuario['id_rol']; ?>"
                                            data-pregunta=""
                                            data-auto="<?php echo (int) $usuario['id_usuario'] === (int) $_SESSION['usuario_id'] ? '1' : '0'; ?>">
                                        <i class="bi bi-pencil-square"></i>
                                    </button>
                                    <?php if ((int) $usuario['id_usuario'] !== (int) $_SESSION['usuario_id']): ?>
                                        <form method="post" class="d-inline"
                                              data-confirm="¿Eliminar el usuario <?php echo e($usuario['nombre'] . ' ' . $usuario['apellido']); ?>? Sus prácticas también serán eliminadas.">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="accion" value="usuario_eliminar">
                                            <input type="hidden" name="id_usuario" value="<?php echo (int) $usuario['id_usuario']; ?>">
                                            <button type="submit" class="btn-ico is-danger" title="Eliminar">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="panel-foot">
        <i class="bi bi-shield-lock me-1"></i>
        Cada usuario conserva su pregunta de seguridad y su estado de bloqueo. Al definir una nueva clave, la cuenta se desbloquea.
    </div>
</div>

<div class="modal fade" id="modalUsuario" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="post" id="formUsuario" autocomplete="off">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="accion" id="usuarioAccion" value="usuario_crear">
                <input type="hidden" name="id_usuario" id="usuarioId" value="">
                <div class="modal-header">
                    <h5 class="modal-title" id="usuarioTitulo">Nuevo usuario</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="u_cedula">Cédula</label>
                            <input type="text" class="form-control" id="u_cedula" name="cedula"
                                   data-rule="cedula" inputmode="numeric"
                                   pattern="[0-9]{6,10}" minlength="6" maxlength="10"
                                   placeholder="12345678" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="u_telefono">Teléfono</label>
                            <input type="text" class="form-control" id="u_telefono" name="telefono"
                                   data-rule="telefono" inputmode="tel"
                                   pattern="0[0-9]{3}-?[0-9]{7}" minlength="11" maxlength="12"
                                   placeholder="0414-0000000" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="u_nombre">Nombre</label>
                            <input type="text" class="form-control" id="u_nombre" name="nombre"
                                   data-rule="nombre" minlength="2" maxlength="60" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="u_apellido">Apellido</label>
                            <input type="text" class="form-control" id="u_apellido" name="apellido"
                                   data-rule="nombre" minlength="2" maxlength="60" required>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label" for="u_correo">Correo electrónico</label>
                            <input type="email" class="form-control" id="u_correo" name="correo"
                                   data-rule="correo" maxlength="120" placeholder="usuario@ubv.edu.ve" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="u_rol">Rol</label>
                            <select class="form-select" id="u_rol" name="id_rol" required>
                                <?php foreach ($roles as $rol): ?>
                                    <option value="<?php echo (int) $rol['id_rol']; ?>"><?php echo e($rol['nombre_rol']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12"><hr class="my-1"></div>
                        <div class="col-md-6">
                            <label class="form-label" for="u_clave">Contraseña</label>
                            <input type="password" class="form-control" id="u_clave" name="clave"
                                   data-rule="clave" minlength="6" maxlength="60"
                                   placeholder="Entre 6 y 60 caracteres">
                            <div class="form-text" id="u_clave_ayuda">Obligatoria al crear el usuario.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="u_pregunta">Pregunta de seguridad</label>
                            <input type="text" class="form-control" id="u_pregunta" name="pregunta"
                                   list="preguntasUsuario" minlength="6" maxlength="180"
                                   placeholder="¿Nombre de su primera mascota?">
                            <div class="form-text">Obligatoria al crear. En edición, complete pregunta y respuesta para cambiarla.</div>
                            <datalist id="preguntasUsuario">
                                <option value="¿Nombre de su primera mascota?"></option>
                                <option value="¿Ciudad donde nació?"></option>
                                <option value="¿Nombre de su mejor amigo de infancia?"></option>
                                <option value="¿Color favorito?"></option>
                            </datalist>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="u_respuesta">Respuesta de seguridad</label>
                            <input type="text" class="form-control" id="u_respuesta" name="respuesta"
                                   minlength="2" maxlength="120" placeholder="Respuesta secreta">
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

<script>
document.addEventListener('DOMContentLoaded', function () {
    var modalElemento = document.getElementById('modalUsuario');
    var modal = new bootstrap.Modal(modalElemento);
    var formulario = document.getElementById('formUsuario');

    modalElemento.addEventListener('show.bs.modal', function (evento) {
        var disparador = evento.relatedTarget;
        formulario.reset();
        document.getElementById('usuarioAccion').value = 'usuario_crear';
        document.getElementById('usuarioId').value = '';
        document.getElementById('usuarioTitulo').textContent = 'Nuevo usuario';
        document.getElementById('u_clave').required = true;
        document.getElementById('u_pregunta').required = true;
        document.getElementById('u_respuesta').required = true;
        document.getElementById('u_clave_ayuda').textContent = 'Obligatoria al crear el usuario.';

        if (disparador && disparador.classList.contains('btn-editar-usuario')) {
            document.getElementById('usuarioAccion').value = 'usuario_editar';
            document.getElementById('usuarioId').value = disparador.dataset.id;
            document.getElementById('u_cedula').value = disparador.dataset.cedula;
            document.getElementById('u_nombre').value = disparador.dataset.nombre;
            document.getElementById('u_apellido').value = disparador.dataset.apellido;
            document.getElementById('u_correo').value = disparador.dataset.correo;
            document.getElementById('u_telefono').value = disparador.dataset.telefono;
            document.getElementById('u_rol').value = disparador.dataset.rol;
            document.getElementById('u_clave').required = false;
            document.getElementById('u_pregunta').required = false;
            document.getElementById('u_respuesta').required = false;
            document.getElementById('u_clave_ayuda').textContent = 'Deje en blanco para conservar la clave actual.';
            document.getElementById('usuarioTitulo').textContent = 'Modificar usuario';
        }
    });
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
