<?php

require_once __DIR__ . '/analisis.php';
require_once __DIR__ . '/modelo.php';
require_once __DIR__ . '/historial.php';
require_once __DIR__ . '/actualizador.php';
require_once __DIR__ . '/recomendaciones.php';

class Youtube
{
    /** El filtro de excepciones (one-hit) está activado salvo que se pida lo contrario. */
    private static function opciones(): array
    {
        return [
            'ignorar_excepciones' => ($_GET['excepciones'] ?? 'ignorar') !== 'todos',
            'umbral' => Analisis::umbralValido($_GET['umbral'] ?? null),
        ];
    }

    /**
     * Prepara la base (tablas, primera importación desde disco) y, si ya toca, lanza la actualización automática.
     * Devuelve los videos normalizados.
     */
    private static function cargar(): array
    {
        YtModelo::asegurarTablas();
        YtModelo::sembrar();

        if (YtActualizador::autoDebida()) {
            YtActualizador::iniciar(null, 'auto');
        }

        return YtModelo::todos();
    }

    /** Datos que necesitan todas las pantallas (cabecera, botón de actualización y filtro). */
    private static function datosComunes(string $seccion, array $videos, array $opciones): array
    {
        $excepciones = Analisis::detectarExcepciones($videos, $opciones['umbral']);

        return [
            'seccion' => $seccion,
            'opciones' => $opciones,
            'umbrales' => Analisis::UMBRALES_EXCEPCION,
            'hay_videos' => count($videos) > 0,
            'excepciones_info' => ['cantidad' => count($excepciones['lista']), 'limite' => $excepciones['limite']],
            'actualizacion' => YtActualizador::estado(),
            'recoleccion' => YtActualizador::estadoRecoleccion(),
            'ultima_actualizacion' => YtActualizador::ultimaCompletada(),
            'canal' => YtModelo::canal(),
            'auto_horas' => (int)(configuracion('youtube')['auto_horas'] ?? 0),
            'ventana_dias' => YtHistorial::ventanaDias(),
        ];
    }

    private static function pantalla(string $vista, string $seccion, string $titulo, array $extra = []): void
    {
        $opciones = self::opciones();
        $todos = self::cargar();
        $resumen = YtAnalisis::resumenCacheado($todos, $opciones, YtModelo::huella());

        pagina(__DIR__ . '/vistas/' . $vista . '.php', array_merge(
            self::datosComunes($seccion, $todos, $opciones),
            ['resumen' => $resumen, 'todos' => $todos, 'dias' => Analisis::DIAS],
            $extra
        ), $titulo);
    }

    public static function panel(): void
    {
        self::pantalla('panel', 'panel', 'YouTube');
    }

    public static function rendimiento(): void
    {
        self::pantalla('rendimiento', 'rendimiento', 'Rendimiento · YouTube');
    }

    public static function horarios(): void
    {
        self::pantalla('horarios', 'horarios', 'Horarios · YouTube');
    }

    public static function contenido(): void
    {
        self::pantalla('contenido', 'contenido', 'Contenido · YouTube');
    }

    public static function seguimiento(): void
    {
        $opciones = self::opciones();
        $todos = self::cargar();
        $dias = YtHistorial::ventanaDias();
        $seguidos = YtHistorial::seguimiento($todos, $dias);

        $pedido = (string)($_GET['video'] ?? '');
        $elegido = '';
        if (preg_match('/^[A-Za-z0-9_\-]{11}$/', $pedido)) {
            $elegido = $pedido;
        } else {
            foreach ($seguidos as $s) {
                if ($s['capturas'] >= 2) {
                    $elegido = $s['video']['id'];
                    break;
                }
            }
            if ($elegido === '' && $seguidos) {
                $elegido = $seguidos[0]['video']['id'];
            }
        }

        $porId = [];
        foreach ($todos as $v) {
            $porId[$v['id']] = $v;
        }

        pagina(__DIR__ . '/vistas/seguimiento.php', array_merge(
            self::datosComunes('seguimiento', $todos, $opciones),
            [
                'historial' => YtHistorial::resumen(),
                'seguidos' => $seguidos,
                'serie_canal' => YtHistorial::serieCanal($dias),
                'video_elegido' => $porId[$elegido] ?? null,
                'serie' => $elegido !== '' ? YtHistorial::serie($elegido) : [],
                'corridas' => YtActualizador::ultimas(8),
            ]
        ), 'Seguimiento · YouTube');
    }

    public static function videos(): void
    {
        $filtros = [
            'q' => (string)($_GET['q'] ?? ''),
            'anio' => (string)($_GET['anio'] ?? ''),
            'categoria' => (string)($_GET['categoria'] ?? ''),
            'formato' => in_array($_GET['formato'] ?? '', YtAnalisis::FORMATOS_FILTRO, true) ? (string)$_GET['formato'] : '',
            'categoria_yt' => (string)($_GET['categoria_yt'] ?? ''),
            'orden' => (string)($_GET['orden'] ?? 'fecha'),
            'dir' => (string)($_GET['dir'] ?? 'desc'),
            'pagina' => (int)($_GET['pagina'] ?? 1),
            'por_pagina' => (int)($_GET['por_pagina'] ?? 25),
            'excepciones' => (string)($_GET['excepciones'] ?? 'todos'),
            'umbral' => Analisis::umbralValido($_GET['umbral'] ?? null),
        ];

        $todos = self::cargar();
        $opciones = ['ignorar_excepciones' => true, 'umbral' => $filtros['umbral']];

        pagina(__DIR__ . '/vistas/videos.php', array_merge(
            self::datosComunes('videos', $todos, $opciones),
            ['filtros' => $filtros, 'datos' => YtAnalisis::explorar($todos, $filtros), 'hay_datos' => count($todos) > 0]
        ), 'Videos de YouTube');
    }

    public static function recomendaciones(): void
    {
        $texto = mb_substr(trim((string)($_GET['texto'] ?? '')), 0, 600);
        $formato = ($_GET['formato'] ?? '') === 'short' ? 'short' : 'video';
        $todos = self::cargar();

        require_once RAIZ . '/tiktok/modelo.php';
        require_once RAIZ . '/facebook/modelo.php';
        FbModelo::asegurarTablas();
        $tendencias = Tendencias::paraPantalla($texto, ['YouTube' => $todos, 'TikTok' => VideosModelo::todos(), 'Facebook' => FbModelo::todos()]);

        pagina(__DIR__ . '/vistas/recomendaciones.php', array_merge(
            self::datosComunes('recomendaciones', $todos, self::opciones()),
            $tendencias,
            [
                'texto' => $texto,
                'formato' => $formato,
                'diagnostico' => YtRecomendaciones::diagnostico($todos),
                'sugerencia' => YtRecomendaciones::sugerir($texto, $formato, $todos, $tendencias['tendencias']),
            ]
        ), 'Recomendaciones · YouTube');
    }

    public static function actualizar(): void
    {
        $resultado = YtActualizador::iniciar(usuario_actual()['id'] ?? null);

        if (!$resultado['exito']) {
            avisar('error', $resultado['error']);
        }

        redirigir('youtube');
    }

    public static function estado(): void
    {
        $estado = YtActualizador::estado();

        responder_json([
            'estado' => $estado['estado'],
            'mensaje' => $estado['mensaje'],
            'texto' => $estado['mensaje'],
        ]);
    }
}
