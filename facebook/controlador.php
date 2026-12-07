<?php

require_once __DIR__ . '/analisis.php';
require_once __DIR__ . '/modelo.php';
require_once __DIR__ . '/historial.php';
require_once __DIR__ . '/actualizador.php';

class Facebook
{
    private static function cargar(): array
    {
        FbModelo::sembrar();
        if (FbActualizador::autoDebida()) {
            FbActualizador::iniciar(null, 'auto');
        }
        return FbModelo::todos();
    }

    private static function datosComunes(string $seccion, array $posts): array
    {
        return [
            'seccion' => $seccion,
            'actualizacion' => FbActualizador::estado(),
            'recoleccion' => FbActualizador::estadoRecoleccion(),
            'ultima_actualizacion' => FbActualizador::ultimaCompletada(),
            'falta_configurar' => FbActualizador::faltaConfigurar(),
            'pagina_fb' => FbModelo::pagina(),
            'auto_horas' => (int)(configuracion('facebook')['auto_horas'] ?? 0),
            'ventana_dias' => FbHistorial::ventanaDias(),
            'solo_reacciones' => count(array_filter($posts, fn($p) => $p['comentarios'] === null && $p['compartidos'] === null)),
        ];
    }

    private static function pantalla(string $vista, string $seccion, string $titulo): void
    {
        $todos = self::cargar();
        pagina(__DIR__ . '/vistas/' . $vista . '.php', array_merge(
            self::datosComunes($seccion, $todos),
            ['resumen' => FbAnalisis::resumen($todos)]
        ), $titulo);
    }

    public static function panel(): void
    {
        self::pantalla('panel', 'panel', 'Facebook');
    }

    public static function horarios(): void
    {
        self::pantalla('horarios', 'horarios', 'Horarios · Facebook');
    }

    public static function seguimiento(): void
    {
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
            self::datosComunes('seguimiento', $todos),
            [
                'seguidos' => $seguidos,
                'elegido' => $porId[$elegido] ?? null,
                'serie' => $elegido !== '' ? FbHistorial::serie($elegido) : [],
            ]
        ), 'Seguimiento · Facebook');
    }

    public static function publicaciones(): void
    {
        $filtros = [
            'q' => (string)($_GET['q'] ?? ''),
            'tipo' => isset(FbModelo::TIPOS[$_GET['tipo'] ?? '']) ? (string)$_GET['tipo'] : '',
            'orden' => in_array($_GET['orden'] ?? '', ['vistas', 'likes', 'comentarios', 'compartidos'], true) ? (string)$_GET['orden'] : 'fecha',
            'dir' => ($_GET['dir'] ?? '') === 'asc' ? 'asc' : 'desc',
            'pagina' => (int)($_GET['pagina'] ?? 1),
            'por_pagina' => 25,
        ];
        $todos = self::cargar();
        pagina(__DIR__ . '/vistas/publicaciones.php', array_merge(
            self::datosComunes('publicaciones', $todos),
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

    public static function estado(): void
    {
        $e = FbActualizador::estado();
        responder_json(['estado' => $e['estado'], 'mensaje' => $e['mensaje'], 'texto' => $e['mensaje']]);
    }
}
