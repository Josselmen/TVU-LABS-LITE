<?php
require_once __DIR__ . '/_formato.php';

$hayDatos = !empty($resumen['hay_datos']);
$titulo_pagina = 'Horarios';
$subtitulo = 'Cuándo mejor responde la audiencia (hora de publicación)';
require __DIR__ . '/_cabecera.php';

if (!$hayDatos): ?>
<div class="tarjeta"><div class="tarjeta-cuerpo tk-vacio"><p>Todavía no hay datos para analizar.</p></div></div>
<?php return; endif;

$bloque = function (string $titulo, array $filas, string $clave, string $primera) use ($grafico, $entero, $compacto) {
    ?>
    <section class="tk-seccion">
        <h2 class="tk-seccion-titulo"><?php echo e($titulo); ?></h2>
        <div class="tk-rejilla tk-rejilla-2">
            <div class="tarjeta"><div class="tarjeta-cuerpo"><div class="tk-lienzo"><canvas data-grafico="<?php echo $grafico([
                'tipo' => 'barra',
                'etiquetas' => array_column($filas, $clave),
                'series' => [['nombre' => 'Interacciones típicas', 'datos' => array_map(fn($f) => (int)$f['mediana'], $filas), 'color' => 'azul']],
            ]); ?>" role="img" aria-label="<?php echo e($titulo); ?>"></canvas></div></div></div>
            <div class="tarjeta">
                <div class="tarjeta-cuerpo p-0">
                    <table class="tabla">
                        <thead><tr><th><?php echo e($primera); ?></th><th>Publicaciones</th><th>Interacciones típicas</th></tr></thead>
                        <tbody>
                        <?php foreach ($filas as $f): ?>
                            <tr>
                                <td><strong><?php echo e($f[$clave]); ?></strong></td>
                                <td><?php echo $entero($f['videos']); ?><?php if ($f['videos'] < Analisis::MINIMO_MUESTRA): ?> <span class="badge badge-info">poca muestra</span><?php endif; ?></td>
                                <td><?php echo $compacto($f['mediana']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>
    <?php
};

$bloque('Momento del día', $resumen['franjas'], 'etiqueta', 'Franja');
$bloque('Día de la semana', $resumen['dias'], 'nombre', 'Día');
