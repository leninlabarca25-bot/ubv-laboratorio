<?php
/**
 * academico_export.php · Descarga de la Carga Académica en Excel o PDF.
 * Disponible para todos los roles autenticados (Administrador, Docente y
 * Estudiante): la información es de solo lectura.
 */
ini_set('display_errors', '0');
require __DIR__ . '/includes/session.php';
require_auth();
require __DIR__ . '/config/Database.php';
require __DIR__ . '/includes/export.php';

$formato = isset($_GET['formato']) ? strtolower(trim((string) $_GET['formato'])) : '';
if (!in_array($formato, array('excel', 'pdf'), true)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Formato no válido. Use «excel» o «pdf».');
}

$db = new Database();

$kpiMaterias  = (int) db_scalar($db, 'SELECT COUNT(*) FROM materias');
$kpiSecciones = (int) db_scalar($db, 'SELECT COUNT(*) FROM secciones');
$kpiPracticas = (int) db_scalar($db, 'SELECT COUNT(*) FROM reservas_laboratorio');
$kpiTurnos    = (int) db_scalar($db, 'SELECT COUNT(DISTINCT turno) FROM secciones');

$materias = db_query(
    $db,
    'SELECT m.codigo_materia, m.nombre_materia, m.trayecto,
            (SELECT COUNT(*) FROM reservas_laboratorio r WHERE r.id_materia = m.id_materia) AS total_practicas
     FROM materias m
     ORDER BY m.trayecto, m.nombre_materia'
);

$secciones = db_query(
    $db,
    'SELECT s.codigo_seccion, s.turno,
            (SELECT COUNT(*) FROM reservas_laboratorio r WHERE r.id_seccion = s.id_seccion) AS total_practicas
     FROM secciones s
     ORDER BY s.codigo_seccion'
);

date_default_timezone_set('America/Caracas');
$generado = date('d/m/Y H:i');
$usuario  = trim(
    (isset($_SESSION['nombre']) ? $_SESSION['nombre'] : '') . ' ' .
    (isset($_SESSION['apellido']) ? $_SESSION['apellido'] : '')
);
if ($usuario === '') {
    $usuario = 'Usuario del sistema';
}
$rol = rol_actual() !== '' ? rol_actual() : 'Usuario';
$meta = 'Generado el ' . $generado . ' · Usuario: ' . $usuario . ' · Rol: ' . $rol;
$sello = date('Y-m-d_H-i');

/* ------------------------------------------------------------------
 * Excel
 * ------------------------------------------------------------------ */
if ($formato === 'excel') {
    $bloques = array(
        array('titulo' => 'UBV · Sistema de Gestión de Laboratorio'),
        array('subtitulo' => 'Carga Académica — Reporte'),
        array('meta' => $meta),
        array('blanco' => true),
        array('seccion' => 'Indicadores'),
        array('encabezado' => array('Indicador', 'Valor')),
        array('filas' => array(
            array('Unidades curriculares', $kpiMaterias),
            array('Secciones registradas', $kpiSecciones),
            array('Prácticas asignadas', $kpiPracticas),
            array('Turnos cubiertos', $kpiTurnos),
        ), 'numeros' => array(1)),
        array('blanco' => true),
        array('seccion' => 'Unidades curriculares'),
        array('encabezado' => array('Código', 'Unidad curricular', 'Trayecto', 'Prácticas')),
    );

    $filasMaterias = array();
    foreach ($materias as $materia) {
        $filasMaterias[] = array(
            $materia['codigo_materia'],
            $materia['nombre_materia'],
            $materia['trayecto'],
            (int) $materia['total_practicas'],
        );
    }
    if (!count($filasMaterias)) {
        $filasMaterias[] = array('—', 'Sin unidades curriculares registradas', '—', 0);
    }
    $bloques[] = array('filas' => $filasMaterias, 'numeros' => array(3));

    $bloques[] = array('blanco' => true);
    $bloques[] = array('seccion' => 'Secciones y turnos');
    $bloques[] = array('encabezado' => array('Sección', 'Turno', 'Prácticas'));

    $filasSecciones = array();
    foreach ($secciones as $seccion) {
        $filasSecciones[] = array(
            $seccion['codigo_seccion'],
            $seccion['turno'],
            (int) $seccion['total_practicas'],
        );
    }
    if (!count($filasSecciones)) {
        $filasSecciones[] = array('—', 'Sin secciones registradas', 0);
    }
    $bloques[] = array('filas' => $filasSecciones, 'numeros' => array(2));
    $bloques[] = array('blanco' => true);
    $bloques[] = array('meta' => 'Reporte generado automáticamente desde el módulo Carga Académica.');

    $xlsx = xlsx_build('Carga Académica', $bloques, array(18, 32, 18, 12));
    export_enviar(
        'Carga_Academica_' . $sello . '.xlsx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        $xlsx
    );
}

/* ------------------------------------------------------------------
 * PDF
 * ------------------------------------------------------------------ */
$pdf = new ReportePdf('Carga Académica', $meta);
$pdf->indicadores(array(
    'Unidades curriculares' => $kpiMaterias,
    'Secciones registradas' => $kpiSecciones,
    'Prácticas asignadas'   => $kpiPracticas,
    'Turnos cubiertos'      => $kpiTurnos,
));

$filasMaterias = array();
foreach ($materias as $materia) {
    $filasMaterias[] = array(
        $materia['codigo_materia'],
        $materia['nombre_materia'],
        $materia['trayecto'],
        (string) (int) $materia['total_practicas'],
    );
}
$pdf->tabla(
    'Unidades curriculares',
    count($materias) . ' registradas',
    array('Código', 'Unidad curricular', 'Trayecto', 'Prácticas'),
    $filasMaterias,
    array(80, 261, 95, 75),
    array('izq', 'izq', 'cen', 'cen')
);

$filasSecciones = array();
foreach ($secciones as $seccion) {
    $filasSecciones[] = array(
        $seccion['codigo_seccion'],
        $seccion['turno'],
        (string) (int) $seccion['total_practicas'],
    );
}
$pdf->tabla(
    'Secciones y turnos',
    count($secciones) . ' registradas',
    array('Sección', 'Turno', 'Prácticas'),
    $filasSecciones,
    array(190, 190, 131),
    array('izq', 'izq', 'cen')
);

$pdf->nota('Reporte generado automáticamente desde el módulo Carga Académica.');

export_enviar(
    'Carga_Academica_' . $sello . '.pdf',
    'application/pdf',
    $pdf->salida()
);
