<?php
/**
 * captcha.php · Entrega la imagen del captcha de la sesión actual.
 * Solo se permiten los contextos usados por el sistema.
 */
ini_set('display_errors', '0');
require __DIR__ . '/includes/session.php';
require __DIR__ . '/includes/captcha.php';

$contexto = isset($_GET['c']) ? strtolower(trim((string) $_GET['c'])) : '';
$permitidos = array('recuperar');

if (!in_array($contexto, $permitidos, true)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Solicitud no válida.');
}

$renovar = !empty($_GET['renovar']);
$datos = captcha_datos($contexto);
if ($renovar || !$datos || time() > (int) $datos['exp']) {
    $datos = captcha_crear($contexto);
}

$png = captcha_png($datos['texto']);

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: image/png');
header('Content-Length: ' . strlen($png));
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Content-Type-Options: nosniff');
echo $png;
exit;
