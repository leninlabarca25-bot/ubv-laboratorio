<?php
/**
 * includes/export.php
 * ------------------------------------------------------------------
 * Generación de descargas sin dependencias externas:
 *   - xlsx_build(): libro de Excel (.xlsx) real, armado como ZIP
 *     sin compresión (no requiere la extensión zip de PHP).
 *   - ReportePdf: PDF 1.4 con encabezado institucional, indicadores
 *     y tablas de varias páginas.
 * ------------------------------------------------------------------
 */

/* ==================================================================
 * Utilidades comunes
 * ================================================================== */

function export_limpiar_nombre($texto)
{
    $texto = (string) $texto;
    if (function_exists('iconv')) {
        $convertido = @iconv('UTF-8', 'ASCII//TRANSLIT', $texto);
        if ($convertido !== false) {
            $texto = $convertido;
        }
    }
    $texto = preg_replace('/[^A-Za-z0-9._-]+/', '_', $texto);
    return trim($texto, '_');
}

/**
 * Envía el archivo al navegador como descarga y termina la petición.
 */
function export_enviar($nombre, $mime, $datos)
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $nombre . '"');
    header('Content-Length: ' . strlen($datos));
    header('Cache-Control: private, max-age=0, no-store');
    header('Pragma: public');
    header('X-Content-Type-Options: nosniff');
    echo $datos;
    exit;
}

/* ==================================================================
 * Excel (.xlsx)
 * ================================================================== */

function xlsx_escape($texto)
{
    return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/**
 * Arma el ZIP (método almacenar, sin compresión) que contiene el .xlsx.
 * Se implementa a mano para no depender de ZipArchive.
 */
function xlsx_zip(array $archivos)
{
    $datos = '';
    $directorio = '';
    $desplazamiento = 0;

    foreach ($archivos as $nombre => $contenido) {
        $crc = crc32($contenido);
        $tam = strlen($contenido);
        $largoNombre = strlen($nombre);

        $local = pack(
            'VvvvvvVVVvv',
            0x04034b50, // firma
            20,         // versión necesaria
            0x0800,     // nombres en UTF-8
            0,          // método: almacenar
            0,          // hora
            0,          // fecha
            $crc,
            $tam,
            $tam,
            $largoNombre,
            0
        ) . $nombre . $contenido;

        $directorio .= pack(
            'VvvvvvvVVVvvvvvVV',
            0x02014b50, // firma del directorio central
            20,         // versión creadora
            20,         // versión necesaria
            0x0800,
            0,
            0,
            0,
            $crc,
            $tam,
            $tam,
            $largoNombre,
            0,
            0,
            0,
            0,
            0,
            $desplazamiento
        ) . $nombre;

        $datos .= $local;
        $desplazamiento += strlen($local);
    }

    $fin = pack(
        'VvvvvVVv',
        0x06054b50,
        0,
        0,
        count($archivos),
        count($archivos),
        strlen($directorio),
        $desplazamiento,
        0
    );

    return $datos . $directorio . $fin;
}

function xlsx_celda($referencia, $valor, $estilo, $numerico = false)
{
    if ($numerico || is_int($valor) || is_float($valor)) {
        $numero = is_int($valor) || is_float($valor)
            ? $valor
            : (is_numeric($valor) ? $valor + 0 : 0);
        return '<c r="' . $referencia . '" s="' . (int) $estilo . '"><v>'
            . number_format((float) $numero, 0, '.', '') . '</v></c>';
    }
    return '<c r="' . $referencia . '" s="' . (int) $estilo . '" t="inlineStr"><is><t xml:space="preserve">'
        . xlsx_escape($valor) . '</t></is></c>';
}

/**
 * Construye un libro de una sola hoja.
 *
 * $bloques admite:
 *   array('titulo' => '...')
 *   array('subtitulo' => '...')
 *   array('meta' => '...')
 *   array('blanco' => true)
 *   array('seccion' => '...')
 *   array('encabezado' => array(...))
 *   array('filas' => array(array(...), ...), 'numeros' => array(2, 3))
 *
 * @return string Contenido binario del .xlsx
 */
function xlsx_build($nombreHoja, array $bloques, array $anchos)
{
    $letras = array('A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J');
    $columnas = max(1, count($anchos));
    $ultima = $letras[$columnas - 1];

    $filasXml = '';
    $combinaciones = array();
    $fila = 1;

    foreach ($bloques as $bloque) {
        if (isset($bloque['titulo'])) {
            $filasXml .= '<row r="' . $fila . '" ht="26" customHeight="1">'
                . xlsx_celda('A' . $fila, $bloque['titulo'], 1) . '</row>';
            $combinaciones[] = 'A' . $fila . ':' . $ultima . $fila;
            $fila++;
        } elseif (isset($bloque['subtitulo'])) {
            $filasXml .= '<row r="' . $fila . '" ht="20" customHeight="1">'
                . xlsx_celda('A' . $fila, $bloque['subtitulo'], 2) . '</row>';
            $combinaciones[] = 'A' . $fila . ':' . $ultima . $fila;
            $fila++;
        } elseif (isset($bloque['meta'])) {
            $filasXml .= '<row r="' . $fila . '" ht="16" customHeight="1">'
                . xlsx_celda('A' . $fila, $bloque['meta'], 3) . '</row>';
            $combinaciones[] = 'A' . $fila . ':' . $ultima . $fila;
            $fila++;
        } elseif (isset($bloque['seccion'])) {
            $filaXml = '<row r="' . $fila . '" ht="20" customHeight="1">';
            $filaXml .= xlsx_celda('A' . $fila, $bloque['seccion'], 7);
            for ($j = 1; $j < $columnas; $j++) {
                $filaXml .= '<c r="' . $letras[$j] . $fila . '" s="7"/>';
            }
            $filaXml .= '</row>';
            $filasXml .= $filaXml;
            $combinaciones[] = 'A' . $fila . ':' . $ultima . $fila;
            $fila++;
        } elseif (!empty($bloque['blanco'])) {
            $filasXml .= '<row r="' . $fila . '"/>';
            $fila++;
        } elseif (isset($bloque['encabezado'])) {
            $filaXml = '<row r="' . $fila . '" ht="20" customHeight="1">';
            foreach ($bloque['encabezado'] as $j => $valor) {
                if ($j >= $columnas) {
                    break;
                }
                $filaXml .= xlsx_celda($letras[$j] . $fila, $valor, 4);
            }
            $filaXml .= '</row>';
            $filasXml .= $filaXml;
            $fila++;
        } elseif (isset($bloque['filas'])) {
            $numeros = isset($bloque['numeros']) ? (array) $bloque['numeros'] : array();
            $alto = 18;
            foreach ($bloque['filas'] as $valores) {
                $largo = 0;
                foreach ($valores as $v) {
                    $largo = max($largo, strlen((string) $v));
                }
                if ($largo > 38) {
                    $alto = 28;
                }
                $filaXml = '<row r="' . $fila . '" ht="' . $alto . '" customHeight="1">';
                foreach ($valores as $j => $valor) {
                    if ($j >= $columnas) {
                        break;
                    }
                    $esNumero = in_array($j, $numeros, true);
                    $filaXml .= xlsx_celda($letras[$j] . $fila, $valor, $esNumero ? 6 : 5, $esNumero);
                }
                $filaXml .= '</row>';
                $filasXml .= $filaXml;
                $fila++;
            }
        }
    }

    $ultimaFila = max(1, $fila - 1);

    $colsXml = '';
    foreach ($anchos as $i => $ancho) {
        $n = $i + 1;
        $colsXml .= '<col min="' . $n . '" max="' . $n . '" width="' . (float) $ancho . '" customWidth="1"/>';
    }

    $mergesXml = '';
    if (count($combinaciones)) {
        $mergesXml = '<mergeCells count="' . count($combinaciones) . '">';
        foreach ($combinaciones as $rango) {
            $mergesXml .= '<mergeCell ref="' . $rango . '"/>';
        }
        $mergesXml .= '</mergeCells>';
    }

    $hoja = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<dimension ref="A1:' . $ultima . $ultimaFila . '"/>'
        . '<sheetViews><sheetView tabSelected="1" workbookViewId="0"/></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="15"/>'
        . '<cols>' . $colsXml . '</cols>'
        . '<sheetData>' . $filasXml . '</sheetData>'
        . $mergesXml
        . '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.2" footer="0.2"/>'
        . '</worksheet>';

    $estilos = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="6">'
        . '<font><sz val="10"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="14"/><color rgb="FF0B3D6B"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FF1F2937"/><name val="Calibri"/></font>'
        . '<font><i/><sz val="9"/><color rgb="FF6B7280"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="10"/><color rgb="FF0B3D6B"/><name val="Calibri"/></font>'
        . '</fonts>'
        . '<fills count="5">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF0B3D6B"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFEEF3F8"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFF7F9FA"/><bgColor indexed="64"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="2">'
        . '<border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border>'
        . '<left style="thin"><color rgb="FFD5DCE4"/></left>'
        . '<right style="thin"><color rgb="FFD5DCE4"/></right>'
        . '<top style="thin"><color rgb="FFD5DCE4"/></top>'
        . '<bottom style="thin"><color rgb="FFD5DCE4"/></bottom>'
        . '<diagonal/>'
        . '</border>'
        . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="9">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="0" fontId="4" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
        . '<alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1">'
        . '<alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1">'
        . '<alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="5" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
        . '<alignment horizontal="left" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="5" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
        . '<alignment horizontal="left" vertical="center"/></xf>'
        . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';

    $libro = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
        . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="' . xlsx_escape($nombreHoja) . '" sheetId="1" r:id="rId1"/></sheets>'
        . '</workbook>';

    $relsLibro = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>';

    $relsRaiz = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';

    $tipos = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '</Types>';

    return xlsx_zip(array(
        '[Content_Types].xml'          => $tipos,
        '_rels/.rels'                  => $relsRaiz,
        'xl/workbook.xml'              => $libro,
        'xl/_rels/workbook.xml.rels'   => $relsLibro,
        'xl/styles.xml'                => $estilos,
        'xl/worksheets/sheet1.xml'     => $hoja,
    ));
}

/* ==================================================================
 * PDF
 * ================================================================== */

class ReportePdf
{
    public $ancho = 595.28;
    public $alto = 841.89;
    public $margen = 42;
    public $y = 0;

    private $titulo = 'Reporte';
    private $meta = '';
    private $paginas = array();
    private $buffer = '';

    public function __construct($titulo, $meta = '')
    {
        $this->titulo = (string) $titulo;
        $this->meta = (string) $meta;
        $this->nuevaPagina();
    }

    /* ------------------------- utilidades ------------------------- */

    private function num($valor)
    {
        return number_format((float) $valor, 2, '.', '');
    }

    private function rgb(array $color)
    {
        return $this->num($color[0]) . ' ' . $this->num($color[1]) . ' ' . $this->num($color[2]);
    }

    private function codificar($texto)
    {
        $texto = (string) $texto;
        $mapa = array(
            '–' => '-', '—' => '-', '“' => '"', '”' => '"',
            '‘' => "'", '’' => "'", '…' => '...', '•' => '-',
        );
        $texto = strtr($texto, $mapa);
        if (function_exists('iconv')) {
            $convertido = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $texto);
            if ($convertido !== false) {
                $texto = $convertido;
            }
        }
        return str_replace(array('\\', '(', ')'), array('\\\\', '\\(', '\\)'), $texto);
    }

    public function largo($texto, $tamano = 9, $negrita = false)
    {
        $caracteres = function_exists('mb_strlen')
            ? mb_strlen((string) $texto, 'UTF-8')
            : strlen((string) $texto);
        $factor = $negrita ? 0.535 : 0.5;
        return $caracteres * $tamano * $factor;
    }

    private function comandoTexto($x, $ySuperior, $texto, $tamano, $negrita, array $color)
    {
        $y = $this->alto - $ySuperior;
        return 'BT /' . ($negrita ? 'F2' : 'F1') . ' ' . $this->num($tamano) . ' Tf '
            . $this->rgb($color) . ' rg 1 0 0 1 ' . $this->num($x) . ' ' . $this->num($y)
            . ' Tm (' . $this->codificar($texto) . ") Tj ET\n";
    }

    public function texto($x, $ySuperior, $texto, $tamano = 9, $negrita = false,
                          array $color = array(0.12, 0.16, 0.20), $alineacion = 'izq', $anchoCaja = 0)
    {
        if ($alineacion === 'der' && $anchoCaja > 0) {
            $x = $x + $anchoCaja - $this->largo($texto, $tamano, $negrita);
        } elseif ($alineacion === 'cen' && $anchoCaja > 0) {
            $x = $x + ($anchoCaja - $this->largo($texto, $tamano, $negrita)) / 2;
        }
        $this->buffer .= $this->comandoTexto($x, $ySuperior, $texto, $tamano, $negrita, $color);
    }

    public function rect($x, $ySuperior, $ancho, $alto, $relleno = null, $borde = null, $grosor = 0.6)
    {
        $y = $this->alto - $ySuperior - $alto;
        if ($relleno !== null) {
            $this->buffer .= $this->rgb($relleno) . ' rg '
                . $this->num($x) . ' ' . $this->num($y) . ' '
                . $this->num($ancho) . ' ' . $this->num($alto) . " re f\n";
        }
        if ($borde !== null) {
            $this->buffer .= $this->num($grosor) . ' w ' . $this->rgb($borde) . ' RG '
                . $this->num($x) . ' ' . $this->num($y) . ' '
                . $this->num($ancho) . ' ' . $this->num($alto) . " re S\n";
        }
    }

    public function linea($x1, $y1, $x2, $y2, array $color = array(0.84, 0.87, 0.90), $grosor = 0.5)
    {
        $this->buffer .= $this->num($grosor) . ' w ' . $this->rgb($color) . ' RG '
            . $this->num($x1) . ' ' . $this->num($this->alto - $y1) . ' m '
            . $this->num($x2) . ' ' . $this->num($this->alto - $y2) . " l S\n";
    }

    public function partirTexto($texto, $tamano, $negrita, $ancho)
    {
        $palabras = preg_split('/\s+/u', trim((string) $texto));
        if (!count($palabras)) {
            return array('');
        }
        $lineas = array();
        $actual = '';
        foreach ($palabras as $palabra) {
            $prueba = $actual === '' ? $palabra : $actual . ' ' . $palabra;
            if ($this->largo($prueba, $tamano, $negrita) > $ancho && $actual !== '') {
                $lineas[] = $actual;
                $actual = $palabra;
            } else {
                $actual = $prueba;
            }
        }
        if ($actual !== '') {
            $lineas[] = $actual;
        }
        return $lineas;
    }

    /* --------------------------- páginas -------------------------- */

    public function nuevaPagina()
    {
        if ($this->buffer !== '') {
            $this->paginas[] = $this->buffer;
        }
        $this->buffer = '';

        $this->rect(0, 0, $this->ancho, 66, array(0.043, 0.239, 0.420));
        $this->rect(0, 66, $this->ancho, 3, array(0.749, 0.102, 0.102));
        $this->texto($this->margen, 25, 'UBV · Sistema de Gestión de Laboratorio', 8,
                     false, array(0.84, 0.90, 0.95));
        $this->texto($this->margen, 49, $this->titulo, 19, true, array(1, 1, 1));
        $this->texto($this->margen, 26, 'Reporte descargable', 8.5, false,
                     array(0.82, 0.88, 0.94), 'der', $this->ancho - 2 * $this->margen);

        if ($this->meta !== '') {
            $this->texto($this->margen, 86, $this->meta, 8, false, array(0.42, 0.46, 0.50));
        }
        $this->y = 102;
    }

    private function espacio($altura)
    {
        if ($this->y + $altura > $this->alto - 62) {
            $this->nuevaPagina();
        }
    }

    /* ------------------------ componentes ------------------------- */

    public function indicadores(array $items)
    {
        $total = count($items);
        if (!$total) {
            return;
        }
        $separacion = 8;
        $ancho = ($this->ancho - 2 * $this->margen - ($total - 1) * $separacion) / $total;
        $alto = 44;
        $x = $this->margen;

        foreach ($items as $etiqueta => $valor) {
            $this->rect($x, $this->y, $ancho, $alto, array(0.933, 0.953, 0.973));
            $this->rect($x, $this->y, 3, $alto, array(0.043, 0.239, 0.420));
            $this->texto($x + 12, $this->y + 19, (string) $valor, 16, true,
                         array(0.043, 0.239, 0.420));
            $textoEtiqueta = function_exists('mb_strtoupper')
                ? mb_strtoupper((string) $etiqueta, 'UTF-8')
                : strtoupper((string) $etiqueta);
            $this->texto($x + 12, $this->y + 33, $textoEtiqueta, 6.8, true,
                         array(0.35, 0.40, 0.45));
            $x += $ancho + $separacion;
        }
        $this->y += $alto + 14;
    }

    private function filaEncabezado($x, array $encabezados, array $anchos, array $alineaciones)
    {
        $alto = 20;
        $this->rect($x, $this->y, array_sum($anchos), $alto, array(0.043, 0.239, 0.420));
        $cx = $x;
        foreach ($encabezados as $i => $texto) {
            $alineacion = isset($alineaciones[$i]) ? $alineaciones[$i] : 'izq';
            $this->texto($cx + 6, $this->y + 13, $texto, 8, true, array(1, 1, 1),
                         $alineacion, $anchos[$i] - 12);
            $cx += $anchos[$i];
        }
        $this->y += $alto;
    }

    private function alturaFila(array $fila, array $anchos, $tamano)
    {
        $maximo = 1;
        foreach ($fila as $i => $valor) {
            $lineas = count($this->partirTexto((string) $valor, $tamano, false, $anchos[$i] - 12));
            if ($lineas > $maximo) {
                $maximo = $lineas;
            }
        }
        return $maximo * ($tamano * 1.30) + 7;
    }

    private function filaCuerpo($x, array $fila, array $anchos, array $alineaciones, $alterna, $alto)
    {
        $total = array_sum($anchos);
        $this->rect($x, $this->y, $total, $alto, $alterna
            ? array(0.969, 0.976, 0.984)
            : array(1, 1, 1));
        $this->linea($x, $this->y + $alto, $x + $total, $this->y + $alto);

        $cx = $x;
        foreach ($fila as $i => $valor) {
            $alineacion = isset($alineaciones[$i]) ? $alineaciones[$i] : 'izq';
            $ancho = $anchos[$i] - 12;
            $lineas = $this->partirTexto((string) $valor, 8.5, false, $ancho);
            $ly = $this->y + 12;
            foreach ($lineas as $linea) {
                $this->texto($cx + 6, $ly, $linea, 8.5, false, array(0.15, 0.19, 0.23),
                             $alineacion, $ancho);
                $ly += 11;
            }
            $cx += $anchos[$i];
        }
        $this->y += $alto;
    }

    public function tabla($titulo, $subtitulo, array $encabezados, array $filas,
                          array $anchos, array $alineaciones = array())
    {
        $this->espacio(58);
        $x = $this->margen;
        $this->texto($x, $this->y + 4, $titulo, 12, true, array(0.043, 0.239, 0.420));
        if ($subtitulo !== '') {
            $this->texto($x, $this->y + 4, $subtitulo, 8, false, array(0.42, 0.46, 0.50),
                         'der', array_sum($anchos));
        }
        $this->y += 18;
        $this->filaEncabezado($x, $encabezados, $anchos, $alineaciones);

        $alterna = false;
        foreach ($filas as $fila) {
            $alto = $this->alturaFila($fila, $anchos, 8.5);
            if ($this->y + $alto > $this->alto - 62) {
                $this->nuevaPagina();
                $this->texto($x, $this->y + 4, $titulo . ' (continuación)', 12, true,
                             array(0.043, 0.239, 0.420));
                $this->y += 18;
                $this->filaEncabezado($x, $encabezados, $anchos, $alineaciones);
                $alterna = false;
            }
            $this->filaCuerpo($x, $fila, $anchos, $alineaciones, $alterna, $alto);
            $alterna = !$alterna;
        }

        if (!count($filas)) {
            $this->rect($x, $this->y, array_sum($anchos), 22, array(1, 1, 1));
            $this->texto($x + 6, $this->y + 14, 'Sin registros.', 8.5, false,
                         array(0.42, 0.46, 0.50));
            $this->y += 22;
        }
        $this->y += 16;
    }

    public function nota($texto)
    {
        $this->espacio(18);
        $this->texto($this->margen, $this->y + 4, $texto, 7.5, false, array(0.45, 0.49, 0.53));
        $this->y += 14;
    }

    /* ---------------------------- salida -------------------------- */

    public function salida()
    {
        if ($this->buffer !== '') {
            $this->paginas[] = $this->buffer;
            $this->buffer = '';
        }
        $total = count($this->paginas);

        for ($i = 0; $i < $total; $i++) {
            $pie = 'UBV · Sistema de Gestión de Laboratorio — ' . $this->titulo;
            $pagina = 'Página ' . ($i + 1) . ' de ' . $total;
            $this->paginas[$i] .= "\n0.86 0.88 0.91 RG 0.5 w "
                . $this->num($this->margen) . ' ' . $this->num($this->alto - 35) . ' m '
                . $this->num($this->ancho - $this->margen) . ' ' . $this->num($this->alto - 35) . " l S\n";
            $this->paginas[$i] .= $this->comandoTexto(
                $this->margen, $this->alto - 23, $pie, 7.5, false, array(0.45, 0.49, 0.53)
            );
            $this->paginas[$i] .= $this->comandoTexto(
                $this->ancho - $this->margen - $this->largo($pagina, 7.5, false),
                $this->alto - 23, $pagina, 7.5, false, array(0.45, 0.49, 0.53)
            );
        }

        $objetos = array();
        $objetos[1] = '<< /Type /Catalog /Pages 2 0 R >>';

        $kids = array();
        for ($i = 0; $i < $total; $i++) {
            $kids[] = (5 + $i) . ' 0 R';
        }
        $objetos[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $total . ' >>';
        $objetos[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objetos[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        for ($i = 0; $i < $total; $i++) {
            $objetos[5 + $i] = '<< /Type /Page /Parent 2 0 R '
                . '/MediaBox [0 0 ' . $this->num($this->ancho) . ' ' . $this->num($this->alto) . '] '
                . '/Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> '
                . '/Contents ' . (5 + $total + $i) . ' 0 R >>';
            $flujo = $this->paginas[$i];
            $objetos[5 + $total + $i] = '<< /Length ' . strlen($flujo) . " >>\nstream\n"
                . $flujo . "\nendstream";
        }

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $posiciones = array();
        $maximo = count($objetos);
        for ($i = 1; $i <= $maximo; $i++) {
            $posiciones[$i] = strlen($pdf);
            $pdf .= $i . " 0 obj\n" . $objetos[$i] . "\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . ($maximo + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $maximo; $i++) {
            $pdf .= sprintf('%010d 00000 n ', $posiciones[$i]) . "\n";
        }
        $pdf .= "trailer\n<< /Size " . ($maximo + 1) . " /Root 1 0 R >>\n"
            . "startxref\n" . $xref . "\n%%EOF";

        return $pdf;
    }
}
