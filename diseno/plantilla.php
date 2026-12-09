<?php
$rutaActual = ruta_actual();
$actual = function (string $ruta) use ($rutaActual): string {
    $activa = $rutaActual === $ruta || str_starts_with($rutaActual, $ruta . '/');
    return $activa ? ' aria-current="page"' : '';
};
$conSesion = usuario_actual() !== null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($titulo); ?> — TV UMSA Lab</title>
    <link rel="stylesheet" href="<?php echo recurso('estilos.css'); ?>">
</head>
<body data-conexion="<?php echo url('conexion'); ?>">
    <a class="salto" href="#contenido">Ir al contenido</a>

    <header class="cabecera">
        <div class="cabecera-interior">
            <a href="<?php echo url($conSesion ? 'menu' : 'inicio'); ?>" class="cabecera-logo"><span class="logo-icono">TV</span> TV UMSA Lab</a>
            <nav class="cabecera-menu" aria-label="Principal">
                <?php if ($conSesion): ?>
                    <a href="<?php echo url('menu'); ?>"<?php echo $actual('menu'); ?>>Menú</a>
                    <a href="<?php echo url('tiktok'); ?>"<?php echo $actual('tiktok'); ?>>TikTok</a>
                    <a href="<?php echo url('youtube'); ?>"<?php echo $actual('youtube'); ?>>YouTube</a>
                    <a href="<?php echo url('facebook'); ?>"<?php echo $actual('facebook'); ?>>Facebook</a>
                    <span class="cabecera-usuario"><?php echo e(usuario_actual()['nombre']); ?></span>
                    <a href="<?php echo url('salir'); ?>" class="cabecera-salir">Salir</a>
                <?php else: ?>
                    <a href="<?php echo url('ingresar'); ?>"<?php echo $actual('ingresar'); ?>>Ingresar</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="contenido" id="contenido">
        <div class="alerta alerta-error alerta-sin-conexion" data-sin-conexion role="status" hidden>
            <span><strong>Sin conexión a internet.</strong> Estás viendo los datos guardados; no se puede actualizar hasta que vuelva la conexión.</span>
        </div>

        <?php foreach (tomar_avisos() as $aviso): ?>
            <div class="alerta alerta-<?php echo $aviso['tipo'] === 'exito' ? 'exito' : 'error'; ?>" role="alert"><?php echo e($aviso['mensaje']); ?></div>
        <?php endforeach; ?>

        <?php echo $contenido; ?>
    </main>

    <footer class="pie">
        <div class="pie-interior">
            <div>
                <h2>TV UMSA <span>Lab</span></h2>
                <p>Análisis de las redes sociales de Televisión Universitaria · UMSA.</p>
            </div>
            <div>
                <h3>Cómo usarlo</h3>
                <ol>
                    <li>Elige una red en el menú.</li>
                    <li>Pulsa «Actualizar datos» para traer lo último.</li>
                    <li>Lee el Resumen y los Horarios; cada pantalla trae su guía.</li>
                </ol>
            </div>
            <div>
                <h3>Tus datos</h3>
                <p>Se guardan en este equipo. Sin internet puedes ver lo guardado, pero no actualizar.</p>
            </div>
        </div>
        <div class="pie-base">Los análisis describen lo que pasó; no prueban por qué pasó.</div>
    </footer>

    <script src="<?php echo recurso('grafico.min.js'); ?>"></script>
    <script src="<?php echo recurso('app.js'); ?>"></script>
</body>
</html>
