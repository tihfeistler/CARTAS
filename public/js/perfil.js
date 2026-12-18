// Perfil: números, cartas favoritas, partidas por modo, histórico e conquistas (com prêmio para resgatar).
const RES_NOME = { vitoria: 'Vitória', derrota: 'Derrota', empate: 'Empate' };

async function telaPerfil(nome) {
  nome = nome ? decodeURIComponent(nome) : '';
  const j = await api('conta', 'perfil', { _get: nome ? { nome } : {} });
  desenharPerfil(j.perfil);
}

function desenharPerfil(p) {
  const n = p.numeros;
  const d = n.divisao;
  const cartaLinha = (x, txt) => (S.cartas[x.carta] ? `<div class="pf-carta" data-ampliar="${esc(x.carta)}">${miniCarta(S.cartas[x.carta])}
    <span><b>${esc(S.cartas[x.carta].nome)}</b>${S.cartas[x.carta].versao ? ` <small>${esc(S.cartas[x.carta].versao)}</small>` : ''}<br><small>${txt(x)}</small></span></div>` : '');
  const fav = p.cartas.mais_usadas[0];
  const craque = p.cartas.mais_vencem[0];
  const nivelTxt = (c, l) => l.rotulo || `${l.meta.toLocaleString('pt-BR')}`;
  const vit = p.vitrine || { cartas: [] };
  const ar = vit.arena;
  tela.innerHTML = `<section class="perfil-tela">
    <div class="lb-hero partida-mini pf-hero" ${ar ? `data-arena="${esc(ar.id)}"` : ''} ${ar && ar.imagem ? `style="background-image:url('${esc(ar.imagem)}')"` : ''}>
      <div class="lb-jogador pf-jogador">
        <div class="pf-avatar" ${p.proprio ? 'data-ir="loja/avatar" title="Trocar o avatar" style="cursor:pointer"' : ''}>${avatarHTML(p.avatar, p.nome, 'av-fill')}</div>
        <div class="pf-nome"><h2>${esc(p.nome)}</h2><small>Jogando desde ${dataBR(p.desde)}</small>
          <span class="lb-div d-${d.id}">${d.icone} ${esc(d.rotulo || d.nome)} · ${n.pontos} pts</span>
          <span class="pf-medalhas" title="Medalhas das conquistas">${Object.values(p.medalhas || {}).filter((m) => m.qtd).map((m) => `<i>${m.icone}<b>${m.qtd}</b></i>`).join('')}
            <small>🏅 ${p.conquistas_pontos || 0} pontos de conquista</small></span>
          ${p.amizade ? `<span class="pf-amizade">${{ nenhuma: '<button class="principal" id="pf-amigo">➕ Adicionar amigo</button>',
            amigo: '<span class="ok">🤝 Vocês são amigos</span>', enviado: '<span class="sub">⏳ Pedido de amizade enviado</span>',
            recebido: '<button class="principal" id="pf-amigo">✅ Aceitar pedido de amizade</button>' }[p.amizade]}</span>` : ''}</div>
      </div>
      <div class="lb-vitrine">
        <div class="lb-leque">${[0, 1, 2].map((i) => capaCarta(S.cartas[vit.cartas[i]] || null, ['esq', 'meio', 'dir'][i])).join('')}</div>
        ${p.proprio ? '<button class="lb-vit-bt" id="pf-vit-bt" title="Escolher a arena do fundo e as 3 cartas. É o que os outros jogadores veem aqui e o que aparece na tela Jogar.">🖼️ Minha vitrine</button>' : ''}
      </div>
      <div class="lobby-stats pf-nums">
        <span><b>${n.jogos}</b>partidas</span><span><b>${n.vitorias}</b>vitórias</span><span><b>${n.derrotas}</b>derrotas</span>
        <span><b>${n.aproveitamento}%</b>aproveitamento</span><span><b>${n.melhor_sequencia}</b>melhor sequência</span>
        <span><b>${p.colecao.tenho}</b>de ${p.colecao.total} cartas</span>
      </div>
    </div>
    <div class="pf-meio">
      <div class="painel pf-favs"><h3>Cartas</h3>
        ${fav || craque ? `<div class="pf-destaques">
          ${fav ? `<div><small>❤️ Favorita (mais usada)</small>${cartaHTML(S.cartas[fav.carta], { atributos: S.atributos, pequena: true })}<small>${fav.partidas} partida(s)</small>
            ${p.proprio ? `<button class="pf-usar-av" data-usar-av="${esc(fav.carta)}" title="A arte da carta, em círculo, vira a sua bolinha do perfil">Usar como avatar</button>` : ''}</div>` : ''}
          ${craque ? `<div><small>🔥 Craque (mais rodadas vencidas)</small>${cartaHTML(S.cartas[craque.carta], { atributos: S.atributos, pequena: true })}<small>${craque.rodadas} rodada(s) vencida(s)</small></div>` : ''}
        </div>
        <div class="pf-listas"><div><h4>Mais usadas</h4>${p.cartas.mais_usadas.map((x) => cartaLinha(x, (y) => `${y.partidas} partida(s)`)).join('')}</div>
          <div><h4>Mais vencem rodadas</h4>${p.cartas.mais_vencem.map((x) => cartaLinha(x, (y) => `${y.rodadas} rodada(s)`)).join('') || '<p class="sub">—</p>'}</div></div>`
        : '<p class="sub">Jogue algumas partidas para descobrir sua carta favorita.</p>'}
      </div>
      <div class="painel pf-modos"><h3>Partidas por modo</h3>
        ${p.por_modo.length ? `<table class="ranking"><tr><th>Modo</th><th>V</th><th>D</th><th>E</th><th></th></tr>
        ${p.por_modo.map((m) => { const t = m.v + m.d + m.e; return `<tr><td>${esc(m.nome)}</td><td>${m.v}</td><td>${m.d}</td><td>${m.e}</td>
          <td class="pf-barra"><i style="width:${t ? Math.round(100 * m.v / t) : 0}%"></i></td></tr>`; }).join('')}</table>` : '<p class="sub">Nenhuma partida ainda.</p>'}
        <p class="sub">⚡ ${n.golpes} golpes usados · 🎯 ${n.rodadas} rodadas vencidas${n.sequencia > 1 ? ` · 🔥 ${n.sequencia} vitórias seguidas agora` : ''}</p>
      </div>
    </div>
    <div class="painel pf-conq" id="pf-conq"></div>
    ${p.proprio ? `<div class="painel"><h3>Últimas partidas</h3>
      ${p.historico.length ? `<table class="ranking pf-hist"><tr><th>Quando</th><th>Modo</th><th>Contra</th><th>Resultado</th><th>Rodadas</th><th>Prêmio</th><th></th></tr>
      ${p.historico.map((h) => `<tr class="res-${h.resultado}"><td>${dataBR(h.quando)}</td><td>${esc(h.modo)}</td><td>${esc(h.oponente)}</td>
        <td><b>${RES_NOME[h.resultado]}</b>${h.motivo && h.motivo !== 'cartas' && h.motivo !== 'rodadas' ? ` <small>(${esc(MOTIVOS[h.motivo] || h.motivo)})</small>` : ''}</td>
        <td>${h.rodadas} × ${h.rodadas_dele}</td><td>🪙 ${h.moedas}${h.pontos ? ` · ${h.pontos > 0 ? '+' : ''}${h.pontos} pts` : ''}</td>
        <td>${h.replay ? `<a class="botao rp-bt" href="#replay/${h.id}" title="Rever a partida rodada a rodada">▶ Replay</a>` : ''}</td></tr>`).join('')}</table>` : '<p class="sub">Nenhuma partida terminada ainda.</p>'}
    </div>` : ''}
  </section>`;
  tela.querySelectorAll('[data-usar-av]').forEach((b) => (b.onclick = async () => {
    try {
      const r = await api('loja', 'usar_visual', { tipo: 'avatar', id: 'carta:' + b.dataset.usarAv });
      atualizarPerfil(r.usuario);
      aviso('Pronto! A carta virou o seu avatar.', 'ok');
      telaPerfil();
    } catch (e) { aviso(e.message); }
  }));
  const bv = $('#pf-vit-bt');
  if (bv) bv.onclick = () => janelaVitrine(() => telaPerfil());
  const ba = $('#pf-amigo');
  if (ba) ba.onclick = async () => {
    ba.disabled = true;
    try {
      const r = await api('amigos', 'pedir', { nome: p.nome });
      aviso(r.aceito ? `Agora você e ${r.amigo} são amigos!` : `Pedido enviado para ${r.amigo}.`, 'ok');
      telaPerfil(encodeURIComponent(p.nome));
    } catch (e) { aviso(e.message); ba.disabled = false; }
  };
  desenharConquistas(p);
}

// Conquistas: abas por categoria, filtro (prontas, em andamento, completas), medalha de cada nível e o que falta.
let PF_CQ = { cat: 'todas', filtro: 'todas' };
function desenharConquistas(p) {
  const el = $('#pf-conq');
  if (!el) return;
  const cats = p.conquistas_categorias || {};
  const lista = p.conquistas.filter((c) => (PF_CQ.cat === 'todas' || c.categoria === PF_CQ.cat)
    && (PF_CQ.filtro === 'todas' || (PF_CQ.filtro === 'prontas' ? c.para_resgatar && p.proprio : PF_CQ.filtro === 'completas' ? c.alcancados === c.total : c.alcancados < c.total)))
    .sort((a, b) => (p.proprio ? (b.para_resgatar > 0) - (a.para_resgatar > 0) : 0) || (a.alcancados === a.total) - (b.alcancados === b.total) || b.progresso - a.progresso);
  const prontas = p.conquistas.reduce((s, c) => s + (c.moedas_resgatar || 0), 0);
  const quase = p.proprio ? p.conquistas.filter((c) => c.proxima && c.progresso >= 50).sort((a, b) => b.progresso - a.progresso).slice(0, 3) : [];
  const fmt = (v) => (+v).toLocaleString('pt-BR');
  const nivelTxt = (l) => l.rotulo || fmt(l.meta);
  el.innerHTML = `<div class="pf-conq-topo"><h3>🏅 Conquistas <small>${p.conquistas_feitas} de ${p.conquistas_total} níveis · ${p.conquistas_pontos || 0} pontos</small></h3>
      ${p.proprio && prontas ? `<button class="principal" id="pf-resgatar">Resgatar tudo: 🪙 ${prontas}</button>` : ''}</div>
    <p class="sub">Cada conquista tem níveis: 🥉 bronze, 🥈 prata, 🥇 ouro, 💠 platina e 💎 diamante. Todo nível alcançado dá moedas (resgate aqui) e pontos de conquista, que aparecem no seu perfil para os outros jogadores.</p>
    ${quase.length ? `<div class="pf-quase"><b>🎯 Quase lá:</b> ${quase.map((c) => `<span>${c.icone} ${esc(c.nome)} <small>${c.progresso}%</small></span>`).join('')}</div>` : ''}
    <div class="filtros pf-cq-abas">${[['todas', 'Todas'], ...Object.entries(cats)].map(([id, nome]) => `<button data-cq-cat="${id}" class="${PF_CQ.cat === id ? 'ativa' : ''}">${esc(nome)}</button>`).join('')}
      <span class="pf-cq-sep"></span>${[['todas', 'Todos os estados'], ...(p.proprio ? [['prontas', '🎁 Para resgatar']] : []), ['andamento', 'Em andamento'], ['completas', '✅ Completas']]
        .map(([id, nome]) => `<button data-cq-f="${id}" class="${PF_CQ.filtro === id ? 'ativa' : ''}">${nome}</button>`).join('')}</div>
    <div class="pf-conq-grade">${lista.map((c) => {
      const prox = c.proxima;
      return `<div class="pf-cq ${c.alcancados === c.total ? 'completa' : ''} ${c.para_resgatar && p.proprio ? 'pronta' : ''} ${c.medalha ? 'med-' + c.medalha : ''}">
        <span class="pf-cq-icone">${c.icone}${c.medalha_icone ? `<i class="pf-cq-med">${c.medalha_icone}</i>` : ''}</span>
        <div class="pf-cq-txt"><b>${esc(c.nome)}</b><small>${esc(c.descricao)}</small>
          <span class="pf-niveis">${c.niveis.map((l) => `<i class="${l.alcancado ? 'ok med-' + l.medalha : ''} ${l.alcancado && !l.resgatado && p.proprio ? 'novo' : ''}" title="${esc(nivelTxt(l))}: ${l.moedas} moedas e ${l.pontos} pontos${l.resgatado ? ' (resgatado)' : l.alcancado ? ' (pronto para resgatar)' : ''}">${l.alcancado ? l.medalha_icone : ''}${esc(nivelTxt(l))}</i>`).join('')}</span>
          ${prox ? `<span class="rq-barra"><i style="width:${c.progresso}%"></i></span><small>${c.id === 'ranqueado' ? `${fmt(c.valor)} de ${fmt(prox.meta)} pontos` : `${fmt(c.valor)} de ${fmt(prox.meta)}`} · próximo: ${prox.medalha_icone} 🪙 ${prox.moedas}</small>` : '<small class="ok">✅ Completa! Todas as medalhas.</small>'}
          ${c.dica ? `<small class="pf-cq-dica">💡 ${esc(c.dica)}</small>` : ''}
          ${p.proprio && c.para_resgatar ? `<button class="principal pf-cq-pegar" data-cq-pegar="${c.id}">Resgatar 🪙 ${c.moedas_resgatar}</button>` : ''}
        </div></div>`;
    }).join('') || '<p class="sub">Nenhuma conquista com esse filtro.</p>'}</div>`;
  el.querySelectorAll('[data-cq-cat]').forEach((b) => (b.onclick = () => { PF_CQ.cat = b.dataset.cqCat; desenharConquistas(p); }));
  el.querySelectorAll('[data-cq-f]').forEach((b) => (b.onclick = () => { PF_CQ.filtro = b.dataset.cqF; desenharConquistas(p); }));
  const resgatar = async (b, id) => {
    b.disabled = true;
    try {
      const r = await api('conta', 'resgatar_conquista', id ? { id } : {});
      if (typeof Som !== 'undefined') Som.tocar('premio');
      aviso(`Você ganhou ${r.moedas} moedas com as conquistas!`, 'ok');
      if (r.usuario) atualizarPerfil(r.usuario);
      desenharPerfil(r.perfil);
    } catch (e) { aviso(e.message); b.disabled = false; }
  };
  const b = $('#pf-resgatar');
  if (b) b.onclick = () => resgatar(b, '');
  el.querySelectorAll('[data-cq-pegar]').forEach((x) => (x.onclick = () => resgatar(x, x.dataset.cqPegar)));
}

// ---------- "Minha vitrine": o herói da tela Jogar, que também é o topo do perfil ----------
// Escolha por vaga [esquerda, centro, direita]; vaga livre = a carta do deck ativo (capa no centro, as mais fortes dos lados),
// sem repetir uma carta já escolhida. Mesma regra do servidor (pf_vitrine).
function vitrineTres(esc, padrao, todas) {
  const cartas = (esc && esc.cartas) || [null, null, null];
  const usadas = cartas.filter(Boolean);
  let sobra = (todas || []).filter((id) => id && !usadas.includes(id));
  return [0, 1, 2].map((i) => {
    let id = cartas[i];
    if (!id) {
      id = padrao[i] && !usadas.includes(padrao[i]) ? padrao[i] : sobra[0];
      usadas.push(id);
      sobra = sobra.filter((x) => x !== id);
    }
    return id || null;
  });
}

// Janela com 3 abas: Cartas (as 3 do leque), Fundo (arena) e Avatar (a bolinha do perfil, a mesma escolha da Loja).
async function janelaVitrine(depois, abaInicial) {
  let j, vis;
  try {
    [j, vis] = await Promise.all([api('conta', 'vitrine', { _get: {} }), api('loja', 'visuais', { _get: {} })]);
  } catch (e) { return aviso(e.message); }
  let aba = abaInicial || localStorage.getItem('aba_vitrine') || 'cartas';
  let arena = j.vitrine.escolha.arena || '';
  const vagas = [...j.vitrine.escolha.cartas];
  const avatar0 = vis.escolha.avatar || 'inicial';
  let avatar = avatar0;
  let vaga = Math.max(0, vagas.indexOf(null)); // a vaga que recebe a próxima carta clicada
  const ordem = ['divina', 'mitica', 'lendaria', 'epica', 'rara', 'incomum', 'comum'];
  const minhas = j.opcoes.cartas.filter((id) => S.cartas[id])
    .sort((x, y) => ordem.indexOf(S.cartas[x].raridade) - ordem.indexOf(S.cartas[y].raridade) || S.cartas[x].nome.localeCompare(S.cartas[y].nome));
  const meusAv = (vis.avatares || []).filter((a) => a.tenho);
  let busca = '';
  let fRar = '', fAnime = ''; // filtros da aba Cartas
  const animes = [...new Set(minhas.map((id) => S.cartas[id].titulo))].sort((x, y) => x.localeCompare(y));
  const arenaMini = (a) => (a ? `<div class="vis-arena partida-mini${semDesenho(a) ? ' sem-desenho' : ''}" data-arena="${esc(a.id)}" ${a.imagem ? `style="background-image:url('${esc(a.imagem)}')"` : semDesenho(a) ? `style="background:${fundoReserva(a, 'arena')}"` : ''}><span>${esc(a.icone)}</span></div>`
    : '<div class="vis-arena aleatoria"><span>🃏</span></div>');
  const avDe = (id) => (id === 'inicial' ? { tipo: 'inicial' } : id.startsWith('carta:') ? { tipo: 'carta', carta: id.slice(6) }
    : { tipo: 'item', ...((vis.avatares || []).find((a) => a.id === id) || {}) });
  const div = document.createElement('div');
  div.id = 'dkv-janela';
  div.className = 'vit-janela';
  document.body.appendChild(div);
  document.body.classList.add('sem-rolar');
  const fechar = () => { div.remove(); document.body.classList.remove('sem-rolar'); document.removeEventListener('keydown', esc_); };
  const esc_ = (e) => { if (e.key === 'Escape') fechar(); };
  document.addEventListener('keydown', esc_);
  const NOMES = ['Esquerda', 'Centro', 'Direita'];
  const ABAS = { cartas: '🃏 Cartas', fundo: '🏟️ Fundo', avatar: '🙂 Avatar' };
  const filtrar = (comFiltros) => minhas.filter((id) => {
    const c = S.cartas[id];
    if (busca && !`${c.nome} ${c.titulo} ${c.versao || ''}`.toLowerCase().includes(busca)) return false;
    return !comFiltros || ((!fRar || c.raridade === fRar) && (!fAnime || c.titulo === fAnime));
  });
  const buscaHTML = (ph) => `<input class="vit-busca" placeholder="🔍 ${ph}" value="${esc(busca)}">`;
  const corpo = () => {
    if (aba === 'fundo') {
      return `<p class="sub">O fundo do topo da tela Jogar e do seu perfil. Não muda a arena das partidas. <a class="bt-txt" href="#loja/arena" data-vit-fechar>Comprar mais na Loja</a></p>
      <div class="visuais-grade dkv-grade vit-arenas">
        <button class="vis-item dkv-op ${arena === '' ? 'usando' : ''}" data-vit-arena="">${arenaMini(null)}<b>A do deck</b><small>a arena do deck em uso</small>${arena === '' ? '<span class="ok">✓ Escolhida</span>' : ''}</button>
        ${j.opcoes.arenas.map((a) => `<button class="vis-item dkv-op ${a.id === arena ? 'usando' : ''}" data-vit-arena="${esc(a.id)}">${arenaMini(a)}<b>${esc(a.nome)}</b>${a.anime ? `<small>${esc(a.anime)}</small>` : ''}${a.id === arena ? '<span class="ok">✓ Escolhida</span>' : ''}</button>`).join('')}
      </div>`;
    }
    if (aba === 'avatar') {
      const f = filtrar();
      return `<p class="sub">A bolinha do seu perfil, que aparece no topo, no Ranking e nas partidas. É a mesma escolha de Loja › Avatares. <a class="bt-txt" href="#loja/avatar" data-vit-fechar>Comprar mais na Loja</a></p>
      <div class="vit-av-atual">${avatarHTML(avDe(avatar), S.usuario.nome, 'av-lg')}<span><small>Escolhido</small><b>${avatar === 'inicial' ? 'Iniciais do nome' : avatar.startsWith('carta:') ? esc(nomeCarta(avatar.slice(6))) : esc(avDe(avatar).nome || avatar)}</b></span></div>
      <h4>Seus avatares</h4>
      <div class="vit-avs">
        <button class="vit-av ${avatar === 'inicial' ? 'usando' : ''}" data-vit-av="inicial">${avatarHTML({ tipo: 'inicial' }, S.usuario.nome, 'av-md')}<small>Iniciais</small></button>
        ${meusAv.map((a) => `<button class="vit-av ${avatar === a.id ? 'usando' : ''}" data-vit-av="${esc(a.id)}" title="${esc(a.nome)}">${avatarHTML({ tipo: 'item', ...a }, a.nome, 'av-md')}<small>${esc(a.nome)}</small></button>`).join('')}
      </div>
      <h4>Ou a arte de uma carta sua</h4>
      ${buscaHTML('Procurar carta da sua coleção')}
      <div class="vit-avs">${f.slice(0, 120).map((id) => `<button class="vit-av ${avatar === 'carta:' + id ? 'usando' : ''}" data-vit-av="carta:${esc(id)}" title="${esc(nomeCarta(id))}">${avatarHTML({ tipo: 'carta', carta: id }, '', 'av-md')}<small>${esc(S.cartas[id].nome)}</small></button>`).join('') || '<p class="sub">Nenhuma carta com esse nome.</p>'}</div>
      ${f.length > 120 ? `<p class="sub">Mostrando 120 de ${f.length}. Procure pelo nome para achar as outras.</p>` : ''}`;
    }
    const f = filtrar(true);
    const rars = ['comum', 'incomum', 'rara', 'epica', 'lendaria', 'mitica', 'divina'].filter((r) => minhas.some((id) => S.cartas[id].raridade === r));
    return `<p class="sub">As 3 cartas em destaque no topo da tela Jogar e do seu perfil. Escolha qual lugar trocar (clique na vaga) e depois clique na carta nova. Vaga vazia = carta do deck.</p>
      <div class="vit-vagas">${vagas.map((id, i) => `<button class="vit-vaga ${i === vaga ? 'ativa' : ''}" data-vit-vaga="${i}" title="Trocar a carta da ${NOMES[i].toLowerCase()}">
        <small>${NOMES[i]}</small>${(id && S.cartas[id] ? capaCarta(S.cartas[id]) : '<div class="lb-carta vazia"><span>+</span></div>').replace(/ data-ampliar="[^"]*"/, '')}
        ${i === vaga ? '<b class="vit-trocando">▼ trocando esta</b>' : '<i class="sub">clique para trocar</i>'}
        ${id ? `<span class="bt-txt" role="button" data-vit-tirar="${i}">✕ tirar</span>` : '<i class="sub">do deck</i>'}</button>`).join('')}</div>
      <div class="vit-filtros">${buscaHTML('Procurar pelo nome')}
        <select class="vit-rar"><option value="">Todas as raridades</option>${rars.map((r) => `<option value="${r}" ${r === fRar ? 'selected' : ''}>${RARIDADE_NOME[r]}</option>`).join('')}</select>
        <select class="vit-anime"><option value="">Todos os animes</option>${animes.map((a) => `<option value="${esc(a)}" ${a === fAnime ? 'selected' : ''}>${esc(a)}</option>`).join('')}</select></div>
      <div class="vit-cartas">${f.slice(0, 120).map((id) => `<button class="vit-op r-${esc(S.cartas[id].raridade)} ${vagas.includes(id) ? 'usada' : ''}" data-vit-carta="${esc(id)}" title="${esc(nomeCarta(id))}">
        ${miniCarta(S.cartas[id])}<span>${esc(S.cartas[id].nome)}</span></button>`).join('') || '<p class="sub">Nenhuma carta com esse nome.</p>'}</div>
      ${f.length > 120 ? `<p class="sub">Mostrando 120 de ${f.length}. Use os filtros ou procure pelo nome para achar as outras.</p>` : ''}`;
  };
  const desenhar = () => {
    div.innerHTML = `<div class="dkv-caixa vit-caixa">
      <div class="dke-topo"><h3>🖼️ Minha vitrine</h3><button class="dke-x" data-vit-fechar title="Fechar">✕</button></div>
      <p class="sub">É o topo da tela Jogar e do seu perfil: quem abrir o seu perfil vê isto.</p>
      <div class="abas-visual vit-abas">${Object.entries(ABAS).map(([k, n]) => `<button data-vit-aba="${k}" class="${k === aba ? 'ativa' : ''}">${n}</button>`).join('')}</div>
      <div class="vit-corpo">${corpo()}</div>
      <div class="vit-rodape"><button data-vit-fechar>Cancelar</button><button class="principal" id="vit-salvar">💾 Salvar</button></div>
    </div>`;
    const bi = div.querySelector('.vit-busca');
    const sr = div.querySelector('.vit-rar'), sa = div.querySelector('.vit-anime');
    if (sr) sr.onchange = () => { fRar = sr.value; desenhar(); };
    if (sa) sa.onchange = () => { fAnime = sa.value; desenhar(); };
    if (bi) bi.oninput = () => { busca = bi.value.trim().toLowerCase(); const pos = bi.selectionStart; desenhar(); const n = div.querySelector('.vit-busca'); n.focus(); n.setSelectionRange(pos, pos); };
  };
  div.onclick = async (e) => {
    if (e.target === div || e.target.closest('[data-vit-fechar]')) return fechar();
    const ab = e.target.closest('[data-vit-aba]');
    if (ab) { aba = ab.dataset.vitAba; localStorage.setItem('aba_vitrine', aba); return desenhar(); }
    const t = e.target.closest('[data-vit-tirar]');
    if (t) { vagas[+t.dataset.vitTirar] = null; vaga = +t.dataset.vitTirar; return desenhar(); }
    const a = e.target.closest('[data-vit-arena]');
    if (a) { arena = a.dataset.vitArena; return desenhar(); }
    const av = e.target.closest('[data-vit-av]');
    if (av) { avatar = av.dataset.vitAv; return desenhar(); }
    const v = e.target.closest('[data-vit-vaga]');
    if (v) { vaga = +v.dataset.vitVaga; return desenhar(); }
    const c = e.target.closest('[data-vit-carta]');
    if (c) {
      const id = c.dataset.vitCarta;
      const ja = vagas.indexOf(id);
      if (ja >= 0) vagas[ja] = null; // a mesma carta muda de lugar
      vagas[vaga] = id;
      const livre = vagas.indexOf(null);
      if (livre >= 0) vaga = livre; // com tudo cheio, continua na vaga escolhida (troca sempre a mesma até clicar noutra)
      return desenhar();
    }
    const bs = e.target.closest('#vit-salvar');
    if (bs) {
      bs.disabled = true;
      try {
        await api('conta', 'salvar_vitrine', { arena, cartas: vagas });
        if (avatar !== avatar0) {
          const r = await api('loja', 'usar_visual', { tipo: 'avatar', id: avatar });
          if (r.usuario) atualizarPerfil(r.usuario);
        }
        fechar();
        aviso('Vitrine salva! É o que aparece no seu perfil.', 'ok');
        if (depois) depois();
      } catch (er) { aviso(er.message); bs.disabled = false; }
    }
  };
  desenhar();
}
