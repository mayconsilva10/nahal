/**
 * ServiceFlow — service worker.
 *
 * Guarda em cache apenas arquivos estáticos (CSS, JavaScript, ícones) e a
 * página de "sem conexão". Nada de conversas, clientes ou qualquer dado:
 * páginas sempre vêm da rede e, sem rede, mostramos a página offline.
 */

const CACHE_NAME = 'serviceflow-estatico-v1';
const OFFLINE_URL = '/offline';

const ARQUIVOS_BASE = [
    OFFLINE_URL,
    '/manifest.webmanifest',
    '/icons/icon.svg',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
    '/icons/icon-maskable-512.png',
    '/icons/apple-touch-icon.png',
    '/favicon.ico',
];

const PASTAS_ESTATICAS = ['/build/', '/icons/'];
const ARQUIVOS_ESTATICOS = ['/favicon.ico', '/manifest.webmanifest'];

/**
 * Arquivos gerados pelo Vite (nomes com hash), lidos do manifesto do build.
 */
async function arquivosDoBuild() {
    try {
        const resposta = await fetch('/build/manifest.json', { cache: 'no-cache' });

        if (!resposta.ok) {
            return [];
        }

        const manifesto = await resposta.json();

        return Object.values(manifesto).flatMap((entrada) => [
            `/build/${entrada.file}`,
            ...(entrada.css ?? []).map((arquivo) => `/build/${arquivo}`),
        ]);
    } catch (erro) {
        return [];
    }
}

function ehEstatico(url) {
    return (
        PASTAS_ESTATICAS.some((pasta) => url.pathname.startsWith(pasta)) ||
        ARQUIVOS_ESTATICOS.includes(url.pathname)
    );
}

self.addEventListener('install', (evento) => {
    evento.waitUntil(
        (async () => {
            const cache = await caches.open(CACHE_NAME);
            const arquivos = [...ARQUIVOS_BASE, ...(await arquivosDoBuild())];

            await Promise.all(
                arquivos.map((arquivo) => cache.add(new Request(arquivo, { cache: 'reload' })).catch(() => null))
            );

            await self.skipWaiting();
        })()
    );
});

self.addEventListener('activate', (evento) => {
    evento.waitUntil(
        (async () => {
            const nomes = await caches.keys();

            await Promise.all(nomes.filter((nome) => nome !== CACHE_NAME).map((nome) => caches.delete(nome)));

            await self.clients.claim();
        })()
    );
});

self.addEventListener('message', (evento) => {
    if (evento.data === 'pular-espera') {
        self.skipWaiting();
    }
});

self.addEventListener('fetch', (evento) => {
    const requisicao = evento.request;

    if (requisicao.method !== 'GET') {
        return;
    }

    const url = new URL(requisicao.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    // Páginas: sempre da rede; sem conexão, mostramos a página offline.
    if (requisicao.mode === 'navigate') {
        evento.respondWith(
            (async () => {
                try {
                    return await fetch(requisicao);
                } catch (erro) {
                    const cache = await caches.open(CACHE_NAME);

                    return (await cache.match(OFFLINE_URL)) ?? Response.error();
                }
            })()
        );

        return;
    }

    if (!ehEstatico(url)) {
        return;
    }

    // Arquivos estáticos: do cache primeiro, atualizando em segundo plano.
    evento.respondWith(
        (async () => {
            const cache = await caches.open(CACHE_NAME);
            const guardado = await cache.match(requisicao);

            const daRede = fetch(requisicao)
                .then((resposta) => {
                    if (resposta.ok && resposta.type === 'basic') {
                        cache.put(requisicao, resposta.clone());
                    }

                    return resposta;
                })
                .catch(() => null);

            return guardado ?? (await daRede) ?? Response.error();
        })()
    );
});
