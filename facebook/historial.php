<?php

/**
 * Seguimiento en el tiempo de las publicaciones de Facebook: capturas de reacciones, comentarios y compartidos.
 * Durante los primeros VENTANA_DIAS días se guarda una captura aunque no cambien (cada CADA_HORAS como máximo);
 * después solo cuando algo cambió.
 */
class FbHistorial
{
    public const VENTANA_DIAS = 30;
    public const CADA_HORAS = 6;

    public static function ventanaDias(): int
    {
        return max(1, (int)(configuracion('facebook')['ventana_dias'] ?? self::VENTANA_DIAS));
    }

    public static function registrar(array $filas): int
    {
        if (!$filas) {
            return 0;
        }

        $pdo = bd();
        $ultimas = [];
        $consulta = $pdo->query('SELECT h.post_id, h.capturado_en, h.reacciones, h.comentarios, h.compartidos FROM fb_metricas_historial h
            JOIN (SELECT MAX(id) AS id FROM fb_metricas_historial GROUP BY post_id) u ON u.id = h.id');
        foreach ($consulta->fetchAll() as $u) {
            $ultimas[$u['post_id']] = $u;
        }

        $insertar = $pdo->prepare('INSERT INTO fb_metricas_historial (post_id, capturado_en, reacciones, comentarios, compartidos)
            VALUES (:post_id, :capturado_en, :reacciones, :comentarios, :compartidos)');
        $ventana = self::ventanaDias() * 86400;
        $nuevas = 0;

        foreach ($filas as $f) {
            if ($f['reacciones'] === null && $f['comentarios'] === null && $f['compartidos'] === null) {
                continue;
            }
            $momento = $f['leido_en'] !== null ? (int)strtotime($f['leido_en']) : time();
            $previa = $ultimas[$f['post_id']] ?? null;

            if ($previa !== null) {
                $anterior = (int)strtotime($previa['capturado_en']);
                if ($momento <= $anterior) {
                    continue; // no se volvió a leer
                }
                $cambio = false;
                foreach (['reacciones', 'comentarios', 'compartidos'] as $c) {
                    if ($f[$c] !== null && $previa[$c] !== null && (int)$previa[$c] !== (int)$f[$c]) {
                        $cambio = true;
                    }
                }
                $publicado = $f['publicado_en'] !== null ? (int)strtotime($f['publicado_en']) : 0;
                $toca = $publicado > 0 && $momento - $publicado <= $ventana && $momento - $anterior >= self::CADA_HORAS * 3600;
                if (!$cambio && !$toca) {
                    continue;
                }
            }

            $insertar->execute([
                'post_id' => $f['post_id'], 'capturado_en' => date('Y-m-d H:i:s', $momento),
                'reacciones' => $f['reacciones'], 'comentarios' => $f['comentarios'], 'compartidos' => $f['compartidos'],
            ]);
            $ultimas[$f['post_id']] = ['capturado_en' => date('Y-m-d H:i:s', $momento), 'reacciones' => $f['reacciones'], 'comentarios' => $f['comentarios'], 'compartidos' => $f['compartidos']];
            $nuevas++;
        }

        return $nuevas;
    }

    public static function resumen(): array
    {
        $f = bd()->query('SELECT COUNT(*) AS capturas, COUNT(DISTINCT post_id) AS posts, MIN(capturado_en) AS primera, MAX(capturado_en) AS ultima,
            COUNT(DISTINCT DATE(capturado_en)) AS fechas FROM fb_metricas_historial')->fetch();
        return ['capturas' => (int)$f['capturas'], 'posts' => (int)$f['posts'], 'primera' => $f['primera'], 'ultima' => $f['ultima'], 'fechas' => (int)$f['fechas']];
    }

    /** Capturas de una publicación, de la más antigua a la más reciente, con el total de interacciones. */
    public static function serie(string $postId): array
    {
        $q = bd()->prepare('SELECT capturado_en, reacciones, comentarios, compartidos
            FROM fb_metricas_historial WHERE post_id = :id ORDER BY capturado_en, id');
        $q->execute(['id' => $postId]);

        // Si una lectura no trajo algún dato (la API puede dar solo reacciones), vale el último conocido.
        $conocido = ['reacciones' => null, 'comentarios' => null, 'compartidos' => null];
        $serie = [];
        foreach ($q->fetchAll() as $fila) {
            foreach ($conocido as $campo => $valor) {
                $fila[$campo] = $fila[$campo] ?? $valor;
                $conocido[$campo] = $fila[$campo];
            }
            $fila['total'] = (int)$fila['reacciones'] + (int)$fila['comentarios'] + (int)$fila['compartidos'];
            $serie[] = $fila;
        }
        return $serie;
    }

    /** Publicaciones de los últimos $dias días con lo ganado entre su primera y su última captura. */
    public static function seguimiento(array $posts, int $dias): array
    {
        $limite = time() - $dias * 86400;
        $recientes = array_values(array_filter($posts, fn($v) => $v['ts'] >= $limite));
        usort($recientes, fn($a, $b) => $b['ts'] <=> $a['ts']);

        $salida = [];
        foreach ($recientes as $v) {
            $serie = self::serie($v['id']);
            $n = count($serie);
            $edad = max(1 / 24, (time() - $v['ts']) / 86400);
            $ganadas = null;
            $ritmo = null;
            if ($n >= 2) {
                $dt = (strtotime($serie[$n - 1]['capturado_en']) - strtotime($serie[0]['capturado_en'])) / 86400;
                $ganadas = (int)$serie[$n - 1]['total'] - (int)$serie[0]['total'];
                $ritmo = $dt > 0 ? $ganadas / $dt : null;
            }
            $salida[] = [
                'post' => $v, 'edad_dias' => $edad, 'capturas' => $n, 'ganadas' => $ganadas, 'ritmo_dia' => $ritmo,
                'ritmo_historico' => $v['vistas'] !== null ? $v['vistas'] / $edad : null,
            ];
        }
        return $salida;
    }
}
