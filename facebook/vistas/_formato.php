<?php
// Formatos y piezas comunes de las pantallas de Facebook (comparte los formateadores de TikTok).

// El archivo compartido espera $opciones (interruptor de videos virales), que Facebook no tiene.
$opciones = null;
require_once RAIZ . '/tiktok/vistas/_formato.php';

$tipoNombre = ['foto' => 'Foto', 'video' => 'Video', 'reel' => 'Reel', 'enlace' => 'Enlace', 'texto' => 'Texto'];

$hace = function (?string $f): string {
    if (!$f) {
        return '—';
    }
    $s = max(0, time() - (int)strtotime($f));
    if ($s < 90) {
        return 'hace un momento';
    }
    if ($s < 3600) {
        return 'hace ' . intdiv($s, 60) . ' min';
    }
    return $s < 86400 ? 'hace ' . intdiv($s, 3600) . ' h' : 'hace ' . intdiv($s, 86400) . ' d';
};

/** Miniatura + texto enlazado de una publicación. */
$publicacion = function (array $v, int $largo = 90) {
    $texto = $v['descripcion'] !== '' ? mb_substr($v['descripcion'], 0, $largo) : '(publicación sin texto)';
    ?>
    <div class="tk-video">
        <?php if ($v['portada'] !== ''): ?>
            <img class="tk-miniatura" src="<?php echo e($v['portada']); ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
        <?php else: ?>
            <span class="tk-miniatura tk-miniatura-rota"></span>
        <?php endif; ?>
        <?php if ($v['url'] !== ''): ?>
            <a href="<?php echo e($v['url']); ?>" target="_blank" rel="noopener" class="tk-video-texto"><?php echo e($texto); ?></a>
        <?php else: ?>
            <span class="tk-video-texto"><?php echo e($texto); ?></span>
        <?php endif; ?>
    </div>
    <?php
};

/** Tabla de publicaciones. $columnas: [título => función(publicación) que devuelve el texto de la celda]. */
$tablaFb = function (array $lista, string $titulo, array $columnas, string $nota = '') use ($publicacion, $fecha) {
    ?>
    <div class="tarjeta">
        <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo"><?php echo e($titulo); ?></h3></div>
        <div class="tarjeta-cuerpo p-0">
            <?php if (!$lista): ?>
                <p class="tk-vacio">No hay publicaciones para mostrar.</p>
            <?php else: ?>
            <div class="tabla-responsiva">
                <table class="tabla tk-tabla-videos">
                    <thead><tr><th>Publicación</th><th>Fecha</th><?php foreach (array_keys($columnas) as $c): ?><th><?php echo e($c); ?></th><?php endforeach; ?></tr></thead>
                    <tbody>
                    <?php foreach ($lista as $v): ?>
                        <tr>
                            <td><?php $publicacion($v, 80); ?></td>
                            <td><?php echo $fecha($v['fecha']); ?></td>
                            <?php foreach ($columnas as $valor): ?><td><?php echo e($valor($v)); ?></td><?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
            <?php if ($nota !== ''): ?><p class="tk-nota tk-nota-tabla"><?php echo e($nota); ?></p><?php endif; ?>
        </div>
    </div>
    <?php
};
