<?php
/**
 * login.php · Acceso por cédula o correo.
 */
require __DIR__ . '/includes/session.php';

if (is_logged()) {
    redirigir('index.php');
}

require __DIR__ . '/config/Database.php';
$db = new Database();

csrf_check();

$error      = '';
$loginValor = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $loginValor = trim((string) (isset($_POST['login']) ? $_POST['login'] : ''));
    $clave      = (string) (isset($_POST['clave']) ? $_POST['clave'] : '');

    if ($loginValor === '' || $clave === '') {
        $error = 'Ingrese su cédula o correo y su contraseña.';
    } elseif (strlen($loginValor) > 120 || strlen($clave) > 60) {
        $error = 'Los datos ingresados exceden la longitud permitida.';
    } else {
        try {
            $usuario = $db->queryOne(
                'SELECT u.id_usuario, u.cedula, u.nombre, u.apellido, u.clave_hash,
                        u.intentos_fallidos, u.bloqueado, r.nombre_rol, c.color_tema
                 FROM usuarios u
                 INNER JOIN roles r ON r.id_rol = u.id_rol
                 LEFT JOIN configuracion_usuario c ON c.id_usuario = u.id_usuario
                 WHERE LOWER(u.cedula) = LOWER(?) OR LOWER(u.correo) = LOWER(?)
                 LIMIT 1',
                array($loginValor, $loginValor),
                'mysql'
            );

            if (!$usuario) {
                $error = 'Credenciales inválidas.';
            } elseif (bool_val($usuario['bloqueado'])) {
                $error = 'Cuenta bloqueada. Use «Recuperar clave» para desbloquearla.';
            } elseif (!password_verify($clave, $usuario['clave_hash'])) {
                $nuevoIntento = (int) $usuario['intentos_fallidos'] + 1;

                $db->executeDual(
                    'UPDATE usuarios SET intentos_fallidos = ? WHERE id_usuario = ?',
                    array($nuevoIntento, (int) $usuario['id_usuario'])
                );

                if ($nuevoIntento >= 3) {
                    $db->executeDual(
                        'UPDATE usuarios SET bloqueado = TRUE WHERE id_usuario = ?',
                        array((int) $usuario['id_usuario'])
                    );
                    $error = 'Cuenta bloqueada tras 3 intentos fallidos. Use «Recuperar clave» para desbloquearla.';
                } else {
                    $restantes = 3 - $nuevoIntento;
                    $error = 'Credenciales inválidas. Le quedan ' . $restantes . ' intento(s).';
                }
            } else {
                $db->executeDual(
                    'UPDATE usuarios SET intentos_fallidos = 0, bloqueado = FALSE WHERE id_usuario = ?',
                    array((int) $usuario['id_usuario'])
                );

                session_regenerate_id(true);
                $_SESSION['usuario_id']    = (int) $usuario['id_usuario'];
                $_SESSION['cedula']        = $usuario['cedula'];
                $_SESSION['nombre']        = $usuario['nombre'];
                $_SESSION['apellido']      = $usuario['apellido'];
                $_SESSION['nombre_rol']    = $usuario['nombre_rol'];
                $color = (string) $usuario['color_tema'];
                $_SESSION['color_tema']    = preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : COLOR_DEFECTO;
                $_SESSION['last_activity'] = time();

                redirigir('index.php');
            }
        } catch (Throwable $e) {
            error_log('[login] ' . $e->getMessage());
            $error = 'No fue posible validar el acceso. Verifique que los servicios de base de datos estén activos.';
        }
    }
}

$aviso = '';
if (isset($_GET['registrado'])) {
    $aviso = 'Cuenta creada correctamente. Ya puede iniciar sesión.';
} elseif (isset($_GET['recuperado'])) {
    $aviso = 'Contraseña actualizada y cuenta desbloqueada. Inicie sesión.';
} elseif (isset($_GET['expirado'])) {
    $aviso = 'La sesión se cerró automáticamente por 2 minutos de inactividad.';
} elseif (isset($_GET['salir'])) {
    $aviso = 'Sesión cerrada correctamente.';
}
?>
<!doctype html>
<html lang="es" style="--primary-color: <?php echo e(COLOR_DEFECTO); ?>;">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Iniciar sesión · UBV Laboratorio</title>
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
        <h1 class="auth-title">Iniciar sesión</h1>
        <p class="auth-sub">Sistema de Control de Prácticas Académicas</p>

        <?php if ($aviso !== ''): ?>
            <div class="alert alert-info py-2">
                <i class="bi bi-info-circle-fill me-1"></i><?php echo e($aviso); ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger py-2">
                <i class="bi bi-exclamation-triangle-fill me-1"></i><?php echo e($error); ?>
            </div>
        <?php endif; ?>

        <form method="post" autocomplete="off" novalidate>
            <?php echo csrf_field(); ?>
            <div class="mb-3">
                <label class="form-label" for="login">Cédula o correo</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-person"></i></span>
                    <input type="text" class="form-control" id="login" name="login"
                           value="<?php echo e($loginValor); ?>"
                           placeholder="12345678 · correo@ubv.edu.ve"
                           maxlength="120" required autofocus>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="clave">Contraseña</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                    <input type="password" class="form-control" id="clave" name="clave"
                           placeholder="••••••" maxlength="60" required>
                    <button class="btn btn-outline-secondary" type="button"
                            data-toggle-pass="#clave" tabindex="-1" aria-label="Mostrar contraseña">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>
            <button type="submit" class="btn btn-primary w-100 py-2">
                <i class="bi bi-box-arrow-in-right me-1"></i> Entrar
            </button>
        </form>

        <div class="auth-links">
            <a href="registro.php"><i class="bi bi-person-plus me-1"></i>Crear cuenta</a>
            <a href="recuperar.php"><i class="bi bi-key me-1"></i>Recuperar clave</a>
        </div>

        <div class="auth-meta">
            <span>Bloqueo tras 3 intentos fallidos</span>
            <span>UBV Sede Zulia</span>
        </div>
    </div>
</div>

<script src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js?v=2.0"></script>
</body>
</html>
