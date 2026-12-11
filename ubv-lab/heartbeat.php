<?php
/**
 * heartbeat.php · Mantiene viva la sesión mientras el usuario
 * interactúa con la interfaz. No redirige: responde JSON.
 */
require __DIR__ . '/includes/session.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!is_logged()) {
    http_response_code(401);
    echo json_encode(array('ok' => false, 'motivo' => 'sin_sesion'));
    exit;
}

if (isset($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > SESSION_TIMEOUT) {
    cerrar_sesion_actual();
    http_response_code(401);
    echo json_encode(array('ok' => false, 'motivo' => 'expirada'));
    exit;
}

$_SESSION['last_activity'] = time();
echo json_encode(array('ok' => true, 'restante' => SESSION_TIMEOUT));
