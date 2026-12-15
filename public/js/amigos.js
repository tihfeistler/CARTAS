// Amigos: lista com quem está online, pedidos, convite direto para a Sala e chat rápido na partida.
const SIT = { online: ['🟢', 'Online'], partida: ['🟠', 'Em partida'], offline: ['⚫', 'Offline'] };

function vistoHa(q) {
  if (!q) return 'faz tempo';
  const s = Math.max(0, (Date.now() - new Date(q.replace(' ', 'T')).getTime()) / 1000);
  if (s < 3600) return `há ${Math.max(1, Math.round(s / 60))} min`;
  if (s < 86400) return `há ${Math.round(s / 3600)} h`;
  return `há ${Math.round(s / 86400)} dia(s)`;
}

async function telaAmigos() {
  tela.innerHTML = '<p class="sub">Carregando...</p>';
  try { desenharAmigos(await api('amigos', 'lista', { _get: {} })); } catch (e) { aviso(e.message); }
}

function desenharAmigos(j) {
  const linha = (a) => {
    const [ic, txt] = SIT[a.situacao];
    return `<div class="am-linha sit-${a.situacao}">
      <div class="am-avatar">${avatarHTML(a.avatar, a.nome, 'av-fill')}<i>${ic}</i></div>
      <div class="am-info"><a class="pf-link" href="#perfil/${encodeURIComponent(a.nome)}"><b>${esc(a.nome)}</b></a>
        <small>Nível ${a.nivel} · ${a.divisao.icone} ${esc(a.divisao.rotulo || a.divisao.nome)} · ${a.pontos} pts</small>
        <small class="am-sit">${txt}${a.situacao === 'offline' ? ` · visto ${vistoHa(a.visto_em)}` : ''}</small></div>
      <div class="am-acoes">
        ${a.situacao === 'online' ? `<button class="principal" data-convidar="${a.id}">⚔ Convidar para Sala</button>` : ''}
        <button class="discreto" data-remover="${a.id}" title="Desfazer amizade">✖</button></div>
    </div>`;
  };
  const on = j.amigos.filter((a) => a.situacao !== 'offline').length;
  tela.innerHTML = `<section class="amigos-tela">
    <div class="painel am-topo"><div><h2>🤝 Amigos</h2><p class="sub">Convide amigos online direto para uma Sala (amistoso, sem prêmio). Na partida, use o 💬 para mandar frases rápidas.</p></div>
      <form id="f-amigo" class="am-add"><input name="nome" placeholder="Nome do jogador" maxlength="40" required autocomplete="off"><button class="principal">➕ Adicionar</button></form></div>
    ${j.convites.length ? `<div class="painel am-convites"><h3>⚔ Convites para jogar</h3>${j.convites.map((c) => `<div class="am-linha">
      <div class="am-info"><b>${esc(c.de)}</b> te chamou para uma Sala.</div>
      <div class="am-acoes"><button class="principal" data-aceitar-convite="${c.id}">Jogar</button><button class="discreto" data-recusar-convite="${c.id}">Recusar</button></div></div>`).join('')}</div>` : ''}
    ${j.recebidos.length ? `<div class="painel"><h3>📨 Pedidos de amizade <span class="am-badge">${j.recebidos.length}</span></h3>${j.recebidos.map((r) => `<div class="am-linha">
      <div class="am-avatar">${avatarHTML(r.avatar, r.nome, 'av-fill')}</div><div class="am-info"><a class="pf-link" href="#perfil/${encodeURIComponent(r.nome)}"><b>${esc(r.nome)}</b></a><small>quer ser seu amigo</small></div>
      <div class="am-acoes"><button class="principal" data-aceitar="${r.id}">Aceitar</button><button class="discreto" data-recusar="${r.id}">Recusar</button></div></div>`).join('')}</div>` : ''}
    <div class="painel"><h3>Seus amigos <small>${j.amigos.length} de ${j.max} · ${on} online</small></h3>
      ${j.amigos.length ? j.amigos.map(linha).join('') : '<p class="sub">Você ainda não tem amigos no jogo. Adicione pelo nome acima, ou pelo botão no perfil de um jogador (clique no nome dele no Ranking).</p>'}</div>
    ${j.enviados.length ? `<div class="painel"><h3>⏳ Pedidos enviados</h3>${j.enviados.map((r) => `<div class="am-linha">
      <div class="am-avatar">${avatarHTML(r.avatar, r.nome, 'av-fill')}</div><div class="am-info"><b>${esc(r.nome)}</b><small>esperando resposta</small></div>
      <div class="am-acoes"><button class="discreto" data-remover="${r.id}">Cancelar</button></div></div>`).join('')}</div>` : ''}
  </section>`;
  $('#f-amigo').onsubmit = async (ev) => {
    ev.preventDefault();
    try {
      const r = await api('amigos', 'pedir', { nome: new FormData(ev.target).get('nome') });
      aviso(r.aceito ? `Agora você e ${r.amigo} são amigos!` : `Pedido enviado para ${r.amigo}.`, 'ok');
      telaAmigos();
    } catch (e) { aviso(e.message); }
  };
  const acao = (sel, fn) => tela.querySelectorAll(sel).forEach((b) => (b.onclick = async () => {
    b.disabled = true;
    try { await fn(b); } catch (e) { aviso(e.message); b.disabled = false; }
  }));
  acao('[data-aceitar]', async (b) => desenharAmigos(await api('amigos', 'responder', { id: +b.dataset.aceitar, aceitar: true })));
  acao('[data-recusar]', async (b) => desenharAmigos(await api('amigos', 'responder', { id: +b.dataset.recusar, aceitar: false })));
  tela.querySelectorAll('[data-remover]').forEach((b) => (b.onclick = async () => {
    if (!confirmarClique(b, 'Certeza?')) return;
    try { desenharAmigos(await api('amigos', 'remover', { id: +b.dataset.remover })); } catch (e) { aviso(e.message); }
  }));
  acao('[data-convidar]', (b) => convidarAmigo(+b.dataset.convidar));
  acao('[data-aceitar-convite]', (b) => aceitarConvite(+b.dataset.aceitarConvite));
  acao('[data-recusar-convite]', async (b) => { await api('amigos', 'recusar_convite', { id: +b.dataset.recusarConvite }); telaAmigos(); });
}

async function convidarAmigo(id) {
  const r = await api('amigos', 'convidar', { id });
  aviso('Convite enviado! Espere seu amigo entrar na Sala.', 'ok');
  if (!location.hash.startsWith('#partida/' + r.partida)) location.hash = '#partida/' + r.partida;
}

async function aceitarConvite(id) {
  $('#convite-pop')?.remove();
  const r = await api('amigos', 'aceitar_convite', { id });
  location.hash = '#partida/' + r.partida;
}

// ---------- Sinal: convites e pedidos chegam em qualquer tela (menos no meio de uma partida) ----------
S.convitesVistos = new Set();
async function pulsoAmigos() {
  if (!S.usuario || document.hidden) return;
  try {
    const j = await api('amigos', 'pulso', { _get: {} });
    const nb = $('#nav-amigos');
    if (nb) nb.innerHTML = `Amigos${j.pedidos ? ` <span class="am-badge">${j.pedidos}</span>` : ''}${j.online ? ` <small class="am-on">🟢${j.online}</small>` : ''}`;
    if (S.travaPartida) return;
    const novo = j.convites.find((c) => !S.convitesVistos.has(c.id));
    if (novo && !$('#convite-pop')) mostrarConvite(novo);
  } catch (e) { /* sem sinal: tenta de novo depois */ }
}
setInterval(pulsoAmigos, 10000);

function mostrarConvite(c) {
  S.convitesVistos.add(c.id);
  const d = document.createElement('div');
  d.id = 'convite-pop';
  d.innerHTML = `<div class="cv-ic">⚔</div><div class="cv-txt"><b>${esc(c.de)}</b> te chamou para uma Sala!<small>Amistoso, sem prêmio.</small></div>
    <button class="principal" data-cv="sim">Jogar</button><button class="discreto" data-cv="nao">Agora não</button>`;
  document.body.appendChild(d);
  Som.tocar('ding');
  d.querySelector('[data-cv="sim"]').onclick = () => aceitarConvite(c.id).catch((e) => aviso(e.message));
  d.querySelector('[data-cv="nao"]').onclick = () => { d.remove(); api('amigos', 'recusar_convite', { id: c.id }).catch(() => {}); };
  setTimeout(() => d.isConnected && d.remove(), 60000);
}

// ---------- Sala esperando: quem foi convidado e botão para chamar amigos online ----------
async function salaConvidados(p) {
  const msg = $('#msg');
  if (!msg) return;
  let caixa = $('#sala-amigos');
  if (!caixa) {
    caixa = document.createElement('div');
    caixa.id = 'sala-amigos';
    msg.appendChild(caixa);
  }
  const cv = p.convidados || [];
  const chave = JSON.stringify(cv);
  if (caixa.dataset.chave === chave && caixa.dataset.pronto) return;
  caixa.dataset.chave = chave;
  caixa.dataset.pronto = '1';
  caixa.innerHTML = `${cv.length ? `<div class="sala-cv">${cv.map((c) => `<span class="${c.recusou ? 'recusou' : ''}">${c.recusou ? '✖' : '⏳'} ${esc(c.nome)}${c.recusou ? ' recusou' : ''}</span>`).join('')}</div>` : ''}
    <button class="discreto" id="sala-chamar">🤝 Chamar amigo online</button><div id="sala-lista"></div>`;
  $('#sala-chamar').onclick = async () => {
    const l = $('#sala-lista');
    l.innerHTML = '<small>Carregando...</small>';
    try {
      const j = await api('amigos', 'lista', { _get: {} });
      const on = j.amigos.filter((a) => a.situacao === 'online');
      l.innerHTML = on.length ? on.map((a) => `<button class="am-mini" data-cv-amigo="${a.id}">🟢 ${esc(a.nome)}</button>`).join('')
        : '<small>Nenhum amigo online agora.</small>';
      l.querySelectorAll('[data-cv-amigo]').forEach((b) => (b.onclick = async () => {
        b.disabled = true;
        try { await convidarAmigo(+b.dataset.cvAmigo); delete caixa.dataset.pronto; } catch (e) { aviso(e.message); b.disabled = false; }
      }));
    } catch (e) { l.textContent = e.message; }
  };
}

// ---------- Chat rápido na partida ----------
function chatPartida(p) {
  const c = p.chat;
  const acoes = $('#partida-tela .acoes');
  if (!acoes || !c) return;
  const sp = S.partida;
  const mudo = localStorage.getItem('chat_mudo') === '1';
  let bt = $('#chat-bt');
  if (!bt && c.pode) {
    acoes.insertAdjacentHTML('afterbegin', `<span class="chat-wrap"><button id="chat-bt" class="discreto" title="Frases rápidas">💬</button>
      <button id="chat-mudo" class="discreto" title="Silenciar o chat do rival">${mudo ? '🔇' : '🔈'}</button><div id="chat-menu" hidden></div></span>`);
    bt = $('#chat-bt');
    const menu = $('#chat-menu');
    menu.innerHTML = c.frases.map((f, i) => `<button data-frase="${i}">${esc(f)}</button>`).join('');
    bt.onclick = () => (menu.hidden = !menu.hidden);
    menu.querySelectorAll('[data-frase]').forEach((b) => (b.onclick = async () => {
      menu.hidden = true;
      try {
        const r = await api('amigos', 'chat', { partida: p.id, msg: +b.dataset.frase });
        if (r.partida.chat) mostrarChat(r.partida.chat);
      } catch (e) { aviso(e.message); }
    }));
    $('#chat-mudo').onclick = () => {
      const m = localStorage.getItem('chat_mudo') === '1' ? '0' : '1';
      localStorage.setItem('chat_mudo', m);
      $('#chat-mudo').textContent = m === '1' ? '🔇' : '🔈';
    };
  }
  if (!c.pode) $('.chat-wrap')?.remove();
  // Na primeira vez, não repete mensagens antigas.
  if (sp && sp.chatVisto == null) sp.chatVisto = c.msgs.length ? c.msgs[c.msgs.length - 1].id : 0;
  mostrarChat(c);
}

function mostrarChat(c) {
  const sp = S.partida;
  if (!sp) return;
  const novas = c.msgs.filter((m) => m.id > (sp.chatVisto || 0));
  if (!novas.length) return;
  sp.chatVisto = novas[novas.length - 1].id;
  const mudo = localStorage.getItem('chat_mudo') === '1';
  novas.forEach((m) => {
    if (!m.eu && mudo) return;
    const lado = $(m.eu ? '.placar .lado.eu' : '.placar .lado.ele');
    if (!lado) return;
    lado.querySelector('.chat-balao')?.remove();
    const b = document.createElement('div');
    b.className = 'chat-balao';
    b.textContent = c.frases[m.msg] || '';
    lado.appendChild(b);
    Som.tocar('pop');
    setTimeout(() => b.remove(), 4000);
  });
}
