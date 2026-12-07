<?php
require_once __DIR__ . '/_formato.php';

$ordenes = ['fecha' => 'Fecha', 'vistas' => 'Interacciones', 'likes' => 'Reacciones', 'comentarios' => 'Comentarios', 'compartidos' => 'Compartidos'];
$consulta = function (array $cambios) use ($filtros) {
    $p = array_merge(['q' => $filtros['q'], 'tipo' => $filtros['tipo'], 'orden' => $filtros['orden'], 'dir' => $filtros['dir']], $cambios);
    $p = array_filter($p, fn($v) => $v !== '' && $v !== null);
    return url('facebook/publicaciones') . ($p ? '?' . http_build_query($p) : '');
};
$ordenarPor = fn(string $c) => $consulta(['orden' => $c, 'dir' => ($filtros['orden'] === $c && $filtros['dir'] === 'desc') ? 'asc' : 'desc', 'pagina' => 1]);
$flecha = fn(string $c) => $filtros['orden'] === $c ? ($filtros['dir'] === 'desc' ? ' ▼' : ' ▲') : '';

$titulo_pagina = 'Publicaciones';
$subtitulo = 'Pulsa el título de una columna para ordenar';
require __DIR__ . '/_cabecera.php';

if (!$hay_datos): ?>
<div class="tarjeta"><div class="tarjeta-cuerpo tk-vacio"><p>Todavía no hay publicaciones de Facebook.</p></div></div>
<?php return; endif; ?>

<form action="<?php echo url('facebook/publicaciones'); ?>" method="GET" class="tarjeta tk-filtros">
    <div class="tk-filtros-campos">
        <div class="campo"><label class="campo-etiqueta" for="f-q">Buscar</label><input type="search" id="f-q" name="q" class="campo-entrada" value="<?php echo e($filtros['q']); ?>" placeholder="Texto o #hashtag"></div>
        <div class="campo"><label class="campo-etiqueta" for="f-tipo">Formato</label>
            <select id="f-tipo" name="tipo" class="campo-select">
                <option value="">Todos</option>
                <?php foreach (FbModelo::TIPOS as $k => $n): ?>
                    <option value="<?php echo e($k); ?>"<?php echo $filtros['tipo'] === $k ? ' selected' : ''; ?>><?php echo e($n); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div class="tk-filtros-acciones">
        <button type="submit" class="boton boton-primario">Aplicar</button>
        <a href="<?php echo url('facebook/publicaciones'); ?>" class="boton boton-secundario">Limpiar</a>
    </div>
</form>

<div class="tk-resumen-filtro">
    <span><strong><?php echo $entero($datos['total']); ?></strong> publicaciones</span>
    <span><strong><?php echo $entero($datos['resumen']['vistas']); ?></strong> interacciones</span>
</div>

<div class="tarjeta">
    <div class="tarjeta-cuerpo p-0">
        <?php if (!$datos['items']): ?>
            <p class="tk-vacio">Ninguna publicación coincide con los filtros.</p>
        <?php else: ?>
        <div class="tabla-responsiva">
            <table class="tabla tk-tabla-videos">
                <thead><tr><th>Publicación</th>
                    <?php foreach ($ordenes as $k => $n): ?><th><a href="<?php echo $ordenarPor($k); ?>"><?php echo e($n) . $flecha($k); ?></a></th><?php endforeach; ?>
                </tr></thead>
                <tbody>
                <?php foreach ($datos['items'] as $v): ?>
                    <tr>
                        <td><?php $publicacion($v, 100); ?> <span class="badge badge-info"><?php echo e($tipoNombre[$v['tipo']] ?? ''); ?></span></td>
                        <td><?php echo $fecha($v['fecha']); ?></td>
                        <td><strong><?php echo $entero($v['vistas']); ?></strong></td>
                        <td><?php echo $entero($v['likes']); ?></td>
                        <td><?php echo $entero($v['comentarios']); ?></td>
                        <td><?php echo $entero($v['compartidos']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($datos['paginas'] > 1): ?>
<nav class="tk-paginacion" aria-label="Paginación">
    <?php if ($datos['pagina'] > 1): ?><a class="boton boton-secundario boton-pequeno" href="<?php echo $consulta(['pagina' => $datos['pagina'] - 1]); ?>">Anterior</a><?php endif; ?>
    <span>Página <?php echo $datos['pagina']; ?> de <?php echo $datos['paginas']; ?></span>
    <?php if ($datos['pagina'] < $datos['paginas']): ?><a class="boton boton-secundario boton-pequeno" href="<?php echo $consulta(['pagina' => $datos['pagina'] + 1]); ?>">Siguiente</a><?php endif; ?>
</nav>
<?php endif; ?>
