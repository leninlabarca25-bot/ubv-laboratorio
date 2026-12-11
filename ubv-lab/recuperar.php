<?php
/**
 * recuperar.php · Recuperación de clave mediante pregunta de
 * seguridad o código de verificación de 6 dígitos.
 * Al finalizar, la cuenta se desbloquea en ambos motores.
 */
require __DIR__ . '/includes/session.php';
require __DIR__ . '/includes/captcha.php';

if (is_logged()) {
    redirigir('index.php');
}

require __DIR__ . '/config/Database.php';
$db = new Database();

csrf_check();

function rec_limpiar()
{
    foreach (array('rec_id', 'rec_cedula', 'rec_nombre', 'rec_pregunta', 'rec_metodo', 'rec_code', 'rec_code_exp', 'rec_verified') as $clave) {
        unset($_SESSION[$clave]);
    }
    unset($_SESSION['captcha_recuperar']);
}

function rec_captcha_mensaje($resultado)
{
    if ($resultado === 'vacio') {
        return 'Escriba el código de verificación que aparece en la imagen.';
    }
    if ($resultado === 'invalido') {
        return 'El código de verificación no es correcto. Escriba el nuevo código que aparece en la imagen.';
    }
    if ($resultado === 'expirado') {
        return 'El código de verificación expiró. Escriba el nuevo código que aparece en la imagen.';
    }
    if ($resultado === 'bloqueado') {
        return 'Demasiados intentos fallidos. Espere unos minutos antes de volver a intentarlo.';
    }
    return 'No se pudo validar la verificación de seguridad. Recargue la página.';
}

$error  = '';
$accion = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string) (isset($_POST['accion']) ? $_POST['accion'] : '') : '';

if ($accion === 'cancelar') {
    rec_limpiar();
    $accion = '';
} elseif ($accion === 'cambiar_metodo') {
    unset($_SESSION['rec_metodo'], $_SESSION['rec_code'], $_SESSION['rec_code_exp']);
    unset($_SESSION['captcha_recuperar']);
    $accion = '';
}

/* Las acciones que consultan o validan datos exigen el captcha. */
$accionesProtegidas = array('buscar', 'verificar_pregunta', 'verificar_codigo');
if (in_array($accion, $accionesProtegidas, true)) {
    $resultadoCaptcha = captcha_validar(
        'recuperar',
        isset($_POST['captcha']) ? $_POST['captcha'] : ''
    );
    if ($resultadoCaptcha !== 'ok') {
        $error = rec_captcha_mensaje($resultadoCaptcha);
        $accion = '';
    }
}

if ($accion === 'buscar') {
    $cedula = trim((string) (isset($_POST['cedula']) ? $_POST['cedula'] : ''));
    if ($cedula === '' || !preg_match('/^[0-9]{6,10}$/', $cedula)) {
        $error = 'Ingrese una cédula válida (6 a 10 dígitos).';
    } else {
        try {
            $usuario = $db->queryOne(
                'SELECT u.id_usuario, u.cedula, u.nombre, u.apellido, p.pregunta
                 FROM usuarios u
                 LEFT JOIN preguntas_seguridad p ON p.id_usuario = u.id_usuario
                 WHERE LOWER(u.cedula) = LOWER(?)
                 LIMIT 1',
                array($cedula),
                'mysql'
            );
            if (!$usuario) {
                $error = 'No existe una cuenta asociada a esa cédula.';
            } else {
                rec_limpiar();
                $_SESSION['rec_id']       = (int) $usuario['id_usuario'];
                $_SESSION['rec_cedula']   = $usuario['cedula'];
                $_SESSION['rec_nombre']   = trim($usuario['nombre'] . ' ' . $usuario['apellido']);
                $_SESSION['rec_pregunta'] = $usuario['pregunta'] !== null ? $usuario['pregunta'] : '';
                $_SESSION['rec_metodo']   = '';
            }
        } catch (Throwable $e) {
            error_log('[recuperar:búsqueda] ' . $e->getMessage());
            $error = 'No fue posible consultar la cuenta. Verifique las conexiones.';
        }
    }
} elseif ($accion === 'metodo_pregunta') {
    if (empty($_SESSION['rec_id'])) {
        $error = 'La solicitud expiró. Ingrese su cédula nuevamente.';
    } elseif (empty($_SESSION['rec_pregunta'])) {
        $error = 'Esta cuenta no tiene pregunta de seguridad configurada. Use el código de verificación.';
    } else {
        $_SESSION['rec_metodo'] = 'pregunta';
    }
} elseif ($accion === 'metodo_codigo' || $accion === 'reenviar_codigo') {
    if (empty($_SESSION['rec_id'])) {
        $error = 'La solicitud expiró. Ingrese su cédula nuevamente.';
    } else {
        $_SESSION['rec_metodo']   = 'codigo';
        $_SESSION['rec_code']     = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $_SESSION['rec_code_exp'] = time() + 300;
    }
} elseif ($accion === 'verificar_pregunta') {
    $respuesta = trim((string) (isset($_POST['respuesta']) ? $_POST['respuesta'] : ''));
    if (empty($_SESSION['rec_id']) || empty($_SESSION['rec_pregunta'])) {
        $error = 'La solicitud expiró. Ingrese su cédula nuevamente.';
    } elseif ($respuesta === '' || strlen($respuesta) > 120) {
        $error = 'Escriba su respuesta de seguridad.';
    } else {
        $fila = db_one($db, 'SELECT respuesta_hash FROM preguntas_seguridad WHERE id_usuario = ? LIMIT 1', array((int) $_SESSION['rec_id']));
        if ($fila && password_verify($respuesta, $fila['respuesta_hash'])) {
            $_SESSION['rec_verified'] = true;
        } else {
            $error = 'La respuesta de seguridad no coincide.';
        }
    }
} elseif ($accion === 'verificar_codigo') {
    $codigo = trim((string) (isset($_POST['codigo']) ? $_POST['codigo'] : ''));
    if (empty($_SESSION['rec_code']) || empty($_SESSION['rec_code_exp'])) {
        $error = 'Solicite un código de verificación.';
    } elseif (time() > (int) $_SESSION['rec_code_exp']) {
        $error = 'El código expiró. Solicite uno nuevo.';
    } elseif (!preg_match('/^[0-9]{6}$/', $codigo) || !hash_equals((string) $_SESSION['rec_code'], $codigo)) {
        $error = 'El código de verificación no es correcto.';
    } else {
        $_SESSION['rec_verified'] = true;
    }
} elseif ($accion === 'reset') {
    $clave  = (string) (isset($_POST['clave']) ? $_POST['clave'] : '');
    $clave2 = (string) (isset($_POST['clave2']) ? $_POST['clave2'] : '');

    if (empty($_SESSION['rec_verified']) || empty($_SESSION['rec_id'])) {
        $error = 'Debe validar su identidad antes de cambiar la clave.';
    } elseif (strlen($clave) < 6 || strlen($clave) > 60) {
        $error = 'La nueva contraseña debe tener entre 6 y 60 caracteres.';
    } elseif ($clave !== $clave2) {
        $error = 'Las contraseñas no coinciden.';
    } else {
        try {
            $db->executeDual(
                'UPDATE usuarios SET clave_hash = ?, intentos_fallidos = 0, bloqueado = FALSE WHERE id_usuario = ?',
                array(password_hash($clave, PASSWORD_DEFAULT), (int) $_SESSION['rec_id'])
            );
            rec_limpiar();
            redirigir('login.php?recuperado=1');
        } catch (Throwable $e) {
            error_log('[recuperar:reset] ' . $e->getMessage());
            $error = 'No fue posible actualizar la clave. Verifique que ambos motores estén activos.';
        }
    }
}

$recId    = isset($_SESSION['rec_id']) ? (int) $_SESSION['rec_id'] : 0;
$metodo   = isset($_SESSION['rec_metodo']) ? (string) $_SESSION['rec_metodo'] : '';
$verified = !empty($_SESSION['rec_verified']);
$pregunta = isset($_SESSION['rec_pregunta']) ? (string) $_SESSION['rec_pregunta'] : '';
$nombre   = isset($_SESSION['rec_nombre']) ? (string) $_SESSION['rec_nombre'] : '';
$cedula   = isset($_SESSION['rec_cedula']) ? (string) $_SESSION['rec_cedula'] : '';
?>
<!doctype html>
<html lang="es" style="--primary-color: <?php echo e(COLOR_DEFECTO); ?>;">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recuperar clave · UBV Laboratorio</title>
    <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=2.0" rel="stylesheet">
</head>
<body class="auth-body">

<div class="auth-card">
    <div class="auth-band">
        <span class="masthead-badge">UBV</span>
        <span>Laboratorio de Programación · PFG Informática</span>
    </div>

    <div class="auth-inner">
        <h1 class="auth-title">Recuperar clave</h1>
        <p class="auth-sub">Verificación de identidad y desbloqueo de cuenta</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger py-2">
                <i class="bi bi-exclamation-triangle-fill me-1"></i><?php echo e($error); ?>
            </div>
        <?php endif; ?>

        <?php if (!$verified && $recId === 0): ?>
            <form method="post" autocomplete="off" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="accion" value="buscar">
                <label class="form-label" for="cedula">Cédula registrada</label>
                <div class="input-group mb-3">
                    <span class="input-group-text"><i class="bi bi-person-vcard"></i></span>
                    <input type="text" class="form-control" id="cedula" name="cedula"
                           data-rule="cedula" inputmode="numeric"
                           pattern="[0-9]{6,10}" minlength="6" maxlength="10"
                           placeholder="12345678" required autofocus>
                </div>
                <?php echo captcha_html('recuperar'); ?>
                <button type="submit" class="btn btn-primary w-100 py-2">
                    <i class="bi bi-search me-1"></i> Buscar cuenta
                </button>
            </form>

        <?php elseif (!$verified && $metodo === ''): ?>
            <div class="mb-3">
                <div class="form-label">Cuenta localizada</div>
                <div class="border rounded-1 p-2" style="border-color: var(--border) !important;">
                    <span class="cell-main d-block"><?php echo e($nombre); ?></span>
                    <span class="cell-sub">C.I. <?php echo e($cedula); ?></span>
                </div>
            </div>

            <form method="post" class="mb-2">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="accion" value="metodo_pregunta">
                <button type="submit" class="btn btn-outline-primary w-100 py-2" <?php echo $pregunta === '' ? 'disabled' : ''; ?>>
                    <i class="bi bi-question-circle me-1"></i> Pregunta de seguridad
                </button>
            </form>

            <form method="post" class="mb-3">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="accion" value="metodo_codigo">
                <button type="submit" class="btn btn-outline-primary w-100 py-2">
                    <i class="bi bi-phone me-1"></i> Código al celular o correo
                </button>
            </form>

            <form method="post">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="accion" value="cancelar">
                <button type="submit" class="btn btn-link btn-sm w-100 text-muted">Cancelar</button>
            </form>

        <?php elseif (!$verified && $metodo === 'pregunta'): ?>
            <label class="form-label">Pregunta de seguridad</label>
            <p class="fw-semibold mb-3" style="font-size: .85rem;"><?php echo e($pregunta); ?></p>
            <form method="post">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="accion" value="verificar_pregunta">
                <label class="form-label" for="respuesta">Respuesta</label>
                <input type="text" class="form-control mb-3" id="respuesta" name="respuesta"
                       maxlength="120" required autofocus>
                <?php echo captcha_html('recuperar'); ?>
                <button type="submit" class="btn btn-primary w-100 py-2">
                    <i class="bi bi-check2-circle me-1"></i> Validar respuesta
                </button>
            </form>
            <form method="post" class="mt-2">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="accion" value="cambiar_metodo">
                <button type="submit" class="btn btn-link btn-sm w-100 text-muted">Elegir otro método</button>
            </form>

        <?php elseif (!$verified && $metodo === 'codigo'): ?>
            <div class="alert alert-info py-2">
                <i class="bi bi-shield-lock me-1"></i>
                Código generado (demostración):
                <strong class="ms-1" style="letter-spacing: 2px;"><?php echo e(isset($_SESSION['rec_code']) ? $_SESSION['rec_code'] : ''); ?></strong>
            </div>
            <form method="post">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="accion" value="verificar_codigo">
                <label class="form-label" for="codigo">Código de 6 dígitos</label>
                <input type="text" class="form-control mb-3" id="codigo" name="codigo"
                       data-rule="cedula" inputmode="numeric" maxlength="6"
                       pattern="[0-9]{6}" minlength="6" placeholder="000000" required autofocus>
                <?php echo captcha_html('recuperar'); ?>
                <button type="submit" class="btn btn-primary w-100 py-2">
                    <i class="bi bi-check2-circle me-1"></i> Validar código
                </button>
            </form>
            <div class="d-flex gap-2 mt-2">
                <form method="post" class="flex-fill">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="accion" value="reenviar_codigo">
                    <button type="submit" class="btn btn-outline-secondary btn-sm w-100">Reenviar código</button>
                </form>
                <form method="post" class="flex-fill">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="accion" value="cambiar_metodo">
                    <button type="submit" class="btn btn-link btn-sm w-100 text-muted">Otro método</button>
                </form>
            </div>

        <?php elseif ($verified): ?>
            <div class="alert alert-success py-2">
                <i class="bi bi-check-circle-fill me-1"></i>
                Identidad validada. Defina la nueva clave de <strong><?php echo e($nombre); ?></strong>.
            </div>
            <form method="post">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="accion" value="reset">
                <label class="form-label" for="clave">Nueva contraseña</label>
                <input type="password" class="form-control mb-3" id="clave" name="clave"
                       data-rule="clave" minlength="6" maxlength="60"
                       placeholder="Entre 6 y 60 caracteres" required>
                <label class="form-label" for="clave2">Confirmar contraseña</label>
                <input type="password" class="form-control mb-3" id="clave2" name="clave2"
                       data-rule="clave" minlength="6" maxlength="60"
                       placeholder="Repita la contraseña" required>
                <button type="submit" class="btn btn-primary w-100 py-2">
                    <i class="bi bi-save me-1"></i> Actualizar y desbloquear
                </button>
            </form>
        <?php endif; ?>

        <div class="auth-links">
            <a href="login.php"><i class="bi bi-arrow-left me-1"></i>Volver al inicio de sesión</a>
            <a href="registro.php"><i class="bi bi-person-plus me-1"></i>Crear cuenta</a>
        </div>
    </div>
</div>

<script src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js?v=2.0"></script>
<script>
(function () {
    var boton = document.getElementById('captchaRefresh');
    if (!boton) {
        return;
    }
    boton.addEventListener('click', function () {
        var imagen = document.getElementById('captchaImg');
        var campo = document.getElementById('captcha');
        if (imagen) {
            imagen.src = 'captcha.php?c=recuperar&renovar=1&t=' + Date.now();
        }
        if (campo) {
            campo.value = '';
            campo.focus();
        }
    });
})();
</script>
</body>
</html>
