// Interface do jogo: login, lobby, coleção, deck, loja, ranking e partida.
const S = { usuario: null, catalogo: null, atributos: [], cartas: {}, timer: null, partida: null };
const $ = (sel, el = document) => el.querySelector(sel);
const tela = $('#tela');

async function api(arquivo, acao, dados = null) {
  const url = `api/${arquivo}.php?acao=${acao}` + (dados && dados._get ? '&' + new URLSearchParams(dados._get) : '');
  const opt = dados && !dados._get
    ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Cartas': '1' }, body: JSON.stringify({ acao, ...dados }) }
    : {};
  let r;
  try {
    r = await fetch(url, { credentials: 'same-origin', ...opt });
  } catch (e) {
    throw new Error('Sem conexão com o servidor.');
  }
  const j = await r.json().catch(() => ({ ok: false, erro: 'Resposta inválida do servidor.' }));
  if (r.status === 401 && acao !== 'login') {
    mostrarLogin();
    if (/bloqueada/.test(j.erro || '')) { aviso(j.erro); throw new Error(j.erro); } // conta bloqueada pelo admin
  }
  if (!j.ok) throw new Error(j.erro || 'Erro.');
  if (j.usuario) atualizarPerfil(j.usuario);
  return j;
}

function aviso(msg, tipo = 'erro') {
  const a = $('#aviso');
  a.textContent = msg;
  a.className = tipo;
  a.hidden = false;
  clearTimeout(aviso.t);
  aviso.t = setTimeout(() => (a.hidden = true), 3500);
}

function atualizarPerfil(u) {
  S.usuario = u;
  $('#p-nome').innerHTML = avatarHTML(u.avatar, u.nome, 'av-sm') + `<span>${esc(u.nome)}</span>`;
  $('#p-moedas').textContent = u.moedas.toLocaleString('pt-BR');
  $('#p-pontos').textContent = u.pontos;
  $('#nav-admin').hidden = !u.admin;
}

function pararTimer() {
  clearTimeout(S.timer);
  S.timer = null;
}

// ---------- Login ----------
function mostrarLogin() {
  pararTimer();
  $('#topo').hidden = true;
  tela.innerHTML = `
  <section class="login">
    <h1><img class="login-logo" src="public/img/logo.svg?v=1806200000" alt="DeckVerso"></h1>
    <p class="sub">Escolha o atributo, compare as cartas e leve a carta do adversário. Colecione personagens de anime e monte o seu deck.</p>
    <div class="abas"><button class="ativa" data-aba="entrar">Entrar</button><button data-aba="criar">Criar conta</button></div>
    <form id="f-entrar">
      <input name="login" placeholder="E-mail ou nome" autocomplete="username" required>
      <input name="senha" type="password" placeholder="Senha" autocomplete="current-password" required>
      <button class="principal">Entrar</button>
      <button type="button" class="link" id="esqueci">Esqueci a senha</button>
    </form>
    <form id="f-recuperar" hidden>
      <p class="sub">Peça ao administrador do jogo um <b>código de recuperação</b>. Ele vale 24 horas.</p>
      <input name="login" placeholder="E-mail ou nome" autocomplete="username" required>
      <input name="codigo" placeholder="Código (ex.: ABCD-EFGH)" autocomplete="one-time-code" required>
      <input name="senha" type="password" placeholder="Senha nova (mínimo 6)" autocomplete="new-password" minlength="6" required>
      <button class="principal">Trocar a senha</button>
      <button type="button" class="link" id="voltar-entrar">Voltar</button>
    </form>
    <form id="f-criar" hidden>
      <input name="nome" placeholder="Nome de jogador (aparece para os outros)" maxlength="20" required>
      <input name="email" type="email" placeholder="E-mail" autocomplete="email" required>
      <input name="senha" type="password" placeholder="Senha (mínimo 6)" autocomplete="new-password" minlength="6" required>
      <button class="principal">Criar conta e ganhar 15 cartas</button>
    </form>
  </section>`;
  tela.querySelectorAll('[data-aba]').forEach((b) => (b.onclick = () => {
    tela.querySelectorAll('[data-aba]').forEach((x) => x.classList.toggle('ativa', x === b));
    $('#f-entrar').hidden = b.dataset.aba !== 'entrar';
    $('#f-criar').hidden = b.dataset.aba !== 'criar';
    $('#f-recuperar').hidden = true;
  }));
  $('#esqueci').onclick = () => { $('#f-entrar').hidden = true; $('#f-recuperar').hidden = false; };
  $('#voltar-entrar').onclick = () => { $('#f-recuperar').hidden = true; $('#f-entrar').hidden = false; };
  $('#f-recuperar').onsubmit = async (ev) => {
    ev.preventDefault();
    const f = ev.target;
    try {
      const r = await api('conta', 'recuperar', Object.fromEntries(new FormData(f)));
      aviso(r.mensagem, 'ok');
      $('#f-entrar').login.value = f.login.value;
      f.reset();
      $('#voltar-entrar').click();
    } catch (e) { aviso(e.message); }
  };
  const enviar = (form, acao) => (form.onsubmit = async (ev) => {
    ev.preventDefault();
    try {
      await api('conta', acao, Object.fromEntries(new FormData(form)));
      await entrar();
    } catch (e) { aviso(e.message); }
  });
  enviar($('#f-entrar'), 'login');
  enviar($('#f-criar'), 'cadastro');
}

async function entrar() {
  const j = await api('conta', 'eu', { _get: {} });
  if (!S.catalogo) {
    const c = await api('colecao', 'catalogo', { _get: {} });
    S.catalogo = c;
    S.atributos = c.atributos;
    c.elementos.forEach((e) => (DADOS.elementos[e.id] = e));
    c.efeitos.forEach((h) => (DADOS.efeitos[h.id] = h));
    DADOS.bonus = c.bonus_elemento;
    DADOS.bonus_estrela = c.bonus_estrela;
    DADOS.lista_elementos = c.elementos;
    DADOS.golpe_max = c.golpe_max || 3;
    c.cartas.forEach((k) => (S.cartas[k.id] = k));
  }
  S.tutorialFeito = !!j.tutorial_feito;
  $('#topo').hidden = false;
  if (j.partida_atual && !location.hash.startsWith('#partida')) {
    location.hash = '#partida/' + j.partida_atual;
  }
  rotear();
  pulsoAmigos();
  if (j.capita_escolha && j.capita_escolha.length && !j.partida_atual) escolherCapita(j.capita_escolha);
}

// ---------- Rotas ----------
// Ações que não dá para desfazer: o 1º clique só pede confirmação ("Certeza?"), o 2º (em até 5 s) faz.
function certeza(b, texto = 'Certeza? Clique de novo') {
  if (b.dataset.certeza === '1') return true;
  const antes = b.textContent;
  b.dataset.certeza = '1';
  b.textContent = texto;
  setTimeout(() => { delete b.dataset.certeza; b.textContent = antes; }, 5000);
  return false;
}
function rotear() {
  pararTimer();
  fecharAmpliada();
  fecharCoach();
  if (!S.usuario) return;
  const [rota, arg] = (location.hash.slice(1) || 'lobby').split('/');
  // Durante uma partida não dá para ir a outras telas: só jogar ou desistir.
  if (S.travaPartida && !(rota === 'partida' && +arg === S.travaPartida)) {
    aviso('Termine ou desista da partida antes de sair.');
    location.hash = '#partida/' + S.travaPartida;
    return;
  }
  window.scrollTo(0, 0);
  document.body.classList.toggle('em-partida', rota === 'partida');
  if (typeof Som !== 'undefined') Som.atualizarMusica(); // música só fora da partida
  const menu = rota === 'repetidas' ? 'colecao' : rota; // Repetidas é aba da Coleção: o ícone Coleção fica aceso
  document.querySelectorAll('#topo nav button').forEach((b) => b.classList.toggle('ativa', b.dataset.ir === menu));
  ({ lobby: telaLobby, colecao: telaColecao, album: () => telaAlbum(arg), deck: () => telaDeck(arg), loja: () => telaLoja(arg), mercado: () => telaMercado(arg), repetidas: () => telaColecao('repetidas'), guia: () => telaGuia(arg), historia: () => telaHistoria(arg), perfil: () => telaPerfil(arg), ranking: telaRanking, amigos: telaAmigos, passe: telaPasse, iniciante: telaIniciante, missoes: telaMissoes, campeonatos: telaCampeonatos, semanal: telaSemanal, notas: telaNotas, eventos: () => telaEventos(arg),
    admin: () => telaAdmin(arg), partida: () => telaPartida(+arg), replay: () => telaReplay(+arg) }[rota] || telaLobby)();
}
window.addEventListener('hashchange', rotear);
// Botão ⤢ em qualquer carta abre a carta grande (antes de qualquer outro clique na carta).
document.addEventListener('click', (e) => {
  const z = e.target.closest('[data-ampliar]');
  if (!z) return;
  e.stopPropagation();
  e.preventDefault();
  const c = S.cartas[z.dataset.ampliar];
  if (c) ampliarCarta(c, S.atributos);
}, true);
document.addEventListener('click', (e) => {
  const b = e.target.closest('[data-ir]');
  if (b) location.hash = '#' + b.dataset.ir;
});
$('#sair').onclick = async () => {
  await api('conta', 'sair', {}).catch(() => {});
  S.usuario = null;
  location.hash = '';
  mostrarLogin();
};

// ---------- Lobby ----------
const NIVEIS_IA = [
  { id: 'facil', nome: 'Fácil', desc: 'Cartas mais fracas, joga no chute' },
  { id: 'normal', nome: 'Normal', desc: 'Cartas de todo nível, às vezes com Mestre' },
  { id: 'dificil', nome: 'Difícil', desc: 'Cartas fortes, sempre com Mestre' },
];

// telaLobby, fila e regras: public/js/lobby.js

// ---------- Coleção ----------
// Busca por nome/versão/anime e filtro por anime (coleção e deck).
function filtroBuscaHTML() {
  const animes = [...new Set(S.catalogo.cartas.map((c) => c.titulo))].sort((a, b) => a.localeCompare(b));
  return `<div class="filtros busca">
    <input id="busca-txt" type="search" placeholder="Buscar personagem ou versão...">
    <select id="busca-anime"><option value="">Todos os animes (${animes.length})</option>${animes.map((a) => `<option>${esc(a)}</option>`).join('')}</select>
  </div>`;
}
function buscaCartas() {
  const norm = (t) => (t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  const txt = norm($('#busca-txt')?.value.trim());
  const anime = $('#busca-anime')?.value || '';
  return (c) => (!anime || c.titulo === anime) && (!txt || norm(`${c.nome} ${c.versao || ''} ${c.titulo}`).includes(txt));
}
function ligarBusca(desenhar) {
  let t;
  $('#busca-txt').oninput = () => { clearTimeout(t); t = setTimeout(desenhar, 150); };
  $('#busca-anime').onchange = desenhar;
}

// Coleção. A aba ♻️ Repetidas (fundir, vender, anunciar, trocar) abre aqui dentro, sem trocar de tela.
async function telaColecao(abaInicial) {
  const j = await api('colecao', 'minha', { _get: {} });
  const col = j.colecao;
  const est = j.estrelas || {};
  const total = S.catalogo.cartas.length;
  const tem = Object.keys(col).length;
  const repetidas = Object.values(col).reduce((s, n) => s + Math.max(0, n - 1), 0);
  // padrão: as cartas que o jogador tem (a escolha fica guardada)
  let filtro = abaInicial === 'repetidas' ? 'repetidas' : localStorage.getItem('filtro_colecao') || 'tenho';
  const repAba = filtro === 'repetidas';
  const fundiveis = new Set(S.catalogo.cartas.filter((c) => podeFundir(c.id, col[c.id] || 0, est[c.id] || 1)).map((c) => c.id));
  const desenhar = () => {
    const busca = buscaCartas();
    const lista = S.catalogo.cartas.filter((c) => (filtro === 'todas' || (filtro === 'fundir' ? fundiveis.has(c.id) : filtro === 'tenho' ? col[c.id] : filtro === 'faltam' ? !col[c.id] : filtro === c.raridade)) && busca(c));
    $('#grade').innerHTML = lista.map((c) => col[c.id]
      ? cartaHTML(c, { atributos: S.atributos, qtd: col[c.id], pequena: true, estrelas: est[c.id], selo: fundiveis.has(c.id) ? '⭐ FUNDIR' : '' })
      : `<div class="carta pequena falta r-${c.raridade}"><div class="c-codigo">${esc(c.codigo)}</div><div class="falta-txt">?</div><div class="c-rar">${RARIDADE_NOME[c.raridade]}</div><div class="falta-anime">${esc(c.visual?.emblema || '')} ${esc(c.titulo)}</div></div>`).join('') || '<p class="vazio">Nenhuma carta com esse filtro.</p>';
  };
  tela.innerHTML = `
  <section>
    <div class="cabecalho">
      <h2>Coleção <small>${tem} de ${total} cartas</small></h2>
      <div class="barra"><span style="width:${(100 * tem / total).toFixed(1)}%"></span></div>
      <div class="filtros">
        ${['todas', 'tenho', 'faltam', 'comum', 'incomum', 'rara', 'epica', 'lendaria', 'mitica', 'divina'].map((f) => `<button data-f="${f}">${RARIDADE_NOME[f] || f[0].toUpperCase() + f.slice(1)}</button>`).join('')}
        <button data-f="fundir" class="bt-fundir" title="Cartas com repetidas suficientes para ganhar estrela">⭐ Pode fundir (${fundiveis.size})</button>
        <a class="botao" href="#album">📖 Álbum</a>
        <button data-f="repetidas" class="bt-repetidas" title="Fundir, vender ao jogo, anunciar no Mercado ou trocar">♻️ Repetidas (${repetidas})</button>
      </div>
      ${repAba ? '' : `${filtroBuscaHTML()}
      <p class="sub dica-fusao">⭐ <b>Fusão:</b> ${(S.catalogo.fusao_2em2 || []).length ? '3 cartas iguais (2 nas Lendárias ou melhores)' : '3 cartas iguais'} viram 1 com estrela, e cada estrela dá +${fmt(S.catalogo.bonus_estrela)}% em todos os atributos. Clique numa carta para fundir. As que já dá para fundir têm o selo <b>⭐ FUNDIR</b>. Na aba <button class="bt-txt" data-f="repetidas">♻️ Repetidas</button> você escolhe, carta por carta, entre fundir, vender ao jogo, anunciar no Mercado ou trocar.</p>`}
    </div>
    ${repAba ? '<div id="col-rep"></div>' : '<div id="grade" class="grade"></div>'}
  </section>`;
  const abas = tela.querySelector('.cabecalho .filtros');
  abas.querySelectorAll('[data-f]').forEach((b) => (b.onclick = () => trocarAba(b.dataset.f)));
  tela.querySelectorAll('.dica-fusao [data-f]').forEach((b) => (b.onclick = () => trocarAba(b.dataset.f)));
  function trocarAba(f) {
    // entrar ou sair da aba Repetidas troca o corpo (lista de repetidas x grade); entre os filtros só redesenha
    if (f === 'repetidas' || repAba) {
      if (f !== 'repetidas') localStorage.setItem('filtro_colecao', f);
      if ((f === 'repetidas') !== location.hash.startsWith('#repetidas')) { location.hash = f === 'repetidas' ? '#repetidas' : '#colecao'; return; }
      return telaColecao(f === 'repetidas' ? 'repetidas' : undefined);
    }
    filtro = f;
    localStorage.setItem('filtro_colecao', filtro);
    abas.querySelectorAll('[data-f]').forEach((x) => x.classList.toggle('ativa', x.dataset.f === f));
    desenhar();
  }
  (abas.querySelector(`[data-f="${filtro}"]`) || abas.querySelector('[data-f="tenho"]')).classList.add('ativa');
  if (repAba) return telaRepetidas($('#col-rep'));
  ligarBusca(desenhar);
  $('#grade').onclick = (ev) => {
    const c = ev.target.closest('.carta[data-id]');
    if (c && S.cartas[c.dataset.id]) ampliarCarta(S.cartas[c.dataset.id], S.atributos, evoluirHTML(c.dataset.id, col[c.dataset.id], est[c.dataset.id] || 1));
  };
  desenhar();
}

// Dá para fundir agora? (mesma conta do painel de fusão abaixo)
function podeFundir(id, qtd, estrelas) {
  if (!qtd) return false;
  const est = Math.max(0, (estrelas || 1) - 1);
  const r = S.cartas[id] ? S.cartas[id].raridade : 'comum';
  const dois = (S.catalogo.fusao_2em2 || []).includes(r);
  const custo = ((dois ? S.catalogo.custo_estrela_2em2 : S.catalogo.custo_estrela) || {})[est + 2];
  return custo != null && qtd - 1 >= custo;
}

// Painel de fusão na carta ampliada: 3 iguais viram 1 de 1★, 3 de 1★ viram 1 de 2★... até 5★.
// estrelas = nível guardado (1 = carta normal, 6 = 5★).
function evoluirHTML(id, qtd, estrelas) {
  const est = Math.max(0, (estrelas || 1) - 1);
  const rep = Math.max(0, qtd - 1);
  const r = S.cartas[id] ? S.cartas[id].raridade : 'comum';
  const dois = (S.catalogo.fusao_2em2 || []).includes(r);
  const n = dois ? 2 : 3;
  const custo = ((dois ? S.catalogo.custo_estrela_2em2 : S.catalogo.custo_estrela) || {})[est + 2];
  const b = S.catalogo.bonus_estrela;
  const precisa = n ** (est + 1);
  return `<div class="evoluir"><div class="estrelas-grandes">${'★'.repeat(est)}${'☆'.repeat(5 - est)}</div>
    <p>${est ? `${est}★: +${fmt(est * b)}% em todos os atributos. ` : 'Carta normal, sem estrelas. '}Você tem ${qtd} cópia(s) (${rep} repetida(s)).</p>
    ${custo == null ? '<p class="ok">5 estrelas: nível máximo!</p>'
      : `<button class="principal" data-evoluir="${esc(id)}" ${rep >= custo ? '' : 'disabled'}>Fundir para ${est + 1}★</button>
         <p class="sub">${est === 0 ? `${n} cartas iguais viram 1 de 1★` : `${n} cartas de ${est}★ viram 1 de ${est + 1}★`} (${precisa} cópias no total; faltam ${Math.max(0, custo - rep)}).
         ${est + 1}★ dá +${fmt((est + 1) * b)}% em todos os atributos.</p>`}
    ${typeof repOpcoesHTML === 'function' ? repOpcoesHTML(id, qtd) : ''}</div>`;
}
document.addEventListener('click', async (e) => {
  const b = e.target.closest('[data-evoluir]');
  if (!b) return;
  b.disabled = true;
  try {
    const r = await api('colecao', 'evoluir', { id: b.dataset.evoluir });
    aviso(`Fusão feita! ${nomeAtributoCarta(b.dataset.evoluir)} agora tem ${r.estrelas - 1}★.`, 'ok');
    fecharAmpliada();
    if (location.hash.startsWith('#colecao')) telaColecao();
    if (location.hash.startsWith('#album')) telaAlbum();
  } catch (err) { aviso(err.message); b.disabled = false; }
});
const nomeAtributoCarta = (id) => (S.cartas[id] ? S.cartas[id].nome : id);
const nomeAtributo = (id) => (S.atributos.find((a) => a.id === id) || { nome: id }).nome;

// Degraus da sinergia em texto: "3 a 5 cartas = +1% · 6 a 11 = +2% · 12 (deck todo) = +3%".
function sinergiaTexto(tab, sep = ' · ') {
  const arr = Object.entries(tab || {});
  return arr.map(([n, p], i) => {
    const ate = i < arr.length - 1 ? +arr[i + 1][0] - 1 : null;
    const faixa = ate === null ? (+n >= (S.catalogo.tamanho_deck || 12) ? `${n} cartas (deck todo)` : `${n} ou mais cartas`) : `${ate > +n ? `${n} a ${ate}` : n} cartas`;
    return `${faixa} = +${p}%`;
  }).join(sep);
}

// Bônus de sinergia de uma lista de cartas: [{anime, qtd, pct, grupo}] (anime e grupos: Akatsuki, Kage...).
function sinergiaDeck(ids) {
  const conta = (tab, n, grupo) => Object.entries(n).map(([anime, qtd]) => {
    let pct = 0;
    Object.entries(tab || {}).forEach(([min, p]) => { if (qtd >= +min) pct = p; });
    return { anime, qtd, pct, grupo };
  }).filter((x) => x.pct > 0).sort((a, b) => b.pct - a.pct || b.qtd - a.qtd);
  const n = {};
  const g = {};
  [...new Set(ids)].forEach((id) => {
    const c = S.cartas[id];
    if (!c) return;
    n[c.titulo] = (n[c.titulo] || 0) + 1;
    (c.tags || []).forEach((t) => (g[t] = (g[t] || 0) + 1));
  });
  return [...conta(S.catalogo.sinergia, n, false), ...conta(S.catalogo.sinergia_grupo, g, true)];
}

// Detalhe da sinergia para a montagem do deck: cada anime/grupo com quantas cartas tem, o bônus de agora
// e quanto falta para o próximo degrau (para mostrar "falta 1 para +1%").
function sinergiaFaixas(ids) {
  const n = {}; const g = {};
  [...new Set(ids)].forEach((id) => {
    const c = S.cartas[id];
    if (!c) return;
    n[c.titulo] = (n[c.titulo] || 0) + 1;
    (c.tags || []).forEach((t) => (g[t] = (g[t] || 0) + 1));
  });
  const monta = (tab, cont, grupo) => Object.entries(cont).map(([nome, qtd]) => {
    const degraus = Object.entries(tab || {}).map(([m, p]) => [+m, +p]).sort((a, b) => a[0] - b[0]);
    let pct = 0; let prox = null;
    degraus.forEach(([m, p]) => { if (qtd >= m) pct = p; else if (!prox) prox = { falta: m - qtd, pct: p }; });
    return { nome, qtd, pct, prox, grupo };
  });
  return [...monta(S.catalogo.sinergia, n, false), ...monta(S.catalogo.sinergia_grupo, g, true)];
}

// Bônus total de sinergia de uma carta dentro de um deck (anime + grupos, com teto).
function bonusCartaDeck(id, ids) {
  const c = S.cartas[id];
  if (!c) return 0;
  const f = sinergiaFaixas(ids);
  const soma = f.filter((x) => (x.grupo ? (c.tags || []).includes(x.nome) : x.nome === c.titulo)).reduce((a, x) => a + x.pct, 0);
  return Math.min(soma, S.catalogo.sinergia_teto || 5);
}

// Painel "de jogo" da montagem: vagas preenchidas, regras (Mestre/Divina) e os bônus de composição.
// base = cartas já no deck; novos = escolhidas agora na janela (aparecem destacadas).
function painelDeckHTML(base, novos = []) {
  const tam = S.catalogo.tamanho_deck || 12;
  const todos = [...base, ...novos];
  const cheio = todos.length >= tam;
  const pips = Array.from({ length: tam }, (_, i) => `<i class="${i < base.length ? 'on' : i < todos.length ? 'novo' : ''}"></i>`).join('');
  const mestre = todos.filter((x) => S.cartas[x]?.mestra).length;
  const divina = todos.filter((x) => S.cartas[x]?.raridade === 'divina').length;
  const antes = sinergiaFaixas(base);
  const agora = sinergiaFaixas(todos);
  const ativos = agora.filter((x) => x.pct > 0).sort((a, b) => b.pct - a.pct || b.qtd - a.qtd);
  const quase = agora.filter((x) => x.prox && x.prox.falta <= 2 && x.qtd >= 1 && (x.pct > 0 || x.qtd >= 2)).sort((a, b) => a.prox.falta - b.prox.falta).slice(0, 4);
  const chip = (x) => {
    const velho = antes.find((y) => y.nome === x.nome && y.grupo === x.grupo);
    const ganhou = novos.length && (!velho || velho.pct < x.pct);
    return `<span class="dkp-bonus ${x.grupo ? 'grupo' : ''} ${ganhou ? 'novo' : ''}">${x.grupo ? '🔗' : '🎌'} ${esc(x.nome)} <small>×${x.qtd}</small> <b>+${x.pct}%</b>${ganhou ? '<em>NOVO!</em>' : ''}</span>`;
  };
  const dica = (x) => `<span class="dkp-quase">${x.grupo ? '🔗' : '🎌'} ${esc(x.nome)} ×${x.qtd} → falta ${x.prox.falta} para <b>+${x.prox.pct}%</b></span>`;
  return `<div class="dk-painel ${cheio ? 'cheio' : ''}">
    <div class="dkp-linha">
      <div class="dkp-cont"><b>${todos.length}</b>/${tam}</div>
      <div class="dkp-pips">${pips}</div>
      <div class="dkp-status">${cheio ? '✓ DECK COMPLETO' : `faltam ${tam - todos.length}`}</div>
    </div>
    <div class="dkp-regras"><span class="${mestre ? 'usado' : ''}">👑 Mestre ${mestre}/1</span><span class="${divina ? 'usado' : ''}">💎 Divina ${divina}/1</span>
      <span class="dkp-teto">Bônus de composição: anime e grupos somam, até +${S.catalogo.sinergia_teto || 5}% por carta</span></div>
    <div class="dkp-bonus-lista">${ativos.length ? ativos.map(chip).join('') : quase.length ? '' : '<span class="dkp-vazio">Sem bônus ainda: junte 3 do mesmo anime ou grupo (Akatsuki, Hashira...).</span>'}${quase.map(dica).join('')}</div>
  </div>`;
}

// ---------- Deck ----------
// Vários decks: espaços com nome (5 grátis, mais na Loja). O "ativo" é o que vai para as partidas.
async function telaDeck(arg) {
  const [j, dk] = await Promise.all([api('colecao', 'minha', { _get: {} }), api('colecao', 'decks', { _get: {} })]);
  const col = j.colecao;
  const est = j.estrelas || {};
  let info = dk;
  let slot = +arg || info.ativo;
  if (!info.decks.some((d) => d.slot === slot)) slot = info.ativo;
  const atual = () => info.decks.find((d) => d.slot === slot);
  let deck = atual().cartas.filter((id) => col[id]);
  let mudou = false;
  const tam = S.catalogo.tamanho_deck;
  const minhas = S.catalogo.cartas.filter((c) => col[c.id]);
  // Pontos do deck: cada carta custa pela raridade e o deck não passa do teto (0 = sem teto).
  const maxPts = S.catalogo.deck_pontos_max || 0;
  const custo = (id) => (S.catalogo.deck_custo || {})[S.cartas[id].raridade] ?? 1;
  const pontos = (ids) => ids.reduce((t, id) => t + custo(id), 0);
  const ptsHTML = (ids) => {
    if (!maxPts) return '';
    const p = pontos(ids);
    return `<span class="dk-pts ${p > maxPts ? 'ruim' : p === maxPts ? 'cheio' : ''}" title="Cada carta custa pela raridade: ${Object.entries(S.catalogo.deck_custo || {}).map(([r, v]) => `${RARIDADE_NOME[r]} ${v}`).join(', ')}">⚖️ ${p}/${maxPts} pontos</span>`;
  };
  const espacos = () => {
    $('#dk-espacos').innerHTML = info.decks.map((d) => `<button class="dk-espaco ${d.slot === slot ? 'sel' : ''}" data-slot="${d.slot}">
      ${d.ativo ? '<i class="dk-ativo">EM USO</i>' : ''}<b>${esc(d.nome)}</b>
      <small>${d.vazio ? 'vazio' : d.valido ? `${d.cartas.length} cartas · força ${d.forca}` : /pontos/.test(d.erro || '') ? 'passou dos pontos' : 'incompleto'}</small></button>`).join('')
      + (info.preco_espaco !== null ? `<button class="dk-espaco comprar" id="dk-comprar">＋ Novo espaço<small>🪙 ${info.preco_espaco} moedas</small></button>` : '');
    const d = atual();
    $('#dk-nome').value = d.nome;
    $('#dk-usar').hidden = d.ativo;
    $('#dk-usar').disabled = mudou || !d.valido;
    $('#dk-usar').title = mudou ? 'Salve o deck antes' : d.valido ? '' : 'Complete e salve o deck antes';
  };
  // Verso e arena deste deck (null = os escolhidos na Loja). info.visual: os que o jogador tem e o padrão da Loja.
  const viradas = new Set();
  const vis = () => info.visual || { versos: [], arenas: [], padrao: { verso: 'kame', arena: 'aleatoria' } };
  const KAME = { id: 'kame', nome: 'Kame', icone: '🐢', desenho: true };
  const versoItem = (id) => vis().versos.find((v) => v.id === id) || (id === 'kame' ? KAME : null);
  const versoDoDeck = () => versoItem(atual().verso || vis().padrao.verso) || versoItem(vis().padrao.verso) || KAME;
  const arenaDoDeck = () => atual().arena || vis().padrao.arena || 'aleatoria';
  const arenaMini = (id) => {
    if (id === 'aleatoria') return '<div class="vis-arena aleatoria"><span>🎲</span></div>';
    const a = vis().arenas.find((x) => x.id === id);
    if (!a) return '<div class="vis-arena aleatoria"><span>🎲</span></div>';
    return `<div class="vis-arena partida-mini${semDesenho(a) ? ' sem-desenho' : ''}" data-arena="${esc(a.id)}" ${a.imagem ? `style="background-image:url('${esc(a.imagem)}')"` : semDesenho(a) ? `style="background:${fundoReserva(a, 'arena')}"` : ''}><span>${esc(a.icone)}</span></div>`;
  };
  const arenaNome = (id) => (id === 'aleatoria' ? '🎲 Aleatória' : (vis().arenas.find((x) => x.id === id) || { nome: id }).nome);
  const visualDeck = () => {
    const d = atual();
    const v = versoDoDeck();
    const a = arenaDoDeck();
    const todas = deck.length > 0 && deck.every((id) => viradas.has(id));
    $('#dk-visual').innerHTML = `
      <button class="dkv-item" data-dkv="verso" title="Escolher o verso das cartas deste deck">
        <span class="dkv-previa verso">${versoHTML('', v)}</span>
        <span class="dkv-txt"><small>Verso das cartas</small><b>${esc(v.icone || '')} ${esc(v.nome)}</b><i>${d.verso ? 'só deste deck' : 'o da Loja'} · trocar</i></span></button>
      <button class="dkv-item" data-dkv="arena" title="Escolher a arena (fundo da partida) deste deck">
        <span class="dkv-previa arena">${arenaMini(a)}</span>
        <span class="dkv-txt"><small>Arena</small><b>${esc(arenaNome(a))}</b><i>${d.arena ? 'só deste deck' : 'a da Loja'} · trocar</i></span></button>
      <button class="dkv-virar" id="dk-virar" ${deck.length ? '' : 'disabled'} title="Vira todas as cartas para ver o verso (ou clique numa carta)">🔄 ${todas ? 'Ver a frente' : 'Ver o verso'}</button>`;
  };
  // Janela para escolher o verso ou a arena do deck: "o da Loja" + os que o jogador tem.
  const escolherVisualDeck = (tipo) => {
    const d = atual();
    const atualId = d[tipo] || '';
    const pad = vis().padrao[tipo];
    const opcoes = tipo === 'verso'
      ? [{ id: '', nome: 'O da Loja', sub: (versoItem(pad) || KAME).nome, previa: versoHTML('', versoItem(pad) || KAME) },
        ...vis().versos.map((v) => ({ id: v.id, nome: `${v.icone || ''} ${v.nome}`, sub: v.anime || '', previa: versoHTML('', v) }))]
      : [{ id: '', nome: 'A da Loja', sub: arenaNome(pad), previa: arenaMini(pad) },
        { id: 'aleatoria', nome: '🎲 Aleatória', sub: 'uma das suas, sorteada', previa: arenaMini('aleatoria') },
        ...vis().arenas.map((a) => ({ id: a.id, nome: a.nome, sub: a.anime || '', previa: arenaMini(a.id) }))];
    const div = document.createElement('div');
    div.id = 'dkv-janela';
    div.innerHTML = `<div class="dkv-caixa">
      <div class="dke-topo"><h3>${tipo === 'verso' ? '🎴 Verso das cartas' : '🏟️ Arena'} de <b>${esc(d.nome)}</b></h3><button class="dke-x" data-dkv-fechar title="Fechar">✕</button></div>
      <p class="sub">${tipo === 'verso' ? 'As costas das suas cartas nas partidas com este deck. O rival vê.' : 'O fundo da partida quando é a sua vez de escolher o atributo, jogando com este deck.'}
        "${tipo === 'verso' ? 'O' : 'A'} da Loja" segue o que você escolheu na Loja. <a class="bt-txt" href="#loja/${tipo}" data-dkv-fechar>Comprar mais na Loja</a></p>
      <div class="visuais-grade ${tipo === 'verso' ? 'versos' : ''} dkv-grade">${opcoes.map((o) => `<button class="vis-item dkv-op ${o.id === atualId ? 'usando' : ''}" data-dkv-id="${esc(o.id)}">
        ${o.previa}<b>${esc(o.nome)}</b>${o.sub ? `<small>${esc(o.sub)}</small>` : ''}${o.id === atualId ? '<span class="ok">✓ Neste deck</span>' : ''}</button>`).join('')}</div>
    </div>`;
    document.body.appendChild(div);
    document.body.classList.add('sem-rolar');
    const fechar = () => { div.remove(); document.body.classList.remove('sem-rolar'); document.removeEventListener('keydown', esc_); };
    const esc_ = (e) => { if (e.key === 'Escape') fechar(); };
    document.addEventListener('keydown', esc_);
    div.onclick = async (e) => {
      if (e.target === div || e.target.closest('[data-dkv-fechar]')) return fechar();
      const op = e.target.closest('[data-dkv-id]');
      if (!op) return;
      try {
        info = await api('colecao', 'visual_deck', { slot, [tipo]: op.dataset.dkvId });
        fechar();
        if (tipo === 'verso') { deck.forEach((id) => viradas.add(id)); } // mostra o verso novo nas cartas
        desenhar();
        aviso(tipo === 'verso' ? 'Verso do deck trocado!' : 'Arena do deck trocada!', 'ok');
      } catch (er) { aviso(er.message); }
    };
  };
  const virar = (el, i = 0) => { // vira com animação (a classe .virando deixa a volta lenta mesmo com o mouse em cima)
    el.style.setProperty('--atraso', i * 45 + 'ms');
    el.classList.add('virando');
    el.classList.toggle('virada', viradas.has(el.dataset.virar));
    clearTimeout(el._t);
    el._t = setTimeout(() => el.classList.remove('virando'), 700 + i * 45);
  };
  const desenhar = () => {
    $('#deck-cont').innerHTML = `${deck.length}/${tam} ${ptsHTML(deck)}`;
    const passou = maxPts && pontos(deck) > maxPts;
    // as 12 vagas: as cartas do deck (✕ tira) e molduras com "+" que abrem a janela de escolher
    const vs = versoDoDeck();
    // cada carta tem frente e verso: clicar vira (o verso é o escolhido para este deck)
    $('#no-deck').innerHTML = deck.map((id) => { const b = bonusCartaDeck(id, deck); return `<div class="dk-slot"><div class="dk-faces${viradas.has(id) ? ' virada' : ''}" data-virar="${esc(id)}" title="Clique para virar a carta">${cartaHTML(S.cartas[id], { pequena: true, atributos: S.atributos, estrelas: est[id] })}${versoHTML('', vs)}</div>${b ? `<span class="dk-bonus" title="Bônus de composição desta carta">+${b}%</span>` : ''}${maxPts ? `<span class="dk-custo" title="Pontos que esta carta custa no deck">${custo(id)} pts</span>` : ''}<button class="dk-tirar" data-tirar="${esc(id)}" title="Tirar do deck">✕</button></div>`; }).join('')
      + Array.from({ length: Math.max(0, tam - deck.length) }, (_, i) => `<button class="dk-vaga" data-vaga title="Adicionar cartas"><span>+</span><small>${deck.length + i + 1}/${tam}</small></button>`).join('');
    $('#sinergia').innerHTML = painelDeckHTML(deck);
    visualDeck();
    $('#salvar-deck').disabled = deck.length !== tam || passou;
    $('#dk-status').textContent = passou ? `⚖️ Passou ${pontos(deck) - maxPts} ponto${pontos(deck) - maxPts > 1 ? 's' : ''} do limite: troque uma carta forte por uma mais fraca`
      : mudou ? '● Alterações não salvas' : '';
    $('#dk-status').className = 'dk-status ' + (mudou || passou ? 'ruim' : 'ok');
    espacos();
  };
  tela.innerHTML = `
  <section>
    <div class="cabecalho">
      <h2>Meus decks <small id="deck-cont"></small></h2>
      <p class="sub">Você tem ${info.espacos} espaços de deck (até ${info.max}; compre mais aqui ou na Loja). Cada deck tem ${tam} cartas diferentes, no máximo 1 Mestre e 1 Divina${maxPts ? `, e até <b>${maxPts} pontos</b>: cada carta custa pela raridade (${Object.entries(S.catalogo.deck_custo || {}).map(([r, v]) => `${RARIDADE_NOME[r]} ${v}`).join(', ')})` : ''}. O deck <b>em uso</b> é o que vai para as partidas.</p>
      <div id="dk-espacos" class="dk-espacos"></div>
      <div class="dk-barra">
        <input id="dk-nome" class="dk-nome" maxlength="24" placeholder="Nome do deck">
        <button id="auto">Montar o mais forte</button><button id="salvar-deck" class="principal">Salvar deck</button>
        <button id="dk-usar">✓ Usar nas partidas</button><span id="dk-status" class="dk-status"></span>
      </div>
    </div>
    <div id="dk-visual" class="dk-visual"></div>
    <div id="sinergia"></div><div id="no-deck" class="grade dk-vagas"></div>
  </section>`;
  tela.onclick = async (ev) => {
    const sb = ev.target.closest('[data-slot]');
    if (sb) {
      if (mudou && !confirmarClique(sb, 'Clique de novo: perde o que não salvou')) return;
      location.hash = '#deck/' + sb.dataset.slot;
      return;
    }
    const cb = ev.target.closest('#dk-comprar');
    if (cb) {
      if (!confirmarClique(cb, `Clique de novo para pagar 🪙 ${info.preco_espaco}`)) return;
      try {
        const r = await api('colecao', 'comprar_espaco', {});
        atualizarPerfil(r.usuario);
        info = r;
        aviso(`Novo espaço de deck! (-${r.pago} moedas)`, 'ok');
        espacos();
      } catch (e) { aviso(e.message); }
      return;
    }
    const dkv = ev.target.closest('[data-dkv]');
    if (dkv) return escolherVisualDeck(dkv.dataset.dkv);
    if (ev.target.closest('#dk-virar')) {
      const todas = deck.every((id) => viradas.has(id));
      deck.forEach((id) => (todas ? viradas.delete(id) : viradas.add(id)));
      document.querySelectorAll('#no-deck .dk-faces').forEach((el, i) => virar(el, i));
      visualDeck();
      return;
    }
    const tirar = ev.target.closest('[data-tirar]');
    if (tirar) {
      viradas.delete(tirar.dataset.tirar);
      deck = deck.filter((x) => x !== tirar.dataset.tirar);
      mudou = true;
      desenhar();
      return;
    }
    if (ev.target.closest('[data-vaga]')) return escolherCartasDeck();
    const face = ev.target.closest('[data-virar]');
    if (face && !ev.target.closest('[data-ampliar]')) {
      const id = face.dataset.virar;
      if (viradas.has(id)) viradas.delete(id); else viradas.add(id);
      virar(face);
      visualDeck();
    }
  };
  // Janela por cima com as cartas que ficam de fora: filtros, toca em várias e adiciona todas de uma vez.
  const forca = (c) => Object.values(c.valores || {}).reduce((a, b) => a + b, 0);
  const ORDEM_RAR = ['divina', 'mitica', 'lendaria', 'epica', 'rara', 'incomum', 'comum'];
  const escolherCartasDeck = () => {
    const livres = tam - deck.length;
    if (livres <= 0) return aviso(`O deck já tem ${tam} cartas. Tire uma (✕) para trocar.`);
    let marcadas = [];
    const div = document.createElement('div');
    div.id = 'dk-escolha';
    const rars = ORDEM_RAR.filter((r) => minhas.some((c) => c.raridade === r && !deck.includes(c.id)));
    div.innerHTML = `<div class="dke-caixa">
      <div class="dke-topo"><h3 id="dke-titulo"></h3><button class="dke-x" data-dke-fechar title="Fechar">✕</button></div>
      <div id="dke-painel"></div>
      ${filtroBuscaHTML()}
      <div class="filtros busca dke-filtros">
        <select id="dke-rar"><option value="">Todas as raridades</option>${rars.map((r) => `<option value="${r}">${RARIDADE_NOME[r]}</option>`).join('')}</select>
        <select id="dke-ordem"><option value="forca">Mais fortes primeiro</option><option value="bonus">Que dão bônus primeiro</option><option value="nome">Nome (A-Z)</option><option value="raridade">Raridade</option><option value="anime">Anime</option></select>
      </div>
      <div id="dke-lista" class="grade"></div>
      <div id="dke-msg" class="dke-msg" hidden></div>
      <div class="dke-pe"><span id="dke-cont"></span><button data-dke-fechar>Cancelar</button><button class="principal" id="dke-ok" disabled>Adicionar</button></div>
    </div>`;
    document.body.appendChild(div);
    document.body.classList.add('sem-rolar');
    let tMsg = 0;
    const msg = (t, tipo = '') => { // recado dentro da janela (o aviso normal ficaria escondido atrás dela)
      const m = $('#dke-msg');
      m.innerHTML = t; m.className = 'dke-msg ' + tipo; m.hidden = false;
      m.style.animation = 'none'; void m.offsetWidth; m.style.animation = '';
      clearTimeout(tMsg); tMsg = setTimeout(() => { m.hidden = true; }, 3200);
    };
    const fechar = () => { clearTimeout(tMsg); div.remove(); document.body.classList.remove('sem-rolar'); document.removeEventListener('keydown', esc_); };
    const esc_ = (e) => { if (e.key === 'Escape') fechar(); };
    document.addEventListener('keydown', esc_);
    const pode = (id) => { // regras do deck contando as já marcadas
      const junto = [...deck, ...marcadas];
      if (S.cartas[id].mestra && junto.some((x) => S.cartas[x].mestra)) return 'Já tem Mestre';
      if (S.cartas[id].raridade === 'divina' && junto.some((x) => S.cartas[x].raridade === 'divina')) return 'Já tem Divina';
      if (maxPts && pontos(junto) + custo(id) > maxPts) return `Custa ${custo(id)} pts`;
      return '';
    };
    // o que a carta ganharia/ativaria entrando agora: "🔗 Akatsuki +1%" ou "🎌 Naruto 2/3"
    const ganho = (id) => {
      const antes = sinergiaFaixas([...deck, ...marcadas]);
      const depois = sinergiaFaixas([...deck, ...marcadas, id]);
      const c = S.cartas[id];
      const meus = depois.filter((x) => (x.grupo ? (c.tags || []).includes(x.nome) : x.nome === c.titulo));
      const sobe = meus.map((x) => ({ x, v: antes.find((y) => y.nome === x.nome && y.grupo === x.grupo) })).filter(({ x, v }) => x.pct > (v ? v.pct : 0));
      if (sobe.length) return { tipo: 'ativa', txt: sobe.map(({ x }) => `${x.grupo ? '🔗' : '🎌'} +${x.pct}%`).join(' '), titulo: sobe.map(({ x }) => `${x.nome} com ${x.qtd}: +${x.pct}%`).join(' · ') };
      const perto = meus.filter((x) => x.qtd >= 2 && x.prox).sort((a, b) => a.prox.falta - b.prox.falta)[0];
      if (perto) return { tipo: 'perto', txt: `${perto.grupo ? '🔗' : '🎌'} ${perto.qtd}/${perto.qtd + perto.prox.falta}`, titulo: `${perto.nome}: faltariam ${perto.prox.falta} para +${perto.prox.pct}%` };
      const tem = meus.find((x) => x.pct > 0);
      if (tem) return { tipo: 'tem', txt: `${tem.grupo ? '🔗' : '🎌'} +${tem.pct}%`, titulo: `Entra no bônus ${tem.nome} (+${tem.pct}%)` };
      return null;
    };
    const desenharTopo = () => {
      const cheio = marcadas.length >= livres;
      $('#dke-titulo').innerHTML = cheio ? `<span class="dke-ok-txt">✓ ${tam}/${tam} · deck completo!</span>` : `Escolha ${livres - marcadas.length === livres ? 'até' : 'mais'} <b>${livres - marcadas.length}</b> carta${livres - marcadas.length > 1 ? 's' : ''}`;
      $('#dke-painel').innerHTML = painelDeckHTML(deck, marcadas);
      $('#dke-cont').innerHTML = (cheio ? 'Tudo escolhido' : `${marcadas.length} de ${livres}`) + (maxPts ? ` · ${ptsHTML([...deck, ...marcadas])}` : '');
      const ok = $('#dke-ok');
      ok.disabled = !marcadas.length;
      ok.classList.toggle('pulsar', cheio);
      ok.textContent = marcadas.length ? (cheio ? `✓ Adicionar ${marcadas.length} e completar` : `Adicionar ${marcadas.length}`) : 'Adicionar';
    };
    const lista = () => {
      const busca = buscaCartas();
      const rar = $('#dke-rar').value;
      const ordem = $('#dke-ordem').value;
      const cheio = marcadas.length >= livres;
      const cs = minhas.filter((c) => !deck.includes(c.id) && busca(c) && (!rar || c.raridade === rar));
      const ganhos = {};
      cs.forEach((c) => { if (!marcadas.includes(c.id)) ganhos[c.id] = ganho(c.id); });
      const pesoG = (c) => (ganhos[c.id]?.tipo === 'ativa' ? 3 : ganhos[c.id]?.tipo === 'perto' ? 2 : ganhos[c.id]?.tipo === 'tem' ? 1 : 0);
      cs.sort(ordem === 'nome' ? (a, b) => a.nome.localeCompare(b.nome)
        : ordem === 'raridade' ? (a, b) => ORDEM_RAR.indexOf(a.raridade) - ORDEM_RAR.indexOf(b.raridade) || forca(b) - forca(a)
          : ordem === 'anime' ? (a, b) => a.titulo.localeCompare(b.titulo) || forca(b) - forca(a)
            : ordem === 'bonus' ? (a, b) => pesoG(b) - pesoG(a) || forca(b) - forca(a)
              : (a, b) => forca(b) - forca(a));
      const caixa = $('#dke-lista');
      const rolou = caixa.scrollTop;
      caixa.innerHTML = cs.map((c) => {
        const marc = marcadas.includes(c.id);
        const bloq = marc ? '' : pode(c.id);
        const g = ganhos[c.id];
        const cls = marc ? 'dke-marcada' : bloq ? 'dke-bloq' : cheio ? 'dke-cheio' : '';
        const extra = (g && !bloq && !cheio ? `<span class="dke-ganho ${g.tipo}" title="${esc(g.titulo)}">${esc(g.txt)}</span>` : '')
          + (maxPts && !marc ? `<span class="dk-custo" title="Pontos que esta carta custa no deck">${custo(c.id)} pts</span>` : '')
          + (bloq ? `<span class="dke-motivo">🚫 ${esc(bloq)}</span>` : '');
        return cartaHTML(c, { pequena: true, atributos: S.atributos, estrelas: est[c.id] })
          .replace('class="carta ', `class="carta ${cls} `)
          .replace('<div class="c-arte"', `${extra}<div class="c-arte"`);
      }).join('') || '<p class="vazio">Nenhuma carta com esses filtros.</p>';
      caixa.scrollTop = rolou;
      desenharTopo();
    };
    // Dica ao passar o mouse: anime e classes da carta e o que cada um ganha se ela entrar no deck.
    const dicaHTML = (id) => {
      const c = S.cartas[id];
      const marc = marcadas.includes(id);
      const sem = [...deck, ...marcadas].filter((x) => x !== id);
      const antes = sinergiaFaixas(sem);
      const depois = sinergiaFaixas([...sem, id]);
      const linha = (nome, grupo) => {
        const a = antes.find((y) => y.nome === nome && y.grupo === grupo) || { qtd: 0, pct: 0 };
        const d = depois.find((y) => y.nome === nome && y.grupo === grupo);
        let r;
        if (d.pct > a.pct) r = `<b class="sobe">${a.pct ? `+${a.pct}% → ` : ''}+${d.pct}% ${marc ? 'ativo' : 'ativa'}!</b>`;
        else if (d.pct) r = `<span class="tem">mantém +${d.pct}%</span>`;
        else r = `<span class="falta">falta${d.prox.falta > 1 ? 'm' : ''} ${d.prox.falta} para +${d.prox.pct}%</span>`;
        return `<li>${grupo ? '🔗' : '🎌'} <span class="nm">${esc(nome)}</span> <small>${a.qtd} → ${d.qtd}</small> ${r}</li>`;
      };
      const bloq = marc ? '' : pode(id);
      const total = Math.min(depois.filter((x) => (x.grupo ? (c.tags || []).includes(x.nome) : x.nome === c.titulo)).reduce((s, x) => s + x.pct, 0), S.catalogo.sinergia_teto || 5);
      return `<div class="dd-nome">${esc(c.nome)}${c.versao ? ` <small>${esc(c.versao)}</small>` : ''}</div>
        <ul>${linha(c.titulo, false)}${(c.tags || []).map((t) => linha(t, true)).join('')}</ul>
        <div class="dd-total">${bloq ? `🚫 ${esc(bloq)}: não pode entrar` : !marc && marcadas.length >= tam - deck.length ? `Deck cheio: desmarque uma escolhida para trocar por esta (ela daria <b>+${total}%</b>)` : `Bônus desta carta no deck: <b>+${total}%</b>${total >= (S.catalogo.sinergia_teto || 5) ? ' (teto)' : ''}`}</div>`;
    };
    const dica = document.createElement('div');
    dica.id = 'dke-dica';
    dica.hidden = true;
    div.appendChild(dica);
    let dicaId = null;
    $('#dke-lista').addEventListener('mousemove', (e) => {
      const c = e.target.closest('.carta[data-id]');
      if (!c) { dica.hidden = true; dicaId = null; return; }
      if (c.dataset.id !== dicaId) { dicaId = c.dataset.id; dica.innerHTML = dicaHTML(dicaId); dica.hidden = false; }
      const w = dica.offsetWidth; const h = dica.offsetHeight;
      let x = e.clientX + 16; let y = e.clientY + 16;
      if (x + w > innerWidth - 8) x = e.clientX - w - 16;
      if (y + h > innerHeight - 8) y = innerHeight - h - 8;
      dica.style.left = Math.max(8, x) + 'px'; dica.style.top = Math.max(8, y) + 'px';
    });
    $('#dke-lista').addEventListener('mouseleave', () => { dica.hidden = true; dicaId = null; });
    ligarBusca(lista);
    $('#dke-rar').onchange = lista;
    $('#dke-ordem').onchange = lista;
    div.onclick = (e) => {
      if (e.target === div || e.target.closest('[data-dke-fechar]')) return fechar();
      if (e.target.closest('#dke-ok')) {
        const antes = sinergiaFaixas(deck).filter((x) => x.pct > 0).length;
        deck.push(...marcadas);
        mudou = true;
        fechar();
        desenhar();
        const depois = sinergiaFaixas(deck).filter((x) => x.pct > 0).length;
        if (deck.length === tam) aviso('Deck completo! Toque em Salvar deck.', 'ok');
        else if (depois > antes) aviso('Novo bônus de composição ativado!', 'ok');
        return;
      }
      if (e.target.closest('[data-ampliar]')) return; // ⤢ abre a carta grande
      const c = e.target.closest('.carta[data-id]');
      if (!c) return;
      const id = c.dataset.id;
      if (marcadas.includes(id)) {
        marcadas = marcadas.filter((x) => x !== id);
        dicaId = null;
        return lista();
      }
      if (marcadas.length >= livres) return msg(`O deck já fechou <b>${tam}/${tam}</b>. Toque numa carta escolhida para trocar, ou em <b>Adicionar</b>.`, 'cheio');
      const erro = pode(id);
      if (erro) return msg(erro === 'Já tem Mestre' ? '👑 O deck só pode ter <b>1 carta Mestre</b>, e já tem uma.' : erro === 'Já tem Divina' ? '💎 O deck só pode ter <b>1 carta Divina</b>, e já tem uma.'
        : `⚖️ Esta carta custa <b>${custo(id)} pontos</b> e só sobram <b>${maxPts - pontos([...deck, ...marcadas])}</b> (limite ${maxPts}). Escolha uma mais fraca ou tire uma forte do deck.`, 'ruim');
      const antes = sinergiaFaixas([...deck, ...marcadas]);
      marcadas.push(id);
      dicaId = null;
      const novos = sinergiaFaixas([...deck, ...marcadas]).filter((x) => x.pct > 0 && x.pct > (antes.find((y) => y.nome === x.nome && y.grupo === x.grupo)?.pct || 0));
      lista();
      if (novos.length) msg(novos.map((x) => `${x.grupo ? '🔗' : '🎌'} <b>${esc(x.nome)}</b> ×${x.qtd}: bônus <b>+${x.pct}%</b> ativado!`).join('<br>'), 'bonus');
      else if (marcadas.length >= livres) msg(`✓ <b>${tam}/${tam}</b>! Deck completo: toque em Adicionar.`, 'ok');
    };
    lista();
  };
  $('#auto').onclick = async () => {
    deck = (await api('colecao', 'deck_automatico', { _get: {} })).deck;
    mudou = true;
    desenhar();
    if (deck.length < tam) aviso(`Sua coleção só tem ${deck.length} cartas que cabem juntas no deck (no máximo 1 Mestre e 1 Divina${maxPts ? `, até ${maxPts} pontos` : ''}). Abra pacotes na Loja para completar as ${tam}.`);
    else if (maxPts) aviso(`Montado o deck mais forte que cabe em ${maxPts} pontos (${pontos(deck)} usados).`, 'ok');
  };
  $('#salvar-deck').onclick = async () => {
    try {
      info = await api('colecao', 'salvar_deck', { slot, cartas: deck, nome: $('#dk-nome').value });
      mudou = false;
      aviso('Deck salvo!', 'ok');
      desenhar();
    } catch (e) { aviso(e.message); }
  };
  $('#dk-nome').onchange = async () => {
    try { info = await api('colecao', 'renomear_deck', { slot, nome: $('#dk-nome').value }); espacos(); } catch (e) { aviso(e.message); }
  };
  $('#dk-usar').onclick = async () => {
    try { info = await api('colecao', 'ativar_deck', { slot }); aviso(`"${atual().nome}" agora é o deck das partidas.`, 'ok'); espacos(); } catch (e) { aviso(e.message); }
  };
  desenhar();
}

// ---------- Loja ----------
// Cartão de um pacote da Loja (aba Cartas e aba Evento)
function pacoteHTML(p, j) {
  return `
      <div class="pacote p-${esc(p.id)} ${p.evento ? 'p-evento' : ''}">
        <div class="pac-arte">${p.destaque ? `<span class="pac-emblema">${esc(j.destaque.emblema)}</span>` : ''}${p.evento ? `<span class="pac-emblema">${esc(p.emblema)}</span>` : ''}${esc(p.qtd_cartas)}<small>cartas</small></div>
        ${p.destaque ? `<span class="pac-selo">⭐ Só esta semana</span>` : ''}${p.evento ? `<span class="pac-selo ev">🎪 ${esc(p.evento_nome)} · até ${dataBR(p.fim)}</span>` : ''}
        <h3>${esc(p.nome)}</h3><p>${esc(p.descricao)}</p>
        <ul class="chances">${Object.entries(p.chances).map(([r, v]) => `<li class="r-${r}">${RARIDADE_NOME[r]} <b>${v.toLocaleString('pt-BR', { maximumFractionDigits: 2 })}%</b></li>`).join('')}</ul>
        <button class="principal" data-pacote="${esc(p.id)}">Abrir por ${p.desconto ? `<s>${p.preco_normal}</s> ` : ''}${p.preco} moedas</button>
        ${p.desconto ? `<p class="ok">Evento: ${p.desconto}% de desconto!</p>` : ''}
      </div>`;
}

async function telaLoja(abaVisual) {
  const j = await api('loja', 'pacotes', { _get: {} });
  const evLoja = j.eventos_loja || [];
  const LOJA_ABAS = evLoja.length ? { evento: '🎪 Evento', ...LOJA_ABAS_BASE } : LOJA_ABAS_BASE; // aba Evento só com evento ativo
  const aba = LOJA_ABAS[abaVisual] ? abaVisual : 'cartas'; // Cartas é a guia principal
  tela.innerHTML = `
  <section class="loja-tela">
    <div class="cabecalho"><h2>Loja</h2></div>
    <div class="abas-visual abas-loja">${Object.entries(LOJA_ABAS).map(([k, n]) => `<button data-aba-loja="${k}" class="${k === aba ? 'ativa' : ''}">${n} <small id="qt-${k}"></small></button>`).join('')}</div>
    <div id="loja-cartas" ${aba === 'cartas' ? '' : 'hidden'}>
    <p class="sub">Use as moedas ganhas nas partidas para abrir pacotes.</p>
    ${destaqueHTML(j.destaque, true)}
    ${S.usuario.admin ? `<div class="filtros dq-admin"><label>Trocar o anime da semana (admin): <select id="dq-anime">${j.animes.map((a) => `<option ${a === j.destaque.anime ? 'selected' : ''}>${esc(a)}</option>`).join('')}</select></label></div>` : ''}
    ${evLoja.length ? `<p class="ev-loja-aviso">🎪 ${evLoja.map((e) => `<b>${esc(e.emblema)} ${esc(e.nome)}</b>`).join(', ')}: pacotes e itens do evento na aba <a class="bt-txt" href="#loja/evento">Evento</a>.</p>` : ''}
    <div class="pacotes">${j.pacotes.filter((p) => !p.evento).map((p) => pacoteHTML(p, j)).join('')}
    </div>
    <div id="abertura"></div>
    <div id="dk-loja"></div>
    </div>
    <div id="loja-evento" ${aba === 'evento' ? '' : 'hidden'}>${evLoja.length ? lojaEventoHTML(evLoja, j) : ''}</div>
    <div id="loja-moedas" hidden></div>
    <div id="loja-vip" hidden></div>
    <div id="loja-visual" ${VIS_ABAS[aba] ? '' : 'hidden'}>
      <p class="sub">Só aparência, não muda o jogo. A <b>arena</b> é o fundo da sua partida, o <b>verso</b> são as costas das suas cartas e o <b>avatar</b> é a bolinha do seu perfil. O rival vê os três.</p>
      <div id="visuais"></div></div>
  </section>`;
  if (VIS_ABAS[aba]) localStorage.setItem('aba_visual', aba);
  desenharVisuais();
  lojaEspacos();
  // Guias: trocar só mostra outra parte da mesma página (sem recarregar)
  const mostrarAba = (k) => {
    tela.querySelectorAll('[data-aba-loja]').forEach((x) => x.classList.toggle('ativa', x.dataset.abaLoja === k));
    $('#loja-cartas').hidden = k !== 'cartas';
    $('#loja-evento').hidden = k !== 'evento';
    $('#loja-visual').hidden = !VIS_ABAS[k];
    $('#loja-moedas').hidden = k !== 'moedas';
    $('#loja-vip').hidden = k !== 'vip';
    if (VIS_ABAS[k]) { localStorage.setItem('aba_visual', k); desenharVisuais(LOJA_VIS); }
    if (k === 'moedas') lojaMoedas();
    if (k === 'vip') lojaVip();
    history.replaceState(null, '', k === 'cartas' ? '#loja' : '#loja/' + k);
  };
  tela.querySelectorAll('[data-aba-loja]').forEach((b) => (b.onclick = () => mostrarAba(b.dataset.abaLoja)));
  if (aba === 'moedas' || aba === 'vip' || aba === 'evento') mostrarAba(aba);
  ligarLojaEvento(() => telaLoja('evento'));
  tela.querySelectorAll('a[href="#loja/evento"]').forEach((a) => (a.onclick = (e) => { e.preventDefault(); mostrarAba('evento'); }));
  const dqSel = $('#dq-anime');
  if (dqSel) dqSel.onchange = async () => {
    try {
      await api('loja', 'definir_destaque', { anime: dqSel.value });
      aviso(`Anime da semana agora é ${dqSel.value}.`, 'ok');
      telaLoja();
    } catch (e) { aviso(e.message); }
  };
  tela.querySelectorAll('[data-pacote]').forEach((b) => (b.onclick = async () => {
    b.disabled = true;
    try {
      const r = await api('loja', 'abrir', { pacote: b.dataset.pacote });
      revelarPacote(r.cartas, r.novas, () => {
        const ab = b.closest('#loja-evento') ? $('#abertura-ev') : $('#abertura'); // aba Evento tem o próprio lugar
        if (!ab) return;
        ab.innerHTML = `<h3>Você tirou:</h3><div class="grade revelar">${r.cartas.map((id, i) => `<div class="virar brilho-${esc(S.cartas[id].raridade)}" style="animation-delay:${i * 0.35}s">${cartaHTML(S.cartas[id], { atributos: S.atributos, pequena: true, nova: r.novas[i] })}</div>`).join('')}</div>`;
        r.cartas.forEach((id, i) => { Som.tocar('virar', i * 350); if (S.cartas[id].raridade === 'rara') Som.tocar('rara', i * 350 + 250); });
        ab.scrollIntoView({ behavior: 'smooth' });
      });
    } catch (e) { aviso(e.message); }
    b.disabled = false;
  }));
}

// Espaços de deck à venda na Loja.
async function lojaEspacos() {
  const caixa = $('#dk-loja');
  if (!caixa) return;
  const dk = await api('colecao', 'decks', { _get: {} }).catch(() => null);
  if (!dk) return;
  caixa.innerHTML = `<div class="painel dk-loja"><span class="modo-icone">🗂️</span>
    <div><h3>Espaço de deck extra</h3><p>Você tem <b>${dk.espacos}</b> de ${dk.max} espaços. Monte decks diferentes (um por anime, um para o ranqueado...) e troque no Início antes de jogar.</p></div>
    ${dk.preco_espaco !== null ? `<button class="principal" id="dk-comprar-loja">Comprar por ${dk.preco_espaco} moedas</button>` : '<span class="ok">Máximo atingido</span>'}</div>`;
  const b = $('#dk-comprar-loja');
  if (b) b.onclick = async () => {
    if (!confirmarClique(b, `Clique de novo para pagar 🪙 ${dk.preco_espaco}`)) return;
    try {
      const r = await api('colecao', 'comprar_espaco', {});
      atualizarPerfil(r.usuario);
      aviso(`Novo espaço de deck! Agora você tem ${r.espacos}.`, 'ok');
      lojaEspacos();
    } catch (e) { aviso(e.message); }
  };
}

// Arenas, versos e avatares: comprar e escolher, cada um na sua aba.
const VIS_ABAS = { arena: '🏟️ Arenas', verso: '🎴 Versos', avatar: '🙂 Avatares' };
const LOJA_ABAS_BASE = { cartas: '🃏 Cartas', ...VIS_ABAS, moedas: '💰 Moedas', vip: '👑 Passe VIP' };
const realBR = (v) => Number(v).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

// Loja › Moedas: pacotes de moedas em dinheiro (Mercado Pago, Pix ou cartão). Ao abrir, confere pagamentos que caíram.
async function lojaMoedas(apos) {
  const caixa = $('#loja-moedas');
  if (!caixa) return;
  let j;
  try { j = await api('loja', 'moedas', { _get: {} }); } catch (e) { caixa.innerHTML = `<p class="vazio">${esc(e.message)}</p>`; return; }
  if (j.creditadas) { Som.tocar('premio'); aviso(`Pagamento aprovado! +${j.creditadas.toLocaleString('pt-BR')} moedas 🪙`, 'ok'); }
  caixa.innerHTML = `<p class="sub">Moedas compram pacotes de cartas, arenas, versos, avatares e espaços de deck. Também se ganham jogando: partidas, missões, História, conquistas e login diário.</p>
    ${j.pagamento ? '' : '<p class="ps-aviso">O pagamento ainda não foi ligado neste jogo (falta o token do Mercado Pago no config.local.php).</p>'}
    <div class="moedas-grade">${j.pacotes.map((p) => `<div class="moeda-pac ${p.destaque ? 'destaque' : ''}">
      ${p.destaque ? '<span class="pac-selo">⭐ Mais vendido</span>' : ''}
      <span class="moeda-ico">${esc(p.icone)}</span><h3>${esc(p.nome)}</h3>
      <p class="moeda-qtd">🪙 ${p.moedas.toLocaleString('pt-BR')}${p.bonus ? `<small>+ ${p.bonus.toLocaleString('pt-BR')} de bônus</small>` : ''}</p>
      <button class="principal" data-moedas="${esc(p.id)}" ${j.pagamento ? '' : 'disabled'}>${realBR(p.preco)}</button></div>`).join('')}</div>
    <p class="sub">Pagamento na página do <b>Mercado Pago</b> (Pix ou cartão). Depois de pagar, volte aqui: as moedas entram sozinhas${j.pendentes ? ` · ⏳ ${j.pendentes} pagamento(s) esperando confirmação <button class="discreto" id="mo-conferir">Conferir agora</button>` : ''}.</p>`;
  const cf = $('#mo-conferir');
  if (cf) cf.onclick = () => lojaMoedas();
  caixa.querySelectorAll('[data-moedas]').forEach((b) => (b.onclick = async () => {
    b.disabled = true;
    const aba = window.open('', '_blank'); // já no clique, para o navegador não bloquear
    try {
      const r = await api('loja', 'pagar_moedas', { id: b.dataset.moedas });
      if (aba) aba.location = r.compra.link; else location.href = r.compra.link;
      aviso('Pague na aba do Mercado Pago. As moedas entram aqui assim que o pagamento cair.', 'ok');
      clearInterval(lojaMoedas.t);
      let vezes = 0;
      lojaMoedas.t = setInterval(async () => {
        if (!$('#loja-moedas') || $('#loja-moedas').hidden || ++vezes > 120) { clearInterval(lojaMoedas.t); return; }
        const v = await api('loja', 'moedas', { _get: {} }).catch(() => null);
        if (v && v.creditadas) { clearInterval(lojaMoedas.t); Som.tocar('premio'); aviso(`Pagamento aprovado! +${v.creditadas.toLocaleString('pt-BR')} moedas 🪙`, 'ok'); lojaMoedas(); }
      }, 5000);
    } catch (e) { if (aba) aba.close(); aviso(e.message); }
    b.disabled = false;
  }));
}

// Loja › Passe VIP: o Passe premium da temporada (mesma compra da tela do Passe).
async function lojaVip() {
  const caixa = $('#loja-vip');
  if (!caixa) return;
  let ps;
  try { ps = (await api('passe', 'tela', { _get: {} })).passe; } catch (e) { caixa.innerHTML = `<p class="vazio">${esc(e.message)}</p>`; return; }
  const t = ps.tema || {};
  caixa.innerHTML = `<div class="painel vip-card ${ps.premium ? 'premium' : ''}" style="--c1:${esc(t.cor1 || '#a78bfa')};--c2:${esc(t.cor2 || '#140a1f')}">
    <span class="vip-ico">👑</span>
    <div class="vip-txt"><h3>Passe VIP · ${esc(t.icone || '')} ${esc(t.nome || '')}</h3><small>${esc(ps.temporada.nome)} · você está no nível ${ps.nivel}</small>
      <ul><li>Trilha premium do Passe até o fim da temporada: mais moedas a cada nível</li><li>Cartas Épicas, Lendárias e uma Mítica</li>
        <li>Itens exclusivos do tema (versos e arena)</li><li>Os prêmios dos níveis que você já passou ficam prontos na hora</li></ul></div>
    <div class="vip-acao">${ps.premium ? '<span class="ok">✅ Você já é VIP nesta temporada</span>' : `<p class="ps-preco">${realBR(ps.preco)}</p><button class="principal" id="vip-comprar">👑 Quero o Passe VIP</button>`}
      <button data-ir="passe">Ver o Passe ›</button></div></div>`;
  const b = $('#vip-comprar');
  if (b) b.onclick = () => janelaPagamento(ps, () => lojaVip());
}

let LOJA_VIS = null; // últimos dados do visual (trocar de guia não busca de novo)
async function desenharVisuais(dados) {
  const caixa = $('#visuais');
  if (!caixa) return;
  const j = dados || await api('loja', 'visuais', { _get: {} });
  LOJA_VIS = j;
  let aba = localStorage.getItem('aba_visual');
  if (!VIS_ABAS[aba]) aba = 'arena';
  const botao = (tipo, i) => i.usando ? '<span class="ok">✓ Em uso</span>'
    : i.tenho ? `<button data-usar="${tipo}:${esc(i.id)}">Usar</button>`
    : i.preco < 0 ? `<span class="exclusivo">🏆 Só como prêmio</span>`
    : `<button class="principal" data-comprar="${tipo}:${esc(i.id)}">Comprar por ${i.preco} 🪙</button>`;
  Object.keys(VIS_ABAS).forEach((k) => { const l = j[{ arena: 'arenas', verso: 'versos', avatar: 'avatares' }[k]] || []; const q = $('#qt-' + k); if (q) q.textContent = `${l.filter((i) => i.tenho).length}/${l.length}`; });
  const aleat = j.escolha.arena === 'aleatoria';
  let corpo = '';
  if (aba === 'arena') {
    corpo = `<div class="visuais-grade">
      <div class="vis-item ${aleat ? 'usando' : ''}"><div class="vis-arena aleatoria"><span>🎲</span></div><b>Aleatória</b><small>Uma das suas arenas, sorteada a cada partida</small>
        ${aleat ? '<span class="ok">✓ Em uso</span>' : '<button data-usar="arena:aleatoria">Usar</button>'}</div>
      ${j.arenas.map((a) => `<div class="vis-item ${a.usando ? 'usando' : ''} ${a.tenho ? '' : 'bloq'}">
        <div class="vis-arena partida-mini${semDesenho(a) ? ' sem-desenho' : ''}" data-arena="${esc(a.id)}" ${a.imagem ? `style="background-image:url('${esc(a.imagem)}')"` : semDesenho(a) ? `style="background:${fundoReserva(a, 'arena')}"` : ''}><span>${esc(a.icone)}</span></div>
        <b>${esc(a.nome)}</b>${a.anime ? `<small>${esc(a.anime)}</small>` : ''}${a.preco ? '' : '<small>Grátis</small>'}${botao('arena', a)}</div>`).join('')}
    </div>`;
  } else if (aba === 'verso') {
    corpo = `<div class="visuais-grade versos">
      ${j.versos.map((v) => `<div class="vis-item ${v.usando ? 'usando' : ''} ${v.tenho ? '' : 'bloq'}">
        ${versoHTML('', v)}<b>${esc(v.icone)} ${esc(v.nome)}</b>${v.anime ? `<small>${esc(v.anime)}</small>` : ''}${v.preco ? '' : '<small>Grátis</small>'}${botao('verso', v)}</div>`).join('')}
    </div>`;
  } else {
    const esc_ = j.escolha.avatar || 'inicial';
    const filtro = localStorage.getItem('filtro_avatar') || 'todos';
    const animes = [...new Set(j.avatares.map((a) => a.anime).filter(Boolean))].sort((a, b) => a.localeCompare(b));
    const lista = j.avatares.filter((a) => filtro === 'todos' || (filtro === 'meus' ? a.tenho : filtro === 'premios' ? a.preco < 0 : filtro === 'gerais' ? !a.anime : a.anime === filtro));
    const dica = (a) => a.preco >= 0 || a.tenho ? '' : `<small class="av-dica">${esc(PREMIO_AVATAR[a.id] || 'Prêmio de evento, passe ou temporada')}</small>`;
    const dicaAnime = (a) => !a.tenho && a.id.startsWith('an-') ? `<small class="av-dica">ou vença o chefe na História</small>` : '';
    corpo = `<div class="av-topo">${avatarHTML(j.avatar, S.usuario.nome, 'av-lg')}
        <div class="av-txt"><h3>Seu avatar</h3><p class="sub">${esc_ === 'inicial' ? 'Usando as iniciais do seu nome.' : esc_.startsWith('carta:') ? `Usando a arte da carta <b>${esc(nomeCarta(esc_.slice(6)))}</b>.` : `Usando <b>${esc(j.avatar.nome || '')}</b>.`}
          Compre avatares temáticos aqui ou ganhe na História (vencendo o chefe de cada anime), no Passe, no Ranqueado, no campeonato semanal, nas missões de nível e nos eventos.</p></div>
        <div class="av-botoes">${esc_ === 'inicial' ? '' : '<button data-usar="avatar:inicial">Usar as iniciais</button>'}
          <button class="principal" id="av-carta">🃏 Usar uma carta minha</button></div></div>
      <div class="av-filtros"><label>Mostrar <select id="av-filtro"><option value="todos">Todos</option><option value="meus">Só os meus</option><option value="gerais">Gerais</option><option value="premios">Prêmios exclusivos</option>
        <optgroup label="Por anime">${animes.map((a) => `<option value="${esc(a)}">${esc(a)}</option>`).join('')}</optgroup></select></label></div>
      <div class="visuais-grade avatares">
      ${lista.map((a) => `<div class="vis-item ${a.usando ? 'usando' : ''} ${a.tenho ? '' : 'bloq'}">
        ${avatarHTML({ tipo: 'item', ...a }, a.nome, 'av-lg')}<b>${esc(a.nome)}</b>${a.anime && a.anime !== a.nome ? `<small>${esc(a.anime)}</small>` : ''}${a.preco ? '' : '<small>Grátis</small>'}${botao('avatar', a)}${dica(a)}${dicaAnime(a)}</div>`).join('') || '<p class="vazio">Nada aqui ainda.</p>'}
    </div>`;
    setTimeout(() => { const s = $('#av-filtro'); if (s) { s.value = filtro; if (s.value !== filtro) s.value = 'todos'; } });
  }
  caixa.innerHTML = corpo;
  const fil = $('#av-filtro');
  if (fil) fil.onchange = () => { localStorage.setItem('filtro_avatar', fil.value); desenharVisuais(j); };
  const bc = $('#av-carta');
  if (bc) bc.onclick = () => escolherCartaAvatar(j.escolha.avatar, (r) => desenharVisuais(r));
  caixa.querySelectorAll('[data-usar],[data-comprar]').forEach((b) => (b.onclick = async () => {
    const comprar = !!b.dataset.comprar;
    const v = b.dataset.comprar || b.dataset.usar;
    const tipo = v.slice(0, v.indexOf(':')), id = v.slice(v.indexOf(':') + 1);
    if (comprar && !confirmarClique(b, 'Clique de novo para pagar')) return;
    b.disabled = true;
    try {
      const r = await api('loja', comprar ? 'comprar_visual' : 'usar_visual', { tipo, id });
      if (comprar) aviso('Comprado e já em uso!', 'ok');
      if (r.usuario) atualizarPerfil(r.usuario);
      desenharVisuais(r);
    } catch (e) { aviso(e.message); b.disabled = false; }
  }));
}

// Onde se ganham os avatares exclusivos (os que não se compram).
const PREMIO_AVATAR = {
  'av-temporada-ouro': 'Ranqueado: termine a temporada no Ouro ou acima', 'av-diamante': 'Ranqueado: termine a temporada no Diamante',
  'av-grao-mestre': 'Ranqueado: termine a temporada no Grão-Mestre', 'av-campeao-torneio': 'Seja campeão do campeonato semanal',
  'av-aprendiz': 'Formatura do Passe de Iniciante (nível 10)', 'av-veterano': 'Missão do nível 10', 'av-lenda': 'Missão do nível 25', 'av-nivel-max': 'Missão do nível 40',
};

// Escolhe uma carta da coleção para virar o avatar (a arte em círculo).
async function escolherCartaAvatar(atual, depois) {
  const col = (await api('colecao', 'minha', { _get: {} })).colecao;
  const ordemR = ['divina', 'mitica', 'lendaria', 'epica', 'rara', 'incomum', 'comum'];
  const minhas = Object.keys(col).filter((id) => col[id] > 0 && S.cartas[id])
    .sort((a, b) => ordemR.indexOf(S.cartas[a].raridade) - ordemR.indexOf(S.cartas[b].raridade) || S.cartas[a].nome.localeCompare(S.cartas[b].nome));
  const div = document.createElement('div');
  div.id = 'ampliada';
  div.innerHTML = `<div class="amp-caixa av-escolher"><h2>🃏 Usar uma carta como avatar</h2>
    <p class="sub">A arte da carta aparece em círculo na sua bolinha do perfil. Só cartas que você tem (${minhas.length}).</p>
    <input id="av-busca" placeholder="Buscar por nome, versão ou anime" autocomplete="off">
    <div class="av-cartas" id="av-cartas"></div>
    <div class="filtros"><button id="av-fechar">Fechar</button></div></div>`;
  document.body.appendChild(div);
  const desenhar = () => {
    const q = $('#av-busca').value.trim().toLowerCase();
    const lista = minhas.filter((id) => { const c = S.cartas[id]; return !q || `${c.nome} ${c.versao || ''} ${c.titulo || ''}`.toLowerCase().includes(q); }).slice(0, 150);
    $('#av-cartas').innerHTML = lista.map((id) => `<button data-av-carta="${esc(id)}" class="${atual === 'carta:' + id ? 'usando' : ''}" title="${esc(nomeCarta(id))}">
      ${avatarHTML({ tipo: 'carta', carta: id }, '', 'av-md')}<small>${esc(S.cartas[id].nome)}</small>${S.cartas[id].versao ? `<small>${esc(S.cartas[id].versao)}</small>` : ''}</button>`).join('')
      || '<p class="vazio">Nenhuma carta encontrada.</p>';
  };
  desenhar();
  $('#av-busca').oninput = desenhar;
  $('#av-busca').focus();
  div.addEventListener('click', async (e) => {
    if (e.target === div || e.target.id === 'av-fechar') { div.remove(); return; }
    const b = e.target.closest('[data-av-carta]');
    if (!b) return;
    try {
      const r = await api('loja', 'usar_visual', { tipo: 'avatar', id: 'carta:' + b.dataset.avCarta });
      if (r.usuario) atualizarPerfil(r.usuario);
      aviso('Avatar trocado!', 'ok');
      div.remove();
      if (depois) depois(r);
    } catch (err) { aviso(err.message); }
  });
}

// ---------- Ranking ----------
async function telaRanking() {
  const j = await api('conta', 'ranking', { _get: {} });
  const t = j.temporada;
  const eu = j.eu;
  const d = eu.divisao;
  const divs = Object.fromEntries(j.divisoes.map((x) => [x.id, x]));
  const dias = Math.floor(t.segundos_restantes / 86400);
  const horas = Math.floor((t.segundos_restantes % 86400) / 3600);
  const itemHTML = (i) => `<span class="rq-item" title="${i.tipo === 'arena' ? 'Arena' : 'Verso'} exclusivo">${esc(i.icone)} ${esc(i.nome)}</span>`;
  tela.innerHTML = `<section class="ranqueado">
    <div class="painel rq-topo">
      <div><h2>🏆 Ranqueado · ${esc(t.nome)}</h2>
        <p>Termina em <b>${dias} dia${dias === 1 ? '' : 's'} e ${horas}h</b>. Partidas <b>Online</b> valem pontos, conforme o rival: contra alguém do seu nível, +${j.regras.vitoria} na vitória e −${j.regras.derrota} na derrota.
          Vencer alguém mais forte dá até +${j.regras.vitoria_max}; perder para alguém mais fraco tira até −${j.regras.derrota_max} (e perder para um mais forte, só −${j.regras.derrota_min}).
        Cada divisão tem ${j.regras.niveis} níveis (IV → I) de ${j.regras.pontos_nivel} pontos; Grão-Mestre não tem teto. No fim, cada um ganha o prêmio da divisão em que terminou, e os pontos voltam metade do caminho até ${j.regras.inicial}.</p></div>
      ${S.usuario.admin ? '<button id="rq-encerrar">Encerrar temporada agora (admin)</button>' : ''}
    </div>
    <div class="rq-meio">
      <div class="painel rq-eu div-${d.id}">
        <div class="rq-emblema">${d.icone}</div>
        <div class="rq-info"><small>Sua divisão</small><h3>${esc(d.rotulo || d.nome)}</h3><b>${eu.pontos} pontos</b>
          <div class="rq-barra"><i style="width:${d.progresso}%"></i></div>
          <small>${d.proxima ? `Faltam <b>${d.proxima.faltam}</b> para ${d.proxima.icone} ${esc(d.proxima.nome)}` : 'Divisão máxima!'}</small>
          <small>${eu.jogos ? `${eu.jogos} partida${eu.jogos > 1 ? 's' : ''} ranqueada${eu.jogos > 1 ? 's' : ''} nesta temporada` : 'Jogue 1 partida Online para entrar no ranking e ganhar prêmio.'}</small>
        </div>
        <button data-ir="lobby" class="principal">🌐 Jogar Online</button>
      </div>
      <div class="painel rq-premios"><h3>Prêmios da temporada</h3>
        ${[...j.divisoes].reverse().map((x) => `<div class="rq-premio ${x.id === d.id ? 'atual' : ''}">
          <span class="rq-div">${x.icone} <b>${esc(x.nome)}</b><small>${x.min}+</small></span>
          <span>🪙 ${x.premio.moedas || 0}</span><span class="rq-itens">${(x.premio.itens || []).map(itemHTML).join('')}</span></div>`).join('')}
      </div>
    </div>
    <div class="painel"><h3>Ranking da temporada</h3>
      ${j.ranking.length ? `<table class="ranking"><tr><th>#</th><th>Jogador</th><th>Divisão</th><th>Pontos</th><th>V</th><th>D</th></tr>
      ${j.ranking.map((r, i) => `<tr class="${r.nome === S.usuario.nome ? 'eu' : ''}"><td>${i + 1}</td><td><a class="pf-link" href="#perfil/${encodeURIComponent(r.nome)}">${avatarHTML(r.avatar, r.nome, 'av-sm')}${esc(r.nome)}</a></td><td>${divs[r.divisao].icone} ${esc(r.rotulo || divs[r.divisao].nome)}</td><td>${r.pontos}</td><td>${r.vitorias}</td><td>${r.derrotas}</td></tr>`).join('')}
      </table>` : '<p class="sub">Ninguém jogou Online nesta temporada ainda. Seja o primeiro!</p>'}
    </div>
    <div class="painel" id="rp-topo"></div>
    ${j.historico.length ? `<div class="painel"><h3>Suas temporadas</h3><table class="ranking"><tr><th>Temporada</th><th>Divisão</th><th>Pontos</th><th>Posição</th></tr>
      ${j.historico.map((h) => `<tr><td>${esc(h.nome)}</td><td>${divs[h.divisao] ? divs[h.divisao].icone + ' ' + esc(divs[h.divisao].nome) : esc(h.divisao)}</td><td>${h.pontos}</td><td>${h.posicao}º</td></tr>`).join('')}</table></div>` : ''}
  </section>`;
  tela.querySelectorAll('[data-ir]').forEach((b) => (b.onclick = () => (location.hash = '#' + b.dataset.ir)));
  if (typeof painelReplaysTopo === 'function') painelReplaysTopo($('#rp-topo')); // public/js/replay.js
  const be = $('#rq-encerrar');
  if (be) be.onclick = async () => {
    if (!certeza(be, '⚠️ Premia todos, zera os pontos e fecha o Passe desta temporada. Clique de novo para encerrar')) return;
    be.disabled = true;
    try {
      const r = await api('admin', 'encerrar_temporada', {});
      aviso(`Temporada encerrada: ${r.premiados.length} jogador(es) premiado(s). Começou a ${r.nova.nome}.`, 'ok');
      telaRanking();
    } catch (e) { aviso(e.message); be.disabled = false; }
  };
}

// ---------- Partida ----------
const MOTIVOS = {
  cartas: 'ficou com todas as cartas', rodadas: 'limite de rodadas', desistencia: 'desistência',
  abandono: 'abandono (tempo esgotado 3 vezes)', cancelada: 'sala cancelada',
};

async function telaPartida(id) {
  S.partida = { id, vista: -1, revelando: false, pendente: null };
  tela.innerHTML = `
  <section class="partida" id="partida-tela">
    <div class="placar">
      <div class="lado eu">
        <div class="l-num"><b id="n-minhas">-</b><small>cartas</small></div>
        <div class="l-info"><div class="l-nome"><span id="av-eu"></span>Você</div><div class="l-venc">🏆 <b id="v-minhas">0</b> rodadas vencidas</div>
          <div class="l-energia" title="Energia paga os golpes."><span>⚡ Energia <b id="et-minha"></b></span><span class="energia" id="e-minha"></span><small id="prox-energia"></small></div>
          <div class="l-seq" id="seq-derrotas"></div></div>
      </div>
      <div class="meio"><div id="rodada"></div><div id="arena"></div><div id="mesa"></div><div id="relogio"></div></div>
      <div class="lado ele">
        <div class="l-num"><b id="n-dele">-</b><small>cartas</small></div>
        <div class="l-info"><div class="l-nome"><span id="av-op"></span><span id="nome-op">Oponente</span></div><div class="l-venc">🏆 <b id="v-dele">0</b> rodadas vencidas</div>
          <div class="l-energia"><span>⚡ Energia <b id="et-dele"></b></span><span class="energia" id="e-dele"></span></div></div>
      </div>
    </div>
    <div class="cabo" title="Suas cartas x cartas do rival"><span id="cabo-eu"></span><span id="cabo-mesa"></span><span id="cabo-ele"></span></div>
    <p class="regra-vitoria" id="regra-vitoria"></p>
    <div class="mesa-jogo" id="mesa-jogo">
      <div class="monte meu"><div class="pilha" id="pilha-minha"></div><div class="monte-txt">Seu monte</div></div>
      <div class="col-eu"><div id="minha-carta"></div><div id="golpe"></div></div>
      <div id="centro"><div id="msg"></div><div class="monte mesa-centro" id="monte-mesa" hidden><div class="pilha" id="pilha-mesa"></div><div class="monte-txt">Na mesa (empate)</div></div></div>
      <div id="carta-dele"></div>
      <div class="monte dele"><div class="pilha" id="pilha-dele"></div><div class="monte-txt" id="monte-dele-txt">Monte do rival</div></div>
    </div>
    <div class="acoes"><button id="desistir" class="discreto">🏳️ Desistir</button></div>
  </section>`;
  $('#desistir').onclick = async () => {
    if (!confirmarDesistir()) return;
    try { mostrarPartida((await api('partida', 'desistir', { id })).partida); } catch (e) { aviso(e.message); }
  };
  await buscarPartida();
}

// Ação que pede um segundo clique (sem janela do navegador): o botão mostra o aviso por 3 s.
function confirmarClique(b, texto) {
  if (b.dataset.confirmar) return true;
  const antes = b.innerHTML;
  b.dataset.confirmar = '1';
  b.innerHTML = `<b>${esc(texto)}</b>`;
  setTimeout(() => { if (b.isConnected) { delete b.dataset.confirmar; b.innerHTML = antes; } }, 3000);
  return false;
}

function confirmarDesistir() {
  const b = $('#desistir');
  if (b.dataset.confirmar) return true;
  b.dataset.confirmar = '1';
  b.textContent = 'Clique de novo para desistir (conta como derrota)';
  setTimeout(() => { if (b.isConnected) { delete b.dataset.confirmar; b.textContent = '🏳️ Desistir'; } }, 3000);
  return false;
}

async function buscarPartida() {
  pararTimer();
  const id = S.partida && S.partida.id;
  if (!id) return;
  try {
    mostrarPartida((await api('partida', 'estado', { _get: { id } })).partida);
  } catch (e) {
    $('#msg') ? ($('#msg').textContent = e.message) : aviso(e.message);
    S.timer = setTimeout(buscarPartida, 3000);
  }
}

// Bolinhas de perfil no placar (só redesenha quando muda, para a imagem não piscar).
function avataresPlacar(p, g) {
  const vis = g.visual || {};
  const eu = avatarHTML(vis.avatar_meu || S.usuario.avatar, S.usuario.nome, 'av-sm');
  const op = avatarHTML(vis.avatar_dele, p.oponente ? p.oponente.nome : '?', 'av-sm');
  if ($('#av-eu') && $('#av-eu').dataset.h !== eu) { $('#av-eu').innerHTML = eu; $('#av-eu').dataset.h = eu; }
  if ($('#av-op') && $('#av-op').dataset.h !== op) { $('#av-op').innerHTML = op; $('#av-op').dataset.h = op; }
}

function agendarBusca(ms) {
  pararTimer();
  S.timer = setTimeout(buscarPartida, ms);
}

function mostrarPartida(p) {
  if (!S.partida || S.partida.id !== p.id || !$('#minha-carta')) return;
  const sp = S.partida;
  S.travaPartida = p.status === 'fim' || (p.jogo && p.jogo.fim) ? null : p.id;
  $('#nome-op').textContent = p.oponente ? p.oponente.nome : 'Aguardando...';
  chatPartida(p);
  if (p.status === 'aguardando') {
    $('#minha-carta').innerHTML = versoHTML();
    $('#carta-dele').innerHTML = versoHTML('?');
    if (!$('#sala-amigos')) $('#msg').innerHTML = `<div class="codigo-sala">Código da sala<b>${esc(p.codigo_sala)}</b></div><p>Passe o código para o seu amigo entrar, ou chame um amigo online.</p>`;
    salaConvidados(p);
    $('#desistir').textContent = 'Cancelar sala';
    return agendarBusca(1500);
  }
  const g = p.jogo;
  if (!g) return;
  avataresPlacar(p, g);
  // Par ou ímpar: decide quem começa.
  const pi = g.parimpar;
  if (pi && pi.pendente && !g.fim) { // (partida que acabou no par ou ímpar, por desistência ou tempo, vai direto para o fim)
    atualizarPlacar(g);
    telaParImpar(p, g);
    coachTutorial(p, g, 'parimpar');
    // contra o computador nada muda até você jogar; no online confere o rival
    return p.modo === 'ia' ? undefined : agendarBusca(1500);
  }
  if (pi && !pi.pendente && !sp.piVisto) {
    sp.piVisto = true;
    const chave = 'pi-' + p.id;
    // só anima se ainda não viu (recarregar no meio da partida não repete)
    if (!g.ultima && !sessionStorage.getItem(chave)) {
      sessionStorage.setItem(chave, '1');
      atualizarPlacar(g);
      resultadoParImpar(pi, p, () => { if (S.partida === sp) mostrarPartida(p); });
      return;
    }
  }
  $('#parimpar')?.remove();
  // Ao abrir a tela, não repete a última rodada já jogada.
  if (sp.vista === -1) sp.vista = g.ultima ? g.ultima.rodada : 0;
  if (sp.revelando) { sp.pendente = p; return; }
  atualizarPlacar(g);
  // Uma rodada nova foi decidida: mostra as duas cartas antes de seguir.
  if (g.ultima && g.ultima.rodada > sp.vista) {
    sp.vista = g.ultima.rodada;
    sp.revelando = true;
    sp.pendente = null;
    // O resultado fica parado na tela para dar tempo de ler (o botão pula). Online, o servidor
    // soma essa pausa ao prazo da próxima jogada (config seg_resultado).
    const dur = semAnimacao() ? PAUSA_RESULTADO - 1500 : PAUSA_RESULTADO;
    revelar(g, p, dur);
    sp.anterior = { rodada: g.ultima.rodada, texto: resumoRodada(g.ultima, p) };
    coachTutorial(p, g, 'revelar');
    const seguir = () => {
      if (!sp.revelando || S.partida !== sp) return;
      clearTimeout(sp.tRev);
      sp.revelando = false;
      mostrarPartida(sp.pendente || p);
    };
    sp.tRev = setTimeout(seguir, dur);
    const bs = $('#b-seguir');
    if (bs) bs.onclick = seguir;
    if (!g.fim) agendarBusca(1200);
    return;
  }
  if (!p.tutorial) avisoUltimaRodada(g, sp);

  if (g.fim) return fimDePartida(p, g);
  const h = g.habilidade;
  if (sp.armada && !(h && h.pode && h.quando === 'jogada' && g.minha_vez)) sp.armada = false;
  $('#minha-carta').innerHTML = cartaHTML(g.carta, { atributos: S.atributos, clicavel: g.minha_vez, habUsada: h && h.usada, estrelas: g.estrelas });
  const rgs = p.historia ? (p.historia.regras || (p.historia.regra ? [p.historia.regra] : [])) : [];
  rgs.forEach((rg) => {
    const bt = rg.atributo && $('#minha-carta').querySelector(`[data-atributo="${rg.atributo}"]`);
    if (!bt) return;
    if (rg.tipo === 'bloqueio') { bt.disabled = true; bt.classList.add('bloqueado'); bt.title = `Bloqueado pela regra ${rg.nome}`; }
    if (rg.tipo === 'invertido') { bt.classList.add('invertido'); bt.title = `Regra ${rg.nome}: aqui vence o MENOR valor`; }
  });
  const ex = g.extras_carta || {};
  const chips = [];
  rgs.forEach((rg) => chips.push(`<span class="chip regra" title="${esc(rg.texto || '')}">📜 ${esc(rg.nome)}: ${esc(rg.texto || '')}</span>`));
  if (ex.casa) chips.push(`<span class="chip">🏠 ${esc(g.carta.titulo)} +${ex.casa}%</span>`);
  if (p.semanal) chips.push(`<span class="chip torneio">🏆 Campeonato · ${esc(p.semanal.fase)}</span>`);
  if (ex.sinergia) chips.push(`<span class="chip">🔗 Sinergia +${ex.sinergia}%</span>`);
  if (ex.estrelas) chips.push(`<span class="chip estrela">${'★'.repeat(Math.max(0, g.estrelas - 1))} +${ex.estrelas}%</span>`);
  // Reta final: avisa antes de jogar a última rodada (e quando alguém está na última carta).
  const faltam = g.max_rodadas - g.rodada + 1;
  if (faltam === 1) chips.unshift(`<span class="chip ultima">⚠️ ÚLTIMA RODADA: depois dela ganha quem tiver mais cartas (você ${g.minhas} × ${g.dele})</span>`);
  else if (faltam > 1 && faltam <= 3) chips.unshift(`<span class="chip reta">⏳ Faltam ${faltam} rodadas: na última, ganha quem tiver mais cartas</span>`);
  if (g.minhas === 1) chips.unshift('<span class="chip ultima">🃏 Sua última carta: se perder esta rodada, a partida acaba</span>');
  else if (g.dele === 1) chips.unshift('<span class="chip reta">🃏 O rival está na última carta: vença e a partida acaba</span>');
  const ant = sp.anterior && sp.anterior.rodada === g.rodada - 1 ? `<div class="rodada-ant">${sp.anterior.texto}</div>` : '';
  const chipsHTML = (chips.length ? `<div class="chips">${chips.join('')}</div>` : '') + ant;
  $('#carta-dele').innerHTML = g.espiada ? cartaHTML(g.espiada, { atributos: S.atributos, selo: g.trunfo ? 'REVELADA' : 'ESPIADA' }) : versoHTML('', g.visual && g.visual.verso_dele);
  const sp0 = S.partida || {};
  const ganhouEnergia = sp0.energiaAnt != null && g.energia > sp0.energiaAnt;
  sp0.energiaAnt = g.energia;
  $('#e-minha').innerHTML = pips(g.energia, g.energia_max);
  if (ganhouEnergia) Som.tocar('energia');
  if (ganhouEnergia && !semAnimacao()) { const e = $('#e-minha'); e.classList.remove('ganhou'); void e.offsetWidth; e.classList.add('ganhou'); }
  $('#e-dele').innerHTML = pips(g.energia_dele, g.energia_max);
  $('#et-minha').textContent = `${g.energia}/${g.energia_max}`;
  $('#prox-energia').textContent = g.energia >= g.energia_max ? '(cheia)'
    : g.energia_cada > 1 ? `+1 em ${g.energia_em} rodada${g.energia_em > 1 ? 's' : ''}` : '';
  $('#seq-derrotas').textContent = g.seq_derrotas >= 1 && g.energia_sequencia
    ? (g.seq_derrotas + 1 >= g.energia_sequencia ? `Perdeu ${g.seq_derrotas} seguida${g.seq_derrotas > 1 ? 's' : ''}: se perder a próxima, ganha +1 ⚡ extra` : '') : '';
  $('#et-dele').textContent = `${g.energia_dele}/${g.energia_max}`;
  $('#golpe').innerHTML = painelHab(h, g, sp);
  relogio(p, g);
  if (g.minha_vez) {
    $('#msg').innerHTML = `<b class="sua-vez">Sua vez!</b><br>Clique num atributo da sua carta.${sp.armada ? `<br><b class="ok">Golpe ${esc(h.nome)} ativado!</b>` : ''}${chipsHTML}`;
    $('#minha-carta').querySelectorAll('[data-atributo]:not(.bloqueado)').forEach((b) => (b.onclick = () => jogar(p.id, b.dataset.atributo, sp.armada)));
    // Mestre: com a carta Mestre na mão, declara sem escolher atributo. A carta do rival é revelada:
    // comum perde, grupo A vence; se for outra carta Mestre, aí sim quem declarou escolhe o atributo.
    if (g.trunfo) {
      $('#msg').innerHTML = `<b class="sua-vez">👑 Mestre!</b><br>A carta do rival também é <b>Mestre</b>.<br>Escolha o atributo para decidir.${chipsHTML}`;
    } else if (g.carta.mestra && !rgs.some((rg) => rg.tipo === 'sem_capita')) {
      $('#msg').insertAdjacentHTML('beforeend', `<div class="trunfo-box"><button class="trunfo" id="b-trunfo">👑 Mestre!</button>
        <small>Sem escolher atributo: sua carta Mestre vence qualquer carta, menos as do grupo A (aí ela perde). Só se o rival também tiver Mestre você escolhe o atributo.</small></div>`);
      $('#b-trunfo').onclick = () => trunfo(p.id);
    }
    const bh = $('#usar-hab');
    if (bh) bh.onclick = () => (h.quando === 'antes' ? usarAntes(p.id) : (sp.armada = !sp.armada, mostrarPartida(p)));
    if (p.modo !== 'ia') agendarBusca(2000); // confere o tempo e desistências
    coachTutorial(p, g, 'vez');
  } else {
    coachTutorial(p, g, 'espera');
    $('#msg').innerHTML = g.trunfo_dele
      ? `<b>${esc(p.oponente ? p.oponente.nome : 'Oponente')}</b> declarou 👑 Mestre!<br>Sua carta também é Mestre: ele escolhe o atributo...${chipsHTML}`
      : `<b>${esc(p.oponente ? p.oponente.nome : 'Oponente')}</b> está escolhendo...${chipsHTML}`;
    agendarBusca(1000);
  }
}

// ---------- Par ou ímpar (quem começa) ----------
// 4: não existe emoji de 4 dedos com o polegar dobrado (🖖 mostra os 5), então é um desenho próprio
const MAOS = ['✊', '☝️', '✌️', '🤟', '<svg class="pi-svg" viewBox="0 0 36 36" width="1em" height="1em" aria-label="4 dedos" role="img"><g fill="#ffc83d" stroke="#c98a00" stroke-width="1.3" stroke-linejoin="round"><rect x="6.6" y="4.5" width="5.4" height="18" rx="2.7"/><rect x="12.2" y="1" width="5.4" height="21" rx="2.7"/><rect x="17.8" y="1.8" width="5.4" height="20" rx="2.7"/><rect x="23.4" y="5.5" width="5.2" height="17" rx="2.6"/><rect x="6" y="14" width="23.2" height="21" rx="8"/><rect x="4.4" y="19.5" width="17.5" height="6.6" rx="3.3" transform="rotate(-10 13 22.8)"/></g></svg>', '🖐️'];
const PI_NOME = { par: 'PAR', impar: 'ÍMPAR' };

function caixaParImpar() {
  let d = $('#parimpar');
  if (!d) {
    d = document.createElement('div');
    d.id = 'parimpar';
    ($('#partida-tela') || document.body).appendChild(d);
  }
  return d;
}

function telaParImpar(p, g) {
  const pi = g.parimpar;
  const sp = S.partida;
  const d = caixaParImpar();
  // só redesenha quando algo muda (senão a janela pisca a cada consulta ao servidor)
  const chave = JSON.stringify([pi.minha, pi.dele, pi.meu_num, sp.piEscolha || null, g.prazo]);
  if (d.dataset.chave === chave) return;
  d.dataset.chave = chave;
  const rival = esc(p.oponente ? p.oponente.nome : 'Rival');
  if (pi.meu_num !== null) {
    d.innerHTML = `<div class="pi-caixa"><h2>Par ou ímpar</h2>
      <p>Você é <b>${PI_NOME[pi.minha]}</b> e jogou <span class="pi-mao">${MAOS[pi.meu_num]}</span> <b>${pi.meu_num}</b></p>
      <p class="pi-espera">Esperando ${rival}... <span id="relogio-pi"></span></p></div>`;
    relogioPi(p, g);
    return;
  }
  sp.piEscolha = pi.minha || sp.piEscolha || null;
  const fixa = !!pi.minha;
  d.innerHTML = `<div class="pi-caixa"><h2>Par ou ímpar</h2>
    <p>Quem ganhar escolhe o atributo da 1ª rodada. <span id="relogio-pi"></span></p>
    ${fixa ? `<p class="pi-fixa">${rival} escolheu ${PI_NOME[pi.dele]}: você é <b>${PI_NOME[pi.minha]}</b></p>`
      : `<div class="pi-lados">${['par', 'impar'].map((x) => `<button data-pi="${x}" class="${sp.piEscolha === x ? 'ativo' : ''}">${PI_NOME[x]}</button>`).join('')}</div>`}
    <p class="sub">${sp.piEscolha ? 'Agora escolha quantos dedos:' : 'Escolha par ou ímpar e depois quantos dedos:'}</p>
    <div class="pi-numeros">${MAOS.map((m, n) => `<button data-n="${n}" ${sp.piEscolha ? '' : 'disabled'}><span>${m}</span>${n}</button>`).join('')}</div></div>`;
  d.querySelectorAll('[data-pi]').forEach((b) => (b.onclick = () => { sp.piEscolha = b.dataset.pi; telaParImpar(p, g); }));
  d.querySelectorAll('[data-n]').forEach((b) => (b.onclick = async () => {
    pararTimer();
    try {
      mostrarPartida((await api('partida', 'parimpar', { id: p.id, escolha: sp.piEscolha, numero: +b.dataset.n })).partida);
    } catch (e) { aviso(e.message); buscarPartida(); }
  }));
  relogioPi(p, g);
}

function relogioPi(p, g) {
  const r = $('#relogio-pi');
  clearInterval(relogioPi.i);
  if (!r || !g.prazo) return;
  const fim = Date.now() + (g.prazo - p.agora) * 1000;
  const tic = () => { const s = Math.max(0, Math.ceil((fim - Date.now()) / 1000)); r.textContent = `⏱ ${s}s`; };
  tic();
  relogioPi.i = setInterval(() => (r.isConnected ? tic() : clearInterval(relogioPi.i)), 250);
}

// Animação: as duas mãos balançam, abrem com os números, aparece a soma e quem começa.
function resultadoParImpar(pi, p, depois) {
  const d = caixaParImpar();
  const rival = esc(p.oponente ? p.oponente.nome : 'Rival');
  const eu = pi.comeco === 'eu';
  d.innerHTML = `<div class="pi-caixa pi-resultado"><h2>Par ou ímpar</h2>
    <div class="pi-duelo">
      <div class="pi-lado"><small>Você · ${PI_NOME[pi.minha]}</small><span class="pi-mao grande balanca" id="pi-m1">✊</span><b id="pi-n1">?</b></div>
      <div class="pi-mais">+</div>
      <div class="pi-lado"><small>${rival} · ${PI_NOME[pi.dele]}</small><span class="pi-mao grande balanca" id="pi-m2">✊</span><b id="pi-n2">?</b></div>
    </div>
    <p class="pi-soma" id="pi-soma">&nbsp;</p><p class="pi-quem" id="pi-quem">&nbsp;</p></div>`;
  const rapido = semAnimacao();
  setTimeout(() => {
    d.querySelectorAll('.balanca').forEach((m) => m.classList.remove('balanca'));
    $('#pi-m1').innerHTML = MAOS[pi.meu_num]; $('#pi-n1').textContent = pi.meu_num;
    $('#pi-m2').innerHTML = MAOS[pi.dele_num]; $('#pi-n2').textContent = pi.dele_num;
    d.querySelectorAll('.pi-mao').forEach((m) => m.classList.add('abre'));
  }, rapido ? 0 : 1100);
  setTimeout(() => { $('#pi-soma').innerHTML = `${pi.meu_num} + ${pi.dele_num} = <b>${pi.soma}</b> → deu <b>${PI_NOME[pi.deu]}</b>`; }, rapido ? 0 : 1700);
  setTimeout(() => {
    const q = $('#pi-quem');
    q.innerHTML = eu ? '🎉 Você começa escolhendo!' : `${rival} começa escolhendo.`;
    q.classList.add(eu ? 'ok' : 'ruim');
  }, rapido ? 0 : 2200);
  setTimeout(() => { d.remove(); depois(); }, rapido ? 1500 : 3800);
}

function atualizarPlacar(g) {
  $('#n-minhas').textContent = g.minhas;
  $('#n-dele').textContent = g.dele;
  $('#v-minhas').textContent = g.vencidas || 0;
  const vis = g.visual || {};
  $('#pilha-minha').innerHTML = pilhaHTML(g.minhas, vis.verso_meu);
  $('#pilha-dele').innerHTML = pilhaHTML(g.dele, vis.verso_dele);
  $('#pilha-mesa').innerHTML = pilhaHTML(g.mesa, vis.verso_meu);
  $('#monte-mesa').hidden = !g.mesa;
  $('#v-dele').textContent = g.vencidas_dele || 0;
  const tot = g.total_cartas || (g.minhas + g.dele + g.mesa) || 1;
  $('#cabo-eu').style.width = (100 * g.minhas / tot) + '%';
  $('#cabo-mesa').style.width = (100 * g.mesa / tot) + '%';
  $('#cabo-ele').style.width = (100 * g.dele / tot) + '%';
  $('#regra-vitoria').innerHTML = `<b>Como ganhar:</b> vença rodadas para tomar as cartas do rival. Quem ficar com as ${tot} cartas vence. Se chegar à rodada ${g.max_rodadas}, ganha quem tiver mais cartas.`;
  mostrarArena(vis.arena, vis.arena_dono);
  $('#rodada').textContent = !g.fim && g.rodada >= g.max_rodadas ? `⚠️ Última rodada` : `Rodada ${Math.min(g.rodada, g.max_rodadas)} de ${g.max_rodadas}`;
  $('#rodada').classList.toggle('ultima', !g.fim && g.rodada >= g.max_rodadas);
  $('#mesa').textContent = g.mesa ? `${g.mesa} carta(s) na mesa` : '';
  $('#arena').innerHTML = vis.arena ? `<span class="arena-box ${vis.arena_dono === 'ele' ? 'dele' : 'minha'}" title="O fundo é a arena de quem escolhe o atributo nesta rodada. Arena é só visual: troque a sua na Loja.">${esc(vis.arena.icone)} ${vis.arena_dono === 'ele' ? 'Arena do rival' : 'Sua arena'}: ${esc(vis.arena.nome)}</span>` : '';
}

// Monte de cartas viradas: a altura da pilha cresce com a quantidade.
function pilhaHTML(n, verso = null) {
  const camadas = Math.min(n, 10);
  const id = verso && verso.id ? verso.id : 'kame';
  let estilo = verso && verso.imagem ? `;--verso-img:url('${esc(verso.imagem)}')` : '';
  const reserva = !estilo && semDesenho(verso);
  if (reserva) estilo = `;--vb:${fundoReserva(verso, 'verso')};--vc:${corOk(verso.cor1, '#7c3aed')}`;
  let h = '';
  for (let i = 0; i < camadas; i++) h += `<i style="--i:${i}">${reserva && i === camadas - 1 ? `<span class="verso-emoji">${esc(verso.icone || '')}</span>` : ''}</i>`;
  return `<div class="pilha-cartas v-${esc(id)}${verso && verso.imagem ? ' com-img' : ''}" style="--n:${camadas}${estilo}">${h}${n ? '' : '<span class="vazio-monte">vazio</span>'}</div><b class="pilha-n">${n}</b>`;
}

function pips(n, max) {
  return Array.from({ length: max }, (_, i) => `<i class="${i < n ? 'cheia' : ''}"></i>`).join('');
}

// Painel do golpe, embaixo da sua carta: sempre visível, com o motivo quando não dá para usar.
function painelHab(h, g, sp) {
  if (!h) return '';
  const custo = `<span class="custo">${'⚡'.repeat(h.custo)}</span>`;
  const nome = g.carta ? g.carta.nome : 'Esta carta';
  let motivo = '';   // por que não dá para usar (aparece no quadro, ao passar o mouse e ao clicar)
  let selo = '';
  if (h.usada) {
    motivo = `${nome} já usou o golpe nesta partida. Cada carta só pode usar o seu golpe 1 vez por partida, mesmo com energia sobrando. A energia fica guardada para o golpe das outras cartas do seu monte.`;
    selo = '<span class="selo-hab usado">JÁ USADO ✓</span>';
  } else if (!g.minha_vez) {
    motivo = 'Agora é a vez do rival. O golpe só pode ser usado na sua vez, antes de escolher o atributo.';
    selo = '<span class="selo-hab">AGUARDE SUA VEZ</span>';
  } else if (g.energia < h.custo) {
    const f = h.custo - g.energia;
    motivo = `Falta${f > 1 ? 'm' : ''} ${f} de energia: este golpe custa ${h.custo} e você tem ${g.energia}. Você ganha +1 a cada 2 rodadas, e +1 extra se perder 2 ou mais seguidas.`;
    selo = `<span class="selo-hab">FALTA ${f} ⚡</span>`;
  }
  let botao;
  let estado;
  if (motivo) {
    estado = motivo;
    botao = `<button class="bloqueado" data-motivo="${esc(motivo)}" title="${esc(motivo)}">${esc(h.nome)} ${custo}</button>`;
  } else {
    const txt = h.quando === 'antes' ? `USAR ${esc(h.nome)}` : sp.armada ? `${esc(h.nome)} ATIVADO ✓` : `ATIVAR ${esc(h.nome)}`;
    estado = h.quando === 'antes' ? 'Clique para usar agora, antes de escolher o atributo.'
      : sp.armada ? 'Agora clique num atributo da carta. Clique de novo aqui para cancelar.' : 'Clique para ativar e depois escolha o atributo.';
    estado += ' Cada carta usa o golpe só 1 vez por partida.';
    botao = `<button id="usar-hab" class="pronto ${sp.armada ? 'armada' : ''}" title="${esc(h.descricao)}">${txt} ${custo}</button>`;
  }
  return `<div id="painel-hab" class="${motivo ? '' : 'pode'}">
    <div class="ph-titulo">Golpe da carta</div>${selo}${botao}
    <div class="dica"><b>${esc(h.descricao)}</b><br>${esc(estado)}</div></div>`;
}

// Clicar num golpe bloqueado explica o motivo.
document.addEventListener('click', (e) => {
  const b = e.target.closest('#painel-hab .bloqueado');
  if (!b) return;
  aviso(b.dataset.motivo);
  b.classList.remove('tremer');
  void b.offsetWidth;
  b.classList.add('tremer');
});

// Fundo da mesa conforme a arena (imagem em img/arenas/ se existir; senão, o desenho da arena).
function mostrarArena(a, dono = 'eu') {
  const m = $('#partida-tela');
  if (!m) return;
  const chave = (a ? a.id : '') + '|' + dono;
  if (m.dataset.chaveArena && m.dataset.chaveArena !== chave) {
    // troca de dono da arena: transição rápida
    m.classList.remove('arena-troca');
    void m.offsetWidth;
    m.classList.add('arena-troca');
  }
  m.dataset.chaveArena = chave;
  m.dataset.dono = dono;
  m.dataset.arena = a ? a.id : '';
  m.dataset.icone = a ? a.icone : '';
  m.style.backgroundImage = a && a.imagem ? `linear-gradient(#12091f66, #12091fb3), url("${a.imagem}")` : semDesenho(a) ? fundoReserva(a, 'arena') : '';
  m.classList.toggle('com-imagem', !!(a && a.imagem));
  m.classList.toggle('sem-desenho', semDesenho(a));
}

async function usarAntes(id) {
  pararTimer();
  try {
    mostrarPartida((await api('partida', 'habilidade', { id })).partida);
  } catch (e) {
    aviso(e.message);
    buscarPartida();
  }
}

function relogio(p, g) {
  const r = $('#relogio');
  clearInterval(relogio.i);
  if (!g.prazo) { r.textContent = ''; return; }
  const dif = g.prazo - p.agora; // usa o relógio do servidor
  const fim = Date.now() + dif * 1000;
  const tic = () => {
    const s = Math.max(0, Math.ceil((fim - Date.now()) / 1000));
    r.textContent = `⏱ ${s}s`;
    r.classList.toggle('urgente', s <= 5);
  };
  tic();
  relogio.i = setInterval(() => (r.isConnected ? tic() : clearInterval(relogio.i)), 250);
}

async function trunfo(id) {
  if ($('#b-trunfo')) $('#b-trunfo').disabled = true;
  $('#minha-carta').querySelectorAll('[data-atributo]').forEach((b) => (b.disabled = true));
  pararTimer();
  try {
    mostrarPartida((await api('partida', 'trunfo', { id })).partida);
  } catch (e) {
    aviso(e.message);
    buscarPartida();
  }
}

async function jogar(id, atributo, habilidade = false) {
  $('#minha-carta').querySelectorAll('[data-atributo]').forEach((b) => (b.disabled = true));
  if ($('#b-trunfo')) $('#b-trunfo').disabled = true;
  pararTimer();
  if (S.partida) S.partida.armada = false;
  try {
    mostrarPartida((await api('partida', 'jogar', { id, atributo, habilidade })).partida);
  } catch (e) {
    aviso(e.message);
    buscarPartida();
  }
}


const PAUSA_RESULTADO = 5000; // ms que o resultado da rodada fica na tela antes da próxima

// Uma linha com o que aconteceu na rodada anterior (fica embaixo da mensagem na rodada seguinte).
function resumoRodada(u, p) {
  const atr = S.atributos.find((a) => a.id === u.atributo);
  const nomeOp = esc(p.oponente ? p.oponente.nome : 'Oponente');
  const r = { vitoria: '✅ você venceu', derrota: `❌ ${nomeOp} venceu`, empate: '🤝 empate' }[u.resultado];
  const mestre = u.motivo === 'mestra' || u.motivo === 'grupo_a';
  const como = mestre ? (u.motivo === 'mestra' ? 'pela carta Mestre' : 'grupo A contra a carta Mestre')
    : `${esc(atr ? atr.nome : u.atributo)} ${fmt(u.valor_meu)} × ${fmt(u.valor_dele)}`;
  return `<small>Rodada ${u.rodada}:</small> ${r} · ${como} <small>(${esc(u.minha.nome)} × ${esc(u.dele.nome)})</small>`;
}

// Aviso grande na tela quando começa a última rodada (uma vez por partida; clique fecha).
function avisoUltimaRodada(g, sp) {
  if (g.fim || g.rodada !== g.max_rodadas || sp.avisoUltima) return;
  sp.avisoUltima = true;
  Som.tocar('energia');
  const d = document.createElement('div');
  d.className = 'aviso-ultima';
  const lider = g.minhas > g.dele ? 'Você está na frente' : g.minhas < g.dele ? 'Você está atrás' : 'Está empatado';
  d.innerHTML = `<div class="au-caixa"><div class="au-titulo">ÚLTIMA RODADA!</div>
    <p>Depois desta rodada, ganha quem tiver mais cartas.</p>
    <p class="au-placar">${lider}: <b>você ${g.minhas}</b> × <b>${g.dele} rival</b></p><small>clique para continuar</small></div>`;
  ($('#partida-tela') || document.body).appendChild(d);
  const fechar = () => { if (!d.isConnected) return; d.classList.add('sai'); setTimeout(() => d.remove(), 350); };
  d.addEventListener('click', fechar);
  setTimeout(fechar, 3200);
}

function revelar(g, p, dur = PAUSA_RESULTADO) {
  const u = g.ultima;
  const atr = S.atributos.find((a) => a.id === u.atributo);
  const inv = { vitoria: 'derrota', derrota: 'vitoria', empate: 'empate' };
  const nomeOp = esc(p.oponente ? p.oponente.nome : 'Oponente');
  $('#golpe').innerHTML = '';
  $('#minha-carta').innerHTML = cartaHTML(u.minha, { atributos: S.atributos, destaque: u.atributo, efetivo: u.valor_meu, resultado: u.resultado });
  $('#carta-dele').innerHTML = `<div class="virar">${cartaHTML(u.dele, { atributos: S.atributos, destaque: u.atributo, efetivo: u.valor_dele, resultado: inv[u.resultado] })}</div>`;
  // A carta Mestre decidiu (venceu, ou caiu para o grupo A): nenhum atributo contou, então nenhum aparece.
  const mestreDecidiu = u.motivo === 'mestra' || u.motivo === 'grupo_a';
  const trunfo = mestreDecidiu && (u.escolheu === 'eu' ? u.minha : u.dele).mestra;
  const quem = trunfo ? (u.escolheu === 'eu' ? '👑 Você jogou a carta Mestre' : `👑 ${nomeOp} jogou a carta Mestre`)
    : mestreDecidiu ? (u.minha.mestra ? '👑 Sua carta é Mestre' : `👑 A carta de ${nomeOp} é Mestre`)
    : u.escolheu === 'eu' ? 'Você escolheu' : `${nomeOp} escolheu`;
  const texto = { vitoria: 'Você venceu a rodada!', derrota: 'Você perdeu a rodada.', empate: 'Empate! As cartas ficam na mesa.' }[u.resultado];
  const ef = [];
  if (u.motivo === 'mestra') ef.push('A carta Mestre vence!');
  if (u.motivo === 'grupo_a') ef.push('Carta do grupo A derruba a carta Mestre!');
  const elNome = (c) => (DADOS.elementos[c.elemento] || {}).nome;
  if (!mestreDecidiu) { // bônus em % só contam quando os valores são comparados
  if (u.bonus_meu.includes('elemento')) ef.push(`${elNome(u.minha)} vence ${elNome(u.dele)}: +${fmt(DADOS.bonus)}% para você`);
  if (u.bonus_dele.includes('elemento')) ef.push(`${elNome(u.dele)} vence ${elNome(u.minha)}: +${fmt(DADOS.bonus)}% para ${nomeOp}`);
  if (u.bonus_meu.includes('elemento_anulado') || u.bonus_dele.includes('elemento_anulado')) ef.push('Foco anulou a vantagem de elemento');
  const xm = u.extras_meu || {};
  const xd = u.extras_dele || {};
  if (xm.sinergia) ef.push(`Sinergia: +${xm.sinergia}% para você`);
  if (xd.sinergia) ef.push(`Sinergia: +${xd.sinergia}% para ${nomeOp}`);
  if (xm.estrelas) ef.push(`Estrelas: +${xm.estrelas}% para você`);
  if (xd.estrelas) ef.push(`Estrelas: +${xd.estrelas}% para ${nomeOp}`);
  }
  const rgNome = (tipo) => { const r = p.historia && (p.historia.regras || [p.historia.regra]).find((x) => x && x.tipo === tipo); return esc(r ? r.nome : 'da fase'); };
  if (xd.regra && !mestreDecidiu) ef.push(`📜 Regra ${rgNome(p.historia && (p.historia.regras || []).some((r) => r.tipo === 'forte') ? 'forte' : 'bonus')}: +${xd.regra}% para ${nomeOp}`);
  if (xm.casa && !mestreDecidiu) ef.push(`🏠 Regra ${rgNome('casa')}: +${xm.casa}% para você`);
  if (p.historia && (p.historia.regras || []).some((r) => r.tipo === 'invertido' && r.atributo === u.atributo)) ef.push(`🔃 Regra ${rgNome('invertido')}: o menor valor venceu`);
  u.hab_minhas.forEach((h) => ef.push(`Você usou ${esc(h)}`));
  u.hab_dele.forEach((h) => ef.push(`${nomeOp} usou ${esc(h)}`));
  if (u.escudo) ef.push('O Escudo salvou a carta!');
  if (g.energia_extra) ef.push(`Você perdeu ${g.seq_derrotas} seguidas: +1 ⚡ extra!`);
  let nomeEsc = esc(atr ? atr.nome : u.atributo);
  if (atr && u.atributo === 'espirito') {
    const nm = nomeAtr(u.minha, atr).nome, nd = nomeAtr(u.dele, atr).nome;
    nomeEsc = nm === nd ? esc(nm) : `energia: ${esc(nm)} × ${esc(nd)}`;
    ef.unshift(`${esc(nm)} ${fmt(u.valor_meu)} × ${esc(nd)} ${fmt(u.valor_dele)}`);
  }
  // Placar do atributo disputado: o valor de cada um, já com os bônus, e quem foi maior.
  const inv2 = p.historia && (p.historia.regras || []).some((r) => r.tipo === 'invertido' && r.atributo === u.atributo);
  const lado = (r) => (u.resultado === 'empate' ? 'empate' : u.resultado === r ? 'ganhou' : 'perdeu');
  const duelo = mestreDecidiu ? '' : /* Mestre: o atributo não decidiu */ `<div class="duelo-res">
    <div class="dr-lado ${lado('vitoria')}"><small>Você</small><b>${fmt(u.valor_meu)}</b></div>
    <div class="dr-x">${u.resultado === 'empate' ? '=' : (u.resultado === 'vitoria') !== !!inv2 ? '&gt;' : '&lt;'}</div>
    <div class="dr-lado ${lado('derrota')}"><small>${nomeOp}</small><b>${fmt(u.valor_dele)}</b></div></div>`;
  const ultima = u.rodada >= g.max_rodadas && g.fim ? '<div class="sub">Essa era a última rodada.</div>' : '';
  $('#msg').innerHTML = `${quem}${mestreDecidiu ? "!" : ` <b>${nomeEsc}</b>`}${duelo}<div class="res ${u.resultado}">${texto}</div>${ef.length ? `<div class="efeitos">${ef.join('<br>')}</div>` : ''}${ultima}
    <button class="b-seguir" id="b-seguir" style="--dur:${dur}ms">${g.fim ? 'Ver resultado' : 'Próxima rodada'} ▶</button>`;
  $('#relogio').textContent = '';
  clearInterval(relogio.i);
  Som.tocar('virar');
  if (u.hab_minhas.length || u.hab_dele.length) Som.tocar('golpe', 450);
  Som.tocar(u.resultado, 800);
  Som.tocar('voar', Math.max(1850, dur - 750));
  animarRodada(u, dur);
}

// ---------- Animações da rodada ----------
const semAnimacao = () => window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
function efeitoGolpe(alvo, nome, lado) {
  if (!alvo) return;
  const fx = document.createElement('div');
  fx.className = `golpe-fx ${lado}`;
  fx.innerHTML = `<span>⚡ ${esc(nome)}!</span>`;
  alvo.appendChild(fx);
  alvo.classList.add('golpe-ativo');
  setTimeout(() => { fx.remove(); alvo.classList.remove('golpe-ativo'); }, 1500);
}
function voarPara(carta, destino, atraso) {
  if (!carta || !destino || !carta.animate) return;
  const a = carta.getBoundingClientRect();
  const b = destino.getBoundingClientRect();
  const dx = b.left + b.width / 2 - (a.left + a.width / 2);
  const dy = b.top + b.height / 2 - (a.top + a.height / 2);
  carta.animate([
    { transform: 'none', opacity: 1 },
    { transform: `translate(${dx * 0.5}px, ${dy * 0.5 - 40}px) rotate(${dx > 0 ? 12 : -12}deg) scale(.7)`, opacity: 1, offset: 0.55 },
    { transform: `translate(${dx}px, ${dy}px) rotate(${dx > 0 ? 20 : -20}deg) scale(.32)`, opacity: 0 },
  ], { duration: 650, delay: atraso, easing: 'ease-in', fill: 'forwards' });
}
function animarRodada(u, dur = PAUSA_RESULTADO) {
  if (semAnimacao()) return;
  const minha = $('#minha-carta .carta');
  const dele = $('#carta-dele .carta');
  // golpes usados na rodada
  setTimeout(() => {
    u.hab_minhas.forEach((h) => efeitoGolpe(minha && minha.parentElement, h, 'eu'));
    u.hab_dele.forEach((h) => efeitoGolpe(dele && dele.parentElement, h, 'ele'));
  }, 450);
  // vencedor brilha, perdedor treme
  setTimeout(() => {
    if (u.resultado === 'vitoria') { minha && minha.classList.add('venceu-fx'); dele && dele.classList.add('perdeu-fx'); }
    else if (u.resultado === 'derrota') { dele && dele.classList.add('venceu-fx'); minha && minha.classList.add('perdeu-fx'); }
    else { minha && minha.classList.add('empate-fx'); dele && dele.classList.add('empate-fx'); }
  }, 750);
  // as duas cartas voam para o monte de quem ganhou (ou para a mesa no empate)
  const voo = Math.max(1850, dur - 750); // as cartas só saem no fim da pausa, depois de dar tempo de ler
  const destino = u.resultado === 'vitoria' ? $('.monte.meu .pilha') : u.resultado === 'derrota' ? $('.monte.dele .pilha') : $('#centro');
  const salva = u.escudo ? (u.resultado === 'derrota' ? minha : dele) : null; // escudo: a carta volta para o dono
  [minha, dele].forEach((c, i) => {
    const alvo = c === salva ? (c === minha ? $('.monte.meu .pilha') : $('.monte.dele .pilha')) : destino;
    voarPara(c, alvo, voo + i * 90);
  });
  if (destino && u.resultado !== 'empate') setTimeout(() => { destino.classList.add('recebeu'); setTimeout(() => destino.classList.remove('recebeu'), 500); }, voo + 600);
}

function fimDePartida(p, g) {
  pararTimer();
  S.travaPartida = null;
  clearInterval(relogio.i);
  $('#relogio').textContent = '';
  const t = { vitoria: 'Vitória!', derrota: 'Derrota', empate: 'Empate' }[g.fim.resultado];
  const pr = g.fim.premio;
  if (!S.partida.somFim) { S.partida.somFim = true; Som.tocar({ vitoria: 'fim_vitoria', derrota: 'fim_derrota' }[g.fim.resultado] || 'empate'); }
  if (pr && (pr.nivel_subiu || (pr.passe && pr.passe.subiu))) Som.tocar('premio', 1500);
  $('#minha-carta').innerHTML = versoHTML('', g.visual && g.visual.verso_meu);
  $('#carta-dele').innerHTML = versoHTML('', g.visual && g.visual.verso_dele);
  $('#golpe').innerHTML = '';
  $('#msg').innerHTML = `<div class="res grande ${g.fim.resultado}">${t}</div>
    <p>${esc(MOTIVOS[g.fim.motivo] || '')}</p>
    ${pr && pr.treino ? '<p>🏋️ Treino: não vale moedas, XP nem pontos.</p>' : pr && pr.sem_premio ? `<p>⚠️ ${esc(pr.sem_premio)}</p>` : pr ? `<p>+${pr.moedas} moedas${pr.xp ? ` · <b class="xp-ganho">+${pr.xp} XP</b>${pr.xp_iniciante ? ` <small class="sub">(+${pr.xp_iniciante}% do Passe de Iniciante)</small>` : ''}` : ''}</p>` : ''}
    ${pr && pr.passe ? `<p class="ps-fim">🎟️ +${pr.passe.pontos} no Passe${pr.passe.subiu ? ` · <b>nível ${pr.passe.nivel}!</b> <a class="bt-txt" href="#passe">resgatar</a>` : ''}</p>` : ''}
    ${pr && pr.nivel_subiu ? `<p class="nivel-subiu">⬆ Subiu para o nível ${pr.nivel.nivel}! +${pr.moedas_nivel} moedas</p>` : ''}
    ${pr && p.casual ? '<p class="sub">🎮 Casual: não mexe nos pontos do ranqueado</p>' : ''}
    ${pr && p.modo === 'online' && !p.casual ? `<p class="rq-delta ${pr.pontos >= 0 ? 'sobe' : 'desce'}">🏆 ${pr.pontos > 0 ? '+' : pr.pontos < 0 ? '−' : ''}${Math.abs(pr.pontos)} pontos no ranqueado
      <small>${pr.dif_rival > 50 ? 'rival mais forte que você' : pr.dif_rival < -50 ? 'rival mais fraco que você' : 'rival do seu nível'}</small></p>` : ''}
    ${pr && pr.destaque ? `<p class="dq-bonus">⭐ +${pr.destaque}% pelo anime da semana no deck</p>` : ''}
    ${pr && pr.evento_tema ? `<p class="dq-bonus">🎪 +${pr.evento_tema}% de moedas pelo evento</p>` : ''}
    ${p.semanal ? `<p class="tn-fim">🏆 Campeonato semanal · ${esc(p.semanal.fase)}: ${g.fim.resultado === 'vitoria' ? 'vitória!' : g.fim.resultado === 'derrota' ? 'derrota.' : 'empate: vale quem venceu mais rodadas.'}${p.semanal.md3 ? ' A série é melhor de 3.' : ''}</p>
      <button class="principal" data-ir="semanal">Voltar para o campeonato</button>` : ''}
    ${p.tutorial ? '<button class="principal" data-ir="lobby">Voltar ao início</button>' : historiaFim(p, g, pr)}
    ${p.tutorial || g.fim.motivo === 'cancelada' ? '' : `<p><a class="botao rp-bt" href="#replay/${p.id}">▶ Ver o replay</a></p>`}`;
  coachTutorial(p, g, 'fim');
  if (p.tutorial) S.tutorialFeito = S.tutorialFeito || g.fim.resultado === 'vitoria';
  $('#desistir').hidden = true;
  api('conta', 'eu', { _get: {} }).catch(() => {});
}

// Fim de uma fase do modo história: prêmio da fase, carta do chefe e próximos passos.
function historiaFim(p, g, pr) {
  const h = p.historia;
  if (!h) return '<button class="principal" data-ir="lobby">Voltar ao início</button>';
  if (h.crossover) return crossoverFim(p, g, pr); // chefe de evento
  const ph = pr && pr.historia;
  const c = ph && ph.carta && S.cartas[ph.carta];
  const venceu = g.fim.resultado === 'vitoria';
  const caminho = '#historia/' + encodeURIComponent(h.anime);
  let txt = '';
  // o rival fala no fim: quando perde (fala do enredo ou do chefe) e, se você perdeu, provoca
  const fala = venceu ? (h.fala_derrota || '') : 'Volte quando estiver mais forte.';
  if ((h.chefe || h.capitulo != null) && fala) txt += `<div class="hist-balao fim">${S.cartas[h.lider] ? miniCarta(S.cartas[h.lider]) : ''}<p>“${esc(fala)}”</p></div>`;
  if (venceu && h.chefe && h.final) txt += `<div class="hist-narracao fim"><small>📖 Fim de ${esc(h.anime)}</small><p>${esc(h.final)}</p></div>`;
  if (ph && ph.estrelas) {
    txt += `<p class="hist-estrelas-fim">${[1, 2, 3].map((i) => `<i class="${i <= ph.estrelas ? 'on' : ''}">★</i>`).join('')}</p>
      <p class="sub">${ph.estrelas < 3 ? `Para ${ph.estrelas + 1}★: vença ${ph.estrelas === 1 ? '60%' : '75%'} ou mais das rodadas.` : 'Fase perfeita!'}
      ${ph.melhor > ph.estrelas ? ` Seu recorde nesta fase: ${ph.melhor}★.` : ''}</p>`;
    if (ph.moedas_estrelas) txt += `<p class="hist-ganhou">⭐ Estrela nova: 🪙 +${ph.moedas_estrelas}</p>`;
    if (ph.bau_anime) txt += `<p class="hist-ganhou">🎁 Todas as estrelas de ${esc(h.anime)}! Baú do anime: 🪙 +${ph.bau_anime}</p>`;
  }
  if (ph && ph.primeira) txt += `<p class="hist-ganhou">${h.chefe ? '👑 Chefe derrotado! Você completou ' + esc(h.anime) + '!' : `Duelo ${h.fase} de ${h.total - 1} vencido!`} Prêmio da fase: 🪙 +${ph.moedas}</p>`;
  if (c) txt += `<p>🎁 A carta do chefe agora é sua:</p><div class="hist-premio">${cartaHTML(c, { atributos: S.atributos, pequena: true, nova: true })}</div>`;
  if (ph && ph.avatar) txt += `<p class="hist-ganhou hist-avatar">${avatarHTML(ph.avatar, '', 'av-md')} Novo avatar: <b>${esc(ph.avatar.nome)}</b>. Use na Loja › Avatares.</p>`;
  const proxima = venceu && !h.chefe ? `<button class="principal" data-hist-prox="${h.fase + 1}">▶ Próxima fase</button>` : '';
  setTimeout(() => {
    const b = document.querySelector('[data-hist-prox]');
    if (b) b.onclick = async () => {
      b.disabled = true;
      try {
        // antes do duelo: a conversa, a narração do capítulo novo, as peculiaridades e o deck (se a fase tiver regra de deck)
        S.histProxima = { anime: h.anime, fase: +b.dataset.histProx };
        location.hash = '#historia/' + encodeURIComponent(h.anime);
      } catch (e) { aviso(e.message); b.disabled = false; }
    };
  });
  return `${txt}<div class="linha">${proxima}<button data-ir="${esc(caminho.slice(1))}">📖 Ver o caminho</button><button data-ir="lobby">Início</button></div>`;
}

// ---------- Início ----------
entrar().catch(() => mostrarLogin());
