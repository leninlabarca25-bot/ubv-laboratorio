<?php
/**
 * scripts/bootstrap_db.php (solo CLI)
 * ------------------------------------------------------------------
 * Script idempotente ejecutado al arrancar el contenedor en Render:
 *   - Con --init-embedded-mysql: crea la base y el usuario de la
 *     instancia MariaDB embebida usando el socket Unix local.
 *   - Sin argumentos: espera a que PostgreSQL y MySQL estén listos,
 *     inicializa esquemas si están vacíos y sincroniza datos de
 *     PostgreSQL (persistente en Render) -> MariaDB embebido tras
 *     cada reinicio del contenedor sin perder información.
 * ------------------------------------------------------------------
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Acceso permitido únicamente por consola (CLI).');
}

require dirname(__DIR__) . '/config/Database.php';
require dirname(__DIR__) . '/includes/db_tools.php';

function boot_log($mensaje)
{
    fwrite(STDERR, '[ubv-bootstrap] ' . $mensaje . PHP_EOL);
}

$args = isset($argv) ? $argv : array();

/* ------------------------------------------------------------------
 * Modo 1: Preparar base y usuario dentro de MariaDB embebido
 * ------------------------------------------------------------------ */
if (in_array('--init-embedded-mysql', $args, true)) {
    $cfg = Database::credenciales()['mysql'];
    $dbName = preg_replace('/[^A-Za-z0-9_]/', '', (string) $cfg['dbname']);
    $user   = preg_replace('/[^A-Za-z0-9_.-]/', '', (string) $cfg['user']);
    $pass   = (string) $cfg['pass'];

    if ($dbName === '') {
        $dbName = 'ubv_laboratorio';
    }
    if ($user === '') {
        $user = 'ubv_app';
    }

    $sockets = array('/run/mysqld/mysqld.sock', '/var/run/mysqld/mysqld.sock');
    $pdoRoot = null;
    $ultimoError = '';

    for ($intento = 1; $intento <= 20; $intento++) {
        foreach ($sockets as $sock) {
            if (!file_exists($sock)) {
                continue;
            }
            try {
                $pdoRoot = new PDO('mysql:unix_socket=' . $sock . ';charset=utf8mb4', 'root', '', array(
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                ));
                break 2;
            } catch (Throwable $e) {
                $ultimoError = $e->getMessage();
            }
        }
        sleep(1);
    }

    if (!$pdoRoot) {
        boot_log('ERROR: No se pudo conectar a MariaDB embebido por socket Unix: ' . $ultimoError);
        exit(1);
    }

    $pdoRoot->exec(
        'CREATE DATABASE IF NOT EXISTS `' . $dbName . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
    );

    if ($user !== 'root') {
        $passSql = $pdoRoot->quote($pass);
        foreach (array('127.0.0.1', 'localhost') as $hostCliente) {
            $pdoRoot->exec("CREATE USER IF NOT EXISTS '{$user}'@'{$hostCliente}' IDENTIFIED BY {$passSql}");
            $pdoRoot->exec("ALTER USER '{$user}'@'{$hostCliente}' IDENTIFIED BY {$passSql}");
            $pdoRoot->exec("GRANT ALL PRIVILEGES ON `{$dbName}`.* TO '{$user}'@'{$hostCliente}'");
        }
        $pdoRoot->exec('FLUSH PRIVILEGES');
    }

    boot_log("MariaDB embebido preparado (base='{$dbName}', usuario='{$user}').");
    exit(0);
}

/* ------------------------------------------------------------------
 * Modo 2: Verificar, inicializar y sincronizar ambas bases de datos
 * ------------------------------------------------------------------ */
$cfg = Database::credenciales();
$mysqlSql = dirname(__DIR__) . '/database/mysql.sql';
$pgsqlSql = dirname(__DIR__) . '/database/postgresql.sql';

$esperarConexion = function ($motor, $fn, $maxIntentos = 15) {
    $ultimoError = '';
    for ($i = 1; $i <= $maxIntentos; $i++) {
        try {
            return $fn();
        } catch (Throwable $e) {
            $ultimoError = $e->getMessage();
            boot_log("Esperando {$motor} (intento {$i}/{$maxIntentos}): {$ultimoError}");
            sleep(2);
        }
    }
    boot_log("ADVERTENCIA: No se pudo conectar a {$motor} tras {$maxIntentos} intentos: {$ultimoError}");
    return null;
};

$pdoPg = $esperarConexion('PostgreSQL', function () use ($cfg) {
    return dbtools_asegurar_y_conectar_pgsql($cfg['pgsql'], 6);
}, 15);

$pdoMy = $esperarConexion('MySQL', function () use ($cfg) {
    return dbtools_asegurar_y_conectar_mysql($cfg['mysql'], 6);
}, 15);

$tablasPg = $pdoPg ? dbtools_contar_tablas_pgsql($pdoPg) : -1;
$tablasMy = $pdoMy ? dbtools_contar_tablas_mysql($pdoMy, $cfg['mysql']['dbname']) : -1;

boot_log("Estado inicial -> PostgreSQL: {$tablasPg} tabla(s) | MySQL ({$cfg['mysql']['mode']}): {$tablasMy} tabla(s).");

try {
    // Caso 1: Ambos conectados y ambos vacíos -> primera instalación automática.
    if ($pdoPg && $pdoMy && $tablasPg === 0 && $tablasMy === 0) {
        $nPg = dbtools_ejecutar_script($pdoPg, $pgsqlSql, false);
        $filas = dbtools_sincronizar_pgsql_a_mysql($pdoPg, $pdoMy, $mysqlSql);
        boot_log("Inicialización inicial completa: PostgreSQL ({$nPg} sentencias) y MySQL sincronizado ({$filas} filas).");
        exit(0);
    }

    // Caso 2: PostgreSQL ya tiene datos y MySQL está vacío (ej. cold start de MariaDB embebido en Render Free).
    if ($pdoPg && $pdoMy && $tablasPg >= 10 && $tablasMy < 10) {
        $filas = dbtools_sincronizar_pgsql_a_mysql($pdoPg, $pdoMy, $mysqlSql);
        boot_log("Sincronización PostgreSQL -> MySQL completada ({$filas} filas, secuencias alineadas).");
        exit(0);
    }

    // Caso 3: MySQL externo ya tiene datos y PostgreSQL está vacío (ej. BD PostgreSQL recién recreada).
    if ($pdoPg && $pdoMy && $tablasMy >= 10 && $tablasPg < 10) {
        $filas = dbtools_sincronizar_mysql_a_pgsql($pdoMy, $pdoPg, $pgsqlSql);
        boot_log("Sincronización MySQL -> PostgreSQL completada ({$filas} filas, secuencias alineadas).");
        exit(0);
    }

    // Caso 4: Solo un motor respondió y estaba vacío -> inicializarlo para permitir lectura.
    if ($pdoPg && !$pdoMy && $tablasPg === 0) {
        $nPg = dbtools_ejecutar_script($pdoPg, $pgsqlSql, false);
        boot_log("PostgreSQL inicializado ({$nPg} sentencias). MySQL aún no disponible.");
        exit(0);
    }
    if ($pdoMy && !$pdoPg && $tablasMy === 0) {
        $nMy = dbtools_ejecutar_script($pdoMy, $mysqlSql, false);
        boot_log("MySQL inicializado ({$nMy} sentencias). PostgreSQL aún no disponible.");
        exit(0);
    }

    // Caso 5: Ambos ya tienen las 10 tablas -> no sobrescribir datos existentes.
    if ($pdoPg && $pdoMy && $tablasPg >= 10 && $tablasMy >= 10) {
        boot_log('Ambas bases ya contienen las 10 tablas. Sin cambios destructivos.');
        exit(0);
    }

    boot_log('Arranque completado con estado parcial. Revise /health.php o /instalar.php.');
    exit(0);
} catch (Throwable $e) {
    boot_log('ERROR durante bootstrap_db: ' . $e->getMessage());
    exit(0); // Permitimos arrancar Apache para inspeccionar /health.php y logs en Render.
}
