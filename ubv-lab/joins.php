<?php
/**
 * joins.php · Cruces y Auditoría
 * Reportes tabulares con INNER, LEFT, RIGHT y CROSS JOIN.
 * La consulta SQL permanece oculta y el conmutador de motor de
 * lectura vive dentro de ese panel.
 */
require __DIR__ . '/includes/session.php';
require_auth();
require __DIR__ . '/config/Database.php';

$db = new Database();
csrf_check();

$engineSolicitado = engine_valido(isset($_GET['engine']) ? (string) $_GET['engine'] : 'mysql');
$mysqlDisponible  = $db->disponible('mysql');
$pgsqlDisponible  = $db->disponible('pgsql');

function join_estado_tag($estado)
{
    $mapa = array(
        'Operativo'        => 'tag-ok',
        'En mantenimiento' => 'tag-warn',
        'Desincorporado'   => 'tag-danger',
    );
    return isset($mapa[$estado]) ? $mapa[$estado] : 'tag-muted';
}

function join_celda($valor, $tipo)
{
    if ($valor === null || $valor === '') {
        return '<span class="tag tag-null">NULL</span>';
    }
    if ($tipo === 'hora') {
        return e(hora_corta($valor));
    }
    if ($tipo === 'num') {
        return '<span class="num">' . e($valor) . '</span>';
    }
    if ($tipo === 'categoria') {
        return '<span class="tag tag-info">' . e($valor) . '</span>';
    }
    if ($tipo === 'estado') {
        return '<span class="tag ' . join_estado_tag($valor) . '">' . e($valor) . '</span>';
    }
    return e($valor);
}

$vistas = array(
    'inner' => array(
        'titulo' => 'INNER JOIN',
        'nota'   => 'Prácticas asignadas con detalle completo del responsable, estación, unidad curricular, sección y bloque horario.',
        'sql'    => "SELECT r.id_reserva, u.cedula, u.nombre AS responsable, u.apellido,\n"
                  . "       c.nombre_categoria AS categoria,\n"
                  . "       e.codigo_inventario, e.nombre_equipo,\n"
                  . "       m.nombre_materia, s.codigo_seccion, s.turno,\n"
                  . "       d.nombre_dia, r.hora_inicio, r.hora_fin\n"
                  . "FROM reservas_laboratorio r\n"
                  . "INNER JOIN usuarios u ON u.id_usuario = r.id_usuario\n"
                  . "INNER JOIN equipos e ON e.id_equipo = r.id_equipo\n"
                  . "INNER JOIN materias m ON m.id_materia = r.id_materia\n"
                  . "INNER JOIN secciones s ON s.id_seccion = r.id_seccion\n"
                  . "INNER JOIN dias_semana d ON d.id_dia = r.id_dia\n"
                  . "LEFT JOIN categorias_equipo c ON c.id_categoria = e.id_categoria\n"
                  . "ORDER BY d.id_dia, r.hora_inicio",
        'columnas' => array(
            'id_reserva'        => array('ID', 'num'),
            'cedula'            => array('Cédula', 'texto'),
            'responsable'       => array('Nombre', 'texto'),
            'apellido'          => array('Apellido', 'texto'),
            'categoria'         => array('Categoría', 'categoria'),
            'codigo_inventario' => array('Código', 'texto'),
            'nombre_equipo'     => array('Estación / Recurso', 'texto'),
            'nombre_materia'    => array('Unidad curricular', 'texto'),
            'codigo_seccion'    => array('Sección', 'texto'),
            'turno'             => array('Turno', 'texto'),
            'nombre_dia'        => array('Día', 'texto'),
            'hora_inicio'       => array('Inicio', 'hora'),
            'hora_fin'          => array('Fin', 'hora'),
        ),
    ),
    'left' => array(
        'titulo' => 'LEFT JOIN',
        'nota'   => 'Padrón completo de usuarios: responsables con prácticas registradas y responsables sin ninguna práctica.',
        'sql'    => "SELECT u.cedula, u.nombre AS responsable, u.apellido,\n"
                  . "       rl.nombre_rol AS rol,\n"
                  . "       COUNT(r.id_reserva) AS total_practicas,\n"
                  . "       COUNT(DISTINCT r.id_materia) AS total_materias\n"
                  . "FROM usuarios u\n"
                  . "INNER JOIN roles rl ON rl.id_rol = u.id_rol\n"
                  . "LEFT JOIN reservas_laboratorio r ON r.id_usuario = u.id_usuario\n"
                  . "GROUP BY u.cedula, u.nombre, u.apellido, rl.nombre_rol\n"
                  . "ORDER BY total_practicas DESC, u.apellido",
        'columnas' => array(
            'cedula'           => array('Cédula', 'texto'),
            'responsable'      => array('Nombre', 'texto'),
            'apellido'         => array('Apellido', 'texto'),
            'rol'              => array('Rol', 'texto'),
            'total_practicas'  => array('Prácticas', 'num'),
            'total_materias'   => array('Unidades curriculares', 'num'),
        ),
    ),
    'right' => array(
        'titulo' => 'RIGHT JOIN',
        'nota'   => 'Cobertura del inventario: equipos con prácticas asignadas y equipos que aún no tienen ninguna práctica.',
        'sql'    => "SELECT e.codigo_inventario, e.nombre_equipo, e.estado,\n"
                  . "       c.nombre_categoria AS categoria,\n"
                  . "       r.id_reserva, d.nombre_dia, r.hora_inicio, r.hora_fin\n"
                  . "FROM reservas_laboratorio r\n"
                  . "RIGHT JOIN equipos e ON e.id_equipo = r.id_equipo\n"
                  . "LEFT JOIN categorias_equipo c ON c.id_categoria = e.id_categoria\n"
                  . "LEFT JOIN dias_semana d ON d.id_dia = r.id_dia\n"
                  . "ORDER BY e.codigo_inventario, d.id_dia, r.hora_inicio",
        'columnas' => array(
            'codigo_inventario' => array('Código', 'texto'),
            'nombre_equipo'     => array('Equipo', 'texto'),
            'categoria'         => array('Categoría', 'categoria'),
            'estado'            => array('Estado técnico', 'estado'),
            'id_reserva'        => array('Práctica', 'num'),
            'nombre_dia'        => array('Día', 'texto'),
            'hora_inicio'       => array('Inicio', 'hora'),
            'hora_fin'          => array('Fin', 'hora'),
        ),
    ),
    'cross' => array(
        'titulo' => 'CROSS JOIN',
        'nota'   => 'Malla horaria: todas las secciones por todos los días de la semana, con el número de prácticas de cada celda.',
        'sql'    => "SELECT s.codigo_seccion, s.turno, d.nombre_dia,\n"
                  . "       (SELECT COUNT(*) FROM reservas_laboratorio r\n"
                  . "        WHERE r.id_seccion = s.id_seccion AND r.id_dia = d.id_dia) AS total_practicas\n"
                  . "FROM secciones s\n"
                  . "CROSS JOIN dias_semana d\n"
                  . "ORDER BY s.id_seccion, d.id_dia",
        'columnas' => array(
            'codigo_seccion'  => array('Sección', 'texto'),
            'turno'           => array('Turno', 'texto'),
            'nombre_dia'      => array('Día', 'texto'),
            'total_practicas' => array('Prácticas', 'num'),
        ),
    ),
);

$activa = isset($_GET['join']) ? (string) $_GET['join'] : 'inner';
if (!isset($vistas[$activa])) {
    $activa = 'inner';
}

$resultados = array();
foreach ($vistas as $clave => $vista) {
    $resultados[$clave] = db_query($db, $vista['sql'], array(), $engineSolicitado);
}

$vw = $vistas[$activa];
$filas = $resultados[$activa];

$pageTitle  = 'Cruces y Auditoría';
$activePage = 'joins';
require __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <div>
        <h1 class="page-title">Cruces y Auditoría</h1>
        <p class="page-meta">Reportes relacionales del registro de prácticas, el padrón y el inventario.</p>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <h2 class="panel-title"><i class="bi bi-diagram-3"></i>Consultas relacionales</h2>
        <span class="panel-note">INNER · LEFT · RIGHT · CROSS</span>
    </div>

    <ul class="nav erp-tabs" role="tablist">
        <?php foreach ($vistas as $clave => $vista): ?>
            <li class="nav-item" role="presentation">
                <a class="nav-link <?php echo $activa === $clave ? 'active' : ''; ?>"
                   href="joins.php?join=<?php echo e($clave); ?>&amp;engine=<?php echo e($engineSolicitado); ?>"
                   role="tab">
                    <?php echo e($vista['titulo']); ?>
                    <span class="count-badge ms-1"><?php echo count($resultados[$clave]); ?></span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <div class="panel-body pb-0">
        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">
            <p class="mb-0" style="font-size: .78rem; color: var(--muted); max-width: 900px;">
                <?php echo e($vw['nota']); ?>
            </p>
            <button class="sql-toggle" type="button" data-bs-toggle="collapse"
                    data-bs-target="#sqlPanel" aria-expanded="false" aria-controls="sqlPanel">
                <i class="bi bi-code-slash me-1"></i>Ver SQL
            </button>
        </div>
    </div>

    <div class="collapse" id="sqlPanel">
        <div class="sql-panel">
            <div class="sql-toolbar">
                <span class="form-label mb-0">Consulta ejecutada · <?php echo e($vw['titulo']); ?></span>
                <form method="get" class="d-flex align-items-center gap-2">
                    <input type="hidden" name="join" value="<?php echo e($activa); ?>">
                    <label class="form-label mb-0" for="engine">Motor de lectura</label>
                    <select class="form-select form-select-sm" id="engine" name="engine" style="width: auto;">
                        <option value="mysql" <?php echo $engineSolicitado === 'mysql' ? 'selected' : ''; ?>>
                            MySQL<?php echo $mysqlDisponible ? '' : ' (no disponible)'; ?>
                        </option>
                        <option value="pgsql" <?php echo $engineSolicitado === 'pgsql' ? 'selected' : ''; ?>>
                            PostgreSQL<?php echo $pgsqlDisponible ? '' : ' (no disponible)'; ?>
                        </option>
                    </select>
                    <button type="submit" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-arrow-repeat me-1"></i>Aplicar
                    </button>
                </form>
            </div>
            <?php if ($engineSolicitado === 'pgsql' && !$pgsqlDisponible): ?>
                <div class="alert alert-warning py-1 px-2 mb-2" style="font-size: .72rem;">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i>
                    PostgreSQL no está disponible; los resultados se obtuvieron de MySQL.
                </div>
            <?php elseif ($engineSolicitado === 'mysql' && !$mysqlDisponible): ?>
                <div class="alert alert-warning py-1 px-2 mb-2" style="font-size: .72rem;">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i>
                    MySQL no está disponible; los resultados se obtuvieron de PostgreSQL.
                </div>
            <?php endif; ?>
            <pre class="sql-code"><?php echo e($vw['sql']); ?></pre>
        </div>
    </div>

    <div class="table-wrap">
        <table class="table-grid">
            <thead>
                <tr>
                    <?php foreach ($vw['columnas'] as $columna): ?>
                        <th><?php echo e($columna[0]); ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (!count($filas)): ?>
                    <tr><td class="table-empty" colspan="<?php echo count($vw['columnas']); ?>">Sin registros para este cruce.</td></tr>
                <?php else: ?>
                    <?php foreach ($filas as $fila): ?>
                        <tr>
                            <?php foreach ($vw['columnas'] as $campo => $columna): ?>
                                <td><?php echo join_celda(isset($fila[$campo]) ? $fila[$campo] : null, $columna[1]); ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="panel-foot">
        <i class="bi bi-info-circle me-1"></i>
        <?php echo count($filas); ?> fila(s). El motor de lectura se conmuta solo dentro del panel de la consulta SQL.
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
