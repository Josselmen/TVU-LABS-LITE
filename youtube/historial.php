<?php

/**
 * Seguimiento en el tiempo de los videos de YouTube.
 *
 * Cada vez que un video se vuelve a leer se guarda una «captura» de sus vistas, me gusta y comentarios.
 * Un video se vigila de cerca durante sus primeros VENTANA_DIAS días: en ese lapso se guarda una captura
 * aunque las cifras no hayan cambiado (cada CADA_HORAS horas como máximo), para que la curva tenga puntos.
 * Después solo se guarda cuando algo cambió.
 */
class YtHistorial
{
    public const VENTANA_DIAS = 30;
    public const CADA_HORAS = 6;

    public static function ventanaDias(): int
    {
        return max(1, (int)(configuracion('youtube')['ventana_dias'] ?? self::VENTANA_DIAS));
    }

    /**
     * Guarda las capturas nuevas. $filas son filas de yt_videos (con 'leido_en' = momento en que se leyó cada video).
     * Un video que no se volvió a leer (misma hora de lectura) no genera captura. Devuelve cuántas se guardaron.
     */
    public static function registrar(array $filas): int
    {
        if (!$filas) {
            return 0;
        }

        $pdo = bd();
        $ultimas = [];
        $consulta = $pdo->query('SELECT h.video_id, h.capturado_en, h.vistas, h.likes, h.comentarios
            FROM yt_metricas_historial h
            JOIN (SELECT MAX(id) AS id FROM yt_metricas_historial GROUP BY video_id) u ON u.id = h.id');
        foreach ($consulta->fetchAll() as $u) {
            $ultimas[$u['video_id']] = $u;
        }

        $insertar = $pdo->prepare('INSERT INTO yt_metricas_historial (video_id, capturado_en, vistas, likes, comentarios)
            VALUES (:video_id, :capturado_en, :vistas, :likes, :comentarios)');

        $ventana = self::ventanaDias() * 86400;
        $nuevas = 0;

        foreach ($filas as $f) {
            if ($f['vistas'] === null) {
                continue;
            }

            $momento = $f['leido_en'] !== null ? (int)strtotime($f['leido_en']) : time();
            $previa = $ultimas[$f['video_id']] ?? null;

            if ($previa !== null) {
                $anterior = (int)strtotime($previa['capturado_en']);
                if ($momento <= $anterior) {
                    continue; // no se volvió a leer desde la última captura
                }

                $cambio = (int)$previa['vistas'] !== (int)$f['vistas']
                    || ($previa['likes'] !== null && (int)$previa['likes'] !== (int)$f['likes'])
                    || ($previa['comentarios'] !== null && $f['comentarios'] !== null && (int)$previa['comentarios'] !== (int)$f['comentarios']);

                $publicado = $f['publicado_en'] !== null ? (int)strtotime($f['publicado_en']) : 0;
                $enVentana = $publicado > 0 && $momento - $publicado <= $ventana;
                $toca = $enVentana && $momento - $anterior >= self::CADA_HORAS * 3600;

                // La primera lectura hecha después de cumplir el mes se guarda siempre: es la cifra de cierre.
                $cierre = $publicado > 0 && $momento >= $publicado + $ventana && $anterior < $publicado + $ventana;

                if (!$cambio && !$toca && !$cierre) {
                    continue;
                }
            }

            $insertar->execute([
                'video_id' => $f['video_id'],
                'capturado_en' => date('Y-m-d H:i:s', $momento),
                'vistas' => $f['vistas'], 'likes' => $f['likes'], 'comentarios' => $f['comentarios'],
            ]);
            $nuevas++;
        }

        return $nuevas;
    }

    public static function resumen(): array
    {
        $fila = bd()->query('SELECT COUNT(*) AS capturas, COUNT(DISTINCT video_id) AS videos, MIN(capturado_en) AS primera,
            MAX(capturado_en) AS ultima, COUNT(DISTINCT DATE(capturado_en)) AS fechas FROM yt_metricas_historial')->fetch();

        return [
            'capturas' => (int)$fila['capturas'], 'videos' => (int)$fila['videos'],
            'primera' => $fila['primera'], 'ultima' => $fila['ultima'], 'fechas' => (int)$fila['fechas'],
        ];
    }

    /** Capturas de un video, de la más antigua a la más reciente. */
    public static function serie(string $videoId): array
    {
        $q = bd()->prepare('SELECT capturado_en, vistas, likes, comentarios
            FROM yt_metricas_historial WHERE video_id = :id ORDER BY capturado_en, id');
        $q->execute(['id' => $videoId]);
        return $q->fetchAll();
    }

    /**
     * Videos publicados en los últimos $dias días con su evolución: primera y última captura,
     * lo ganado entre ambas y el ritmo reciente. Es la lista de «los que se están siguiendo».
     *
     * @param array $videos Videos normalizados (YtModelo::todos()).
     */
    public static function seguimiento(array $videos, int $dias): array
    {
        $limite = time() - $dias * 86400;
        $recientes = array_values(array_filter($videos, fn($v) => $v['ts'] >= $limite));
        usort($recientes, fn($a, $b) => $b['ts'] <=> $a['ts']);
        if (!$recientes) {
            return [];
        }

        $ids = array_column($recientes, 'id');
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $q = bd()->prepare("SELECT video_id, capturado_en, vistas, likes, comentarios
            FROM yt_metricas_historial WHERE video_id IN ($marcas) ORDER BY capturado_en, id");
        $q->execute($ids);
        $porVideo = [];
        foreach ($q->fetchAll() as $s) {
            $porVideo[$s['video_id']][] = $s;
        }

        $salida = [];
        foreach ($recientes as $v) {
            $capturas = $porVideo[$v['id']] ?? [];
            $n = count($capturas);
            $primera = $n ? $capturas[0] : null;
            $ultima = $n ? $capturas[$n - 1] : null;
            $edad = max(1 / 24, (time() - $v['ts']) / 86400);

            $ganadas = null;
            $ritmo = null;
            if ($n >= 2) {
                $dt = (strtotime($ultima['capturado_en']) - strtotime($primera['capturado_en'])) / 86400;
                $ganadas = (int)$ultima['vistas'] - (int)$primera['vistas'];
                $ritmo = $dt > 0 ? $ganadas / $dt : null;
            }

            $salida[] = [
                'video' => $v,
                'edad_dias' => $edad,
                'capturas' => $n,
                'primera' => $primera,
                'ultima' => $ultima,
                'vistas_ganadas' => $ganadas,
                'likes_ganados' => $n >= 2 ? (int)$ultima['likes'] - (int)$primera['likes'] : null,
                'ritmo_dia' => $ritmo,
                'ritmo_historico' => $v['vistas'] !== null ? $v['vistas'] / $edad : null,
                'serie' => $capturas,
            ];
        }

        return $salida;
    }

    /**
     * Vistas del canal día a día en los últimos $dias días, a partir de las capturas.
     * Cada día suma, de cada video, su última captura hasta ese día (si no hubo ese día, se arrastra la anterior).
     * Devuelve [] si hay menos de dos días con capturas: no hay nada que comparar todavía.
     */
    public static function serieCanal(int $dias): array
    {
        $desde = date('Y-m-d 00:00:00', strtotime('-' . ($dias - 1) . ' days'));

        $filas = bd()->prepare('SELECT video_id, capturado_en, vistas, likes FROM yt_metricas_historial
            WHERE capturado_en >= :desde AND vistas IS NOT NULL ORDER BY capturado_en, id');
        $filas->execute(['desde' => $desde]);
        $capturas = $filas->fetchAll();
        if (!$capturas) {
            return [];
        }

        // Punto de partida: la última captura de cada video antes de la ventana.
        $base = [];
        $previas = bd()->prepare('SELECT h.video_id, h.vistas, h.likes FROM yt_metricas_historial h
            JOIN (SELECT video_id, MAX(id) AS id FROM yt_metricas_historial WHERE capturado_en < :desde GROUP BY video_id) u ON u.id = h.id');
        $previas->execute(['desde' => $desde]);
        foreach ($previas->fetchAll() as $p) {
            $base[$p['video_id']] = ['vistas' => (int)$p['vistas'], 'likes' => (int)$p['likes']];
        }

        $porDia = [];
        foreach ($capturas as $c) {
            $porDia[substr($c['capturado_en'], 0, 10)][$c['video_id']] = ['vistas' => (int)$c['vistas'], 'likes' => (int)$c['likes']];
        }
        if (count($porDia) < 2) {
            return [];
        }

        ksort($porDia);
        $actual = $base;
        $salida = [];
        $anteriorTotal = null;
        foreach ($porDia as $dia => $cambios) {
            foreach ($cambios as $id => $m) {
                $actual[$id] = $m;
            }
            $total = array_sum(array_column($actual, 'vistas'));
            $likes = array_sum(array_column($actual, 'likes'));
            $salida[] = [
                'dia' => $dia,
                'vistas_total' => $total,
                'likes_total' => $likes,
                'vistas_ganadas' => $anteriorTotal === null ? null : $total - $anteriorTotal,
                'videos_leidos' => count($cambios),
            ];
            $anteriorTotal = $total;
        }

        return $salida;
    }
}
