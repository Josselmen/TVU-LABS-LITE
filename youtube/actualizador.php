<?php

require_once RAIZ . '/tiktok/actualizador.php';
require_once __DIR__ . '/modelo.php';
require_once __DIR__ . '/analisis.php';

/**
 * Actualización de YouTube: ejecuta recursos/youtube/scrap.php en segundo plano y pasa lo recolectado a la base.
 *
 *  - Primera vez (no hay videos_info.json): recolección completa del canal.
 *  - Después: solo lo nuevo, más releer los videos de los últimos N días (seguimiento) y los que cumplieron ese plazo sin lectura.
 *  - Si se corta a medias, scrap.php guarda su avance y la siguiente actualización continúa.
 *  - Se puede lanzar a mano (botón), sola al abrir la pantalla si ya toca (auto_horas) o desde el Programador de tareas.
 */
class YtActualizador
{
    public const SCRIPT = '/scrap.php';
    public const EJECUTOR = '/youtube/ejecutor.php';
    public const REGISTRO = '/actualizacion.log';

    public static ?string $script = null;
    public static ?string $registro = null;

    public static function canalValido(string $canal): bool
    {
        return preg_match('/^(@[\p{L}\p{N}._\-]{3,60}|UC[A-Za-z0-9_\-]{22})$/u', $canal) === 1;
    }

    public static function canal(): string
    {
        $canal = trim((string)(configuracion('youtube')['canal'] ?? ''));
        if ($canal !== '' && $canal[0] !== '@' && !str_starts_with($canal, 'UC')) {
            $canal = '@' . $canal;
        }
        return self::canalValido($canal) ? $canal : '';
    }

    private static function rutaScript(): string
    {
        return self::$script ?? YtModelo::carpeta() . self::SCRIPT;
    }

    private static function rutaRegistro(): string
    {
        return self::$registro ?? YtModelo::carpeta() . self::REGISTRO;
    }

    private static function minutosMaximos(): int
    {
        return max(1, (int)(configuracion('youtube')['minutos_maximos'] ?? 30));
    }

    // ------------------------------------------------------------------ Estado

    public static function estado(): array
    {
        YtModelo::asegurarTablas();
        $fila = bd()->query('SELECT * FROM yt_actualizaciones ORDER BY id DESC LIMIT 1')->fetch();
        if (!$fila) {
            return ['estado' => 'inactivo', 'etapa' => '', 'mensaje' => '', 'inicio' => null, 'fin' => null,
                'videos_total' => null, 'videos_nuevos' => null, 'capturas' => null, 'origen' => ''];
        }

        // Una actualización que dejó de dar señales (se cerró el servidor, se mató el proceso) no se queda «en curso» para siempre.
        if ($fila['estado'] === 'ejecutando' && strtotime($fila['latido']) < time() - self::minutosMaximos() * 60) {
            $fila['estado'] = 'error';
            $fila['mensaje'] = 'La actualización dejó de responder y se dio por cancelada.';
            bd()->prepare("UPDATE yt_actualizaciones SET estado = 'error', mensaje = :mensaje, fin = NOW() WHERE id = :id")
                ->execute(['mensaje' => $fila['mensaje'], 'id' => $fila['id']]);
        }

        return $fila;
    }

    public static function enEjecucion(): bool
    {
        return self::estado()['estado'] === 'ejecutando';
    }

    /** Fecha de la última actualización que guardó datos (completa o parcial). */
    public static function ultimaCompletada(): ?string
    {
        YtModelo::asegurarTablas();
        $fecha = bd()->query("SELECT MAX(fin) FROM yt_actualizaciones WHERE estado IN ('completado', 'parcial')")->fetchColumn();
        return $fecha ?: null;
    }

    /** Las últimas actualizaciones (la bitácora que se ve en la pantalla de seguimiento). */
    public static function ultimas(int $limite = 8): array
    {
        YtModelo::asegurarTablas();
        return bd()->query('SELECT id, inicio, fin, estado, mensaje, videos_total, videos_nuevos, capturas, origen
            FROM yt_actualizaciones ORDER BY id DESC LIMIT ' . max(1, min(50, $limite)))->fetchAll();
    }

    /** Progreso que escribe scrap.php (recoleccion_estado.json), junto al propio programa. */
    public static function estadoRecoleccion(): array
    {
        $archivo = dirname(self::rutaScript()) . '/recoleccion_estado.json';
        $d = is_file($archivo) ? json_decode((string)file_get_contents($archivo), true) : null;
        $d = is_array($d) ? $d : [];

        $tabs = (array)($d['tabs'] ?? []);
        $completas = $tabs ? count(array_filter($tabs, fn($t) => !empty($t['completa']))) : 0;

        return [
            'existe' => $d !== [],
            'total_ids' => (int)($d['total_ids'] ?? 0),
            'con_datos' => (int)($d['con_datos'] ?? 0),
            'pendientes' => (int)($d['pendientes'] ?? 0),
            'pestanas_completas' => $completas,
            'pestanas' => count($tabs),
        ];
    }

    // ------------------------------------------------------------------ Cuándo toca actualizar

    /**
     * ¿Toca lanzar una actualización automática? Sí si hay un canal configurado, auto_horas está activo,
     * no hay una en curso, la última que guardó datos es más vieja que auto_horas y el último intento
     * fallido no fue hace menos de una hora (para no insistir contra un bloqueo).
     */
    public static function autoDebida(): bool
    {
        $horas = (int)(configuracion('youtube')['auto_horas'] ?? 0);
        if ($horas <= 0 || self::canal() === '') {
            return false;
        }

        $estado = self::estado();
        if ($estado['estado'] === 'ejecutando') {
            return false;
        }
        if ($estado['estado'] === 'error' && $estado['fin'] !== null && strtotime($estado['fin']) > time() - 3600) {
            return false;
        }

        // Si la última quedó a medias (parcial: bloqueo, tiempo máximo) se reintenta antes que a las auto_horas.
        $espera = $estado['estado'] === 'parcial'
            ? max(1, (int)(configuracion('youtube')['reintento_horas'] ?? 2))
            : $horas;

        $ultima = self::ultimaCompletada();
        return $ultima === null || strtotime($ultima) < time() - $espera * 3600;
    }

    // ------------------------------------------------------------------ Lanzar

    public static function iniciar(?int $usuarioId, string $origen = 'manual'): array
    {
        YtModelo::asegurarTablas();

        if (self::enEjecucion()) {
            return ['exito' => false, 'error' => 'Ya hay una actualización en curso.'];
        }
        if (self::canal() === '') {
            return ['exito' => false, 'error' => 'Falta el canal de YouTube en configuracion.php (youtube → canal).'];
        }
        if (!is_file(self::rutaScript())) {
            return ['exito' => false, 'error' => 'No se encontró recursos/youtube/scrap.php.'];
        }

        $id = self::crearFila($usuarioId, $origen);

        if (!Actualizador::lanzarSegundoPlano(Actualizador::binarioPhp(), [RAIZ . self::EJECUTOR, (string)$id])) {
            self::marcar($id, 'error', 'iniciando', 'No se pudo iniciar la actualización en este servidor.', true);
            return ['exito' => false, 'error' => 'No se pudo iniciar la actualización en este servidor.'];
        }

        return ['exito' => true, 'id' => $id];
    }

    public static function crearFila(?int $usuarioId, string $origen): int
    {
        $origen = $origen === 'auto' ? 'auto' : 'manual';
        $insertar = bd()->prepare("INSERT INTO yt_actualizaciones (inicio, estado, etapa, mensaje, latido, origen, usuario_id)
            VALUES (NOW(), 'ejecutando', 'iniciando', 'Preparando…', NOW(), :origen, :usuario)");
        $insertar->execute(['origen' => $origen, 'usuario' => $usuarioId]);
        return (int)bd()->lastInsertId();
    }

    // ------------------------------------------------------------------ Ejecutar (proceso en segundo plano)

    public static function ejecutar(int $id): array
    {
        @set_time_limit(0);

        try {
            self::marcar($id, 'ejecutando', 'capturando', 'Leyendo el canal…');
            $captura = self::capturar($id);

            if (!$captura['exito']) {
                return self::marcar($id, 'error', 'capturando', $captura['mensaje'], true);
            }

            self::marcar($id, 'ejecutando', 'guardando', 'Guardando en la base de datos…');
            $importacion = YtModelo::importar();

            if (!$importacion['exito']) {
                return self::marcar($id, 'parcial', 'guardando', $importacion['error'], true);
            }

            bd()->prepare('UPDATE yt_actualizaciones SET videos_total = :total, videos_nuevos = :nuevos, capturas = :capturas WHERE id = :id')
                ->execute(['total' => $importacion['total'], 'nuevos' => $importacion['nuevos'], 'capturas' => $importacion['capturas'], 'id' => $id]);

            self::precalentar();

            $mensaje = sprintf(
                '%d video%s analizados · %d nuevo%s · %d captura%s de métricas%s',
                $importacion['total'], $importacion['total'] === 1 ? '' : 's',
                $importacion['nuevos'], $importacion['nuevos'] === 1 ? '' : 's',
                $importacion['capturas'], $importacion['capturas'] === 1 ? '' : 's',
                !empty($captura['bloqueado']) ? ' · YouTube frenó las lecturas (demasiadas peticiones): se reintenta más tarde'
                    : ($captura['parcial'] ? ' · quedaron videos por completar' : '')
            );

            return self::marcar($id, $captura['parcial'] ? 'parcial' : 'completado', 'completado', $mensaje, true);
        } catch (Throwable $e) {
            error_log('YtActualizador::ejecutar - ' . $e->getMessage());
            return self::marcar($id, 'error', 'error', 'La actualización falló por un error interno.', true);
        }
    }

    /** Deja calculado el análisis con las opciones por defecto, para que la primera pantalla no tarde. Nunca interrumpe la actualización. */
    private static function precalentar(): void
    {
        try {
            $videos = YtModelo::todos();
            $huella = YtModelo::huella();
            foreach ([true, false] as $ignorar) {
                YtAnalisis::resumenCacheado($videos, ['ignorar_excepciones' => $ignorar, 'umbral' => Analisis::UMBRAL_EXCEPCION_DEFECTO], $huella);
            }
        } catch (Throwable $e) {
            error_log('YtActualizador::precalentar - ' . $e->getMessage());
        }
    }

    /** Ejecuta scrap.php y vigila que no deje los datos peor que antes. */
    public static function capturar(int $id): array
    {
        $canal = self::canal();
        if ($canal === '') {
            return ['exito' => false, 'mensaje' => 'El canal de YouTube configurado no es válido.'];
        }

        $script = self::rutaScript();
        if (!is_file($script)) {
            return ['exito' => false, 'mensaje' => 'No se encontró el programa de captura.'];
        }

        $datos = dirname($script) . '/videos_info.json';
        $respaldo = (string)preg_replace('/\.json$/', '.respaldo.json', $datos);
        $previo = YtModelo::leerJson($datos) ?? [];
        $antes = count($previo);
        $leidosAntes = self::contarLeidos($previo);
        if (is_file($datos)) {
            @copy($datos, $respaldo);
        }

        // Siempre en modo --actualizar: busca lo nuevo, relee los videos de los últimos N días (seguimiento) y los que
        // cumplieron ese plazo sin lectura, y si un recorrido anterior quedó a medias lo continúa desde donde se cortó.
        $ventana = max(1, (int)(configuracion('youtube')['ventana_dias'] ?? 30));
        $viejos = max(0, (int)(configuracion('youtube')['viejos_dias'] ?? 0));
        $argumentos = ['--canal=' . $canal, '--actualizar', '--dias=' . $ventana, '--viejos=' . $viejos];

        $registro = self::rutaRegistro();
        file_put_contents($registro, '[' . date('Y-m-d H:i:s') . '] Inicio de la captura de ' . $canal . "\n");

        $descriptores = [0 => ['pipe', 'r'], 1 => ['file', $registro, 'a'], 2 => ['file', $registro, 'a']];
        $proceso = @proc_open(array_merge([PHP_BINARY, basename($script)], $argumentos), $descriptores, $tuberias, dirname($script));
        if (!is_resource($proceso)) {
            return ['exito' => false, 'mensaje' => 'No se pudo iniciar el programa de captura.'];
        }
        fclose($tuberias[0]);

        $limite = time() + self::minutosMaximos() * 60;
        $codigo = null;
        $agotado = false;
        while (true) {
            $estado = proc_get_status($proceso);
            if (!$estado['running']) {
                $codigo = $estado['exitcode'];
                break;
            }
            if (time() > $limite) {
                proc_terminate($proceso);
                proc_close($proceso);
                $agotado = true;
                break;
            }
            $p = self::estadoRecoleccion();
            self::marcar($id, 'ejecutando', 'capturando', $p['total_ids'] > 0
                ? 'Videos leídos: ' . $p['con_datos'] . ' de ' . $p['total_ids']
                : 'Leyendo el canal…');
            sleep(2);
        }
        if (!$agotado) {
            proc_close($proceso);
        }

        $despues = YtModelo::leerJson($datos);
        $cuantos = $despues === null ? 0 : count($despues);

        // Un archivo ilegible o con menos videos que antes nunca reemplaza al respaldo.
        if ($cuantos === 0 || $cuantos < $antes) {
            self::restaurar($datos, $respaldo);
            return ['exito' => false, 'mensaje' => $agotado
                ? 'La actualización superó el tiempo máximo y se canceló. Se conservaron los datos anteriores.'
                : 'El archivo resultante tenía menos videos que antes. Se restauró el respaldo.'];
        }

        // El programa guarda su avance cada pocos videos: un corte conserva lo ya recuperado.
        if ($agotado) {
            return ['exito' => true, 'parcial' => true, 'mensaje' => 'Tiempo máximo alcanzado: se guardó lo avanzado.'];
        }

        // 0 = todo listo · 3 = guardado pero quedan videos sin detalle · otro = fallo.
        if ($codigo === 0 || $codigo === -1) {
            return ['exito' => true, 'parcial' => false, 'mensaje' => 'Actualización terminada.'];
        }
        if ($codigo === 3) {
            return ['exito' => true, 'parcial' => true, 'mensaje' => 'Quedaron videos por completar.'];
        }
        // 4 = YouTube frenó las lecturas (demasiadas peticiones seguidas). No es un error: lo leído queda guardado.
        if ($codigo === 4) {
            return ['exito' => true, 'parcial' => true, 'bloqueado' => true,
                'mensaje' => 'YouTube frenó las lecturas por exceso de peticiones. Se guardó lo avanzado; se reintentará más tarde.'];
        }

        // Falló, pero dejó videos nuevos o leídos guardados: se conserva el avance y la próxima actualización continúa.
        if ($cuantos > $antes || self::contarLeidos($despues ?? []) > $leidosAntes) {
            return ['exito' => true, 'parcial' => true, 'mensaje' => 'La captura se interrumpió: se guardó lo avanzado.'];
        }
        self::restaurar($datos, $respaldo);
        return ['exito' => false, 'mensaje' => match ($codigo) {
            5 => 'No se pudo guardar: el disco está lleno. Libera espacio y vuelve a actualizar.',
            1 => 'Ya hay otra recolección de YouTube corriendo sobre estos archivos. Espera a que termine.',
            2 => 'YouTube no devolvió el canal (posible bloqueo o consentimiento). Se conservaron los datos anteriores.',
            default => 'El programa de captura terminó con un error. Se conservaron los datos anteriores.',
        }];
    }

    /** Videos con lectura completa dentro de videos_info.json (el avance real: el total de entradas no cambia al leer detalles). */
    private static function contarLeidos(array $datos): int
    {
        $n = 0;
        foreach ($datos as $v) {
            if (!empty($v['detalle_completo'])) {
                $n++;
            }
        }
        return $n;
    }

    private static function restaurar(string $datos, string $respaldo): void
    {
        if (is_file($respaldo)) {
            @copy($respaldo, $datos);
        }
    }

    private static function marcar(int $id, string $estado, string $etapa, string $mensaje, bool $final = false): array
    {
        $sql = 'UPDATE yt_actualizaciones SET estado = :estado, etapa = :etapa, mensaje = :mensaje, latido = NOW()'
            . ($final ? ', fin = NOW()' : '') . ' WHERE id = :id';
        bd()->prepare($sql)->execute(['estado' => $estado, 'etapa' => $etapa, 'mensaje' => mb_substr($mensaje, 0, 500), 'id' => $id]);

        return ['estado' => $estado, 'etapa' => $etapa, 'mensaje' => $mensaje];
    }
}
