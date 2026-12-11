<?php
/**
 * config/Database.php
 * ------------------------------------------------------------------
 * Capa de acceso dual a datos: MySQL/MariaDB + PostgreSQL.
 * Compatible tanto con entorno local (XAMPP + PostgreSQL) como con
 * despliegues en la nube (Render + PostgreSQL + MySQL/MariaDB).
 *
 * Prioridad de configuración por motor:
 *   PostgreSQL: PGSQL_URL | DATABASE_URL | PGSQL_HOST/PORT/DATABASE/USER/PASSWORD | fallback local
 *   MySQL:      MYSQL_URL | MYSQL_HOST/PORT/DATABASE/USER/PASSWORD | fallback local
 *
 * Todas las lecturas usan PDO con consultas preparadas.
 * Todas las escrituras (INSERT/UPDATE/DELETE) se replican en ambos
 * motores mediante executeDual() / runDual().
 * ------------------------------------------------------------------
 */
class Database
{
    /** @var PDO|null */
    private $mysql = null;
    /** @var PDO|null */
    private $pgsql = null;

    /** @var bool */
    private $mysqlOk = false;
    /** @var bool */
    private $pgsqlOk = false;

    /** @var array */
    private $errores = array();

    /** @var array */
    private $cfgMysql = array();
    /** @var array */
    private $cfgPgsql = array();

    /**
     * Lee una variable de entorno probando varios nombres posibles.
     */
    private static function env(array $nombres, $defecto = null)
    {
        foreach ($nombres as $nombre) {
            $valor = getenv($nombre);
            if ($valor !== false && $valor !== '') {
                return trim((string) $valor);
            }
            if (isset($_ENV[$nombre]) && $_ENV[$nombre] !== '') {
                return trim((string) $_ENV[$nombre]);
            }
            if (isset($_SERVER[$nombre]) && $_SERVER[$nombre] !== '') {
                return trim((string) $_SERVER[$nombre]);
            }
        }
        return $defecto;
    }

    /**
     * Interpreta cadenas booleanas de variables de entorno.
     */
    private static function envBool($valor, $defecto = false)
    {
        if ($valor === null || $valor === '') {
            return $defecto;
        }
        $texto = strtolower(trim((string) $valor));
        if (in_array($texto, array('1', 'true', 'yes', 'on', 'require', 'required', 'si', 'sí'), true)) {
            return true;
        }
        if (in_array($texto, array('0', 'false', 'no', 'off', 'disable', 'disabled'), true)) {
            return false;
        }
        return $defecto;
    }

    /**
     * Determina si un host corresponde a una máquina local.
     */
    private static function esHostLocal($host)
    {
        $h = strtolower(trim((string) $host));
        return in_array($h, array('', 'localhost', '127.0.0.1', '::1'), true);
    }

    /**
     * Indica si la aplicación se está ejecutando en un entorno de nube (Render u otro).
     */
    public static function esEntornoNube()
    {
        $render = self::env(array('RENDER', 'RENDER_SERVICE_ID', 'RENDER_EXTERNAL_URL'), '');
        if ($render !== '') {
            return true;
        }
        $envVars = self::env(array('DATABASE_URL', 'PGSQL_URL', 'MYSQL_URL', 'APP_ENV'), '');
        if ($envVars !== '' && strtolower($envVars) !== 'local' && strtolower($envVars) !== 'development') {
            return true;
        }
        return false;
    }

    /**
     * Parsea una URL de conexión (postgresql://... o mysql://...) a un arreglo estándar.
     */
    private static function parseUrl($url, $puertoDefecto)
    {
        $partes = @parse_url($url);
        if (!is_array($partes) || empty($partes['host'])) {
            return array();
        }
        $query = array();
        if (!empty($partes['query'])) {
            parse_str($partes['query'], $query);
        }
        $dbname = isset($partes['path']) ? ltrim((string) $partes['path'], '/') : '';
        return array(
            'host'   => (string) $partes['host'],
            'port'   => isset($partes['port']) ? (string) $partes['port'] : (string) $puertoDefecto,
            'dbname' => $dbname,
            'user'   => isset($partes['user']) ? rawurldecode((string) $partes['user']) : '',
            'pass'   => isset($partes['pass']) ? rawurldecode((string) $partes['pass']) : '',
            'query'  => $query,
        );
    }

    /**
     * Si MYSQL_SSL_CA_PEM contiene el certificado PEM en texto, lo materializa
     * en /tmp/ubv-mysql-ca.pem para pasarlo a PDO::MYSQL_ATTR_SSL_CA.
     */
    private static function resolverMysqlCa()
    {
        $ruta = self::env(array('MYSQL_SSL_CA'), '');
        if ($ruta !== '' && is_file($ruta)) {
            return $ruta;
        }

        $pem = self::env(array('MYSQL_SSL_CA_PEM'), '');
        if ($pem !== '') {
            $contenido = str_replace('\\n', "\n", $pem);
            $destino = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'ubv-mysql-ca.pem';
            if (!is_file($destino) || @file_get_contents($destino) !== $contenido) {
                @file_put_contents($destino, $contenido);
                @chmod($destino, 0600);
            }
            if (is_file($destino)) {
                return $destino;
            }
        }

        return '';
    }

    /**
     * Credenciales únicas del proyecto. Las usa la aplicación, el instalador,
     * el health check y el script de arranque para evitar desincronizaciones.
     */
    public static function credenciales()
    {
        /* -------------------- MySQL / MariaDB -------------------- */
        $mysql = array(
            'host'       => 'localhost',
            'port'       => '3306',
            'dbname'     => 'ubv_laboratorio',
            'user'       => 'root',
            'pass'       => '',
            'ssl'        => false,
            'ssl_ca'     => '',
            'ssl_verify' => true,
            'mode'       => 'local',
        );

        $mysqlUrl = self::env(array('MYSQL_URL', 'MYSQL_DATABASE_URL'), '');
        $mysqlDesdeUrl = false;
        if ($mysqlUrl !== '') {
            $p = self::parseUrl($mysqlUrl, 3306);
            if (!empty($p['host'])) {
                $mysqlDesdeUrl   = true;
                $mysql['host']   = $p['host'];
                $mysql['port']   = $p['port'];
                $mysql['dbname'] = $p['dbname'] !== '' ? $p['dbname'] : $mysql['dbname'];
                $mysql['user']   = $p['user'] !== '' ? $p['user'] : $mysql['user'];
                $mysql['pass']   = $p['pass'];
                if (isset($p['query']['ssl-mode']) || isset($p['query']['sslmode'])) {
                    $modoSsl = strtolower((string) (isset($p['query']['ssl-mode']) ? $p['query']['ssl-mode'] : $p['query']['sslmode']));
                    $mysql['ssl'] = ($modoSsl !== 'disabled' && $modoSsl !== 'disable' && $modoSsl !== 'false');
                }
            }
        }

        if (!$mysqlDesdeUrl) {
            $mHost = self::env(array('MYSQL_HOST', 'DB_MYSQL_HOST'), null);
            $mPort = self::env(array('MYSQL_PORT', 'DB_MYSQL_PORT'), null);
            $mDb   = self::env(array('MYSQL_DATABASE', 'MYSQL_DB', 'DB_MYSQL_DATABASE'), null);
            $mUser = self::env(array('MYSQL_USER', 'DB_MYSQL_USER'), null);
            $mPass = getenv('MYSQL_PASSWORD');
            if ($mPass === false) {
                $mPass = getenv('MYSQL_PASS');
            }
            if ($mPass === false) {
                $mPass = getenv('DB_MYSQL_PASSWORD');
            }

            if ($mHost !== null) {
                $mysql['host'] = $mHost;
            }
            if ($mPort !== null) {
                $mysql['port'] = $mPort;
            }
            if ($mDb !== null) {
                $mysql['dbname'] = $mDb;
            }
            if ($mUser !== null) {
                $mysql['user'] = $mUser;
            }
            if ($mPass !== false) {
                $mysql['pass'] = (string) $mPass;
            }
        }

        $mSslEnv = self::env(array('MYSQL_SSL', 'MYSQL_SSL_MODE'), null);
        if ($mSslEnv !== null) {
            $mysql['ssl'] = self::envBool($mSslEnv, $mysql['ssl']);
        }
        $mysql['ssl_ca'] = self::resolverMysqlCa();
        if ($mysql['ssl_ca'] !== '') {
            $mysql['ssl'] = true;
        }
        $mSslVerify = self::env(array('MYSQL_SSL_VERIFY'), null);
        if ($mSslVerify !== null) {
            $mysql['ssl_verify'] = self::envBool($mSslVerify, true);
        } elseif ($mysql['ssl'] && $mysql['ssl_ca'] === '') {
            // Si SSL está activo sin CA explícita, cifrar conexión sin fallar por certificado autofirmado.
            $mysql['ssl_verify'] = false;
        }

        $modoDeclarado = self::env(array('MYSQL_MODE'), '');
        if ($modoDeclarado !== '') {
            $mysql['mode'] = strtolower($modoDeclarado);
        } elseif (!self::esHostLocal($mysql['host'])) {
            $mysql['mode'] = 'external';
        } elseif (self::esEntornoNube()) {
            $mysql['mode'] = 'embedded';
        }

        /* -------------------- PostgreSQL -------------------- */
        $pgsql = array(
            'host'    => 'localhost',
            'port'    => '5432',
            'dbname'  => 'ubv_laboratorio',
            'user'    => 'postgres',
            'pass'    => '123456789',
            'sslmode' => '',
        );

        $pgUrl = self::env(array('PGSQL_URL', 'DATABASE_URL'), '');
        $pgDesdeUrl = false;
        if ($pgUrl !== '') {
            $p = self::parseUrl($pgUrl, 5432);
            if (!empty($p['host'])) {
                $pgDesdeUrl      = true;
                $pgsql['host']   = $p['host'];
                $pgsql['port']   = $p['port'];
                $pgsql['dbname'] = $p['dbname'] !== '' ? $p['dbname'] : $pgsql['dbname'];
                $pgsql['user']   = $p['user'] !== '' ? $p['user'] : $pgsql['user'];
                $pgsql['pass']   = $p['pass'];
                if (!empty($p['query']['sslmode'])) {
                    $pgsql['sslmode'] = (string) $p['query']['sslmode'];
                }
            }
        }

        if (!$pgDesdeUrl) {
            $pHost = self::env(array('PGSQL_HOST', 'PGHOST', 'DB_PGSQL_HOST'), null);
            $pPort = self::env(array('PGSQL_PORT', 'PGPORT', 'DB_PGSQL_PORT'), null);
            $pDb   = self::env(array('PGSQL_DATABASE', 'PGSQL_DB', 'PGDATABASE', 'DB_PGSQL_DATABASE'), null);
            $pUser = self::env(array('PGSQL_USER', 'PGUSER', 'DB_PGSQL_USER'), null);
            $pPass = getenv('PGSQL_PASSWORD');
            if ($pPass === false) {
                $pPass = getenv('PGSQL_PASS');
            }
            if ($pPass === false) {
                $pPass = getenv('PGPASSWORD');
            }
            if ($pPass === false) {
                $pPass = getenv('DB_PGSQL_PASSWORD');
            }

            if ($pHost !== null) {
                $pgsql['host'] = $pHost;
            }
            if ($pPort !== null) {
                $pgsql['port'] = $pPort;
            }
            if ($pDb !== null) {
                $pgsql['dbname'] = $pDb;
            }
            if ($pUser !== null) {
                $pgsql['user'] = $pUser;
            }
            if ($pPass !== false) {
                $pgsql['pass'] = (string) $pPass;
            }
        }

        $pSslEnv = self::env(array('PGSQL_SSLMODE', 'PGSSLMODE'), null);
        if ($pSslEnv !== null) {
            $pgsql['sslmode'] = $pSslEnv;
        } elseif ($pgsql['sslmode'] === '' && !self::esHostLocal($pgsql['host'])) {
            // Render PostgreSQL (interno y externo) y proveedores gestionados requieren SSL.
            $pgsql['sslmode'] = 'require';
        }

        return array(
            'mysql' => $mysql,
            'pgsql' => $pgsql,
        );
    }

    /**
     * Crea una conexión PDO a MySQL/MariaDB aplicando timeout y SSL si corresponde.
     */
    public static function crearPdoMysql($incluirDb = true, $timeout = 8, array $cfgOverride = null)
    {
        $c = $cfgOverride !== null ? $cfgOverride : self::credenciales()['mysql'];
        $dsn = 'mysql:host=' . $c['host'] . ';port=' . $c['port'];
        if ($incluirDb && $c['dbname'] !== '') {
            $dsn .= ';dbname=' . $c['dbname'];
        }
        $dsn .= ';charset=utf8mb4';

        $opciones = array(
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => (int) $timeout,
        );

        if (!empty($c['ssl'])) {
            if (!empty($c['ssl_ca']) && defined('PDO::MYSQL_ATTR_SSL_CA')) {
                $opciones[PDO::MYSQL_ATTR_SSL_CA] = $c['ssl_ca'];
            } elseif (defined('PDO::MYSQL_ATTR_SSL_CA') && is_file('/etc/ssl/certs/ca-certificates.crt')) {
                $opciones[PDO::MYSQL_ATTR_SSL_CA] = '/etc/ssl/certs/ca-certificates.crt';
            }
            if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                $opciones[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = !empty($c['ssl_verify']);
            }
        }

        return new PDO($dsn, $c['user'], $c['pass'], $opciones);
    }

    /**
     * Crea una conexión PDO a PostgreSQL aplicando timeout, UTF-8 y sslmode.
     */
    public static function crearPdoPgsql($dbnameOverride = null, $timeout = 8, array $cfgOverride = null)
    {
        $c = $cfgOverride !== null ? $cfgOverride : self::credenciales()['pgsql'];
        $dbname = $dbnameOverride !== null ? $dbnameOverride : $c['dbname'];
        $dsn = 'pgsql:host=' . $c['host'] . ';port=' . $c['port']
             . ';dbname=' . $dbname
             . ';connect_timeout=' . (int) $timeout;

        if (!empty($c['sslmode'])) {
            $dsn .= ';sslmode=' . $c['sslmode'];
        }

        $pdo = new PDO($dsn, $c['user'], $c['pass'], array(
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT            => (int) $timeout,
        ));
        $pdo->exec("SET NAMES 'UTF8'");
        return $pdo;
    }

    public function __construct()
    {
        $cfg = self::credenciales();
        $this->cfgMysql = $cfg['mysql'];
        $this->cfgPgsql = $cfg['pgsql'];
        $this->conectarMysql();
        $this->conectarPgsql();
    }

    /* --------------------------------------------------------------
     * Conexiones
     * -------------------------------------------------------------- */
    private function conectarMysql()
    {
        try {
            $this->mysql = self::crearPdoMysql(true, 8, $this->cfgMysql);
            $this->mysqlOk = true;
        } catch (Throwable $e) {
            $this->mysql   = null;
            $this->mysqlOk = false;
            $this->errores['mysql'] = $e->getMessage();
        }
    }

    private function conectarPgsql()
    {
        try {
            $this->pgsql = self::crearPdoPgsql(null, 8, $this->cfgPgsql);
            $this->pgsqlOk = true;
        } catch (Throwable $e) {
            $this->pgsql   = null;
            $this->pgsqlOk = false;
            $this->errores['pgsql'] = $e->getMessage();
        }
    }

    /* --------------------------------------------------------------
     * Estado
     * -------------------------------------------------------------- */
    public function status()
    {
        return array(
            'mysql' => $this->mysqlOk,
            'pgsql' => $this->pgsqlOk,
        );
    }

    public function ambosOnline()
    {
        return $this->mysqlOk && $this->pgsqlOk;
    }

    public function errores()
    {
        return $this->errores;
    }

    public function disponible($engine)
    {
        return $engine === 'pgsql' ? $this->pgsqlOk : $this->mysqlOk;
    }

    /* --------------------------------------------------------------
     * PDO por motor
     * -------------------------------------------------------------- */
    public function pdo($engine)
    {
        if ($engine === 'pgsql') {
            if (!$this->pgsqlOk) {
                throw new RuntimeException('PostgreSQL no está disponible. Verifique el servicio y las credenciales.');
            }
            return $this->pgsql;
        }
        if (!$this->mysqlOk) {
            throw new RuntimeException('MySQL no está disponible. Verifique el servicio y las credenciales.');
        }
        return $this->mysql;
    }

    /**
     * Devuelve el PDO de lectura. Si el motor solicitado no está en
     * línea, usa el otro automáticamente (lectura tolerante a fallos).
     */
    private function pdoLectura($engine)
    {
        if ($engine === 'pgsql' && $this->pgsqlOk) {
            return $this->pgsql;
        }
        if ($engine !== 'pgsql' && $this->mysqlOk) {
            return $this->mysql;
        }
        if ($this->mysqlOk) {
            return $this->mysql;
        }
        if ($this->pgsqlOk) {
            return $this->pgsql;
        }
        throw new RuntimeException('No hay conexión disponible con MySQL ni PostgreSQL.');
    }

    /* --------------------------------------------------------------
     * Lecturas (SELECT)
     * -------------------------------------------------------------- */
    public function query($sql, array $params = array(), $engine = null)
    {
        $pdo  = $this->pdoLectura($engine);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function queryOne($sql, array $params = array(), $engine = null)
    {
        $rows = $this->query($sql, $params, $engine);
        return count($rows) ? $rows[0] : false;
    }

    public function scalar($sql, array $params = array(), $engine = null)
    {
        $rows = $this->query($sql, $params, $engine);
        if (!count($rows)) {
            return null;
        }
        $fila = $rows[0];
        return reset($fila);
    }

    /* --------------------------------------------------------------
     * Escrituras duales
     * -------------------------------------------------------------- */
    public function beginDual()
    {
        if (!$this->ambosOnline()) {
            throw new RuntimeException('Se requieren MySQL y PostgreSQL activos para registrar cambios.');
        }
        if (!$this->mysql->inTransaction()) {
            $this->mysql->beginTransaction();
        }
        if (!$this->pgsql->inTransaction()) {
            $this->pgsql->beginTransaction();
        }
    }

    public function commitDual()
    {
        if ($this->mysql && $this->mysql->inTransaction()) {
            $this->mysql->commit();
        }
        if ($this->pgsql && $this->pgsql->inTransaction()) {
            $this->pgsql->commit();
        }
    }

    public function rollbackDual()
    {
        if ($this->mysql && $this->mysql->inTransaction()) {
            $this->mysql->rollBack();
        }
        if ($this->pgsql && $this->pgsql->inTransaction()) {
            $this->pgsql->rollBack();
        }
    }

    /**
     * Ejecuta una sentencia DML en ambos motores, sin abrir
     * transacción propia (útil dentro de flujos con beginDual()).
     */
    public function runDual($sql, array $params = array())
    {
        $stmtM = $this->mysql->prepare($sql);
        $stmtM->execute($params);

        $stmtP = $this->pgsql->prepare($sql);
        $stmtP->execute($params);
    }

    /**
     * Ejecuta una sentencia DML replicada y devuelve el último ID
     * generado en MySQL (las secuencias de ambos motores se
     * mantienen alineadas porque las inserciones son idénticas).
     */
    public function executeDual($sql, array $params = array())
    {
        $propia = !($this->mysql && $this->mysql->inTransaction());
        if ($propia) {
            $this->beginDual();
        }
        try {
            $this->runDual($sql, $params);
            $id = (int) $this->mysql->lastInsertId();
            if ($propia) {
                $this->commitDual();
            }
            return $id;
        } catch (Throwable $e) {
            if ($propia) {
                $this->rollbackDual();
            }
            throw $e;
        }
    }

    public function lastId()
    {
        return $this->mysql ? (int) $this->mysql->lastInsertId() : 0;
    }
}
