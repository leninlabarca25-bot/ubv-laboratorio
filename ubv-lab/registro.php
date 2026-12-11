<?php
/**
 * registro.php · Alta de responsables (usuarios) con pregunta de
 * seguridad y color inicial. Se replica en MySQL y PostgreSQL.
 */
require __DIR__ . '/includes/session.php';

if (is_logged()) {
    redirigir('index.php');
}

require __DIR__ . '/config/Database.php';
$db = new Database();

csrf_check();

$roles = db_query($db, 'SELECT id_rol, nombre_rol FROM roles ORDER BY id_rol', array(), 'mysql');

// El registro público no puede otorgar el rol Administrador:
// ese privilegio solo se asigna desde el módulo Usuarios.
$rolesPublicos = array();
$rolPorDefecto = '';
foreach ($roles as $rol) {
    if ($rol['nombre_rol'] === 'Administrador') {
        continue;
    }
    $rolesPublicos[] = $rol;
    if ($rol['nombre_rol'] === 'Estudiante') {
        $rolPorDefecto = $rol['id_rol'];
    }
}
$roles = $rolesPublicos;
if ($rolPorDefecto === '' && count($roles)) {
    $rolPorDefecto = $roles[0]['id_rol'];
}

$error = '';

$form = array(
    'cedula'   => '',
    'nombre'   => '',
    'apellido' => '',
    'correo'   => '',
    'telefono' => '',
    'id_rol'   => $rolPorDefecto,
    'pregunta' => '',
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $campo => $valor) {
        if (isset($_POST[$campo])) {
            $form[$campo] = trim((string) $_POST[$campo]);
        }
    }
    $clave     = (string) (isset($_POST['clave']) ? $_POST['clave'] : '');
    $clave2    = (string) (isset($_POST['clave2']) ? $_POST['clave2'] : '');
    $respuesta = trim((string) (isset($_POST['respuesta']) ? $_POST['respuesta'] : ''));
    $idRol     = (int) $form['id_rol'];

    $rolesValidos = array();
    foreach ($roles as $rol) {
        $rolesValidos[] = (int) $rol['id_rol'];
    }

    if ($form['cedula'] === '' || $form['nombre'] === '' || $form['apellido'] === '' || $form['correo'] === '' || $form['telefono'] === '') {
        $error = 'Complete todos los datos personales.';
    } elseif (!preg_match('/^[0-9]{6,10}$/', $form['cedula'])) {
        $error = 'La cédula debe contener entre 6 y 10 dígitos.';
    } elseif (!preg_match('/^[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s\'.-]{2,60}$/u', $form['nombre'])) {
        $error = 'El nombre contiene caracteres no permitidos.';
    } elseif (!preg_match('/^[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s\'.-]{2,60}$/u', $form['apellido'])) {
        $error = 'El apellido contiene caracteres no permitidos.';
    } elseif (!filter_var($form['correo'], FILTER_VALIDATE_EMAIL) || strlen($form['correo']) > 120) {
        $error = 'El correo electrónico no es válido.';
    } elseif (!preg_match('/^0[0-9]{3}-?[0-9]{7}$/', $form['telefono'])) {
        $error = 'El teléfono debe tener el formato 0414-0000000.';
    } elseif (!in_array($idRol, $rolesValidos, true)) {
        $error = 'Seleccione un rol válido.';
    } elseif (strlen($clave) < 6 || strlen($clave) > 60) {
        $error = 'La contraseña debe tener entre 6 y 60 caracteres.';
    } elseif ($clave !== $clave2) {
        $error = 'Las contraseñas no coinciden.';
    } elseif (strlen($form['pregunta']) < 6 || strlen($form['pregunta']) > 180 || $respuesta === '' || strlen($respuesta) > 120) {
        $error = 'Defina su pregunta y respuesta de seguridad.';
    } else {
        try {
            $duplicado = $db->queryOne(
                'SELECT id_usuario FROM usuarios WHERE LOWER(cedula) = LOWER(?) OR LOWER(correo) = LOWER(?) LIMIT 1',
                array($form['cedula'], $form['correo']),
                'mysql'
            );
            if ($duplicado) {
                $error = 'La cédula o el correo ya están registrados.';
            } else {
                $db->beginDual();
                try {
                    $db->runDual(
                        'INSERT INTO usuarios (cedula, nombre, apellido, correo, telefono, clave_hash, id_rol, intentos_fallidos, bloqueado)
                         VALUES (?, ?, ?, ?, ?, ?, ?, 0, FALSE)',
                        array(
                            $form['cedula'],
                            $form['nombre'],
                            $form['apellido'],
                            $form['correo'],
                            $form['telefono'],
                            password_hash($clave, PASSWORD_DEFAULT),
                            $idRol,
                        )
                    );
                    $nuevoId = $db->lastId();

                    $db->runDual(
                        'INSERT INTO preguntas_seguridad (id_usuario, pregunta, respuesta_hash) VALUES (?, ?, ?)',
                        array($nuevoId, $form['pregunta'], password_hash($respuesta, PASSWORD_DEFAULT))
                    );

                    $db->runDual(
                        'INSERT INTO configuracion_usuario (id_usuario, color_tema) VALUES (?, ?)',
                        array($nuevoId, COLOR_DEFECTO)
                    );

                    $db->commitDual();
                    redirigir('login.php?registrado=1');
                } catch (Throwable $e) {
                    $db->rollbackDual();
                    throw $e;
                }
            }
        } catch (Throwable $e) {
            error_log('[registro] ' . $e->getMessage());
            $mensaje = strtolower($e->getMessage());
            if (strpos($mensaje, 'duplicate') !== false || strpos($mensaje, 'unique') !== false || strpos($mensaje, 'llave duplicada') !== false) {
                $error = 'La cédula o el correo ya están registrados.';
            } else {
                $error = 'No fue posible crear la cuenta. Verifique que ambos motores estén activos.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="es" style="--primary-color: <?php echo e(COLOR_DEFECTO); ?>;">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Crear cuenta · UBV Laboratorio</title>
    <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=2.0" rel="stylesheet">
</head>
<body class="auth-body">

<div class="auth-card wide">
    <div class="auth-band">
        <span class="masthead-badge">UBV</span>
        <span>Laboratorio de Programación · PFG Informática</span>
    </div>

    <div class="auth-inner">
        <h1 class="auth-title">Crear cuenta</h1>
        <p class="auth-sub">Registro de responsables del laboratorio</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger py-2">
                <i class="bi bi-exclamation-triangle-fill me-1"></i><?php echo e($error); ?>
            </div>
        <?php endif; ?>

        <form method="post" autocomplete="off" novalidate>
            <?php echo csrf_field(); ?>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="cedula">Cédula</label>
                    <input type="text" class="form-control" id="cedula" name="cedula"
                           value="<?php echo e($form['cedula']); ?>"
                           data-rule="cedula" inputmode="numeric"
                           pattern="[0-9]{6,10}" minlength="6" maxlength="10"
                           title="De 6 a 10 dígitos, sin puntos ni guiones"
                           placeholder="12345678" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="telefono">Teléfono</label>
                    <input type="text" class="form-control" id="telefono" name="telefono"
                           value="<?php echo e($form['telefono']); ?>"
                           data-rule="telefono" inputmode="tel"
                           pattern="0[0-9]{3}-?[0-9]{7}" minlength="11" maxlength="12"
                           title="Formato 0414-0000000"
                           placeholder="0414-0000000" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="nombre">Nombre</label>
                    <input type="text" class="form-control" id="nombre" name="nombre"
                           value="<?php echo e($form['nombre']); ?>"
                           data-rule="nombre" pattern="[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s'.-]{2,60}"
                           minlength="2" maxlength="60" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="apellido">Apellido</label>
                    <input type="text" class="form-control" id="apellido" name="apellido"
                           value="<?php echo e($form['apellido']); ?>"
                           data-rule="nombre" pattern="[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s'.-]{2,60}"
                           minlength="2" maxlength="60" required>
                </div>
                <div class="col-md-7">
                    <label class="form-label" for="correo">Correo electrónico</label>
                    <input type="email" class="form-control" id="correo" name="correo"
                           value="<?php echo e($form['correo']); ?>"
                           data-rule="correo" maxlength="120"
                           placeholder="usuario@ubv.edu.ve" required>
                </div>
                <div class="col-md-5">
                    <label class="form-label" for="id_rol">Rol</label>
                    <select class="form-select" id="id_rol" name="id_rol" required>
                        <?php foreach ($roles as $rol): ?>
                            <option value="<?php echo (int) $rol['id_rol']; ?>"
                                <?php echo (int) $form['id_rol'] === (int) $rol['id_rol'] ? 'selected' : ''; ?>>
                                <?php echo e($rol['nombre_rol']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">El rol Administrador se asigna únicamente desde el módulo Usuarios.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="clave">Contraseña</label>
                    <input type="password" class="form-control" id="clave" name="clave"
                           data-rule="clave" minlength="6" maxlength="60"
                           placeholder="Entre 6 y 60 caracteres" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="clave2">Confirmar contraseña</label>
                    <input type="password" class="form-control" id="clave2" name="clave2"
                           data-rule="clave" minlength="6" maxlength="60"
                           placeholder="Repita la contraseña" required>
                </div>
                <div class="col-12"><hr class="my-1"></div>
                <div class="col-12">
                    <label class="form-label" for="pregunta">Pregunta de seguridad</label>
                    <input type="text" class="form-control" id="pregunta" name="pregunta"
                           value="<?php echo e($form['pregunta']); ?>"
                           list="preguntasSugeridas" minlength="6" maxlength="180"
                           placeholder="Escriba o seleccione una pregunta" required>
                    <datalist id="preguntasSugeridas">
                        <option value="¿Nombre de su primera mascota?"></option>
                        <option value="¿Ciudad donde nació?"></option>
                        <option value="¿Nombre de su mejor amigo de infancia?"></option>
                        <option value="¿Color favorito?"></option>
                    </datalist>
                </div>
                <div class="col-12">
                    <label class="form-label" for="respuesta">Respuesta de seguridad</label>
                    <input type="text" class="form-control" id="respuesta" name="respuesta"
                           maxlength="120" minlength="2"
                           placeholder="Respuesta secreta" required>
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-100 py-2 mt-4">
                <i class="bi bi-check-circle me-1"></i> Crear cuenta
            </button>
        </form>

        <div class="auth-links">
            <a href="login.php"><i class="bi bi-arrow-left me-1"></i>Volver al inicio de sesión</a>
            <a href="recuperar.php"><i class="bi bi-key me-1"></i>Recuperar clave</a>
        </div>
    </div>
</div>

<script src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js?v=2.0"></script>
</body>
</html>
