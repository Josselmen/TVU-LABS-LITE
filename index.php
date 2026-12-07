<?php

define('RAIZ', __DIR__);

require RAIZ . '/nucleo/ayudas.php';
require RAIZ . '/nucleo/conexion.php';
require RAIZ . '/acceso/controlador.php';
require RAIZ . '/inicio/controlador.php';
require RAIZ . '/tiktok/controlador.php';
require RAIZ . '/youtube/controlador.php';
require RAIZ . '/facebook/controlador.php';
require RAIZ . '/tendencias/controlador.php';

configuracion();
iniciar_sesion();

$rutas = [
    'GET' => [
        '' => [Inicio::class, 'presentacion'],
        'inicio' => [Inicio::class, 'presentacion'],
        'menu' => [Inicio::class, 'menu'],
        'ingresar' => [Acceso::class, 'formulario'],
        'salir' => [Acceso::class, 'salir'],
        'youtube' => [Youtube::class, 'panel'],
        'youtube/rendimiento' => [Youtube::class, 'rendimiento'],
        'youtube/horarios' => [Youtube::class, 'horarios'],
        'youtube/contenido' => [Youtube::class, 'contenido'],
        'youtube/seguimiento' => [Youtube::class, 'seguimiento'],
        'youtube/videos' => [Youtube::class, 'videos'],
        'youtube/recomendaciones' => [Youtube::class, 'recomendaciones'],
        'youtube/estado' => [Youtube::class, 'estado'],
        'facebook' => [Facebook::class, 'panel'],
        'facebook/rendimiento' => [Facebook::class, 'rendimiento'],
        'facebook/horarios' => [Facebook::class, 'horarios'],
        'facebook/contenido' => [Facebook::class, 'contenido'],
        'facebook/seguimiento' => [Facebook::class, 'seguimiento'],
        'facebook/publicaciones' => [Facebook::class, 'publicaciones'],
        'facebook/estado' => [Facebook::class, 'estado'],
        'tiktok' => [Tiktok::class, 'panel'],
        'tiktok/rendimiento' => [Tiktok::class, 'rendimiento'],
        'tiktok/horarios' => [Tiktok::class, 'horarios'],
        'tiktok/contenido' => [Tiktok::class, 'contenido'],
        'tiktok/estrategia' => [Tiktok::class, 'estrategia'],
        'tiktok/evolucion' => [Tiktok::class, 'evolucion'],
        'tiktok/videos' => [Tiktok::class, 'videos'],
        'tiktok/estado' => [Tiktok::class, 'estado'],
    ],
    'POST' => [
        'ingresar' => [Acceso::class, 'entrar'],
        'tiktok/actualizar' => [Tiktok::class, 'actualizar'],
        'youtube/actualizar' => [Youtube::class, 'actualizar'],
        'facebook/actualizar' => [Facebook::class, 'actualizar'],
        'facebook/importar' => [Facebook::class, 'importar'],
        'tendencias/actualizar' => [TendenciasControlador::class, 'actualizar'],
    ],
];

$publicas = ['', 'inicio', 'ingresar'];
$ruta = trim((string)($_GET['ruta'] ?? ''), '/');
$metodo = $_SERVER['REQUEST_METHOD'] === 'POST' ? 'POST' : 'GET';
$accion = $rutas[$metodo][$ruta] ?? null;

if ($accion === null) {
    error_pagina(404, 'La página que buscas no existe.');
}

try {
    if (!in_array($ruta, $publicas, true)) {
        exigir_sesion();
    }

    if ($metodo === 'POST' && !csrf_valido()) {
        avisar('error', 'La sesión expiró. Intenta de nuevo.');
        redirigir($ruta === 'ingresar' ? 'ingresar' : 'menu');
    }

    call_user_func($accion);
} catch (PDOException $e) {
    error_log('Base de datos: ' . $e->getMessage());
    $bd = configuracion('base_datos');
    $detalle = configuracion('depuracion') ? $e->getMessage() : '';
    error_pagina(500, sprintf(
        'No se pudo usar la base de datos «%s» en el puerto %d. Revisa que MySQL esté encendido en XAMPP y que ya ejecutaste base_datos/crear_base_datos.sql. %s',
        $bd['nombre'],
        $bd['puerto'],
        $detalle
    ));
} catch (Throwable $e) {
    error_log('Error: ' . $e->getMessage());
    error_pagina(500, configuracion('depuracion') ? $e->getMessage() : 'Ocurrió un error inesperado.');
}
