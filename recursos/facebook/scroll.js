/**
 * scroll.js - abre la página de Facebook en Edge/Chrome con la sesión de cookies_fb.txt y baja poco a poco,
 * como lo haría una persona leyendo, recogiendo las publicaciones que Facebook va cargando.
 *
 *   node scroll.js --pagina=NOMBRE --cookies=cookies_fb.txt [--pausa=6] [--max=60] [--pestanas=reels,videos,directos]
 *
 * Es un navegador automatizado y no lo oculta: no cambia su identificación ni simula gestos humanos.
 * La pausa fija solo evita pedir demasiado seguido. Si Facebook pide iniciar sesión o verificar la cuenta, se detiene.
 *
 * Salida (stdout): una línea JSON por bloque de datos recibido. Los mensajes de avance van por stderr.
 * No guarda en disco las respuestas de Facebook (pueden traer datos de la cuenta): solo pasan al programa que lo llama.
 * Códigos: 0 bien · 1 uso · 2 la sesión no sirve (login o verificación) · 3 no pudo abrir el navegador · 5 disco casi lleno.
 */
'use strict';
const { spawn } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');

const op = Object.fromEntries(process.argv.slice(2).filter((a) => a.startsWith('--')).map((a) => {
    const i = a.indexOf('=');
    return i < 0 ? [a.slice(2), true] : [a.slice(2, i), a.slice(i + 1)];
}));
const aviso = (t) => process.stderr.write(t + '\n');
const esperar = (ms) => new Promise((r) => setTimeout(r, ms));
let sinLector = false; // si quien lee la salida se cierra, se deja de bajar y se limpia el navegador
process.stdout.on('error', () => { sinLector = true; });
process.stderr.on('error', () => {});

const PAGINA = String(op.pagina || '');
const COOKIES = String(op.cookies || '');
const PAUSA = Math.max(4, Number(op.pausa) || 6) * 1000;     // nunca menos de 4 s entre bajadas
const MAXIMO = Math.min(400, Math.max(1, Number(op.max) || 60)); // bajadas por pestaña
const PUERTO = Number(op.puerto) || 9341;
const RUTAS = { principal: '', reels: '/reels', videos: '/videos', directos: '/live_videos' };
const PESTANAS = String(op.pestanas || 'principal,reels,videos,directos').split(',').filter((p) => p in RUTAS);

if (!/^[A-Za-z0-9.\-_]{3,100}$/.test(PAGINA) || !fs.existsSync(COOKIES)) {
    aviso('uso: node scroll.js --pagina=NOMBRE --cookies=cookies_fb.txt [--pausa=6] [--max=60]');
    process.exit(1);
}

function leerCookies(archivo) {
    return fs.readFileSync(archivo, 'utf8').split(/\r?\n/).map((l) => {
        const httpOnly = l.startsWith('#HttpOnly_');
        const c = (httpOnly ? l.slice(10) : l).split('\t');
        if ((!httpOnly && l.startsWith('#')) || c.length < 7) return null;
        return { name: c[5], value: c[6].trim(), domain: c[0], path: c[2], secure: c[3] === 'TRUE', httpOnly };
    }).filter((c) => c && c.value && !c.value.startsWith('PEGA_AQUI'));
}

const navegador = [
    'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', 'C:/Program Files/Microsoft/Edge/Application/msedge.exe',
    'C:/Program Files/Google/Chrome/Application/chrome.exe', '/usr/bin/chromium', '/usr/bin/google-chrome',
].find((p) => fs.existsSync(p));

const libreMB = (dir) => {
    try { const s = fs.statfsSync(dir); return (s.bavail * s.bsize) / 1048576; } catch (e) { return 0; }
};
// El perfil temporal va en la carpeta temporal; si ese disco está casi lleno, en otro disco con espacio.
const BASE = [String(op.tmp || ''), os.tmpdir(), 'D:/', 'E:/'].find((d) => d && fs.existsSync(d) && libreMB(d) >= 300);
const LIMITE = Date.now() + Math.max(1, Number(op.minutos) || 45) * 60000; // pase lo que pase, termina y limpia

async function main() {
    const cookies = leerCookies(COOKIES);
    if (!cookies.some((c) => c.name === 'c_user') || !cookies.some((c) => c.name === 'xs')) {
        aviso('[x] En el archivo de cookies faltan c_user y xs.');
        return 2;
    }
    if (!navegador) { aviso('[x] No encontré Edge ni Chrome.'); return 3; }
    if (!BASE) { aviso('[x] Ningún disco tiene 300 MB libres para el navegador temporal.'); return 5; }
    for (const d of fs.readdirSync(BASE)) { // restos de una ejecución cortada: tienen la sesión dentro
        if (/^fbp-[A-Za-z0-9]{6}$/.test(d)) { try { fs.rmSync(path.join(BASE, d), { recursive: true, force: true }); } catch (e) { /* en uso */ } }
    }

    // Perfil temporal propio (no toca el navegador del usuario); se borra al terminar.
    const perfil = fs.mkdtempSync(path.join(BASE, 'fbp-'));
    const argumentos = ['--remote-debugging-port=' + PUERTO, '--user-data-dir=' + perfil, '--no-first-run', '--disk-cache-size=1',
        '--media-cache-size=1', '--disable-component-update', '--disable-extensions', '--mute-audio', '--window-size=1200,900', 'about:blank'];
    if (!op.visible) argumentos.unshift('--headless=new', '--disable-gpu');
    const proceso = spawn(navegador, argumentos, { stdio: 'ignore' });
    let ws;
    let codigo = 0;

    try {
        let destino;
        for (let i = 0; i < 60 && !destino; i++) {
            await esperar(500);
            try {
                destino = (await (await fetch(`http://127.0.0.1:${PUERTO}/json`)).json()).find((t) => t.type === 'page');
            } catch (e) { /* todavía arrancando */ }
        }
        if (!destino) { aviso('[x] El navegador no respondió.'); return 3; }

        ws = new WebSocket(destino.webSocketDebuggerUrl);
        await new Promise((r, x) => { ws.addEventListener('open', r, { once: true }); ws.addEventListener('error', x, { once: true }); });
        let id = 0;
        const espera = new Map();
        const deDatos = new Set();
        let bloques = 0;
        const cdp = (method, params = {}) => new Promise((res, rechazar) => {
            const n = ++id;
            const reloj = setTimeout(() => { espera.delete(n); rechazar(new Error('El navegador dejó de responder (' + method + ').')); }, 30000);
            espera.set(n, (r) => { clearTimeout(reloj); res(r); });
            ws.send(JSON.stringify({ id: n, method, params }));
        });
        ws.addEventListener('message', async (m) => {
            const d = JSON.parse(m.data);
            if (d.id) { espera.get(d.id)?.(d.result || {}); espera.delete(d.id); return; }
            if (d.method === 'Network.responseReceived' && d.params.response.url.includes('/api/graphql')) deDatos.add(d.params.requestId);
            if (d.method === 'Network.loadingFinished' && deDatos.delete(d.params.requestId)) {
                const b = await cdp('Network.getResponseBody', { requestId: d.params.requestId }).catch(() => ({}));
                // La respuesta de Facebook trae uno o varios objetos JSON, uno por línea.
                for (const linea of (b.body || '').split('\n')) {
                    if (linea.startsWith('{') && /"(post_id|play_count|publish_time|reaction_count|total_comment_count|unified_reactors)"/.test(linea)) {
                        process.stdout.write(linea.trim() + '\n');
                        bloques++;
                    }
                }
            }
        });
        const evaluar = async (e) => (await cdp('Runtime.evaluate', { expression: e, returnByValue: true })).result?.value;

        await cdp('Network.enable', { maxResourceBufferSize: 20000000, maxTotalBufferSize: 80000000 });
        await cdp('Page.enable');
        for (const c of cookies) await cdp('Network.setCookie', c);

        for (const pestana of PESTANAS) {
            if (sinLector || Date.now() >= LIMITE) break;
            aviso(`[*] Pestaña ${pestana}`);
            process.stdout.write(JSON.stringify({ _pestana: pestana }) + '\n');
            await cdp('Page.navigate', { url: `https://www.facebook.com/${PAGINA}${RUTAS[pestana]}?locale=es_LA` });
            await esperar(PAUSA + 3000);

            const donde = String(await evaluar('location.pathname'));
            if (/^\/(login|checkpoint)/.test(donde) || await evaluar('!!document.querySelector("form#login_form, input[name=pass]")')) {
                aviso('[x] Facebook pide iniciar sesión o verificar la cuenta. Me detengo.');
                codigo = 2;
                break;
            }
            // Los datos de la primera tanda vienen dentro del HTML.
            const iniciales = await evaluar('JSON.stringify(Array.from(document.querySelectorAll(\'script[type="application/json"]\'), s => s.textContent).filter(t => /"(post_id|play_count|publish_time|reaction_count|total_comment_count|unified_reactors)"/.test(t)))');
            for (const t of JSON.parse(iniciales || '[]')) process.stdout.write(t.replace(/[\r\n]+/g, ' ') + '\n');

            let sinNovedad = 0;
            let antesBloques = bloques;
            let alto = 0;
            for (let i = 1; i <= MAXIMO && Date.now() < LIMITE && !sinLector; i++) {
                await evaluar('window.scrollBy(0, Math.round(window.innerHeight * 0.9))');
                await esperar(PAUSA);
                if (i % 5 === 0 && libreMB(BASE) < 100) { aviso('[x] Disco casi lleno: me detengo.'); return 5; }
                if (/^\/(login|checkpoint)/.test(String(await evaluar('location.pathname')))) { aviso('[x] Facebook pidió verificar la cuenta. Me detengo.'); return 2; }
                const posicion = await evaluar('Math.round(window.scrollY + window.innerHeight)');
                const total = await evaluar('document.body.scrollHeight');
                const nuevo = bloques > antesBloques || total > alto;
                sinNovedad = nuevo ? 0 : (posicion >= total - 5 ? sinNovedad + 1 : sinNovedad);
                antesBloques = bloques;
                alto = Math.max(alto, total);
                if (i % 5 === 0) aviso(`    bajada ${i}/${MAXIMO} · bloques de datos ${bloques}`);
                if (sinNovedad >= 4) { aviso(`    llegué al final de la pestaña en la bajada ${i}`); break; }
            }
        }
        aviso(`[OK] bloques recibidos por scroll: ${bloques}`);
        return codigo;
    } finally {
        try { ws?.close(); } catch (e) { /* ya cerrado */ }
        proceso.kill();
        await esperar(2000);
        try { fs.rmSync(perfil, { recursive: true, force: true, maxRetries: 5, retryDelay: 500 }); } catch (e) { aviso('[!] No pude borrar el perfil temporal: ' + perfil); }
    }
}

main().then((c) => { process.exitCode = c; }).catch((e) => { aviso('[x] ' + e.message); process.exitCode = 3; });
