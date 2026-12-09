<?php
$cuantos = fn($n) => number_format((int)$n, 0, ',', '.');
?>
<div class="pagina-cabecera">
    <div>
        <h1 class="pagina-titulo">¿Qué red quieres analizar?</h1>
        <p class="pagina-subtitulo">Elige una red para ver su análisis. Si es la primera vez, entra y pulsa «Actualizar datos» para traer la información.</p>
    </div>
</div>

<div class="menu-rejilla">
    <?php foreach ($plataformas as $clave => $p): $d = $estadisticas[$clave] ?? null; ?>
        <a href="<?php echo url($clave); ?>" class="menu-tarjeta <?php echo $p['activa'] ? '' : 'menu-tarjeta-vacia'; ?>">
            <span class="menu-icono"><?php echo Inicio::icono($clave); ?></span>
            <span class="menu-nombre"><?php echo e($p['nombre']); ?></span>
            <span class="menu-descripcion"><?php echo e($p['descripcion']); ?></span>
            <span class="menu-datos">
                <?php if ($d && $d['total'] > 0): ?>
                    <span><strong><?php echo $cuantos($d['total']); ?></strong> <?php echo e($d['unidad']); ?></span>
                    <span><?php echo $d['ultima'] !== null ? 'Actualizado ' . e(hace_tiempo($d['ultima'])) : 'Sin actualizaciones registradas'; ?></span>
                <?php else: ?>
                    <span>Todavía sin datos: entra y pulsa «Actualizar datos».</span>
                <?php endif; ?>
            </span>
            <span class="menu-abrir">Abrir análisis <span aria-hidden="true">→</span></span>
        </a>
    <?php endforeach; ?>
</div>

<section class="inicio-seccion" aria-labelledby="menu-pasos">
    <h2 class="tk-seccion-titulo" id="menu-pasos">Cómo trabajar con el programa</h2>
    <ol class="pasos">
        <li class="paso"><h3>Actualiza</h3><p>Dentro de cada red, el botón «Actualizar datos» trae lo último. Requiere internet.</p></li>
        <li class="paso"><h3>Revisa el Resumen</h3><p>Las tarjetas y los hallazgos dicen cómo va la cuenta de un vistazo.</p></li>
        <li class="paso"><h3>Elige el momento</h3><p>La pestaña Horarios muestra cuándo responde mejor tu audiencia.</p></li>
    </ol>
</section>
