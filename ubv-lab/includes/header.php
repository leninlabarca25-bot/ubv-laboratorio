<?php
/**
 * includes/header.php
 * Layout institucional: franja superior + sub-barra de navegación.
 * Requiere: $db (Database), sesión iniciada.
 */
if (!isset($pageTitle)) {
    $pageTitle = 'Panel';
}
if (!isset($activePage)) {
    $activePage = '';
}

$color = isset($_SESSION['color_tema']) ? (string) $_SESSION['color_tema'] : COLOR_DEFECTO;
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
    $color = COLOR_DEFECTO;
}

$nombreUsuario = trim(
    (isset($_SESSION['nombre']) ? $_SESSION['nombre'] : '') . ' ' .
    (isset($_SESSION['apellido']) ? $_SESSION['apellido'] : '')
);
$rolUsuario = isset($_SESSION['nombre_rol']) ? (string) $_SESSION['nombre_rol'] : 'Usuario';

$navegacion = array(
    array('id' => 'index',         'href' => 'index.php',         'icono' => 'bi-clipboard2-check', 'texto' => 'Control de Prácticas'),
    array('id' => 'inventario',    'href' => 'inventario.php',    'icono' => 'bi-pc-display',       'texto' => 'Inventario de Equipos'),
    array('id' => 'academico',     'href' => 'academico.php',     'icono' => 'bi-journal-bookmark', 'texto' => 'Carga Académica'),
    array('id' => 'joins',         'href' => 'joins.php',         'icono' => 'bi-diagram-3',        'texto' => 'Cruces y Auditoría'),
    array('id' => 'usuarios',      'href' => 'usuarios.php',      'icono' => 'bi-people',           'texto' => 'Usuarios', 'solo_admin' => true),
    array('id' => 'configuracion', 'href' => 'configuracion.php', 'icono' => 'bi-sliders',          'texto' => 'Preferencias'),
);
?>
<!doctype html>
<html lang="es" style="--primary-color: <?php echo e($color); ?>;">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo e($pageTitle); ?> · UBV Laboratorio</title>
    <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=2.0" rel="stylesheet">
</head>
<body data-app="1">

<header class="masthead">
    <div class="masthead-brand">
        <span class="masthead-badge">UBV</span>
        <span>Laboratorio de Programación</span>
        <span class="masthead-sep">·</span>
        <span class="masthead-sub">PFG Informática</span>
    </div>
    <div class="masthead-user">
        <div class="masthead-id">
            <span class="masthead-name"><?php echo e($nombreUsuario); ?></span>
            <span class="masthead-role"><?php echo e($rolUsuario); ?></span>
        </div>
        <a href="logout.php" class="btn-masthead" title="Cerrar sesión">
            <i class="bi bi-box-arrow-right"></i><span>Salir</span>
        </a>
    </div>
</header>

<nav class="subnav" aria-label="Módulos del sistema">
    <?php foreach ($navegacion as $item): ?>
        <?php if (!empty($item['solo_admin']) && !es_admin()) { continue; } ?>
        <a class="subnav-link <?php echo $activePage === $item['id'] ? 'active' : ''; ?>"
           href="<?php echo e($item['href']); ?>">
            <i class="bi <?php echo e($item['icono']); ?>"></i>
            <span><?php echo e($item['texto']); ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<main class="page">
    <?php
    $tiposFlash = array(
        'success' => array('clase' => 'success', 'icono' => 'check-circle-fill'),
        'error'   => array('clase' => 'danger',  'icono' => 'exclamation-triangle-fill'),
        'warning' => array('clase' => 'warning', 'icono' => 'exclamation-circle-fill'),
        'info'    => array('clase' => 'info',    'icono' => 'info-circle-fill'),
    );
    foreach ($tiposFlash as $tipo => $datos) {
        $mensaje = flash_get($tipo);
        if ($mensaje !== null && $mensaje !== '') {
            echo '<div class="alert alert-' . $datos['clase'] . ' alert-dismissible fade show app-alert" role="alert">'
               . '<i class="bi bi-' . $datos['icono'] . ' me-1"></i>' . e($mensaje)
               . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>'
               . '</div>';
        }
    }
    ?>
