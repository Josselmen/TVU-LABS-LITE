<?php
require_once __DIR__ . '/_formato.php';

$titulo_pagina = 'Seguimiento';
$subtitulo = 'Cómo crecen las vistas y los me gusta de cada video durante sus primeros ' . $ventana_dias . ' días';
$con_filtro = false;
require __DIR__ . '/_cabecera.php';

$estadosNombre = ['completado' => 'Completada', 'parcial' => 'Parcial', 'error' => 'Con error', 'ejecutando' => 'En curso'];
$estadosClase = ['completado' => 'badge-ok', 'parcial' => 'badge-alerta', 'error' => 'badge-alerta', 'ejecutando' => 'badge-info'];
$edadTexto = fn(float $dias) => $dias < 1 ? 'hoy' : ($dias < 2 ? 'ayer' : 'hace ' . (int)floor($dias) . ' días');
?>

<section class="tk-seccion" aria-labelledby="sg-estado">
    <h2 class="tk-seccion-titulo" id="sg-estado">Capturas guardadas</h2>
    <div class="tk-kpis">
        <article class="tk-kpi tk-kpi-principal">
            <span class="tk-kpi-etiqueta">Videos en seguimiento</span>
            <strong class="tk-kpi-valor"><?php echo $entero(count($seguidos)); ?></strong>
            <span class="tk-kpi-detalle">Publicados en los últimos <?php echo (int)$ventana_dias; ?> días</span>
        </article>
        <article class="tk-kpi">
            <span class="tk-kpi-etiqueta">Capturas</span>
            <strong class="tk-kpi-valor"><?php echo $entero($historial['capturas']); ?></strong>
            <span class="tk-kpi-detalle">Cada una es una foto de las métricas de un video</span>
        </article>
        <article class="tk-kpi">
            <span class="tk-kpi-etiqueta">Videos con historial</span>
            <strong class="tk-kpi-valor"><?php echo $entero($historial['videos']); ?></strong>
            <span class="tk-kpi-detalle">Con al menos una captura</span>
        </article>
        <article class="tk-kpi">
            <span class="tk-kpi-etiqueta">Primera captura</span>
            <strong class="tk-kpi-valor tk-kpi-valor-chico"><?php echo $fechaHora($historial['primera']); ?></strong>
            <span class="tk-kpi-detalle"><?php echo $entero($historial['fechas']); ?> día<?php echo $historial['fechas'] === 1 ? '' : 's'; ?> con lecturas</span>
        </article>
        <article class="tk-kpi">
            <span class="tk-kpi-etiqueta">Última captura</span>
            <strong class="tk-kpi-valor tk-kpi-valor-chico"><?php echo $fechaHora($historial['ultima']); ?></strong>
            <span class="tk-kpi-detalle"><?php echo e($hace($historial['ultima'])); ?></span>
        </article>
    </div>
    <p class="tk-nota">
        Cada video se vuelve a leer en cada actualización durante sus primeros <?php echo (int)$ventana_dias; ?> días y se guarda una captura (como máximo cada <?php echo YtHistorial::CADA_HORAS; ?> horas, aunque no haya cambiado).
        Pasado ese tiempo se relee cada <?php echo (int)(configuracion('youtube')['viejos_dias'] ?? 7); ?> días y solo se guarda si algo cambió.
        <?php if ($auto_horas > 0): ?>La actualización corre sola cada <?php echo (int)$auto_horas; ?> horas al abrir esta pantalla.<?php endif; ?>
        Los videos nuevos se registran apenas aparecen en el canal.
    </p>
</section>

<?php if (!$seguidos): ?>
<div class="tarjeta">
    <div class="tarjeta-cuerpo tk-vacio">
        <h2>No hay videos publicados en los últimos <?php echo (int)$ventana_dias; ?> días</h2>
        <p>Cuando el canal suba un video nuevo aparecerá aquí en la siguiente actualización y se seguirá su evolución día a día.</p>
    </div>
</div>
<?php else: ?>

<section class="tk-seccion" aria-labelledby="sg-lista">
    <h2 class="tk-seccion-titulo" id="sg-lista">Subidos recientemente</h2>
    <div class="tarjeta">
        <div class="tarjeta-cuerpo p-0">
            <div class="tabla-responsiva">
                <table class="tabla tk-tabla-videos">
                    <thead><tr><th>Video</th><th>Publicado</th><th>Vistas</th><th>Me gusta</th><th>Vistas / día</th><th>Ritmo reciente</th><th>Capturas</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($seguidos as $s): $v = $s['video']; ?>
                        <tr>
                            <td>
                                <div class="tk-video">
                                    <img class="tk-miniatura" src="<?php echo e($v['portada']); ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
                                    <div>
                                        <a href="<?php echo e($v['url']); ?>" target="_blank" rel="noopener" class="tk-video-texto"><?php echo e(mb_substr($v['descripcion'] !== '' ? $v['descripcion'] : 'Sin título', 0, 80)); ?></a>
                                        <span class="badge badge-info"><?php echo e($tipoNombre[$v['tipo']] ?? 'Video'); ?></span>
                                    </div>
                                </div>
                            </td>
                            <td><?php echo $fecha($v['fecha']); ?><br><span class="tk-secundario"><?php echo e($edadTexto($s['edad_dias'])); ?></span></td>
                            <td><strong><?php echo $entero($v['vistas']); ?></strong></td>
                            <td><?php echo $entero($v['likes']); ?></td>
                            <td><?php echo $decimal($s['ritmo_historico'], 1); ?></td>
                            <td>
                                <?php if ($s['ritmo_dia'] !== null): ?>
                                    <strong><?php echo $decimal($s['ritmo_dia'], 1); ?></strong> / día<br>
                                    <span class="tk-secundario">+<?php echo $entero($s['vistas_ganadas']); ?> vistas desde la 1.ª captura</span>
                                <?php else: ?>
                                    <span class="tk-secundario">Esperando una 2.ª captura</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $entero($s['capturas']); ?></td>
                            <td><a class="boton boton-pequeno boton-secundario" href="<?php echo url('youtube/seguimiento') . '?video=' . e($v['id']); ?>">Ver evolución</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="tk-nota tk-nota-tabla">«Vistas / día» es el promedio desde la publicación; «Ritmo reciente» es lo que ganó entre su primera y su última captura.</p>
        </div>
    </div>
</section>

<?php if ($video_elegido && $serie): ?>
<section class="tk-seccion" aria-labelledby="sg-video">
    <h2 class="tk-seccion-titulo" id="sg-video">Evolución de un video</h2>
    <p class="tk-nota tk-nota-superior"><a href="<?php echo e($video_elegido['url']); ?>" target="_blank" rel="noopener"><?php echo e(mb_substr($video_elegido['descripcion'] !== '' ? $video_elegido['descripcion'] : 'Sin título', 0, 120)); ?></a> · publicado el <?php echo $fecha($video_elegido['fecha']); ?></p>
    <div class="tk-rejilla tk-rejilla-2">
        <div class="tarjeta">
            <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Vistas y me gusta en cada captura</h3></div>
            <div class="tarjeta-cuerpo">
                <?php if (count($serie) >= 2): ?>
                <div class="tk-lienzo">
                    <canvas data-grafico="<?php echo $grafico([
                        'tipo' => 'mixto',
                        'etiquetas' => array_map(fn($s) => date('d/m H:i', strtotime($s['capturado_en'])), $serie),
                        'series' => [
                            ['nombre' => 'Vistas', 'tipo' => 'line', 'datos' => array_map(fn($s) => (int)$s['vistas'], $serie), 'color' => 'rojo', 'eje' => 'y'],
                            ['nombre' => 'Me gusta', 'tipo' => 'line', 'datos' => array_map(fn($s) => (int)$s['likes'], $serie), 'color' => 'azul', 'eje' => 'y1'],
                        ],
                    ]); ?>" role="img" aria-label="Evolución de vistas y me gusta del video"></canvas>
                </div>
                <?php else: ?>
                <p class="tk-vacio">Este video solo tiene una captura. En la próxima actualización habrá una segunda y aparecerá la curva.</p>
                <?php endif; ?>
            </div>
        </div>
        <div class="tarjeta">
            <div class="tarjeta-cabecera"><h3 class="tarjeta-titulo">Capturas</h3></div>
            <div class="tarjeta-cuerpo p-0">
                <div class="tabla-responsiva">
                    <table class="tabla">
                        <thead><tr><th>Fecha</th><th>Vistas</th><th>Me gusta</th><th>Coment.</th></tr></thead>
                        <tbody>
                        <?php foreach (array_reverse($serie) as $s): ?>
                            <tr>
                                <td><?php echo $fechaHora($s['capturado_en']); ?></td>
                                <td><strong><?php echo $entero($s['vistas']); ?></strong></td>
                                <td><?php echo $entero($s['likes']); ?></td>
                                <td><?php echo $entero($s['comentarios']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>
<?php endif; ?>

<section class="tk-seccion" aria-labelledby="sg-canal">
    <h2 class="tk-seccion-titulo" id="sg-canal">El canal día a día (últimos <?php echo (int)$ventana_dias; ?> días)</h2>
    <div class="tarjeta">
        <div class="tarjeta-cuerpo">
            <?php if (!$serie_canal): ?>
                <p class="tk-vacio">Hacen falta lecturas de al menos dos días distintos para dibujar la evolución del canal. Se irá llenando sola con cada actualización.</p>
            <?php else: ?>
            <div class="tk-lienzo tk-lienzo-alto">
                <canvas data-grafico="<?php echo $grafico([
                    'tipo' => 'mixto',
                    'etiquetas' => array_map(fn($d) => date('d/m', strtotime($d['dia'])), $serie_canal),
                    'series' => [
                        ['nombre' => 'Vistas ganadas', 'tipo' => 'bar', 'datos' => array_map(fn($d) => (int)($d['vistas_ganadas'] ?? 0), $serie_canal), 'color' => 'rojo', 'eje' => 'y'],
                        ['nombre' => 'Vistas totales del canal', 'tipo' => 'line', 'datos' => array_map(fn($d) => (int)$d['vistas_total'], $serie_canal), 'color' => 'azul', 'eje' => 'y1'],
                    ],
                ]); ?>" role="img" aria-label="Vistas ganadas por día y vistas totales del canal"></canvas>
            </div>
            <p class="tk-nota">Suma la última captura de cada video hasta cada día. Las barras son lo que subió el total respecto al día con lecturas anterior.</p>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="tk-seccion" aria-labelledby="sg-bitacora">
    <h2 class="tk-seccion-titulo" id="sg-bitacora">Últimas actualizaciones</h2>
    <div class="tarjeta">
        <div class="tarjeta-cuerpo p-0">
            <?php if (!$corridas): ?>
                <p class="tk-vacio">Todavía no se ha ejecutado ninguna actualización desde esta pantalla.</p>
            <?php else: ?>
            <div class="tabla-responsiva">
                <table class="tabla">
                    <thead><tr><th>Inicio</th><th>Origen</th><th>Estado</th><th>Resultado</th></tr></thead>
                    <tbody>
                    <?php foreach ($corridas as $c): ?>
                        <tr>
                            <td><?php echo $fechaHora($c['inicio']); ?></td>
                            <td><?php echo $c['origen'] === 'auto' ? 'Automática' : 'Manual'; ?></td>
                            <td><span class="badge <?php echo $estadosClase[$c['estado']] ?? 'badge-info'; ?>"><?php echo e($estadosNombre[$c['estado']] ?? $c['estado']); ?></span></td>
                            <td><?php echo e($c['mensaje']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</section>
