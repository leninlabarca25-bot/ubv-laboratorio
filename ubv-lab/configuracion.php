<?php
/**
 * configuracion.php · Preferencias
 * Color principal del sistema (--primary-color). La preferencia se
 * guarda en configuracion_usuario dentro de MySQL y PostgreSQL.
 */
require __DIR__ . '/includes/session.php';
require_auth();
require __DIR__ . '/config/Database.php';

$db = new Database();
csrf_check();

$colorActual = isset($_SESSION['color_tema']) ? (string) $_SESSION['color_tema'] : COLOR_DEFECTO;
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $colorActual)) {
    $colorActual = COLOR_DEFECTO;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['accion']) ? $_POST['accion'] : '') === 'color') {
    $color = '';
    if (isset($_POST['preset']) && $_POST['preset'] !== '') {
        $color = (string) $_POST['preset'];
    } elseif (isset($_POST['color'])) {
        $color = (string) $_POST['color'];
    }

    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
        flash_set('error', 'Color no válido. Use el formato hexadecimal #RRGGBB.');
    } else {
        try {
            $existe = (int) db_scalar(
                $db,
                'SELECT COUNT(*) FROM configuracion_usuario WHERE id_usuario = ?',
                array((int) $_SESSION['usuario_id'])
            );
            if ($existe > 0) {
                $db->executeDual(
                    'UPDATE configuracion_usuario SET color_tema = ? WHERE id_usuario = ?',
                    array($color, (int) $_SESSION['usuario_id'])
                );
            } else {
                $db->executeDual(
                    'INSERT INTO configuracion_usuario (id_usuario, color_tema) VALUES (?, ?)',
                    array((int) $_SESSION['usuario_id'], $color)
                );
            }
            $_SESSION['color_tema'] = $color;
            flash_set('success', 'Color principal actualizado en MySQL y PostgreSQL.');
        } catch (Throwable $e) {
            error_log('[preferencias] ' . $e->getMessage());
            flash_set('error', 'No fue posible guardar el color. Verifique que ambos motores estén activos.');
        }
    }
    redirigir('configuracion.php');
}

$paleta = array(
    '#0b3d6b' => 'Azul institucional',
    '#1f4e79' => 'Azul académico',
    '#123f5a' => 'Petróleo',
    '#0f5257' => 'Verde azulado',
    '#14532d' => 'Verde institucional',
    '#334155' => 'Pizarra',
    '#3f3f46' => 'Grafito',
    '#4c1d24' => 'Borgoña',
    '#5b3a1e' => 'Marrón',
    '#312e81' => 'Índigo',
);

$nombreUsuario = trim(
    (isset($_SESSION['nombre']) ? $_SESSION['nombre'] : '') . ' ' .
    (isset($_SESSION['apellido']) ? $_SESSION['apellido'] : '')
);

$pageTitle  = 'Preferencias';
$activePage = 'configuracion';
require __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <div>
        <h1 class="page-title">Preferencias</h1>
        <p class="page-meta">Apariencia institucional y datos de la sesión activa.</p>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="panel h-100">
            <div class="panel-head">
                <h2 class="panel-title"><i class="bi bi-palette"></i>Color principal del sistema</h2>
                <span class="panel-note">Se aplica a toda la interfaz</span>
            </div>
            <div class="panel-body">
                <form method="post">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="accion" value="color">

                    <label class="form-label">Colores institucionales</label>
                    <div class="swatch-grid mb-4">
                        <?php foreach ($paleta as $color => $nombre): ?>
                            <button type="submit" name="preset" value="<?php echo e($color); ?>"
                                    class="swatch <?php echo strcasecmp($color, $colorActual) === 0 ? 'active' : ''; ?>"
                                    style="--sw: <?php echo e($color); ?>;"
                                    title="<?php echo e($nombre . ' · ' . $color); ?>"
                                    aria-label="Aplicar <?php echo e($nombre); ?>"></button>
                        <?php endforeach; ?>
                    </div>

                    <hr>

                    <div class="row g-3 align-items-end">
                        <div class="col-md-6">
                            <label class="form-label" for="colorLibre">Selector libre</label>
                            <div class="input-group">
                                <input type="color" class="form-control form-control-color" id="colorLibre" name="color"
                                       value="<?php echo e($colorActual); ?>" data-color-input title="Elegir color">
                                <span class="input-group-text" style="font-family: Consolas, monospace;">
                                    <?php echo e(strtoupper($colorActual)); ?>
                                </span>
                            </div>
                            <div class="form-text">Elija un color y guarde para aplicarlo.</div>
                        </div>
                        <div class="col-md-6 text-md-end">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check2-circle me-1"></i>Guardar color
                            </button>
                        </div>
                    </div>
                </form>
            </div>
            <div class="panel-foot">
                <i class="bi bi-database-check me-1"></i>
                La preferencia se almacena en <strong>configuracion_usuario</strong> de MySQL y PostgreSQL.
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="panel h-100">
            <div class="panel-head">
                <h2 class="panel-title"><i class="bi bi-eye"></i>Vista previa</h2>
            </div>
            <div class="panel-body">
                <div class="color-preview mb-3">
                    UBV · Laboratorio
                </div>
                <div class="d-flex flex-wrap gap-2 align-items-center mb-4">
                    <button type="button" class="btn btn-primary btn-sm">
                        <i class="bi bi-check2 me-1"></i>Acción principal
                    </button>
                    <span class="tag tag-ok">Operativo</span>
                    <span class="tag tag-warn">En mantenimiento</span>
                </div>

                <hr>

                <dl class="row mb-0" style="font-size: .78rem;">
                    <dt class="col-5 text-muted fw-normal">Responsable</dt>
                    <dd class="col-7 mb-1 fw-semibold"><?php echo e($nombreUsuario); ?></dd>
                    <dt class="col-5 text-muted fw-normal">Cédula</dt>
                    <dd class="col-7 mb-1 num"><?php echo e(isset($_SESSION['cedula']) ? $_SESSION['cedula'] : ''); ?></dd>
                    <dt class="col-5 text-muted fw-normal">Rol</dt>
                    <dd class="col-7 mb-1"><?php echo e(rol_actual()); ?></dd>
                    <dt class="col-5 text-muted fw-normal">Color actual</dt>
                    <dd class="col-7 mb-0" style="font-family: Consolas, monospace;"><?php echo e(strtoupper($colorActual)); ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
