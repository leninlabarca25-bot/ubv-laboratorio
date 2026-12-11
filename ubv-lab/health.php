<?php
/**
 * health.php · Endpoint de verificación de salud para Render (healthCheckPath).
 * Devuelve HTTP 200 con estado de PHP y de ambos motores de base de datos,
 * sin exponer credenciales ni detalles sensibles de conexión.
 */
ini_set('display_errors', '0');

require __DIR__ . '/config/Database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$cfg = Database::credenciales();
$db = new Database();
$estado = $db->status();
$ambos = $db->ambosOnline();

$respuesta = array(
    'status'      => $ambos ? 'ok' : 'degraded',
    'service'     => 'ubv-lab',
    'php'         => PHP_VERSION,
    'databases'   => array(
        'mysql' => array(
            'ok'   => $estado['mysql'],
            'mode' => $cfg['mysql']['mode'],
        ),
        'pgsql' => array(
            'ok' => $estado['pgsql'],
        ),
    ),
    'both_online' => $ambos,
    'timestamp'   => gmdate('c'),
);

http_response_code(200);
echo json_encode($respuesta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
exit;
