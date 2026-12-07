<?php
/**
 * Cabecera común de YouTube: título, botón de actualización, pestañas y filtro de excepciones.
 * Variables: $seccion, $titulo_pagina, $subtitulo, $con_filtro (opcional).
 */
require_once __DIR__ . '/_formato.php';

$conFiltro = $con_filtro ?? true;
$estadoActual = $actualizacion['estado'];
$enCurso = $estadoActual === 'ejecutando';
$recorridoIncompleto = $recoleccion['pestanas'] > 0 && $recoleccion['pestanas_completas'] < $recoleccion['pestanas'];
$pendiente = $estadoActual === 'parcial' || $recoleccion['pendientes'] > 0 || $recorridoIncompleto;
$etiquetaBoton = $pendiente ? 'Continuar actualización' : 'Actualizar datos';
$clasesEstado = ['completado' => 'tk-recoleccion-ok', 'parcial' => 'tk-recoleccion-aviso', 'error' => 'tk-recoleccion-error', 'ejecutando' => 'tk-recoleccion-curso'];

if ($enCurso || $estadoActual === 'error') {
    $textoEstado = $actualizacion['mensaje'];
} elseif ($ultima_actualizacion !== null) {
    $textoEstado = 'Actualizado ' . $hace($ultima_actualizacion) . ($pendiente ? ' · faltan ' . $entero(max($recoleccion['pendientes'], 0)) . ' videos por leer' : '');
} else {
    $textoEstado = '';
}

$pestanas = [
    'panel' => ['Resumen', 'youtube'],
    'rendimiento' => ['Rendimiento', 'youtube/rendimiento'],
    'horarios' => ['Horarios', 'youtube/horarios'],
    'contenido' => ['Contenido', 'youtube/contenido'],
    'seguimiento' => ['Seguimiento', 'youtube/seguimiento'],
    'videos' => ['Videos', 'youtube/videos'],
    'recomendaciones' => ['Recomendaciones', 'youtube/recomendaciones'],
];
?>
<div class="pagina-cabecera">
    <div>
        <h1 class="pagina-titulo"><?php echo e($titulo_pagina); ?></h1>
        <p class="pagina-subtitulo"><?php echo e($subtitulo); ?></p>
    </div>

    <div class="tk-recoleccion <?php echo e($clasesEstado[$estadoActual] ?? ''); ?>"
         data-actualizacion
         data-url="<?php echo url('youtube/estado'); ?>"
         data-estado="<?php echo e($estadoActual); ?>">
        <form action="<?php echo url('youtube/actualizar'); ?>" method="POST" class="tk-formulario-linea" data-confirmar="Se buscarán videos nuevos y se volverán a leer las métricas de los de los últimos <?php echo (int)$ventana_dias; ?> días y de los que no se leyeron al cumplirlos. Sigue aunque cierres la página. ¿Continuar?">
            <?php echo campo_csrf(); ?>
            <button type="submit" class="boton boton-primario" data-boton-recolectar <?php echo $enCurso ? 'disabled' : ''; ?>><?php echo e($etiquetaBoton); ?></button>
        </form>
        <?php if ($textoEstado !== ''): ?>
            <span class="tk-recuperados" data-actualizacion-mensaje role="status" aria-live="polite" title="<?php echo $auto_horas > 0 ? 'Se actualiza sola cada ' . $auto_horas . ' h al abrir esta pantalla' : ''; ?>">
                <?php if ($enCurso): ?><span class="tk-rueda" aria-hidden="true"></span><?php endif; ?>
                <span data-actualizacion-texto><?php echo e($textoEstado); ?></span>
            </span>
        <?php endif; ?>
    </div>
</div>

<nav class="tk-pestanas" aria-label="Secciones de YouTube">
    <?php foreach ($pestanas as $clave => [$nombre, $ruta]): ?>
        <a href="<?php echo in_array($clave, ['videos', 'seguimiento', 'recomendaciones'], true) ? url($ruta) : $enlaceTk($ruta); ?>"<?php echo $seccion === $clave ? ' aria-current="page"' : ''; ?>><?php echo e($nombre); ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($recoleccion['pendientes'] > 0): ?>
<p class="tk-nota tk-nota-modo">
    Se han leído <?php echo $entero($recoleccion['con_datos']); ?> de <?php echo $entero($recoleccion['total_ids']); ?> videos del canal (los más recientes primero).
    El análisis incluye solo los leídos y se completa con cada actualización; pulsa «<?php echo e($etiquetaBoton); ?>» para seguir.
</p>
<?php endif; ?>

<?php if ($conFiltro && $hay_videos): ?>
<form action="<?php echo url($seccion === 'panel' ? 'youtube' : 'youtube/' . $seccion); ?>" method="GET" class="tk-filtro" data-autoenviar>
    <?php foreach ($parametros_extra ?? [] as $nombre => $valor): ?>
        <input type="hidden" name="<?php echo e($nombre); ?>" value="<?php echo e($valor); ?>">
    <?php endforeach; ?>
    <label class="tk-interruptor">
        <input type="hidden" name="excepciones" value="todos">
        <input type="checkbox" name="excepciones" value="ignorar" <?php echo $opciones['ignorar_excepciones'] ? 'checked' : ''; ?>>
        <span class="tk-interruptor-pista" aria-hidden="true"></span>
        <span class="tk-interruptor-texto">Ignorar excepciones (one-hit)</span>
    </label>
    <label class="tk-filtro-umbral">
        <span>desde</span>
        <select name="umbral" class="campo-select" aria-label="Una excepción supera esta cantidad de veces la mediana">
            <?php foreach ($umbrales as $u): ?>
                <option value="<?php echo $u; ?>" <?php echo $opciones['umbral'] === $u ? 'selected' : ''; ?>><?php echo $u; ?>× la mediana</option>
            <?php endforeach; ?>
        </select>
    </label>
    <span class="tk-filtro-info">
        <?php echo $opciones['ignorar_excepciones'] ? 'Se excluyen' : 'Hay'; ?>
        <strong><?php echo $entero($excepciones_info['cantidad']); ?></strong> video<?php echo $excepciones_info['cantidad'] === 1 ? '' : 's'; ?>
        con <?php echo $compacto($excepciones_info['limite']); ?> vistas o más
    </span>
    <noscript><button type="submit" class="boton boton-primario boton-pequeno">Aplicar</button></noscript>
</form>
<?php endif; ?>
