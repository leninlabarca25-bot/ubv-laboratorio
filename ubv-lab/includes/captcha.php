<?php
/**
 * includes/captcha.php
 * ------------------------------------------------------------------
 * Captcha propio, sin librerías externas ni conexión a internet.
 *
 *   - La imagen se dibuja píxel a píxel con una fuente de 5×7 y se
 *     entrega como PNG (el proyecto no tiene GD, así que el PNG se
 *     arma a mano con zlib).
 *   - El texto se guarda en la sesión, nunca en el HTML.
 *   - Se invalida al primer acierto, vence a los 5 minutos y aplica
 *     un bloqueo temporal tras varios fallos.
 * ------------------------------------------------------------------
 */

/** Caracteres usados. Se excluyen los ambiguos (0/O, 1/I, 2/Z, 5/S, 8/B). */
function captcha_abecedario()
{
    return 'ACDEFGHJKLMNPQRTUVWXY34679';
}

/** Retrato de cada carácter en una matriz de 5×7. */
function captcha_fuente()
{
    static $fuente = null;
    if ($fuente !== null) {
        return $fuente;
    }

    $fuente = array(
        'A' => array('.###.', '#...#', '#...#', '#####', '#...#', '#...#', '#...#'),
        'C' => array('.###.', '#...#', '#....', '#....', '#....', '#...#', '.###.'),
        'D' => array('####.', '#...#', '#...#', '#...#', '#...#', '#...#', '####.'),
        'E' => array('#####', '#....', '#....', '####.', '#....', '#....', '#####'),
        'F' => array('#####', '#....', '#....', '####.', '#....', '#....', '#....'),
        'G' => array('.###.', '#...#', '#....', '#.###', '#...#', '#...#', '.###.'),
        'H' => array('#...#', '#...#', '#...#', '#####', '#...#', '#...#', '#...#'),
        'J' => array('..###', '...#.', '...#.', '...#.', '...#.', '#..#.', '.##..'),
        'K' => array('#...#', '#..#.', '#.#..', '##...', '#.#..', '#..#.', '#...#'),
        'L' => array('#....', '#....', '#....', '#....', '#....', '#....', '#####'),
        'M' => array('#...#', '##.##', '#.#.#', '#...#', '#...#', '#...#', '#...#'),
        'N' => array('#...#', '##..#', '#.#.#', '#..##', '#...#', '#...#', '#...#'),
        'P' => array('####.', '#...#', '#...#', '####.', '#....', '#....', '#....'),
        'Q' => array('.###.', '#...#', '#...#', '#...#', '#.#.#', '#..#.', '.##.#'),
        'R' => array('####.', '#...#', '#...#', '####.', '#.#..', '#..#.', '#...#'),
        'T' => array('#####', '..#..', '..#..', '..#..', '..#..', '..#..', '..#..'),
        'U' => array('#...#', '#...#', '#...#', '#...#', '#...#', '#...#', '.###.'),
        'V' => array('#...#', '#...#', '#...#', '#...#', '#...#', '.#.#.', '..#..'),
        'W' => array('#...#', '#...#', '#...#', '#.#.#', '#.#.#', '##.##', '#...#'),
        'X' => array('#...#', '#...#', '.#.#.', '..#..', '.#.#.', '#...#', '#...#'),
        'Y' => array('#...#', '#...#', '.#.#.', '..#..', '..#..', '..#..', '..#..'),
        '3' => array('####.', '....#', '....#', '.###.', '....#', '....#', '####.'),
        '4' => array('...#.', '..##.', '.#.#.', '#..#.', '#####', '...#.', '...#.'),
        '6' => array('..##.', '.#...', '#....', '####.', '#...#', '#...#', '.###.'),
        '7' => array('#####', '....#', '...#.', '..#..', '.#...', '.#...', '.#...'),
        '9' => array('.###.', '#...#', '#...#', '.####', '....#', '...#.', '.##..'),
    );

    return $fuente;
}

/* ==================================================================
 * Estado en la sesión
 * ================================================================== */

function captcha_clave($contexto)
{
    $contexto = strtolower((string) $contexto);
    $contexto = preg_replace('/[^a-z0-9_]/', '', $contexto);
    return 'captcha_' . $contexto;
}

/** Genera un reto nuevo y devuelve sus datos. */
function captcha_crear($contexto)
{
    $abecedario = captcha_abecedario();
    $largo = strlen($abecedario);
    $texto = '';
    for ($i = 0; $i < 5; $i++) {
        $texto .= $abecedario[random_int(0, $largo - 1)];
    }

    $datos = array(
        'texto'  => $texto,
        'creado' => time(),
        'exp'    => time() + 300,
        'token'  => bin2hex(random_bytes(6)),
    );
    $_SESSION[captcha_clave($contexto)] = $datos;
    return $datos;
}

function captcha_datos($contexto)
{
    $clave = captcha_clave($contexto);
    return isset($_SESSION[$clave]) && is_array($_SESSION[$clave]) ? $_SESSION[$clave] : null;
}

/** Devuelve un reto vigente; si no existe o venció, crea uno nuevo. */
function captcha_asegurar($contexto)
{
    $datos = captcha_datos($contexto);
    if (!$datos || time() > (int) $datos['exp']) {
        return captcha_crear($contexto);
    }
    return $datos;
}

/** Marca única del reto, usada para evitar que el navegador cachee la imagen. */
function captcha_token($contexto)
{
    $datos = captcha_asegurar($contexto);
    return (string) $datos['token'];
}

/** Fallos recientes (últimos 10 minutos) del usuario actual. */
function captcha_fallos()
{
    $ahora = time();
    $fallos = isset($_SESSION['captcha_fallos']) && is_array($_SESSION['captcha_fallos'])
        ? $_SESSION['captcha_fallos']
        : array();

    $vigentes = array();
    foreach ($fallos as $marca) {
        if ((int) $marca > $ahora - 600) {
            $vigentes[] = (int) $marca;
        }
    }
    $_SESSION['captcha_fallos'] = $vigentes;
    return $vigentes;
}

function captcha_bloqueado()
{
    return isset($_SESSION['captcha_bloqueo']) && time() < (int) $_SESSION['captcha_bloqueo'];
}

/**
 * Valida la respuesta del usuario.
 *
 * @return string ok | vacio | invalido | expirado | bloqueado
 */
function captcha_validar($contexto, $valor)
{
    if (captcha_bloqueado()) {
        return 'bloqueado';
    }

    $clave = captcha_clave($contexto);
    $datos = captcha_datos($contexto);
    if (!$datos) {
        return 'expirado';
    }
    if (time() > (int) $datos['exp']) {
        unset($_SESSION[$clave]);
        return 'expirado';
    }

    $valor = strtoupper(trim((string) $valor));
    $demasiadoRapido = (time() - (int) $datos['creado']) < 1;

    if (!$demasiadoRapido && $valor !== '' && hash_equals((string) $datos['texto'], $valor)) {
        unset($_SESSION[$clave]);
        return 'ok';
    }

    /* Fallo: se acumula para el bloqueo temporal. */
    $fallos = captcha_fallos();
    $fallos[] = time();
    $_SESSION['captcha_fallos'] = $fallos;

    if (count($fallos) >= 8) {
        unset($_SESSION[$clave]);
        $_SESSION['captcha_bloqueo'] = time() + 300;
        return 'bloqueado';
    }

    /* Se renueva la imagen para que el siguiente intento use un código nuevo. */
    captcha_crear($contexto);
    return $valor === '' ? 'vacio' : 'invalido';
}

/* ==================================================================
 * Dibujo de la imagen (PNG sin GD)
 * ================================================================== */

function captcha_pixel(&$imagen, $x, $y, array $color)
{
    $alto = count($imagen);
    $ancho = count($imagen[0]);
    if ($x < 0 || $y < 0 || $x >= $ancho || $y >= $alto) {
        return;
    }
    $imagen[$y][$x] = $color;
}

function captcha_rect(&$imagen, $x, $y, $ancho, $alto, array $color)
{
    for ($dy = 0; $dy < $alto; $dy++) {
        for ($dx = 0; $dx < $ancho; $dx++) {
            captcha_pixel($imagen, $x + $dx, $y + $dy, $color);
        }
    }
}

function captcha_linea(&$imagen, $x0, $y0, $x1, $y1, array $color)
{
    $dx = abs($x1 - $x0);
    $dy = abs($y1 - $y0);
    $pasoX = $x0 < $x1 ? 1 : -1;
    $pasoY = $y0 < $y1 ? 1 : -1;
    $error = $dx - $dy;

    while (true) {
        captcha_pixel($imagen, $x0, $y0, $color);
        if ($x0 === $x1 && $y0 === $y1) {
            break;
        }
        $doble = 2 * $error;
        if ($doble > -$dy) {
            $error -= $dy;
            $x0 += $pasoX;
        }
        if ($doble < $dx) {
            $error += $dx;
            $y0 += $pasoY;
        }
    }
}

function captcha_chunk_png($tipo, $datos)
{
    return pack('N', strlen($datos)) . $tipo . $datos . pack('N', crc32($tipo . $datos));
}

/** Devuelve los bytes PNG del texto indicado. */
function captcha_png($texto)
{
    $texto = strtoupper((string) $texto);
    $fuente = captcha_fuente();
    $ancho = 240;
    $alto = 72;

    /* Fondo con degradado vertical suave. */
    $imagen = array();
    for ($y = 0; $y < $alto; $y++) {
        $t = $y / ($alto - 1);
        $fila = array();
        for ($x = 0; $x < $ancho; $x++) {
            $fila[] = array(
                (int) round(247 - 13 * $t),
                (int) round(250 - 10 * $t),
                (int) round(253 - 5 * $t),
            );
        }
        $imagen[] = $fila;
    }

    /* Ruido de fondo: puntos claros. */
    for ($i = 0; $i < 110; $i++) {
        $gris = random_int(203, 226);
        captcha_pixel($imagen, random_int(0, $ancho - 1), random_int(0, $alto - 1), array($gris, $gris + 3, $gris + 7));
    }

    /* Líneas tenues que estorban sin tapar el texto. */
    for ($i = 0; $i < 5; $i++) {
        $color = array(random_int(168, 196), random_int(176, 204), random_int(188, 214));
        captcha_linea(
            $imagen,
            random_int(0, 30),
            random_int(0, $alto - 1),
            random_int($ancho - 31, $ancho - 1),
            random_int(0, $alto - 1),
            $color
        );
    }

    /* Paleta de trazos oscuros. */
    $paleta = array(
        array(11, 61, 107),
        array(15, 82, 96),
        array(122, 32, 48),
        array(84, 90, 25),
        array(84, 46, 122),
        array(45, 55, 70),
    );

    $caracteres = preg_split('//u', $texto, -1, PREG_SPLIT_NO_EMPTY);
    $escalas = array();
    $total = 0;
    foreach ($caracteres as $i => $caracter) {
        if (!isset($fuente[$caracter])) {
            continue;
        }
        $escala = random_int(6, 7);
        $escalas[$i] = $escala;
        $total += 5 * $escala;
    }
    $separacion = 4;
    $total += $separacion * max(0, count($escalas) - 1);

    $x = (int) max(8, round(($ancho - $total) / 2));

    foreach ($caracteres as $i => $caracter) {
        if (!isset($escalas[$i])) {
            continue;
        }
        $escala = $escalas[$i];
        $color = $paleta[random_int(0, count($paleta) - 1)];
        $baseY = (int) round(($alto - 7 * $escala) / 2) + random_int(-5, 4);
        $inclinacion = $escala * 0.20;

        /* Sombra suave para dar volumen. */
        foreach ($fuente[$caracter] as $gy => $linea) {
            $desplazamiento = (int) round((6 - $gy) * $inclinacion);
            for ($gx = 0; $gx < 5; $gx++) {
                if ($linea[$gx] !== '#') {
                    continue;
                }
                captcha_rect(
                    $imagen,
                    $x + $gx * $escala + $desplazamiento + 2,
                    $baseY + $gy * $escala + 2,
                    $escala,
                    $escala,
                    array(206, 213, 222)
                );
            }
        }

        /* Trazo principal. */
        foreach ($fuente[$caracter] as $gy => $linea) {
            $desplazamiento = (int) round((6 - $gy) * $inclinacion);
            for ($gx = 0; $gx < 5; $gx++) {
                if ($linea[$gx] !== '#') {
                    continue;
                }
                captcha_rect(
                    $imagen,
                    $x + $gx * $escala + $desplazamiento,
                    $baseY + $gy * $escala,
                    $escala,
                    $escala,
                    $color
                );
            }
        }

        $x += 5 * $escala + $separacion + random_int(0, 3);
    }

    /* Marco exterior. */
    captcha_rect($imagen, 0, 0, $ancho, 1, array(196, 205, 215));
    captcha_rect($imagen, 0, $alto - 1, $ancho, 1, array(196, 205, 215));
    captcha_rect($imagen, 0, 0, 1, $alto, array(196, 205, 215));
    captcha_rect($imagen, $ancho - 1, 0, 1, $alto, array(196, 205, 215));

    /* Empaquetado PNG (color RGB de 8 bits). */
    $crudo = '';
    for ($y = 0; $y < $alto; $y++) {
        $crudo .= "\x00";
        for ($x = 0; $x < $ancho; $x++) {
            $crudo .= pack('C3', $imagen[$y][$x][0], $imagen[$y][$x][1], $imagen[$y][$x][2]);
        }
    }

    $ihdr = pack('NNCCCCC', $ancho, $alto, 8, 2, 0, 0, 0);
    $idat = gzcompress($crudo, 9);

    return "\x89PNG\r\n\x1a\n"
        . captcha_chunk_png('IHDR', $ihdr)
        . captcha_chunk_png('IDAT', $idat)
        . captcha_chunk_png('IEND', '');
}

/* ==================================================================
 * Interfaz
 * ================================================================== */

/**
 * HTML del bloque de captcha. Debe imprimirse dentro del <form>.
 */
function captcha_html($contexto, $etiqueta = 'Verificación de seguridad')
{
    $esc = function ($valor) {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    };

    if (captcha_bloqueado()) {
        return '<div class="alert alert-warning py-2 mb-3">'
            . '<i class="bi bi-clock-history me-1"></i>'
            . 'Demasiados intentos fallidos. Espere unos minutos y vuelva a intentarlo.'
            . '</div>';
    }

    $token = captcha_token($contexto);
    $url = 'captcha.php?c=' . rawurlencode($contexto) . '&amp;t=' . rawurlencode($token);

    return '<div class="captcha-widget">'
        . '<label class="form-label" for="captcha">' . $esc($etiqueta) . '</label>'
        . '<div class="captcha-caja">'
        . '<img src="' . $url . '" alt="Código de verificación" id="captchaImg"'
        . ' class="captcha-img" width="240" height="72">'
        . '<button type="button" class="btn btn-outline-secondary btn-sm" id="captchaRefresh"'
        . ' title="Generar un código nuevo" aria-label="Generar un código nuevo">'
        . '<i class="bi bi-arrow-clockwise"></i></button>'
        . '</div>'
        . '<input type="text" class="form-control" id="captcha" name="captcha"'
        . ' autocomplete="off" autocapitalize="characters" spellcheck="false"'
        . ' maxlength="5" placeholder="Escriba los 5 caracteres" required>'
        . '<div class="form-text">Código de 5 caracteres. No distingue mayúsculas de minúsculas.</div>'
        . '</div>';
}
