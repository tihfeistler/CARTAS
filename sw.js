// Service worker do DeckVerso (app instalável).
// O jogo é todo online: a API (api/) vai sempre direto ao servidor e nunca é guardada.
// Arquivos do jogo (public/, img/, data/) ficam guardados para abrir rápido; como o index.html troca o ?v= a cada
// versão, um arquivo novo é sempre baixado de novo. A página principal tenta a rede primeiro.
const CACHE = 'deckverso-v3'; // trocar o nome apaga o que estava guardado (ícones e logo novos)

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(['./', 'index.html'])).catch(() => {}));
  self.skipWaiting();
});

self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});

self.addEventListener('fetch', (e) => {
  const req = e.request;
  const url = new URL(req.url);
  if (req.method !== 'GET' || url.origin !== location.origin || url.pathname.includes('/api/')) return;
  if (req.mode === 'navigate') {
    // página: rede primeiro (pega a versão nova); sem internet, a última guardada
    e.respondWith(fetch(req).then((r) => {
      const copia = r.clone();
      caches.open(CACHE).then((c) => c.put('index.html', copia));
      return r;
    }).catch(() => caches.match('index.html')));
    return;
  }
  if (!/\/(public|img|data)\//.test(url.pathname)) return;
  // arquivos: o guardado na hora e, ao mesmo tempo, atualiza em segundo plano
  e.respondWith(caches.open(CACHE).then(async (c) => {
    const guardado = await c.match(req);
    const rede = fetch(req).then((r) => { if (r.ok) c.put(req, r.clone()); return r; }).catch(() => guardado);
    return guardado || rede;
  }));
});
