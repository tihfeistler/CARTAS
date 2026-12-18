// Celular e app instalável (PWA): barra de navegação embaixo + menu "Mais" (só aparece em tela pequena, ver celular.css),
// botão "Instalar app" e o service worker (sw.js) que guarda os arquivos do jogo para abrir mais rápido.
const NAV_BAIXO = [['lobby', '🏠', 'Início'], ['colecao', '📚', 'Coleção'], ['deck', '🃏', 'Deck'], ['loja', '🛒', 'Loja']];
const NAV_MAIS = [['mercado', '⚖️', 'Mercado'], ['missoes', '🎯', 'Missões'], ['campeonatos', '🏆', 'Campeonatos'], ['ranking', '📊', 'Ranking'],
  ['amigos', '🤝', 'Amigos'], ['passe', '🎟️', 'Passe'], ['iniciante', '🎓', 'Iniciante'], ['historia', '📖', 'História'], ['perfil', '👤', 'Perfil'], ['eventos', '🎪', 'Eventos'], ['notas', '📢', 'Notas'], ['admin', '🛠️', 'Admin']];
let pedidoInstalar = null;
const ehIOS = /iphone|ipad|ipod/i.test(navigator.userAgent);
const instalado = () => window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;

function montarNavCelular() {
  if ($('#nav-baixo')) return;
  const nav = document.createElement('nav');
  nav.id = 'nav-baixo';
  nav.innerHTML = NAV_BAIXO.map(([r, i, n]) => `<button data-ir="${r}"><span>${i}</span>${n}</button>`).join('')
    + '<button id="nb-mais"><span>☰</span>Mais<i class="nb-ponto" hidden></i></button>';
  $('#tela').after(nav);
  const menu = document.createElement('div');
  menu.id = 'mais-menu';
  document.body.appendChild(menu);
  $('#nb-mais').onclick = abrirMaisMenu;
  menu.onclick = (e) => { if (e.target === menu || e.target.closest('[data-ir]') || e.target.closest('[data-mm-fechar]')) menu.classList.remove('aberto'); };
  marcarNavCelular();
  // ponto no "Mais" quando há pedido de amizade (o badge do menu de cima é atualizado por amigos.js)
  new MutationObserver(marcarNavCelular).observe($('#nav-amigos'), { childList: true, subtree: true });
}

function marcarNavCelular() {
  let rota = (location.hash.slice(1) || 'lobby').split('/')[0];
  if (rota === 'repetidas') rota = 'colecao'; // Repetidas é aba da Coleção
  document.querySelectorAll('#nav-baixo [data-ir]').forEach((b) => b.classList.toggle('ativa', b.dataset.ir === rota));
  const mais = $('#nb-mais');
  if (mais) {
    mais.classList.toggle('ativa', NAV_MAIS.some(([r]) => r === rota));
    mais.querySelector('.nb-ponto').hidden = !$('#nav-amigos .am-badge');
  }
}

function abrirMaisMenu() {
  const menu = $('#mais-menu');
  const admin = !$('#nav-admin').hidden;
  const badge = $('#nav-amigos .am-badge');
  const som = $('#som-fx'), mus = $('#som-musica');
  menu.innerHTML = `<div class="mm-caixa"><div class="mm-grade">
      ${NAV_MAIS.filter(([r]) => r !== 'admin' || admin).map(([r, i, n]) => `<button data-ir="${r}"><span>${i}</span>${n}${r === 'amigos' && badge ? badge.outerHTML : ''}</button>`).join('')}</div>
    <div class="mm-linha"><button id="mm-som">${som ? som.textContent : '🔊'} Efeitos</button><button id="mm-musica">${mus ? mus.textContent : '🎵'} Música</button></div>
    ${!instalado() && (pedidoInstalar || ehIOS) ? '<div class="mm-linha"><button class="principal" id="mm-instalar">📲 Instalar o jogo</button></div>' : ''}
    <div class="mm-linha"><button data-mm-fechar>Fechar</button><button id="mm-sair" class="discreto">Sair da conta</button></div></div>`;
  menu.classList.add('aberto');
  menu.querySelector('#mm-som').onclick = () => { som.click(); abrirMaisMenu(); };
  menu.querySelector('#mm-musica').onclick = () => { mus.click(); abrirMaisMenu(); };
  menu.querySelector('#mm-sair').onclick = () => { menu.classList.remove('aberto'); $('#sair').click(); };
  const bi = menu.querySelector('#mm-instalar');
  if (bi) bi.onclick = () => { menu.classList.remove('aberto'); instalarApp(); };
}

// ---------- Instalar como aplicativo ----------
async function instalarApp() {
  if (pedidoInstalar) {
    pedidoInstalar.prompt();
    const r = await pedidoInstalar.userChoice.catch(() => null);
    pedidoInstalar = null;
    atualizarBotaoInstalar();
    if (r && r.outcome === 'accepted') aviso('Pronto! O Shonen Duel agora tem ícone na sua tela.', 'ok');
    return;
  }
  if (ehIOS) {
    aviso('No iPhone: toque em Compartilhar (□↑) no Safari e depois em "Adicionar à Tela de Início".', 'ok');
  }
}
function atualizarBotaoInstalar() {
  const b = $('#instalar-app');
  if (b) b.hidden = !pedidoInstalar || instalado();
}
window.addEventListener('beforeinstallprompt', (e) => {
  e.preventDefault(); // guarda o pedido para mostrar no nosso botão
  pedidoInstalar = e;
  atualizarBotaoInstalar();
  faixaInstalar();
});
window.addEventListener('appinstalled', () => { pedidoInstalar = null; atualizarBotaoInstalar(); });

// ---------- Textos longos recolhidos no celular ----------
// Explicações no topo das telas (p.sub e o parágrafo logo depois de um título) ocupavam meia tela no telefone.
// No celular ficam com 2 linhas e um botão "ler mais"; no computador nada muda.
const telaPequena = window.matchMedia('(max-width: 700px)');
function recolherTextos() {
  if (!telaPequena.matches) return;
  document.querySelectorAll('#tela p.sub, #tela h2 + p, #tela h3 + p, #tela .cabecalho + p').forEach((p) => {
    if (p.dataset.recolher || p.closest('.pacote, .lb-nov, .lb-acao, .mc-linha, #ampliada, .partida, form, .guia-corpo')) return;
    p.dataset.recolher = '1';
    if (p.scrollHeight < 84) return; // até ~3 linhas fica como está
    p.classList.add('recolhido');
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'ler-mais';
    b.textContent = 'ler mais ▾';
    b.onclick = () => {
      const aberto = p.classList.toggle('recolhido');
      b.textContent = aberto ? 'ler mais ▾' : 'ler menos ▴';
    };
    p.after(b);
  });
}

// ---------- Faixa "Instalar o jogo" no Início (celular) ----------
function faixaInstalar() {
  const lobby = document.querySelector('#tela .lobby2');
  if (!lobby || !telaPequena.matches || instalado() || lobby.querySelector('.instalar-faixa')) return;
  if (!(pedidoInstalar || ehIOS) || localStorage.getItem('faixa_instalar_fechada')) return;
  const f = document.createElement('div');
  f.className = 'instalar-faixa';
  f.innerHTML = `<span>📲</span><div><b>Jogue como aplicativo</b>Tela cheia, ícone no celular e abre mais rápido.</div>
    <button class="principal" data-instalar>Instalar</button><button class="fechar-faixa" title="Não mostrar mais">✕</button>`;
  f.querySelector('[data-instalar]').onclick = () => { f.remove(); instalarApp(); };
  f.querySelector('.fechar-faixa').onclick = () => { localStorage.setItem('faixa_instalar_fechada', '1'); f.remove(); };
  lobby.prepend(f);
}

// ---------- Início no celular: botão do modo ao lado do JOGAR (fixos embaixo) e lista de modos que sobe ----------
function lobbyCelular() {
  const lobby = document.querySelector('#tela .lobby2');
  if (!lobby) { document.body.classList.remove('modos-abertos'); return; }
  let b = lobby.querySelector('.lc-modo');
  if (!b) {
    b = document.createElement('button');
    b.type = 'button';
    b.className = 'lc-modo';
    b.title = 'Trocar o modo de jogo';
    b.onclick = () => document.body.classList.add('modos-abertos');
    const fundo = document.createElement('div');
    fundo.className = 'lc-fundo';
    fundo.onclick = () => document.body.classList.remove('modos-abertos');
    lobby.append(b, fundo);
    const modos = lobby.querySelector('.lb-modos');
    if (modos) modos.addEventListener('click', (e) => { if (e.target.closest('[data-modo]')) document.body.classList.remove('modos-abertos'); });
  }
  const at = lobby.querySelector('.lb-modo.ativo');
  const ico = at ? at.querySelector('.lb-modo-ico')?.textContent : '🎮';
  const nome = at ? at.querySelector('b')?.textContent : 'Modo';
  const html = `<span>${esc(ico || '')}</span><b>${esc(nome || '')}</b><small>TROCAR ▾</small>`;
  if (b.innerHTML !== html) b.innerHTML = html;
}
window.addEventListener('hashchange', () => document.body.classList.remove('modos-abertos'));
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') document.body.classList.remove('modos-abertos'); });

// ---------- Faixas que rolam de lado ----------
// No celular o dedo arrasta; no computador (modo celular do Chrome, mouse) dá para arrastar com o mouse
// e a rodinha também rola para o lado. O esmaecido da direita some quando chega ao fim.
const FAIXAS = '.filtros, .abas-visual, .alb-abas, .dk-espacos, .tn-abas, .pf-cq-abas, .guia-indice, .escolha-capita .grade';
let arrasto = null;
window.addEventListener('pointermove', (e) => {
  if (!arrasto) return;
  const d = e.clientX - arrasto.x0;
  if (Math.abs(d) > 6) { arrasto.moveu = true; arrasto.f.classList.add('arrastando'); }
  if (arrasto.moveu) arrasto.f.scrollLeft = arrasto.s0 - d;
});
window.addEventListener('pointerup', () => {
  if (arrasto && arrasto.moveu) { arrasto.f.dataset.arrastou = '1'; arrasto.f.classList.remove('arrastando'); }
  arrasto = null;
});
function ligarFaixas() {
  if (!telaPequena.matches) return;
  document.querySelectorAll(FAIXAS).forEach((f) => {
    if (f.dataset.faixa || f.scrollWidth <= f.clientWidth + 2) return;
    f.dataset.faixa = '1';
    const fim = () => f.classList.toggle('rola-fim', f.scrollLeft + f.clientWidth >= f.scrollWidth - 4);
    f.addEventListener('scroll', fim, { passive: true });
    fim();
    f.addEventListener('wheel', (e) => {
      if (Math.abs(e.deltaY) <= Math.abs(e.deltaX)) return;
      const max = f.scrollWidth - f.clientWidth;
      if ((e.deltaY > 0 && f.scrollLeft >= max - 1) || (e.deltaY < 0 && f.scrollLeft <= 0)) return; // no fim, a página rola
      f.scrollLeft += e.deltaY;
      e.preventDefault();
    }, { passive: false });
    f.addEventListener('pointerdown', (e) => { if (e.pointerType === 'mouse') arrasto = { f, x0: e.clientX, s0: f.scrollLeft, moveu: false }; });
    // depois de arrastar, o clique que vem junto não aperta o botão
    f.addEventListener('click', (e) => { if (f.dataset.arrastou) { delete f.dataset.arrastou; e.stopPropagation(); e.preventDefault(); } }, true);
  });
}

let telaMudou = null;
new MutationObserver(() => {
  clearTimeout(telaMudou);
  telaMudou = setTimeout(() => { recolherTextos(); faixaInstalar(); lobbyCelular(); ligarFaixas(); }, 60);
}).observe($('#tela'), { childList: true, subtree: true });

// ---------- Início ----------
window.addEventListener('hashchange', marcarNavCelular);
montarNavCelular();
const btInstalar = document.createElement('button');
btInstalar.id = 'instalar-app';
btInstalar.className = 'discreto';
btInstalar.title = 'Instalar o jogo como aplicativo';
btInstalar.textContent = '📲 Instalar';
btInstalar.hidden = true;
btInstalar.onclick = instalarApp;
$('#sair').before(btInstalar);
// Service worker: só funciona em HTTPS ou no localhost.
if ('serviceWorker' in navigator && (location.protocol === 'https:' || ['localhost', '127.0.0.1'].includes(location.hostname))) {
  navigator.serviceWorker.register('sw.js').catch(() => {});
}
