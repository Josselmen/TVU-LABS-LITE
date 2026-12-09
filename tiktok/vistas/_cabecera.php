<?php
/**
 * Cabecera común de TikTok: título, botón único de recolección, pestañas y el interruptor de videos virales.
 * Variables: $seccion, $titulo_pagina, $subtitulo, $con_filtro (opcional).
 */
require_once __DIR__ . '/_formato.php';

$conFiltro = $con_filtro ?? true;
$estadoActual = $actualizacion['estado'];
$enCurso = $estadoActual === 'ejecutando';
$pendiente = $recoleccion['faltan'] || $estadoActual === 'parcial';
$etiquetaBoton = $pendiente ? 'Continuar actualización' : 'Actualizar datos';
$clasesEstado = ['completado' => 'tk-recoleccion-ok', 'parcial' => 'tk-recoleccion-aviso', 'error' => 'tk-recoleccion-error', 'ejecutando' => 'tk-recoleccion-curso'];

$pestanas = [
    'panel' => ['Resumen', 'tiktok'],
    'rendimiento' => ['Rendimiento', 'tiktok/rendimiento'],
    'horarios' => ['Horarios', 'tiktok/horarios'],
    'contenido' => ['Contenido', 'tiktok/contenido'],
    'estrategia' => ['Estrategia', 'tiktok/estrategia'],
    'evolucion' => ['Evolución', 'tiktok/evolucion'],
    'videos' => ['Videos', 'tiktok/videos'],
];
?>
<div class="pagina-cabecera">
    <div>
        <?php echo migas_html($seccion === 'panel' ? [['TikTok', null]] : [['TikTok', 'tiktok'], [$pestanas[$seccion][0] ?? $titulo_pagina, null]]); ?>
        <h1 class="pagina-titulo"><?php echo e($titulo_pagina); ?></h1>
        <p class="pagina-subtitulo"><?php echo e($subtitulo); ?></p>
    </div>

    <div class="tk-recoleccion <?php echo e($clasesEstado[$estadoActual] ?? ''); ?>"
         data-actualizacion
         data-url="<?php echo url('tiktok/estado'); ?>"
         data-estado="<?php echo e($estadoActual); ?>">
        <form action="<?php echo url('tiktok/actualizar'); ?>" method="POST" class="tk-formulario-linea" data-confirmar="Se recolectarán los videos nuevos y los que falten. Sigue aunque cierres la página. ¿Continuar?">
            <?php echo campo_csrf(); ?>
            <button type="submit" class="boton boton-primario" data-boton-recolectar <?php echo $enCurso ? 'disabled' : ''; ?>><?php echo e($etiquetaBoton); ?></button>
        </form>
        <?php if ($estadoActual !== 'inactivo'): ?>
            <span class="tk-recuperados" data-actualizacion-mensaje role="status" aria-live="polite">
                <?php if ($enCurso): ?><span class="tk-rueda" aria-hidden="true"></span><?php endif; ?>
                <span data-actualizacion-texto><?php echo e(in_array($estadoActual, ['completado', 'parcial'], true) && $actualizacion['videos_nuevos'] !== null ? 'Recuperados: ' . (int)$actualizacion['videos_nuevos'] : $actualizacion['mensaje']); ?></span>
            </span>
        <?php endif; ?>
        <?php if ($ultima_actualizacion !== null && !$enCurso): ?>
            <p class="tk-ultima">Última actualización: <?php echo e($hace($ultima_actualizacion)); ?></p>
        <?php endif; ?>
    </div>
</div>

<nav class="tk-pestanas" aria-label="Secciones de TikTok">
    <?php foreach ($pestanas as $clave => [$nombre, $ruta]): ?>
        <a href="<?php echo $clave === 'videos' ? url($ruta) : $enlaceTk($ruta); ?>"<?php echo $seccion === $clave ? ' aria-current="page"' : ''; ?>><?php echo e($nombre); ?></a>
    <?php endforeach; ?>
</nav>

<?php echo guia_html('tiktok', $seccion); ?>

<?php if ($hay_videos):
    $direccion = url($seccion === 'panel' ? 'tiktok' : 'tiktok/' . $seccion);
    // Lo demás que ya estaba elegido (búsqueda, interruptor…) se conserva al cambiar las fechas.
    $otros = array_filter($_GET, fn($v, $k) => is_string($v) && !in_array($k, ['ruta', 'desde', 'hasta', 'rango', 'pagina'], true), ARRAY_FILTER_USE_BOTH);
?>
<form action="<?php echo $direccion; ?>" method="GET" class="tk-filtro tk-rango">
    <?php foreach ($otros as $nombre => $valor): ?>
        <input type="hidden" name="<?php echo e($nombre); ?>" value="<?php echo e($valor); ?>">
    <?php endforeach; ?>
    <strong class="tk-rango-titulo">Fechas a analizar</strong>
    <label>Desde <input type="date" name="desde" class="campo-entrada" value="<?php echo e($rango['desde']); ?>"></label>
    <label>Hasta <input type="date" name="hasta" class="campo-entrada" value="<?php echo e($rango['hasta']); ?>"></label>
    <button type="submit" class="boton boton-primario boton-pequeno">Aplicar</button>
    <?php if (RangoFechas::activo($rango)): ?>
        <a class="boton boton-secundario boton-pequeno" href="<?php echo e($direccion . '?' . http_build_query($otros + ['rango' => 'todo'])); ?>">Ver todas las fechas</a>
    <?php endif; ?>
    <span class="tk-rango-info" role="status">
        <?php if (RangoFechas::activo($rango)): ?>
            Analizando <strong><?php echo $entero($rango_cuenta); ?></strong> de <?php echo $entero($rango_total); ?> videos: los publicados <?php echo e(RangoFechas::texto($rango)); ?>.
        <?php else: ?>
            Se analizan todos los videos (<?php echo $entero($rango_total); ?>).
        <?php endif; ?>
    </span>
</form>
<?php endif; ?>

<?php if ($conFiltro && $hay_videos): ?>
<form action="<?php echo url($seccion === 'panel' ? 'tiktok' : 'tiktok/' . $seccion); ?>" method="GET" class="tk-filtro" data-autoenviar>
    <?php foreach ($parametros_extra ?? [] as $nombre => $valor): ?>
        <input type="hidden" name="<?php echo e($nombre); ?>" value="<?php echo e($valor); ?>">
    <?php endforeach; ?>
    <label class="tk-interruptor" title="No cuenta los videos con <?php echo (int)$opciones['umbral']; ?> veces más vistas que un video típico, o más">
        <input type="hidden" name="excepciones" value="todos">
        <input type="checkbox" name="excepciones" value="ignorar" <?php echo $opciones['ignorar_excepciones'] ? 'checked' : ''; ?>>
        <span class="tk-interruptor-pista" aria-hidden="true"></span>
        <span class="tk-interruptor-texto">No contar videos virales</span>
    </label>
    <noscript><button type="submit" class="boton boton-primario boton-pequeno">Aplicar</button></noscript>
</form>
<?php endif; ?>
