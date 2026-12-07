<?php

require_once RAIZ . '/tiktok/actualizador.php';
require_once __DIR__ . '/modelo.php';

/**
 * Actualización de Facebook: ejecuta recursos/facebook/fb_scroll.php en segundo plano y guarda lo recolectado.
 * Necesita dos cosas en la configuración: el nombre de la página y un archivo de cookies de una sesión válida.
 */
class FbActualizador
{
    public const SCRIPT = '/fb_scroll.php';
    public const EJECUTOR = '/facebook/ejecutor.php';

    public static ?string $script = null;
    /** Solo para pruebas: ['pagina' => ..., 'cookies' => ...]. */
    public static ?array $ajustes = null;

    private static function ajuste(string $clave): string
    {
        return trim((string)((self::$ajustes ?? configuracion('facebook'))[$clave] ?? ''));
    }

    public static function pagina(): string
    {
        $p = preg_replace('~^(?:https?://)?(?:www\.|m\.|web\.)?facebook\.com/~i', '', self::ajuste('pagina'));
        $p = trim((string)$p, '/ ');
        return preg_match('/^[A-Za-z0-9.\-_]{3,100}$/', $p) ? $p : '';
    }

    public static function rutaCookies(): string
    {
        $r = self::ajuste('cookies');
        if ($r === '') {
            return '';
        }
        return preg_match('#^([A-Za-z]:[\\\\/]|/)#', $r) ? $r : RAIZ . '/' . $r;
    }

    private static function rutaScript(): string
    {
        return self::$script ?? FbModelo::carpeta() . self::SCRIPT;
    }

    /** Lo que falta para poder recolectar; cadena vacía si está todo listo. */
    public static function faltaConfigurar(): string
    {
        if (self::pagina() === '') {
            return 'Falta el nombre de la página en configuracion.php (facebook → pagina).';
        }
        $cookies = self::rutaCookies();
        if ($cookies === '' || !is_file($cookies) || filesize($cookies) === 0) {
            return 'Falta el archivo de cookies de Facebook (por defecto recursos/facebook/cookies_fb.txt).';
        }
        // La plantilla sin rellenar no cuenta: así no se intenta entrar a Facebook con valores de ejemplo.
        // Solo se miran las líneas de cookies: los comentarios pueden mencionar el texto de ejemplo.
        $sinComentarios = preg_replace('/^#(?!HttpOnly_).*$/m', '', (string)file_get_contents($cookies));
        if (str_contains($sinComentarios, 'PEGA_AQUI_')) {
            return 'El archivo de cookies todavía tiene los textos de ejemplo: reemplaza PEGA_AQUI_C_USER y PEGA_AQUI_XS.';
        }
        return '';
    }

    private static function minutosMaximos(): int
    {
        return max(1, (int)(configuracion('facebook')['minutos_maximos'] ?? 60));
    }

    public static function estado(): array
    {
        FbModelo::asegurarTablas();
        $fila = bd()->query('SELECT * FROM fb_actualizaciones ORDER BY id DESC LIMIT 1')->fetch();
        if (!$fila) {
            return ['estado' => 'inactivo', 'etapa' => '', 'mensaje' => '', 'inicio' => null, 'fin' => null, 'origen' => ''];
        }
        if ($fila['estado'] === 'ejecutando' && strtotime($fila['latido']) < time() - self::minutosMaximos() * 60) {
            $fila['estado'] = 'error';
            $fila['mensaje'] = 'La actualización dejó de responder y se dio por cancelada.';
            bd()->prepare("UPDATE fb_actualizaciones SET estado = 'error', mensaje = :m, fin = NOW() WHERE id = :id")
                ->execute(['m' => $fila['mensaje'], 'id' => $fila['id']]);
        }
        return $fila;
    }

    public static function ultimaCompletada(): ?string
    {
        FbModelo::asegurarTablas();
        $fecha = bd()->query("SELECT MAX(fin) FROM fb_actualizaciones WHERE estado IN ('completado', 'parcial')")->fetchColumn();
        return $fecha ?: null;
    }

    public static function ultimas(int $limite = 8): array
    {
        FbModelo::asegurarTablas();
        return bd()->query('SELECT * FROM fb_actualizaciones ORDER BY id DESC LIMIT ' . max(1, min(50, $limite)))->fetchAll();
    }

    public static function estadoRecoleccion(): array
    {
        $archivo = dirname(self::rutaScript()) . '/recoleccion_estado.json';
        $d = is_file($archivo) ? json_decode((string)file_get_contents($archivo), true) : null;
        return [
            'total_ids' => (int)($d['total_ids'] ?? 0),
            'con_datos' => (int)($d['con_datos'] ?? 0),
            'pendientes' => (int)($d['pendientes'] ?? 0),
        ];
    }

    public static function autoDebida(): bool
    {
        $horas = (int)(configuracion('facebook')['auto_horas'] ?? 0);
        if ($horas <= 0 || self::faltaConfigurar() !== '') {
            return false;
        }
        $estado = self::estado();
        if ($estado['estado'] === 'ejecutando') {
            return false;
        }
        // Tras un error (cookies vencidas, bloqueo) no se insiste enseguida: podría empeorar la situación de la cuenta.
        if (in_array($estado['estado'], ['error', 'parcial'], true) && $estado['fin'] !== null
            && strtotime($estado['fin']) > time() - max(1, (int)(configuracion('facebook')['reintento_horas'] ?? 6)) * 3600) {
            return false;
        }
        $ultima = self::ultimaCompletada();
        return $ultima === null || strtotime($ultima) < time() - $horas * 3600 || $estado['estado'] === 'parcial';
    }

    public static function iniciar(?int $usuarioId, string $origen = 'manual'): array
    {
        if (self::estado()['estado'] === 'ejecutando') {
            return ['exito' => false, 'error' => 'Ya hay una actualización en curso.'];
        }
        $falta = self::faltaConfigurar();
        if ($falta !== '') {
            return ['exito' => false, 'error' => $falta];
        }
        if (!is_file(self::rutaScript())) {
            return ['exito' => false, 'error' => 'No se encontró recursos/facebook/fb_scroll.php.'];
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
        bd()->prepare("INSERT INTO fb_actualizaciones (inicio, estado, etapa, mensaje, latido, origen, usuario_id)
            VALUES (NOW(), 'ejecutando', 'iniciando', 'Preparando…', NOW(), :o, :u)")
            ->execute(['o' => in_array($origen, ['auto', 'csv'], true) ? $origen : 'manual', 'u' => $usuarioId]);
        return (int)bd()->lastInsertId();
    }

    /** Registra una importación de CSV para que cuente como actualización (bitácora y «Actualizado hace…»). */
    public static function anotarCsv(array $r, ?int $usuarioId): void
    {
        $id = self::crearFila($usuarioId, 'csv');
        bd()->prepare('UPDATE fb_actualizaciones SET posts_total = :t, posts_nuevos = :n, capturas = :c WHERE id = :id')
            ->execute(['t' => $r['total'], 'n' => $r['nuevos'], 'c' => $r['capturas'], 'id' => $id]);
        self::marcar($id, 'completado', 'completado', sprintf('CSV: %d publicaciones · %d nuevas · %d capturas', $r['total'], $r['nuevos'], $r['capturas']), true);
    }

    public static function ejecutar(int $id): array
    {
        @set_time_limit(0);
        try {
            self::marcar($id, 'ejecutando', 'capturando', 'Leyendo la página…');
            $captura = self::capturar($id);
            if (!$captura['exito']) {
                return self::marcar($id, 'error', 'capturando', $captura['mensaje'], true);
            }

            self::marcar($id, 'ejecutando', 'guardando', 'Guardando en la base de datos…');
            $r = FbModelo::importar();
            if (!$r['exito']) {
                return self::marcar($id, 'error', 'guardando', 'La captura no trajo publicaciones con datos. Facebook puede haber cambiado su página: usa «Importar CSV».', true);
            }
            bd()->prepare('UPDATE fb_actualizaciones SET posts_total = :t, posts_nuevos = :n, capturas = :c WHERE id = :id')
                ->execute(['t' => $r['total'], 'n' => $r['nuevos'], 'c' => $r['capturas'], 'id' => $id]);

            $mensaje = sprintf('%d publicaciones · %d nuevas · %d capturas%s', $r['total'], $r['nuevos'], $r['capturas'],
                $captura['parcial'] ? ' · ' . $captura['mensaje'] : '');
            return self::marcar($id, $captura['parcial'] ? 'parcial' : 'completado', 'completado', $mensaje, true);
        } catch (Throwable $e) {
            error_log('FbActualizador::ejecutar - ' . $e->getMessage());
            return self::marcar($id, 'error', 'error', 'La actualización falló por un error interno.', true);
        }
    }

    private static function contarLeidos(array $datos): int
    {
        return count(array_filter($datos, fn($v) => !empty($v['detalle_completo'])));
    }

    public static function capturar(int $id): array
    {
        $falta = self::faltaConfigurar();
        if ($falta !== '') {
            return ['exito' => false, 'mensaje' => $falta];
        }
        $script = self::rutaScript();
        if (!is_file($script)) {
            return ['exito' => false, 'mensaje' => 'No se encontró el programa de captura.'];
        }

        $datos = dirname($script) . '/posts_info.json';
        $respaldo = dirname($script) . '/posts_info.respaldo.json';
        $previo = FbModelo::leerJson($datos) ?? [];
        if (is_file($datos)) {
            @copy($datos, $respaldo);
        }

        // El navegador se detiene solo unos minutos antes del límite, para cerrar y limpiar con orden.
        $argumentos = ['--pagina=' . self::pagina(), '--cookies=' . self::rutaCookies(),
            '--pausa=' . max(4, (int)(configuracion('facebook')['scroll_pausa'] ?? 6)),
            '--max=' . max(1, (int)(configuracion('facebook')['scroll_bajadas'] ?? 60)),
            '--minutos=' . max(1, self::minutosMaximos() - 5)];

        $registro = dirname($script) . '/actualizacion.log';
        file_put_contents($registro, '[' . date('Y-m-d H:i:s') . '] Inicio de la captura de ' . self::pagina() . "\n");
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
                $agotado = true;
                break;
            }
            $p = self::estadoRecoleccion();
            self::marcar($id, 'ejecutando', 'capturando', $p['total_ids'] > 0 ? 'Publicaciones leídas: ' . $p['con_datos'] . ' de ' . $p['total_ids'] : 'Leyendo la página…');
            sleep(2);
        }
        proc_close($proceso);

        $despues = FbModelo::leerJson($datos) ?? [];
        // Un archivo ilegible o con menos publicaciones que antes nunca reemplaza al respaldo.
        if (count($despues) < count($previo)) {
            @copy($respaldo, $datos);
            return ['exito' => false, 'mensaje' => 'El resultado tenía menos publicaciones que antes. Se restauró el respaldo.'];
        }

        $avanzo = count($despues) > count($previo) || self::contarLeidos($despues) > self::contarLeidos($previo);
        if ($codigo === 2) {
            return ['exito' => false, 'mensaje' => 'No se obtuvieron publicaciones: Facebook pide iniciar sesión o verificar la cuenta (cookies vencidas) o cambió su página. Puedes usar «Importar CSV».'];
        }
        if ($codigo === 5) {
            return ['exito' => false, 'mensaje' => 'No se pudo guardar o abrir el navegador: el disco está lleno.'];
        }
        if ($codigo === 6) {
            return ['exito' => false, 'mensaje' => 'No se pudo abrir el navegador: hace falta Node.js 22 o posterior y Edge o Chrome.'];
        }
        if ($codigo === 1) {
            return ['exito' => false, 'mensaje' => 'Ya hay otra recolección de Facebook corriendo, o faltan datos para lanzarla.'];
        }
        if (!$despues) {
            return ['exito' => false, 'mensaje' => 'La captura no encontró publicaciones. Facebook puede haber cambiado su página: usa «Importar CSV».'];
        }
        if ($codigo === 4) {
            return ['exito' => true, 'parcial' => true, 'mensaje' => 'la lectura se cortó antes de terminar (Facebook pidió verificar o el navegador falló)'];
        }
        if ($agotado || $codigo === 3) {
            return ['exito' => true, 'parcial' => true, 'mensaje' => 'quedaron publicaciones por completar'];
        }
        if ($codigo === 0 || $codigo === -1) {
            return ['exito' => true, 'parcial' => false, 'mensaje' => ''];
        }
        return $avanzo
            ? ['exito' => true, 'parcial' => true, 'mensaje' => 'la captura se interrumpió']
            : ['exito' => false, 'mensaje' => 'El programa de captura terminó con un error.'];
    }

    private static function marcar(int $id, string $estado, string $etapa, string $mensaje, bool $final = false): array
    {
        $sql = 'UPDATE fb_actualizaciones SET estado = :estado, etapa = :etapa, mensaje = :mensaje, latido = NOW()' . ($final ? ', fin = NOW()' : '') . ' WHERE id = :id';
        bd()->prepare($sql)->execute(['estado' => $estado, 'etapa' => $etapa, 'mensaje' => mb_substr($mensaje, 0, 500), 'id' => $id]);
        return ['estado' => $estado, 'etapa' => $etapa, 'mensaje' => $mensaje];
    }
}
