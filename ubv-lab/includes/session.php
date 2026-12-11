<?php
/**
 * includes/session.php
 * ------------------------------------------------------------------
 * Sesión segura, control silencioso de inactividad (120 s), CSRF,
 * permisos por rol y utilidades compartidas por todo el sistema.
 * ------------------------------------------------------------------
 */

$tz = getenv('APP_TIMEZONE');
date_default_timezone_set($tz !== false && $tz !== '' ? $tz : 'America/Caracas');

$esHttps = (
    (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower(trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_PROTO'])[0])) === 'https')
);

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params(array(
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $esHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ));
    session_start();
}

/** Tiempo máximo de inactividad en segundos. */
define('SESSION_TIMEOUT', 120);

/** Color institucional por defecto. */
define('COLOR_DEFECTO', '#0b3d6b');

/* ------------------------------------------------------------------
 * Utilidades generales
 * ------------------------------------------------------------------ */

function e($valor)
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function redirigir($url)
{
    header('Location: ' . $url);
    exit;
}

function flash_set($tipo, $mensaje)
{
    if (!isset($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        $_SESSION['flash'] = array();
    }
    $_SESSION['flash'][$tipo] = $mensaje;
}

function flash_get($tipo)
{
    if (isset($_SESSION['flash'][$tipo])) {
        $mensaje = $_SESSION['flash'][$tipo];
        unset($_SESSION['flash'][$tipo]);
        return $mensaje;
    }
    return null;
}

function csrf_token()
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check()
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $enviado = isset($_POST['csrf']) ? (string) $_POST['csrf'] : '';
        if ($enviado === '' || !hash_equals(csrf_token(), $enviado)) {
            http_response_code(419);
            exit('La sesión expiró o el formulario no es válido. Recargue la página e intente de nuevo.');
        }
    }
}

/* ------------------------------------------------------------------
 * Sesión / autenticación
 * ------------------------------------------------------------------ */

function is_logged()
{
    return !empty($_SESSION['usuario_id']);
}

function segundos_restantes()
{
    if (!isset($_SESSION['last_activity'])) {
        return SESSION_TIMEOUT;
    }
    $restante = SESSION_TIMEOUT - (time() - (int) $_SESSION['last_activity']);
    return $restante > 0 ? $restante : 0;
}

function require_auth()
{
    if (!is_logged()) {
        redirigir('login.php');
    }

    if (isset($_SESSION['last_activity'])) {
        if ((time() - (int) $_SESSION['last_activity']) > SESSION_TIMEOUT) {
            cerrar_sesion_actual();
            redirigir('login.php?expirado=1');
        }
    }

    // Refresca la marca de actividad en cada petición autenticada.
    $_SESSION['last_activity'] = time();
}

function cerrar_sesion_actual()
{
    $_SESSION = array();
    if (ini_get('session.use_cookies')) {
        $parametros = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            isset($parametros['path']) ? $parametros['path'] : '/',
            isset($parametros['domain']) ? $parametros['domain'] : '',
            !empty($parametros['secure']),
            !empty($parametros['httponly'])
        );
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/* ------------------------------------------------------------------
 * Roles y permisos
 * ------------------------------------------------------------------ */

function rol_actual()
{
    return isset($_SESSION['nombre_rol']) ? (string) $_SESSION['nombre_rol'] : '';
}

function es_admin()
{
    return rol_actual() === 'Administrador';
}

function puede_gestionar_practicas()
{
    return in_array(rol_actual(), array('Administrador', 'Docente'), true);
}

function require_admin()
{
    require_auth();
    if (!es_admin()) {
        flash_set('error', 'Su rol no tiene permiso para administrar este módulo.');
        redirigir('index.php');
    }
}

/* ------------------------------------------------------------------
 * Motor de lectura para auditoría (solo módulo de JOINs)
 * ------------------------------------------------------------------ */

function engine_valido($engine)
{
    return $engine === 'pgsql' ? 'pgsql' : 'mysql';
}

function engine_label($engine)
{
    return $engine === 'pgsql' ? 'PostgreSQL' : 'MySQL';
}

/* ------------------------------------------------------------------
 * Normalización de valores
 * ------------------------------------------------------------------ */

function bool_val($valor)
{
    if (is_bool($valor)) {
        return $valor;
    }
    if ($valor === null) {
        return false;
    }
    $texto = strtolower((string) $valor);
    return in_array($texto, array('1', 't', 'true', 'y', 'yes', 'on', 'si', 'sí'), true);
}

function hora_corta($hora)
{
    if ($hora === null || $hora === '') {
        return '';
    }
    return substr((string) $hora, 0, 5);
}

function bloque_horario($inicio, $fin)
{
    return hora_corta($inicio) . ' – ' . hora_corta($fin);
}

/* ------------------------------------------------------------------
 * Consultas tolerantes a fallos (para vistas)
 * ------------------------------------------------------------------ */

function db_query($db, $sql, array $params = array(), $engine = null)
{
    try {
        return $db->query($sql, $params, $engine);
    } catch (Exception $e) {
        error_log('[DB query] ' . $e->getMessage());
        return array();
    }
}

function db_one($db, $sql, array $params = array(), $engine = null)
{
    try {
        return $db->queryOne($sql, $params, $engine);
    } catch (Exception $e) {
        error_log('[DB queryOne] ' . $e->getMessage());
        return false;
    }
}

function db_scalar($db, $sql, array $params = array(), $engine = null)
{
    try {
        return $db->scalar($sql, $params, $engine);
    } catch (Exception $e) {
        error_log('[DB scalar] ' . $e->getMessage());
        return null;
    }
}
