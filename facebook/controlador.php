<?php

require_once __DIR__ . '/analisis.php';
require_once __DIR__ . '/modelo.php';
require_once __DIR__ . '/historial.php';
require_once __DIR__ . '/actualizador.php';

class Facebook
{
    private const MAXIMO_CSV = 8388608; // 8 MB

    private static function opciones(): array
    {
        return [
            'ignorar_excepciones' => ($_GET['excepciones'] ?? 'ignorar') !== 'todos',
            'umbral' => Analisis::umbralValido($_GET['umbral'] ?? null),
        ];
    }

    private static function cargar(): array
    {
        FbModelo::sembrar();
        if (FbActualizador::autoDebida()) {
            FbActualizador::iniciar(null, 'auto');
        }
        return FbModelo::todos();
    }

    private static function datosComunes(string $seccion, array $posts, array $opciones): array
    {
        $excepciones = Analisis::detectarExcepciones($posts, $opciones['umbral']);
        return [
            'seccion' => $seccion,
            'opciones' => $opciones,
            'umbrales' => Analisis::UMBRALES_EXCEPCION,
            'hay_videos' => count($posts) > 0,
            'excepciones_info' => ['cantidad' => count($excepciones['lista']), 'limite' => $excepciones['limite']],
            'actualizacion' => FbActualizador::estado(),
            'recoleccion' => FbActualizador::estadoRecoleccion(),
            'ultima_actualizacion' => FbActualizador::ultimaCompletada(),
            'falta_configurar' => FbActualizador::faltaConfigurar(),
            'pagina_fb' => FbModelo::pagina(),
            'auto_horas' => (int)(configuracion('facebook')['auto_horas'] ?? 0),
            'ventana_dias' => FbHistorial::ventanaDias(),
        ];
    }

    private static function pantalla(string $vista, string $seccion, string $titulo): void
    {
        $opciones = self::opciones();
        $todos = self::cargar();
        pagina(__DIR__ . '/vistas/' . $vista . '.php', array_merge(
            self::datosComunes($seccion, $todos, $opciones),
            ['resumen' => FbAnalisis::resumen($todos, $opciones), 'dias' => Analisis::DIAS]
        ), $titulo);
    }

    public static function panel(): void
    {
        self::pantalla('panel', 'panel', 'Facebook');
    }

    public static function rendimiento(): void
    {
        self::pantalla('rendimiento', 'rendimiento', 'Rendimiento · Facebook');
    }

    public static function horarios(): void
    {
        self::pantalla('horarios', 'horarios', 'Horarios · Facebook');
    }

    public static function contenido(): void
    {
        self::pantalla('contenido', 'contenido', 'Contenido · Facebook');
    }

    public static function seguimiento(): void
    {
        $opciones = self::opciones();
        $todos = self::cargar();
        $seguidos = FbHistorial::seguimiento($todos, FbHistorial::ventanaDias());

        $pedido = (string)($_GET['post'] ?? '');
        $elegido = preg_match('/^[A-Za-z0-9_.:\-]{6,120}$/', $pedido) ? $pedido : '';
        if ($elegido === '') {
            foreach ($seguidos as $s) {
                if ($s['capturas'] >= 2) {
                    $elegido = $s['post']['id'];
                    break;
                }
            }
            $elegido = $elegido ?: ($seguidos[0]['post']['id'] ?? '');
        }
        $porId = array_column($todos, null, 'id');

        pagina(__DIR__ . '/vistas/seguimiento.php', array_merge(
            self::datosComunes('seguimiento', $todos, $opciones),
            [
                'historial' => FbHistorial::resumen(),
                'seguidos' => $seguidos,
                'elegido' => $porId[$elegido] ?? null,
                'serie' => $elegido !== '' ? FbHistorial::serie($elegido) : [],
                'corridas' => FbActualizador::ultimas(8),
            ]
        ), 'Seguimiento · Facebook');
    }

    public static function publicaciones(): void
    {
        $filtros = [
            'q' => (string)($_GET['q'] ?? ''),
            'anio' => (string)($_GET['anio'] ?? ''),
            'categoria' => (string)($_GET['categoria'] ?? ''),
            'tipo' => isset(FbModelo::TIPOS[$_GET['tipo'] ?? '']) ? (string)$_GET['tipo'] : '',
            'orden' => (string)($_GET['orden'] ?? 'fecha'),
            'dir' => (string)($_GET['dir'] ?? 'desc'),
            'pagina' => (int)($_GET['pagina'] ?? 1),
            'por_pagina' => (int)($_GET['por_pagina'] ?? 25),
            'excepciones' => (string)($_GET['excepciones'] ?? 'todos'),
            'umbral' => Analisis::umbralValido($_GET['umbral'] ?? null),
        ];
        $todos = self::cargar();
        pagina(__DIR__ . '/vistas/publicaciones.php', array_merge(
            self::datosComunes('publicaciones', $todos, ['ignorar_excepciones' => true, 'umbral' => $filtros['umbral']]),
            ['filtros' => $filtros, 'datos' => FbAnalisis::explorar($todos, $filtros), 'hay_datos' => count($todos) > 0]
        ), 'Publicaciones de Facebook');
    }

    public static function actualizar(): void
    {
        $r = FbActualizador::iniciar(usuario_actual()['id'] ?? null);
        if (!$r['exito']) {
            avisar('error', $r['error']);
        }
        redirigir('facebook');
    }

    /** Importa el CSV de publicaciones exportado desde Meta Business Suite. El archivo no se conserva. */
    public static function importar(): void
    {
        $archivo = $_FILES['csv'] ?? null;
        if (!is_array($archivo) || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name'])) {
            avisar('error', 'No se recibió el archivo CSV.');
        } elseif ($archivo['size'] > self::MAXIMO_CSV || !preg_match('/\.(csv|tsv|txt)$/i', (string)$archivo['name'])) {
            avisar('error', 'Sube un archivo .csv de hasta 8 MB.');
        } else {
            $r = FbModelo::importarCsv((string)file_get_contents($archivo['tmp_name']));
            if ($r['exito']) {
                FbActualizador::anotarCsv($r, usuario_actual()['id'] ?? null);
                avisar('exito', sprintf('CSV importado: %d publicaciones (%d nuevas)%s.', $r['total'], $r['nuevos'],
                    $r['omitidos'] ? ', ' . $r['omitidos'] . ' filas sin identificador omitidas' : ''));
            } else {
                avisar('error', $r['error']);
            }
        }
        redirigir('facebook');
    }

    public static function estado(): void
    {
        $e = FbActualizador::estado();
        responder_json(['estado' => $e['estado'], 'mensaje' => $e['mensaje'], 'texto' => $e['mensaje']]);
    }
}
