<?php
/**
 * includes/db_tools.php
 * ------------------------------------------------------------------
 * Utilidades compartidas por instalar.php y scripts/bootstrap_db.php:
 *   - Parseo y ejecución de scripts SQL (completo o solo DDL).
 *   - Conexión compatible con BD gestionadas en nube (sin CREATE DATABASE)
 *     y con entornos locales (XAMPP / PostgreSQL local).
 *   - Sincronización bidireccional exacta entre PostgreSQL y MySQL/MariaDB
 *     conservando PKs y alineando AUTO_INCREMENT / secuencias.
 * ------------------------------------------------------------------
 */

/**
 * Metadatos de las 10 tablas en orden padre -> hijo (respetando FKs).
 */
function dbtools_tablas_meta()
{
    return array(
        array(
            'tabla' => 'roles',
            'pk'    => 'id_rol',
            'seq'   => 'roles_id_rol_seq',
            'cols'  => array('id_rol', 'nombre_rol'),
        ),
        array(
            'tabla' => 'usuarios',
            'pk'    => 'id_usuario',
            'seq'   => 'usuarios_id_usuario_seq',
            'cols'  => array(
                'id_usuario', 'cedula', 'nombre', 'apellido', 'correo',
                'telefono', 'clave_hash', 'id_rol', 'intentos_fallidos',
                'bloqueado', 'creado_en',
            ),
        ),
        array(
            'tabla' => 'preguntas_seguridad',
            'pk'    => 'id_pregunta',
            'seq'   => 'preguntas_seguridad_id_pregunta_seq',
            'cols'  => array('id_pregunta', 'id_usuario', 'pregunta', 'respuesta_hash'),
        ),
        array(
            'tabla' => 'configuracion_usuario',
            'pk'    => 'id_config',
            'seq'   => 'configuracion_usuario_id_config_seq',
            'cols'  => array('id_config', 'id_usuario', 'color_tema'),
        ),
        array(
            'tabla' => 'categorias_equipo',
            'pk'    => 'id_categoria',
            'seq'   => 'categorias_equipo_id_categoria_seq',
            'cols'  => array('id_categoria', 'nombre_categoria'),
        ),
        array(
            'tabla' => 'equipos',
            'pk'    => 'id_equipo',
            'seq'   => 'equipos_id_equipo_seq',
            'cols'  => array('id_equipo', 'codigo_inventario', 'nombre_equipo', 'estado', 'id_categoria'),
        ),
        array(
            'tabla' => 'materias',
            'pk'    => 'id_materia',
            'seq'   => 'materias_id_materia_seq',
            'cols'  => array('id_materia', 'codigo_materia', 'nombre_materia', 'trayecto'),
        ),
        array(
            'tabla' => 'secciones',
            'pk'    => 'id_seccion',
            'seq'   => 'secciones_id_seccion_seq',
            'cols'  => array('id_seccion', 'codigo_seccion', 'turno'),
        ),
        array(
            'tabla' => 'dias_semana',
            'pk'    => 'id_dia',
            'seq'   => 'dias_semana_id_dia_seq',
            'cols'  => array('id_dia', 'nombre_dia'),
        ),
        array(
            'tabla' => 'reservas_laboratorio',
            'pk'    => 'id_reserva',
            'seq'   => 'reservas_laboratorio_id_reserva_seq',
            'cols'  => array(
                'id_reserva', 'id_usuario', 'id_equipo', 'id_materia',
                'id_seccion', 'id_dia', 'hora_inicio', 'hora_fin', 'estado_reserva',
            ),
        ),
    );
}

/**
 * Divide un script SQL en sentencias respetando comillas y comentarios.
 */
function dbtools_split_sql($sql)
{
    $sentencias = array();
    $buffer = '';
    $len = strlen($sql);
    $comillaSimple = false;
    $comillaDoble = false;
    $backtick = false;
    $linea = false;
    $bloque = false;

    for ($i = 0; $i < $len; $i++) {
        $c = $sql[$i];
        $sig = ($i + 1 < $len) ? $sql[$i + 1] : '';

        if ($linea) {
            if ($c === "\n") {
                $linea = false;
                $buffer .= "\n";
            }
            continue;
        }
        if ($bloque) {
            if ($c === '*' && $sig === '/') {
                $bloque = false;
                $i++;
            }
            continue;
        }
        if ($comillaSimple) {
            $buffer .= $c;
            if ($c === "'") {
                if ($sig === "'") {
                    $buffer .= $sig;
                    $i++;
                } else {
                    $comillaSimple = false;
                }
            }
            continue;
        }
        if ($comillaDoble) {
            $buffer .= $c;
            if ($c === '"') {
                $comillaDoble = false;
            }
            continue;
        }
        if ($backtick) {
            $buffer .= $c;
            if ($c === '`') {
                $backtick = false;
            }
            continue;
        }

        if ($c === "'") {
            $comillaSimple = true;
            $buffer .= $c;
            continue;
        }
        if ($c === '"') {
            $comillaDoble = true;
            $buffer .= $c;
            continue;
        }
        if ($c === '`') {
            $backtick = true;
            $buffer .= $c;
            continue;
        }
        if ($c === '-' && $sig === '-') {
            $linea = true;
            $buffer .= ' ';
            $i++;
            continue;
        }
        if ($c === '/' && $sig === '*') {
            $bloque = true;
            $buffer .= ' ';
            $i++;
            continue;
        }
        if ($c === ';') {
            $t = trim($buffer);
            if ($t !== '') {
                $sentencias[] = $t;
            }
            $buffer = '';
            continue;
        }
        $buffer .= $c;
    }

    $t = trim($buffer);
    if ($t !== '') {
        $sentencias[] = $t;
    }
    return $sentencias;
}

/**
 * Ejecuta un archivo SQL sobre una conexión PDO.
 * Si $soloDdl es true, omite sentencias INSERT (crea únicamente las tablas).
 */
function dbtools_ejecutar_script(PDO $pdo, $archivo, $soloDdl = false)
{
    if (!is_file($archivo)) {
        throw new RuntimeException('No se encontró el script: ' . basename($archivo));
    }
    $contenido = file_get_contents($archivo);
    $sentencias = dbtools_split_sql($contenido);
    $ejecutadas = 0;

    foreach ($sentencias as $indice => $sentencia) {
        if ($soloDdl && preg_match('/^\s*INSERT\s+INTO\b/i', $sentencia)) {
            continue;
        }
        try {
            $pdo->exec($sentencia);
            $ejecutadas++;
        } catch (Throwable $e) {
            $resumen = substr(preg_replace('/\s+/', ' ', $sentencia), 0, 140);
            throw new RuntimeException(
                'Error en la sentencia ' . ($indice + 1) . ' de ' . count($sentencias) . ': ' . $e->getMessage() . ' -> ' . $resumen
            );
        }
    }
    return $ejecutadas;
}

/**
 * Cuenta cuántas de las 10 tablas esperadas existen en MySQL.
 */
function dbtools_contar_tablas_mysql(PDO $pdo, $dbname)
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ? AND table_type = 'BASE TABLE'"
    );
    $stmt->execute(array($dbname));
    return (int) $stmt->fetchColumn();
}

/**
 * Cuenta cuántas tablas base existen en el esquema public de PostgreSQL.
 */
function dbtools_contar_tablas_pgsql(PDO $pdo)
{
    return (int) $pdo->query(
        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE'"
    )->fetchColumn();
}

/**
 * Conecta directamente a la base MySQL configurada. Si no existe aún (entorno
 * local), intenta crearla y reconectar.
 */
function dbtools_asegurar_y_conectar_mysql(array $cfg, $timeout = 8)
{
    try {
        return Database::crearPdoMysql(true, $timeout, $cfg);
    } catch (Throwable $eDirecto) {
        $msg = strtolower($eDirecto->getMessage());
        $esBaseInexistente = (strpos($msg, 'unknown database') !== false || strpos($msg, '1049') !== false);
        if (!$esBaseInexistente) {
            throw $eDirecto;
        }
        $pdoAdmin = Database::crearPdoMysql(false, $timeout, $cfg);
        $dbNombre = preg_replace('/[^A-Za-z0-9_]/', '', (string) $cfg['dbname']);
        if ($dbNombre === '') {
            throw new RuntimeException('Nombre de base de datos MySQL no válido.');
        }
        $pdoAdmin->exec(
            'CREATE DATABASE IF NOT EXISTS `' . $dbNombre . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
        );
        return Database::crearPdoMysql(true, $timeout, $cfg);
    }
}

/**
 * Conecta directamente a la base PostgreSQL configurada. Si no existe aún
 * (entorno local), intenta conectarse a dbname=postgres, crearla y reconectar.
 */
function dbtools_asegurar_y_conectar_pgsql(array $cfg, $timeout = 8)
{
    try {
        return Database::crearPdoPgsql(null, $timeout, $cfg);
    } catch (Throwable $eDirecto) {
        $msg = strtolower($eDirecto->getMessage());
        $esBaseInexistente = (strpos($msg, 'does not exist') !== false || strpos($msg, 'no existe') !== false);
        if (!$esBaseInexistente) {
            throw $eDirecto;
        }
        $pdoAdmin = Database::crearPdoPgsql('postgres', $timeout, $cfg);
        $stmt = $pdoAdmin->prepare('SELECT 1 FROM pg_database WHERE datname = ?');
        $stmt->execute(array($cfg['dbname']));
        if (!$stmt->fetchColumn()) {
            $dbNombre = preg_replace('/[^A-Za-z0-9_]/', '', (string) $cfg['dbname']);
            if ($dbNombre === '') {
                throw new RuntimeException('Nombre de base de datos PostgreSQL no válido.');
            }
            $pdoAdmin->exec('CREATE DATABASE "' . $dbNombre . '"');
        }
        return Database::crearPdoPgsql(null, $timeout, $cfg);
    }
}

/**
 * Normaliza un valor booleano leído desde PostgreSQL o MySQL.
 */
function dbtools_a_bool($valor)
{
    if (is_bool($valor)) {
        return $valor;
    }
    $t = strtolower(trim((string) $valor));
    return in_array($t, array('1', 't', 'true', 'y', 'yes', 'on'), true);
}

/**
 * Crea el esquema en MySQL (solo DDL) y copia todos los registros desde
 * PostgreSQL manteniendo los mismos IDs y alineando AUTO_INCREMENT con las
 * secuencias actuales de PostgreSQL.
 */
function dbtools_sincronizar_pgsql_a_mysql(PDO $pdoPg, PDO $pdoMy, $archivoMysqlSql)
{
    dbtools_ejecutar_script($pdoMy, $archivoMysqlSql, true);

    $pdoMy->exec('SET FOREIGN_KEY_CHECKS = 0');
    $totalFilas = 0;

    try {
        foreach (dbtools_tablas_meta() as $meta) {
            $tabla = $meta['tabla'];
            $pk    = $meta['pk'];
            $seq   = $meta['seq'];
            $cols  = $meta['cols'];

            $listaCols = implode(', ', $cols);
            $filas = $pdoPg->query('SELECT ' . $listaCols . ' FROM ' . $tabla . ' ORDER BY ' . $pk)->fetchAll(PDO::FETCH_ASSOC);

            if (count($filas) > 0) {
                $placeholders = implode(', ', array_fill(0, count($cols), '?'));
                $stmtInsert = $pdoMy->prepare('INSERT INTO `' . $tabla . '` (' . $listaCols . ') VALUES (' . $placeholders . ')');

                foreach ($filas as $fila) {
                    $valores = array();
                    foreach ($cols as $col) {
                        $val = array_key_exists($col, $fila) ? $fila[$col] : null;
                        if ($col === 'bloqueado') {
                            $val = dbtools_a_bool($val) ? 1 : 0;
                        } elseif ($col === 'creado_en' && $val !== null) {
                            // Quita microsegundos y zona horaria si PostgreSQL los devuelve
                            $val = preg_replace('/\.\d+.*$/', '', (string) $val);
                            $val = preg_replace('/[+-]\d{2}(:?\d{2})?$/', '', $val);
                            $val = trim($val);
                        }
                        $valores[] = $val;
                    }
                    $stmtInsert->execute($valores);
                    $totalFilas++;
                }
            }

            // Alinea AUTO_INCREMENT de MySQL exactamente con la secuencia de PostgreSQL.
            $siguienteId = 1;
            try {
                $seqInfo = $pdoPg->query('SELECT last_value, is_called FROM ' . $seq)->fetch(PDO::FETCH_ASSOC);
                if ($seqInfo) {
                    $ultimo = (int) $seqInfo['last_value'];
                    $llamada = dbtools_a_bool($seqInfo['is_called']);
                    $siguienteId = $llamada ? ($ultimo + 1) : $ultimo;
                }
            } catch (Throwable $eSeq) {
                $maxId = (int) $pdoPg->query('SELECT COALESCE(MAX(' . $pk . '), 0) FROM ' . $tabla)->fetchColumn();
                $siguienteId = $maxId + 1;
            }
            if ($siguienteId < 1) {
                $siguienteId = 1;
            }
            $pdoMy->exec('ALTER TABLE `' . $tabla . '` AUTO_INCREMENT = ' . (int) $siguienteId);
        }
    } finally {
        $pdoMy->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    return $totalFilas;
}

/**
 * Crea el esquema en PostgreSQL (solo DDL) y copia todos los registros desde
 * MySQL manteniendo los mismos IDs y alineando las secuencias SERIAL.
 */
function dbtools_sincronizar_mysql_a_pgsql(PDO $pdoMy, PDO $pdoPg, $archivoPgsqlSql)
{
    dbtools_ejecutar_script($pdoPg, $archivoPgsqlSql, true);

    $totalFilas = 0;
    $pdoPg->beginTransaction();

    try {
        foreach (dbtools_tablas_meta() as $meta) {
            $tabla = $meta['tabla'];
            $pk    = $meta['pk'];
            $seq   = $meta['seq'];
            $cols  = $meta['cols'];

            $listaCols = implode(', ', $cols);
            $filas = $pdoMy->query('SELECT ' . $listaCols . ' FROM `' . $tabla . '` ORDER BY `' . $pk . '`')->fetchAll(PDO::FETCH_ASSOC);

            if (count($filas) > 0) {
                $placeholders = implode(', ', array_fill(0, count($cols), '?'));
                $stmtInsert = $pdoPg->prepare('INSERT INTO ' . $tabla . ' (' . $listaCols . ') VALUES (' . $placeholders . ')');

                foreach ($filas as $fila) {
                    foreach ($cols as $idx => $col) {
                        $val = array_key_exists($col, $fila) ? $fila[$col] : null;
                        $pos = $idx + 1;
                        if ($col === 'bloqueado') {
                            $stmtInsert->bindValue($pos, dbtools_a_bool($val), PDO::PARAM_BOOL);
                        } elseif ($val === null) {
                            $stmtInsert->bindValue($pos, null, PDO::PARAM_NULL);
                        } else {
                            $stmtInsert->bindValue($pos, $val);
                        }
                    }
                    $stmtInsert->execute();
                    $totalFilas++;
                }
            }

            $maxId = (int) $pdoPg->query('SELECT COALESCE(MAX(' . $pk . '), 0) FROM ' . $tabla)->fetchColumn();
            if ($maxId > 0) {
                $stmtSeq = $pdoPg->prepare('SELECT setval(?, ?, true)');
                $stmtSeq->execute(array($seq, $maxId));
            } else {
                $stmtSeq = $pdoPg->prepare('SELECT setval(?, 1, false)');
                $stmtSeq->execute(array($seq));
            }
        }
        $pdoPg->commit();
    } catch (Throwable $e) {
        if ($pdoPg->inTransaction()) {
            $pdoPg->rollBack();
        }
        throw $e;
    }

    return $totalFilas;
}
