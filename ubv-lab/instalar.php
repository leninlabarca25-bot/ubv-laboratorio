<?php
/**
 * instalar.php · Instalador visual de un clic.
 * Crea/recrea las 10 tablas y los datos iniciales en MySQL y PostgreSQL.
 *
 * Seguridad en producción (Render / nube):
 *   - Si existe INSTALL_TOKEN, exige ese token para acceder y reinstalar.
 *   - En la nube sin INSTALL_TOKEN, bloquea el acceso (HTTP 403) para evitar
 *     que terceros borren las bases de datos.
 *   - En entorno local (XAMPP sin INSTALL_TOKEN), mantiene el flujo clásico.
 */
require __DIR__ . '/includes/session.php';
require __DIR__ . '/config/Database.php';
require __DIR__ . '/includes/db_tools.php';

$cfg = Database::credenciales();
$esNube = Database::esEntornoNube();
$tokenConfig = getenv('INSTALL_TOKEN');
$tokenConfig = ($tokenConfig !== false) ? trim((string) $tokenConfig) : '';

function inst_e($valor)
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

/* ------------------------------------------------------------------
 * Control de acceso en entornos en nube
 * ------------------------------------------------------------------ */
if ($esNube && $tokenConfig === '') {
    http_response_code(403);
    ?>
    <!doctype html>
    <html lang="es" style="--primary-color: #0b3d6b;">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Instalador protegido · UBV Laboratorio</title>
        <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
        <link href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
        <link href="assets/css/style.css?v=2.0" rel="stylesheet">
    </head>
    <body class="auth-body">
        <div class="auth-card">
            <div class="auth-band">
                <span class="masthead-badge">UBV</span>
                <span>Instalador deshabilitado en producción</span>
            </div>
            <div class="auth-inner">
                <h1 class="auth-title">Acceso restringido</h1>
                <p class="auth-sub">Por seguridad, <code>instalar.php</code> está bloqueado cuando <code>INSTALL_TOKEN</code> no está configurado.</p>
                <div class="alert alert-info py-2" style="font-size: .78rem;">
                    <i class="bi bi-shield-lock me-1"></i>
                    Las bases de datos se inicializan automáticamente al arrancar el servicio. Si necesita reinstalarlas manualmente, defina la variable <strong>INSTALL_TOKEN</strong> en el panel de Render.
                </div>
                <a href="login.php" class="btn btn-primary w-100 py-2">
                    <i class="bi bi-arrow-left me-1"></i>Ir al inicio de sesión
                </a>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

csrf_check();

$requiereToken = ($tokenConfig !== '');
$autorizado = !$requiereToken || (!empty($_SESSION['instalar_autorizado']) && hash_equals($tokenConfig, (string) $_SESSION['instalar_autorizado']));
$errorToken = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['validar_token']) && $requiereToken) {
    $enviado = trim((string) (isset($_POST['token']) ? $_POST['token'] : ''));
    if ($enviado !== '' && hash_equals($tokenConfig, $enviado)) {
        $_SESSION['instalar_autorizado'] = $tokenConfig;
        $autorizado = true;
    } else {
        $errorToken = 'El token de instalación no es válido.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['salir_instalador'])) {
    unset($_SESSION['instalar_autorizado']);
    redirigir('login.php');
}

/* ------------------------------------------------------------------
 * Pantalla de autorización por token (si aplica)
 * ------------------------------------------------------------------ */
if (!$autorizado) {
    ?>
    <!doctype html>
    <html lang="es" style="--primary-color: #0b3d6b;">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Autorización del instalador · UBV Laboratorio</title>
        <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
        <link href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
        <link href="assets/css/style.css?v=2.0" rel="stylesheet">
    </head>
    <body class="auth-body">
        <div class="auth-card">
            <div class="auth-band">
                <span class="masthead-badge">UBV</span>
                <span>Instalador protegido · PFG Informática</span>
            </div>
            <div class="auth-inner">
                <h1 class="auth-title">Verificar token de instalación</h1>
                <p class="auth-sub">Ingrese el valor de <code>INSTALL_TOKEN</code> configurado en Render para administrar las bases de datos.</p>

                <?php if ($errorToken !== ''): ?>
                    <div class="alert alert-danger py-2">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i><?php echo inst_e($errorToken); ?>
                    </div>
                <?php endif; ?>

                <form method="post" autocomplete="off">
                    <?php echo csrf_field(); ?>
                    <div class="mb-3">
                        <label class="form-label" for="token">Token de instalación</label>
                        <input type="password" class="form-control" id="token" name="token" required autofocus>
                    </div>
                    <button type="submit" name="validar_token" value="1" class="btn btn-primary w-100 py-2">
                        <i class="bi bi-shield-check me-1"></i>Continuar
                    </button>
                </form>

                <div class="auth-links">
                    <a href="login.php"><i class="bi bi-arrow-left me-1"></i>Volver al inicio de sesión</a>
                    <span class="text-muted">PHP <?php echo inst_e(PHP_VERSION); ?></span>
                </div>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

/* ------------------------------------------------------------------
 * Diagnóstico previo (compatible con BD gestionadas y locales)
 * ------------------------------------------------------------------ */
$diag = array(
    'mysql' => array('ok' => false, 'detalle' => ''),
    'pgsql' => array('ok' => false, 'detalle' => ''),
);

if (!extension_loaded('pdo_mysql')) {
    $diag['mysql']['detalle'] = 'La extensión pdo_mysql no está habilitada en PHP.';
} else {
    try {
        $pdo = Database::crearPdoMysql(true, 6, $cfg['mysql']);
        $tablas = dbtools_contar_tablas_mysql($pdo, $cfg['mysql']['dbname']);
        $diag['mysql']['ok'] = true;
        $diag['mysql']['detalle'] = $tablas > 0
            ? 'Servidor disponible · ' . $tablas . ' tabla(s) actual(es) (se recrearán).'
            : 'Servidor disponible · base lista para crear las 10 tablas.';
    } catch (Throwable $eDirecto) {
        try {
            $pdo = Database::crearPdoMysql(false, 6, $cfg['mysql']);
            $diag['mysql']['ok'] = true;
            $diag['mysql']['detalle'] = 'Servidor disponible · la base se creará al instalar.';
        } catch (Throwable $e) {
            $diag['mysql']['detalle'] = $eDirecto->getMessage();
        }
    }
}

if (!extension_loaded('pdo_pgsql')) {
    $diag['pgsql']['detalle'] = 'La extensión pdo_pgsql no está habilitada en PHP.';
} else {
    try {
        $pdo = Database::crearPdoPgsql(null, 6, $cfg['pgsql']);
        $tablas = dbtools_contar_tablas_pgsql($pdo);
        $diag['pgsql']['ok'] = true;
        $diag['pgsql']['detalle'] = $tablas > 0
            ? 'Servidor disponible · ' . $tablas . ' tabla(s) actual(es) (se recrearán).'
            : 'Servidor disponible · base lista para crear las 10 tablas.';
    } catch (Throwable $eDirecto) {
        try {
            $pdo = Database::crearPdoPgsql('postgres', 6, $cfg['pgsql']);
            $diag['pgsql']['ok'] = true;
            $diag['pgsql']['detalle'] = 'Servidor disponible · la base se creará al instalar.';
        } catch (Throwable $e) {
            $diag['pgsql']['detalle'] = $eDirecto->getMessage();
        }
    }
}

/* ------------------------------------------------------------------
 * Instalación / Reinstalación
 * ------------------------------------------------------------------ */
$resultados = array();
$instalado = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['instalar'])) {
    /* -------------------- MySQL -------------------- */
    try {
        if (!extension_loaded('pdo_mysql')) {
            throw new RuntimeException('La extensión pdo_mysql no está habilitada en PHP.');
        }
        $pdo = dbtools_asegurar_y_conectar_mysql($cfg['mysql'], 10);
        $total = dbtools_ejecutar_script($pdo, __DIR__ . '/database/mysql.sql', false);
        $tablas = dbtools_contar_tablas_mysql($pdo, $cfg['mysql']['dbname']);
        $resultados['mysql'] = array('ok' => true, 'mensaje' => $total . ' sentencias ejecutadas · ' . $tablas . ' tablas creadas.');
    } catch (Throwable $e) {
        $resultados['mysql'] = array('ok' => false, 'mensaje' => $e->getMessage());
    }

    /* -------------------- PostgreSQL -------------------- */
    try {
        if (!extension_loaded('pdo_pgsql')) {
            throw new RuntimeException('La extensión pdo_pgsql no está habilitada en PHP.');
        }
        $pdo = dbtools_asegurar_y_conectar_pgsql($cfg['pgsql'], 10);
        $total = dbtools_ejecutar_script($pdo, __DIR__ . '/database/postgresql.sql', false);
        $tablas = dbtools_contar_tablas_pgsql($pdo);
        $resultados['pgsql'] = array('ok' => true, 'mensaje' => $total . ' sentencias ejecutadas · ' . $tablas . ' tablas creadas.');
    } catch (Throwable $e) {
        $resultados['pgsql'] = array('ok' => false, 'mensaje' => $e->getMessage());
    }

    $instalado = isset($resultados['mysql'], $resultados['pgsql'])
        && $resultados['mysql']['ok'] && $resultados['pgsql']['ok'];
}

$modoMysqlEtiqueta = $cfg['mysql']['mode'] === 'embedded'
    ? 'MariaDB embebido (sincronizado)'
    : ($cfg['mysql']['mode'] === 'external' ? 'MySQL externo' : 'MySQL local');
?>
<!doctype html>
<html lang="es" style="--primary-color: #0b3d6b;">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Instalador · UBV Laboratorio</title>
    <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=2.0" rel="stylesheet">
</head>
<body class="auth-body">
    <div class="auth-card" style="max-width: 880px;">
        <div class="auth-band">
            <span class="masthead-badge">UBV</span>
            <span>Instalación de bases de datos · PFG Informática</span>
        </div>

        <div class="auth-inner">
            <h1 class="auth-title">Instalador del sistema</h1>
            <p class="auth-sub">Control de Prácticas Académicas e Inventario · UBV Zulia</p>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <div class="panel h-100">
                        <div class="panel-head py-2">
                            <h2 class="panel-title"><i class="bi bi-database"></i>MySQL</h2>
                            <span class="tag <?php echo $diag['mysql']['ok'] ? 'tag-ok' : 'tag-danger'; ?>">
                                <?php echo $diag['mysql']['ok'] ? 'Servidor disponible' : 'Requiere atención'; ?>
                            </span>
                        </div>
                        <div class="panel-body py-2" style="font-size: .76rem;">
                            <div class="text-muted mb-1">
                                <?php echo inst_e($cfg['mysql']['host'] . ':' . $cfg['mysql']['port'] . ' · ' . $cfg['mysql']['dbname'] . ' · ' . $modoMysqlEtiqueta); ?>
                            </div>
                            <div><?php echo inst_e($diag['mysql']['detalle']); ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="panel h-100">
                        <div class="panel-head py-2">
                            <h2 class="panel-title"><i class="bi bi-database"></i>PostgreSQL</h2>
                            <span class="tag <?php echo $diag['pgsql']['ok'] ? 'tag-ok' : 'tag-danger'; ?>">
                                <?php echo $diag['pgsql']['ok'] ? 'Servidor disponible' : 'Requiere atención'; ?>
                            </span>
                        </div>
                        <div class="panel-body py-2" style="font-size: .76rem;">
                            <div class="text-muted mb-1">
                                <?php echo inst_e($cfg['pgsql']['host'] . ':' . $cfg['pgsql']['port'] . ' · ' . $cfg['pgsql']['dbname'] . ($cfg['pgsql']['sslmode'] !== '' ? ' · SSL ' . $cfg['pgsql']['sslmode'] : '')); ?>
                            </div>
                            <div><?php echo inst_e($diag['pgsql']['detalle']); ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (count($resultados)): ?>
                <?php foreach ($resultados as $motor => $resultado): ?>
                    <div class="alert alert-<?php echo $resultado['ok'] ? 'success' : 'danger'; ?> py-2" style="font-size: .78rem;">
                        <strong><?php echo $motor === 'mysql' ? 'MySQL' : 'PostgreSQL'; ?>:</strong>
                        <?php echo inst_e($resultado['mensaje']); ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if ($instalado): ?>
                <div class="alert alert-success" style="font-size: .78rem;">
                    <i class="bi bi-check-circle-fill me-1"></i>
                    Instalación completa en ambos motores. Usuarios creados:
                    <br>Administrador <strong>31249847</strong> · clave <strong>lenin654321</strong>
                    <br>Docente <strong>8855669932</strong> · clave <strong>12345678999</strong>
                    <br>Estudiantes <strong>33333333 / 44444444</strong> · clave <strong>123456</strong>
                </div>
                <a href="login.php" class="btn btn-primary w-100 py-2 mb-3">
                    <i class="bi bi-box-arrow-in-right me-1"></i>Ir al inicio de sesión
                </a>
            <?php endif; ?>

            <form method="post" onsubmit="return confirm('Se recrearán las 10 tablas y los usuarios iniciales en ambos motores. ¿Continuar?');">
                <?php echo csrf_field(); ?>
                <button type="submit" name="instalar" value="1" class="btn btn-primary w-100 py-2">
                    <i class="bi bi-cloud-arrow-down-fill me-1"></i>Instalar / Reinstalar bases de datos
                </button>
            </form>

            <div class="alert alert-warning py-2 mt-3 mb-0" style="font-size: .74rem;">
                <i class="bi bi-exclamation-triangle-fill me-1"></i>
                Este proceso elimina y recrea las 10 tablas en <strong><?php echo inst_e($cfg['mysql']['dbname']); ?></strong> (MySQL) y <strong><?php echo inst_e($cfg['pgsql']['dbname']); ?></strong> (PostgreSQL).
            </div>

            <div class="auth-links">
                <a href="login.php"><i class="bi bi-arrow-left me-1"></i>Volver al inicio de sesión</a>
                <?php if ($requiereToken): ?>
                    <form method="post" class="d-inline">
                        <?php echo csrf_field(); ?>
                        <button type="submit" name="salir_instalador" value="1" class="btn btn-link btn-sm p-0 text-muted">
                            Bloquear instalador
                        </button>
                    </form>
                <?php endif; ?>
                <span class="text-muted">PHP <?php echo inst_e(PHP_VERSION); ?></span>
            </div>

            <div class="auth-meta">
                <span>10 tablas normalizadas</span>
                <span>Escritura dual MySQL + PostgreSQL</span>
            </div>
        </div>
    </div>

    <script src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
</body>
</html>
