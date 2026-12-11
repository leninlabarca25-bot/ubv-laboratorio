<?php
/**
 * logout.php · Cierre de sesión manual o por inactividad.
 */
require __DIR__ . '/includes/session.php';

cerrar_sesion_actual();

if (isset($_GET['expirado'])) {
    redirigir('login.php?expirado=1');
}

redirigir('login.php?salir=1');
