<?php

require_once __DIR__ . '/analisis.php';
require_once __DIR__ . '/modelo.php';
require_once __DIR__ . '/historial.php';
require_once __DIR__ . '/actualizador.php';
require_once __DIR__ . '/rango.php';

class Tiktok
{
    /** El interruptor de videos virales está activado salvo que se pida lo contrario. */
    private static function opciones(): array
    {
        return [
            'ignorar_excepciones' => ($_GET['excepciones'] ?? 'ignorar') !== 'todos',
            'umbral' => Analisis::UMBRAL_EXCEPCION_DEFECTO,
        ];
    }

    /** Rango de fechas vigente y cuántos videos deja dentro; lo usa la cabecera. */
    private static array $infoRango = [];

    /** Devuelve [videos publicados en el rango de fechas elegido, todos los videos]. */
    private static function cargarVideos(): array
    {
        $todos = VideosModelo::todos();
        $rango = RangoFechas::actual();
        $videos = RangoFechas::filtrar($todos, $rango);
        self::$infoRango = ['rango' => $rango, 'rango_cuenta' => count($videos), 'rango_total' => count($todos)];

        return [$videos, $todos];
    }

    /** Si las fechas elegidas no dejan ningún video, se explica en vez de mostrar un análisis vacío. */
    private static function sinVideosEnRango(string $seccion, array $opciones): bool
    {
        if (self::$infoRango['rango_cuenta'] > 0 || self::$infoRango['rango_total'] === 0) {
            return false;
        }

        pagina(__DIR__ . '/vistas/sin_videos.php', self::datosComunes($seccion, $opciones), 'TikTok');
        return true;
    }

    /** Datos que necesitan todas las pantallas de análisis (cabecera, botón de recolección y filtros). */
    private static function datosComunes(string $seccion, array $opciones): array
    {
        // Si ya toca, la actualización se lanza sola (en segundo plano): así los videos nuevos se detectan y su primer mes se sigue sin pulsar nada.
        if (Actualizador::autoDebida()) {
            Actualizador::iniciar(null);
        }

        return [
            'seccion' => $seccion,
            'opciones' => $opciones,
            'hay_videos' => self::$infoRango['rango_total'] > 0,
            'actualizacion' => Actualizador::estado(),
            'recoleccion' => Actualizador::estadoRecoleccion(),
            'ultima_actualizacion' => Actualizador::ultimaCompletada(),
        ] + self::$infoRango;
    }

    private static function pantalla(string $vista, string $seccion, string $titulo, array $extra = []): void
    {
        $opciones = self::opciones();
        [$videos] = self::cargarVideos();
        if (self::sinVideosEnRango($seccion, $opciones)) {
            return;
        }
        $resumen = Analisis::resumen($videos, $opciones);

        pagina(__DIR__ . '/vistas/' . $vista . '.php', array_merge(
            self::datosComunes($seccion, $opciones),
            ['resumen' => $resumen, 'todos' => $videos, 'dias' => Analisis::DIAS],
            $extra
        ), $titulo);
    }

    public static function panel(): void
    {
        self::pantalla('panel', 'panel', 'TikTok');
    }

    public static function rendimiento(): void
    {
        self::pantalla('rendimiento', 'rendimiento', 'Rendimiento · TikTok');
    }

    public static function horarios(): void
    {
        self::pantalla('horarios', 'horarios', 'Horarios · TikTok');
    }

    public static function contenido(): void
    {
        self::pantalla('contenido', 'contenido', 'Contenido · TikTok');
    }

    public static function estrategia(): void
    {
        $texto = mb_substr(trim((string)($_GET['texto'] ?? '')), 0, 600);

        $opciones = self::opciones();
        [$videos, $todos] = self::cargarVideos();
        if (self::sinVideosEnRango('estrategia', $opciones)) {
            return;
        }
        $resumen = Analisis::resumen($videos, $opciones);

        $recomendacion = null;
        if ($texto !== '' && !empty($resumen['hay_datos'])) {
            $recomendacion = Estrategia::recomendarHashtags($texto, $resumen['videos_analizados'], (float)$resumen['totales']['vistas_mediana']);
        }

        require_once RAIZ . '/tendencias/modelo.php';
        require_once RAIZ . '/youtube/modelo.php';
        require_once RAIZ . '/facebook/modelo.php';
        YtModelo::asegurarTablas();
        FbModelo::asegurarTablas();
        $tendencias = Tendencias::paraPantalla($texto, ['TikTok' => $todos, 'YouTube' => YtModelo::todos(), 'Facebook' => FbModelo::todos()]);
        if (!empty($recomendacion['hay_texto'])) {
            $recomendacion['linea'] = Tendencias::linea(Tendencias::utiles($recomendacion['hashtags']), $tendencias['tendencias'], Tendencias::marca($todos), $recomendacion['escritos']);
        }

        pagina(__DIR__ . '/vistas/estrategia.php', array_merge(
            self::datosComunes('estrategia', $opciones),
            ['resumen' => $resumen, 'texto' => $texto, 'recomendacion' => $recomendacion],
            $tendencias
        ), 'Estrategia · TikTok');
    }

    public static function evolucion(): void
    {
        Historial::asegurarTabla();

        $opciones = self::opciones();
        [$videos] = self::cargarVideos();
        if (self::sinVideosEnRango('evolucion', $opciones)) {
            return;
        }
        $porId = [];
        foreach ($videos as $v) {
            $porId[$v['id']] = $v;
        }

        $crecimiento = array_map(function ($f) use ($porId) {
            $f['video'] = $porId[$f['video_id']] ?? null;
            return $f;
        }, Historial::crecimiento(10, RangoFechas::activo(self::$infoRango['rango']) ? $porId : null));

        $elegido = preg_match('/^\d{10,25}$/', (string)($_GET['video'] ?? '')) ? (string)$_GET['video'] : ($crecimiento[0]['video_id'] ?? '');

        pagina(__DIR__ . '/vistas/evolucion.php', array_merge(
            self::datosComunes('evolucion', $opciones),
            [
                'historial' => Historial::resumen(),
                'crecimiento' => array_filter($crecimiento, fn($f) => $f['video'] !== null),
                'video_elegido' => $porId[$elegido] ?? null,
                'serie' => isset($porId[$elegido]) ? Historial::serie($elegido) : [],
            ]
        ), 'Evolución · TikTok');
    }

    public static function videos(): void
    {
        $filtros = [
            'q' => (string)($_GET['q'] ?? ''),
            'anio' => (string)($_GET['anio'] ?? ''),
            'categoria' => (string)($_GET['categoria'] ?? ''),
            'orden' => (string)($_GET['orden'] ?? 'fecha'),
            'dir' => (string)($_GET['dir'] ?? 'desc'),
            'pagina' => (int)($_GET['pagina'] ?? 1),
            'por_pagina' => (int)($_GET['por_pagina'] ?? 25),
            'excepciones' => (string)($_GET['excepciones'] ?? 'todos'),
            'umbral' => Analisis::UMBRAL_EXCEPCION_DEFECTO,
        ];

        $opciones = ['ignorar_excepciones' => true, 'umbral' => $filtros['umbral']];
        [$videos] = self::cargarVideos();
        if (self::sinVideosEnRango('videos', $opciones)) {
            return;
        }

        pagina(__DIR__ . '/vistas/videos.php', array_merge(
            self::datosComunes('videos', $opciones),
            ['filtros' => $filtros, 'datos' => Analisis::explorar($videos, $filtros), 'hay_datos' => count($videos) > 0]
        ), 'Videos de TikTok');
    }

    public static function actualizar(): void
    {
        $resultado = Actualizador::iniciar(usuario_actual()['id'] ?? null);

        if (!$resultado['exito']) {
            avisar('error', $resultado['error']);
        }

        redirigir('tiktok');
    }

    public static function estado(): void
    {
        $estado = Actualizador::estado();
        $recoleccion = Actualizador::estadoRecoleccion();

        responder_json([
            'estado' => $estado['estado'],
            'mensaje' => $estado['mensaje'],
            'recuperados' => $recoleccion['recuperados'],
            'faltan' => $recoleccion['faltan'],
        ]);
    }
}
