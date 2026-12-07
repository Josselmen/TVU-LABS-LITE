<?php
/**
 * Cabecera común de Facebook: título, actualizar, importar CSV, pestañas y filtro de excepciones.
 * Variables: $seccion, $titulo_pagina, $subtitulo, $con_filtro (opcional).
 */
require_once __DIR__ . '/_formato.php';

$conFiltro = $con_filtro ?? true;
$estadoActual = $actualizacion['estado'];
$enCurso = $estadoActual === 'ejecutando';
$clasesEstado = ['completado' => 'tk-recoleccion-ok', 'parcial' => 'tk-recoleccion-aviso', 'error' => 'tk-recoleccion-error', 'ejecutando' => 'tk-recoleccion-curso'];

if ($enCurso || $estadoActual === 'error') {
    $textoEstado = $actualizacion['mensaje'];
} elseif ($ultima_actualizacion !== null) {
    $textoEstado = 'Actualizado ' . $hace($ultima_actualizacion);
} else {
    $textoEstado = '';
}

$pestanas = [
    'panel' => ['Resumen', 'facebook'],
    'rendimiento' => ['Rendimiento', 'facebook/rendimiento'],
    'horarios' => ['Horarios', 'facebook/horarios'],
    'contenido' => ['Contenido', 'facebook/contenido'],
    'seguimiento' => ['Seguimiento', 'facebook/seguimiento'],
    'publicaciones' => ['Publicaciones', 'facebook/publicaciones'],
];
?>
<div class="pagina-cabecera">
    <div>
        <h1 class="pagina-titulo"><?php echo e($titulo_pagina); ?></h1>
        <p class="pagina-subtitulo"><?php echo e($subtitulo); ?></p>
    </div>

    <div class="tk-recoleccion <?php echo e($clasesEstado[$estadoActual] ?? ''); ?>"
         data-actualizacion
         data-url="<?php echo url('facebook/estado'); ?>"
         data-estado="<?php echo e($estadoActual); ?>">
        <form action="<?php echo url('facebook/actualizar'); ?>" method="POST" class="tk-formulario-linea" data-confirmar="Se bajará poco a poco por la página usando tu sesión (puede tardar unos 25 minutos). Facebook puede restringir cuentas automatizadas. ¿Continuar?">
            <?php echo campo_csrf(); ?>
            <button type="submit" class="boton boton-primario" data-boton-recolectar <?php echo ($enCurso || $falta_configurar !== '') ? 'disabled' : ''; ?> title="<?php echo e($falta_configurar); ?>">Actualizar datos</button>
        </form>
        <form action="<?php echo url('facebook/importar'); ?>" method="POST" enctype="multipart/form-data" class="tk-formulario-linea" data-autoenviar>
            <?php echo campo_csrf(); ?>
            <label class="boton boton-secundario" title="CSV de publicaciones exportado desde Meta Business Suite">
                Importar CSV
                <input type="file" name="csv" accept=".csv,.tsv,.txt" class="tk-solo-lectores">
            </label>
        </form>
        <?php if ($textoEstado !== ''): ?>
            <span class="tk-recuperados" data-actualizacion-mensaje role="status" aria-live="polite">
                <?php if ($enCurso): ?><span class="tk-rueda" aria-hidden="true"></span><?php endif; ?>
                <span data-actualizacion-texto><?php echo e($textoEstado); ?></span>
            </span>
        <?php endif; ?>
    </div>
</div>

<nav class="tk-pestanas" aria-label="Secciones de Facebook">
    <?php foreach ($pestanas as $clave => [$nombre, $ruta]): ?>
        <a href="<?php echo in_array($clave, ['publicaciones', 'seguimiento'], true) ? url($ruta) : $enlaceTk($ruta); ?>"<?php echo $seccion === $clave ? ' aria-current="page"' : ''; ?>><?php echo e($nombre); ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($conFiltro && $hay_videos): ?>
<form action="<?php echo url($seccion === 'panel' ? 'facebook' : 'facebook/' . $seccion); ?>" method="GET" class="tk-filtro" data-autoenviar>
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
        <strong><?php echo $entero($excepciones_info['cantidad']); ?></strong> publicaci<?php echo $excepciones_info['cantidad'] === 1 ? 'ón' : 'ones'; ?>
        con <?php echo $compacto($excepciones_info['limite']); ?> interacciones o más
    </span>
    <noscript><button type="submit" class="boton boton-primario boton-pequeno">Aplicar</button></noscript>
</form>
<?php endif; ?>
