<?php
require_once __DIR__ . '/_formato.php';

$hayDatos = !empty($resumen['hay_datos']);
$titulo_pagina = 'Horarios';
$subtitulo = 'Cuándo se publica y cuándo mejor responde la audiencia';
require __DIR__ . '/_cabecera.php';

if (!$hayDatos): ?>
<div class="tarjeta"><div class="tarjeta-cuerpo tk-vacio"><p>Todavía no hay datos para analizar.</p></div></div>
<?php return; endif;

$tabla = function (array $filas, string $titulo, string $primera) use ($entero, $compacto, $porcentaje) {
    ?>
    <div class="tarjeta">
        <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo"><?php echo e($titulo); ?></h3></div>
        <div class="tarjeta-cuerpo p-0">
            <div class="tabla-responsiva">
                <table class="tabla">
                    <thead><tr><th><?php echo e($primera); ?></th><th>Publicaciones</th><th>Mediana de interacciones</th><th>Conversación</th></tr></thead>
                    <tbody>
                    <?php foreach ($filas as $f): ?>
                        <tr>
                            <td><strong><?php echo e($f['etiqueta'] ?? $f['nombre']); ?></strong></td>
                            <td><?php echo $entero($f['videos']); ?><?php if ($f['videos'] < Analisis::MINIMO_MUESTRA): ?> <span class="badge badge-info">poca muestra</span><?php endif; ?></td>
                            <td><?php echo $compacto($f['mediana']); ?></td>
                            <td><?php echo $porcentaje($f['engagement']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php
};
$barras = fn(array $filas, string $clave) => $grafico([
    'tipo' => 'barra',
    'etiquetas' => array_column($filas, $clave),
    'series' => [['nombre' => 'Mediana de interacciones', 'datos' => array_map(fn($f) => (int)$f['mediana'], $filas), 'color' => 'azul']],
]);
$fd = $resumen['franjas_dia'];
?>

<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Madrugada, mañana, tarde y noche</h2>
    <div class="tk-rejilla tk-rejilla-2">
        <div class="tarjeta"><div class="tarjeta-cuerpo"><div class="tk-lienzo"><canvas data-grafico="<?php echo $barras($fd['franjas'], 'etiqueta'); ?>" role="img" aria-label="Interacciones por momento del día"></canvas></div></div></div>
        <?php $tabla($fd['franjas'], 'Comparación por franja', 'Franja'); ?>
    </div>
</section>

<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Días de la semana</h2>
    <div class="tk-rejilla tk-rejilla-2">
        <div class="tarjeta"><div class="tarjeta-cuerpo"><div class="tk-lienzo"><canvas data-grafico="<?php echo $barras($resumen['dias'], 'nombre'); ?>" role="img" aria-label="Interacciones por día"></canvas></div></div></div>
        <?php $tabla($resumen['dias'], 'Comparación por día', 'Día'); ?>
    </div>
</section>

<section class="tk-seccion">
    <h2 class="tk-seccion-titulo">Mapa de calor</h2>
    <div class="tarjeta">
        <div class="tarjeta-cuerpo">
            <div class="tk-calor-contenedor">
                <table class="tk-calor-tabla">
                    <caption class="tk-solo-lectores">Mediana de interacciones por día y hora de publicación</caption>
                    <thead><tr><th scope="col"></th><?php for ($h = 0; $h < 24; $h++): ?><th scope="col"><?php echo sprintf('%02d', $h); ?></th><?php endfor; ?></tr></thead>
                    <tbody>
                    <?php foreach ($dias as $d => $nombreDia): ?>
                        <tr>
                            <th scope="row"><?php echo e(mb_substr($nombreDia, 0, 3)); ?></th>
                            <?php for ($h = 0; $h < 24; $h++): $celda = $resumen['mapa_calor'][$d][$h]; ?>
                                <td class="tk-calor" data-nivel="<?php echo (int)$celda['nivel']; ?>" title="<?php echo e($nombreDia . ' ' . sprintf('%02d:00', $h) . ' · ' . $celda['videos'] . ' publicaciones' . ($celda['mediana'] !== null ? ' · mediana ' . $entero($celda['mediana']) : '')); ?>"><?php echo $celda['nivel'] > 0 ? $corto($celda['mediana']) : ''; ?></td>
                            <?php endfor; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="tk-nota">Hora de publicación. Las celdas con menos de 3 publicaciones no se colorean.</p>
        </div>
    </div>
</section>
