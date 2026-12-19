// ---------- Início (lobby estilo jogo) ----------
// Herói com a arena do jogador no fundo: jogador e divisão à esquerda, vitrine do deck ativo no meio e o
// botão JOGAR do modo escolhido à direita. Embaixo, os modos como botões de jogo. Do lado, a faixa "Hoje".
const MODOS_LOBBY = [
  { id: 'tutorial', icone: '🎓', nome: 'Tutorial', desc: 'Partida guiada', cor: 'ouro' },
  { id: 'online', icone: '⚔️', nome: 'Online', desc: 'Ranqueado ou casual', cor: 'azul' },
  { id: 'ia', icone: '🤖', nome: 'Batalha', desc: 'Contra a IA, valendo moedas', cor: 'rosa' },
  { id: 'treino', icone: '🏋️', nome: 'Treino', desc: 'Teste um deck, sem nada em jogo', cor: 'ciano' },
  { id: 'historia', icone: '📖', nome: 'História', desc: 'Desafios e chefes por anime', cor: 'roxo' },
  { id: 'sala', icone: '🤝', nome: 'Sala com amigo', desc: 'Amistoso com código', cor: 'verde' },
];
const TIPOS_ONLINE = {
  ranqueado: { nome: 'Ranqueado', desc: 'Vale pontos e divisão' },
  casual: { nome: 'Casual', desc: 'Só moedas e XP' },
};

function capaCarta(c, cls = '') {
  if (!c) return `<div class="lb-carta vazia ${cls}"><span>?</span></div>`;
  const v = c.visual || {};
  const fundo = c.imagem ? `background-image:url('${esc(c.mini || c.imagem)}')` : `background:linear-gradient(160deg,${esc(v.cor1 || '#333')},${esc(v.cor2 || '#555')})`;
  return `<div class="lb-carta r-${esc(c.raridade)} ${c.mestra ? 'capita' : ''} ${cls}" style="${fundo}" data-ampliar="${esc(c.id)}">
    ${c.imagem ? '' : `<span class="lb-emb">${esc(v.emblema || '★')}</span>`}
    ${c.mestra ? '<i class="lb-selo">MESTRE</i>' : ''}<b>${esc(c.nome)}</b></div>`;
}

function telaLobby() {
  const u = S.usuario;
  let modo = localStorage.getItem('modo_lobby') || (S.tutorialFeito ? 'online' : 'tutorial');
  if (!MODOS_LOBBY.some((m) => m.id === modo)) modo = 'online';
  tela.innerHTML = `
  <section class="lobby2">
    <div class="lb-hero partida-mini" id="lb-hero">
      <div class="lb-jogador">
        <button class="lb-avatar" data-ir="perfil" title="Ver perfil">${avatarHTML(u.avatar, u.nome, 'av-fill')}<i id="lb-div-ico">🥉</i></button>
        <div class="lb-nome"><h2>${esc(u.nome)}</h2><span class="lb-nivel" title="${u.nivel ? (u.nivel.max ? 'Nível máximo' : `${u.nivel.no_nivel}/${u.nivel.precisa} XP para o próximo nível`) : ''}">Nível ${u.nivel ? u.nivel.nivel : 1}${u.nivel && u.nivel.max ? ' <b class="lb-max">MÁX</b>' : ''}
          <i class="lb-xp"><span style="width:${u.nivel ? u.nivel.progresso : 0}%"></span></i></span><span class="lb-div" id="lb-div">…</span></div>
        <div class="lb-barra" title="Progresso até o próximo nível"><span id="lb-prog" style="width:0"></span></div>
        <small class="lb-prox" id="lb-prox"></small>
        <div class="lb-numeros"><span><b>${u.vitorias}</b>vitórias</span><span><b>${u.derrotas}</b>derrotas</span><span><b>${u.pontos}</b>pontos</span></div>
      </div>
      <div class="lb-vitrine">
        <div class="lb-leque" id="lb-leque"></div>
        <div class="lb-deck">
          <label>🃏 Deck <select id="lb-deck"></select></label>
          <button class="discreto" data-ir="deck" title="Montar e editar os decks">✏️</button>
        </div>
        <button class="lb-vit-bt" id="lb-vit-bt" title="Escolher a arena do fundo e as 3 cartas daqui. É o que aparece no seu perfil para os outros jogadores.">🖼️ Minha vitrine</button>
        <small id="lb-deck-info" class="lb-deck-info"></small>
      </div>
      <div class="lb-acao" id="lb-acao"></div>
    </div>
    <div class="lb-modos">${MODOS_LOBBY.map((m) => `
      <button class="lb-modo c-${m.cor}" data-modo="${m.id}">
        ${m.id === 'tutorial' && !S.tutorialFeito ? '<i class="lb-novo">NOVO</i>' : ''}
        <span class="lb-modo-ico">${m.icone}</span><b>${m.nome}</b><small>${m.desc}</small></button>`).join('')}
    </div>
    <aside class="lb-rail">
      <div id="lb-semanal" class="lb-semanal"></div>
      <h3>Hoje</h3>
      <div id="novidades" class="lb-novidades"><p class="sub">Carregando…</p></div>
      <div class="lb-atalhos">
        <button data-ir="colecao"><span>📚</span>Coleção</button><button data-ir="loja"><span>🛒</span>Loja</button>
        <button data-ir="mercado"><span>⚖️</span>Mercado</button><button data-ir="ranking"><span>🏆</span>Ranking</button>
        <button data-ir="passe"><span>🎟️</span>Passe</button><button data-ir="amigos"><span>🤝</span>Amigos</button>
      </div>
    </aside>
    <details class="painel regras lb-regras"><summary>Como se joga</summary>
      <p><button data-tutorial>🎓 Jogar o tutorial (partida guiada)</button></p>
      <ul>
        <li>Cada jogador usa o próprio deck de ${S.catalogo.tamanho_deck} cartas, embaralhado.</li>
        <li>Quem tem a vez escolhe um atributo da sua carta. As duas cartas são comparadas: o maior valor vence e leva as duas para o fim do seu monte.</li>
        <li>Quem vence a rodada escolhe o próximo atributo. No empate, as cartas ficam na mesa e vão para quem vencer a próxima.</li>
        <li>A carta <b>MESTRE</b> (uma por anime) vence qualquer carta, menos as do grupo A (código terminado em A). Duas cartas Mestre se enfrentam pelo atributo.</li>
        <li><b>Elementos:</b> quem tem vantagem ganha +${fmt(DADOS.bonus)}% no atributo. <span class="ciclo">${DADOS.lista_elementos.map((e) => `${e.icone} ${esc(e.nome)}`).join(' → ')} → ${DADOS.lista_elementos[0].icone}</span> (cada um vence o seguinte).</li>
        <li><b>Energia:</b> começa com 1 e todos ganham +1 a cada ${S.catalogo.energia_cada || 1} rodadas (máximo 5). Quem está apanhando recebe ajuda: perdeu ${S.catalogo.energia_sequencia || 2} rodadas seguidas, ganha +1 extra, e cada nova derrota seguida dá mais +1. Ao vencer uma rodada, volta ao normal.</li>
        <li><b>Golpe:</b> cada personagem tem o seu (ex.: Kamehameha, Rasengan, Sharingan), com custo de energia próprio. Só pode ser usado uma vez por partida e na sua vez. Tipos de golpe:
          ${Object.values(DADOS.efeitos).map((h) => `<br><b>${esc(h.nome)}</b>: ${esc(h.descricao)}`).join('')}</li>
        <li><b>6º atributo (energia):</b> cada anime chama a sua energia de um jeito: Chakra, Ki, Haki, Cosmo, Nen, Mana... É o mesmo atributo, então Chakra 62 enfrenta Ki 87 normalmente. Animes sem energia própria usam Aura.</li>
        <li><b>Visual:</b> na Loja você escolhe a arena (o fundo da partida) e o verso das suas cartas. É só aparência, não muda o jogo.</li>
        <li><b>Sinergia:</b> cartas do mesmo anime no deck se ajudam: ${sinergiaTexto(S.catalogo.sinergia, ', ')} em todos os atributos delas. Cartas do mesmo <b>grupo</b> (Akatsuki, Kage, Bando do Chapéu de Palha...) somam mais: ${sinergiaTexto(S.catalogo.sinergia_grupo, ', ')} por grupo, até +${S.catalogo.sinergia_teto || 5}% no total.</li>
        <li><b>Fusão:</b> 3 cartas iguais viram uma de 1★; 3 de 1★ viram uma de 2★, e assim até 5★ (Lendária, Mítica e Divina: de 2 em 2). Cada estrela dá +${fmt(S.catalogo.bonus_estrela)}% em todos os atributos. Evolua na Coleção, clicando na carta.</li>
        <li>Ganha quem ficar com todas as cartas, ou quem tiver mais cartas depois de ${S.catalogo.max_rodadas || 40} rodadas.</li>
      </ul>
    </details>
  </section>`;
  const escolher = (m) => {
    if (S.naFila && m !== 'online') sairFila();
    modo = m;
    localStorage.setItem('modo_lobby', m);
    tela.querySelectorAll('[data-modo]').forEach((b) => b.classList.toggle('ativo', b.dataset.modo === m));
    acaoLobby(m);
  };
  tela.querySelectorAll('[data-modo]').forEach((b) => (b.onclick = () => escolher(b.dataset.modo)));
  tela.querySelectorAll('[data-tutorial]').forEach((b) => (b.onclick = () => comecarTutorial(b)));
  escolher(modo);
  $('#lb-vit-bt').onclick = () => janelaVitrine(() => novidadesLobby().then((j) => j && lobbyDados(j)));
  novidadesLobby().then((j) => j && lobbyDados(j));
}

// Divisão, arena do fundo, deck ativo (vem junto com as novidades).
function lobbyDados(j) {
  const hero = $('#lb-hero');
  if (!hero) return;
  const d = j.divisao;
  if (d) {
    $('#lb-div').textContent = `${d.icone} ${d.rotulo}`;
    $('#lb-div').className = 'lb-div d-' + d.id;
    $('#lb-div-ico').textContent = d.icone;
    hero.querySelector('.lb-avatar').classList.add('d-' + d.id);
    $('#lb-prog').style.width = (d.progresso ?? 0) + '%';
    $('#lb-prox').textContent = d.proxima ? `Faltam ${d.proxima.faltam} pontos para ${d.proxima.nome}` : 'Divisão máxima!';
  }
  const a = j.arena;
  if (a) {
    hero.dataset.arena = a.id;
    if (a.imagem) hero.style.backgroundImage = `url("${a.imagem}")`;
  }
  S.vitrine = j.vitrine || null;
  S.lobbyDecks = j.decks;
  desenharDeckLobby(j.decks);
  if (localStorage.getItem('modo_lobby') === 'treino') acaoLobby('treino');
}

function desenharDeckLobby(dk) {
  if (!dk || !$('#lb-deck')) return;
  const ativo = dk.decks.find((d) => d.ativo) || dk.decks[0];
  $('#lb-deck').innerHTML = dk.decks.map((d) => `<option value="${d.slot}" ${d.ativo ? 'selected' : ''} ${d.valido ? '' : 'disabled'}>
    ${esc(d.nome)}${d.vazio ? ' (vazio)' : d.valido ? ` · força ${d.forca}` : ' (incompleto)'}</option>`).join('');
  // leque: a capa no meio e duas cartas fortes dos lados
  const ids = (ativo?.cartas || []).filter((id) => S.cartas[id]);
  const forca = (id) => S.atributos.reduce((s, a) => s + (S.cartas[id].valores?.[a.id] || 0), 0);
  const outras = ids.filter((id) => id !== ativo.capa).sort((x, y) => forca(y) - forca(x));
  const tres = vitrineTres(S.vitrine, [outras[0], ativo?.capa, outras[1]], [ativo?.capa, ...outras]).map((id) => (id ? S.cartas[id] : null));
  $('#lb-leque').innerHTML = tres.map((c, i) => capaCarta(c, ['esq', 'meio', 'dir'][i])).join('');
  $('#lb-deck-info').textContent = ativo ? `${ids.length} cartas · força ${ativo.forca}` : '';
  $('#lb-deck').onchange = async (e) => {
    try {
      const r = await api('colecao', 'ativar_deck', { slot: +e.target.value });
      S.lobbyDecks = r;
      desenharDeckLobby(r);
      aviso('Deck trocado!', 'ok');
    } catch (er) { aviso(er.message); desenharDeckLobby(dk); }
  };
}

// Lado direito do herói: o que muda conforme o modo escolhido.
function acaoLobby(modo) {
  const caixa = $('#lb-acao');
  if (!caixa) return;
  const rec = S.catalogo.recompensas || {};
  const m = MODOS_LOBBY.find((x) => x.id === modo);
  let corpo = '';
  const tipo = localStorage.getItem('tipo_online') === 'casual' ? 'casual' : 'ranqueado';
  if (modo === 'online') {
    const r = rec[tipo === 'casual' ? 'casual' : 'online'] || [0, 0];
    corpo = `<div class="lb-tipos">${Object.entries(TIPOS_ONLINE).map(([id, t]) => `<button data-tipo="${id}" class="${id === tipo ? 'ativo' : ''}" ${S.naFila ? 'disabled' : ''}>
        <b>${t.nome}</b><small>${t.desc}</small></button>`).join('')}</div>
      <ul class="lb-info"><li>🪙 +${r[0]} vitória · +${r[1]} derrota · ✨ XP</li>
      <li>${tipo === 'casual' ? '🎮 Não mexe nos seus pontos' : '🏆 Vale pontos no ranqueado'}</li><li>⏱ ${S.catalogo.seg_por_jogada || 25}s por jogada</li></ul>`;
  } else if (modo === 'treino') {
    const dk = S.lobbyDecks;
    const qtd = {};
    S.catalogo.cartas.forEach((c) => (qtd[c.titulo] = (qtd[c.titulo] || 0) + 1));
    const animes = Object.keys(qtd).filter((a) => qtd[a] >= 6).sort((a, b) => a.localeCompare(b)); // só animes com cartas para um deck temático
    const animeSel = localStorage.getItem('treino_anime') || animes[0];
    const nivel = localStorage.getItem('nivel_treino') || 'normal';
    corpo = `<p class="lb-txt">Seu deck contra o deck temático de um anime. Não vale moedas, XP nem pontos.</p>
      <label class="lb-campo">Seu deck <select id="tr-deck">${dk ? dk.decks.filter((d) => d.valido).map((d) => `<option value="${d.slot}" ${d.ativo ? 'selected' : ''}>${esc(d.nome)} · força ${d.forca}</option>`).join('') : ''}</select></label>
      <label class="lb-campo">Contra <select id="tr-anime">${animes.map((a) => `<option value="${esc(a)}" ${a === animeSel ? 'selected' : ''}>${esc(a)} (${qtd[a]} cartas)</option>`).join('')}</select></label>
      <div class="lb-niveis">${NIVEIS_IA.map((n) => `<button data-nivel-tr="${n.id}" class="${n.id === nivel ? 'ativo' : ''}"><b>${n.nome}</b></button>`).join('')}</div>`;
  } else if (modo === 'ia') {
    const nivel = localStorage.getItem('nivel_ia') || 'normal';
    corpo = `<div class="lb-niveis">${NIVEIS_IA.map((n) => `<button data-nivel="${n.id}" class="${n.id === nivel ? 'ativo' : ''}" title="${esc(n.desc)}">
      <b>${n.nome}</b><small>🪙 +${(rec['ia_' + n.id] || [0, 0])[0]}</small></button>`).join('')}</div>
      <p class="lb-nivel-desc" id="lb-nivel-desc">${esc(NIVEIS_IA.find((n) => n.id === nivel)?.desc || '')}</p>`;
  } else if (modo === 'sala') {
    corpo = `<p class="lb-txt">Crie uma sala e mande o código para um amigo, ou entre na dele. Sem prêmio.</p>
      <form id="f-sala" class="lb-sala"><input name="codigo" placeholder="CÓDIGO" maxlength="6" required><button>Entrar</button></form>
      <div id="lb-amigos" class="lb-amigos"></div>`;
  } else if (modo === 'historia') {
    corpo = '<p class="lb-txt">Um caminho por anime: 3 desafios e o chefe, a carta Mestre do anime. A 1ª vitória em cada fase paga moedas extras, e o chefe dá uma carta nova.</p>';
  } else if (modo === 'tutorial') {
    corpo = `<p class="lb-txt">Primeiro uma explicação rápida em páginas (a carta, a rodada, energia, golpes, a carta Mestre e os bônus), depois uma partida curta com o treinador, que mostra cada passo.${S.tutorialFeito ? '' : ` Na primeira vitória, <b>🪙 ${S.catalogo.premio_tutorial || 200} moedas</b>.`}</p>
      <p class="lb-txt"><a class="bt-txt" href="#guia">📘 Ler o Guia do jogo</a> com todas as regras.</p>`;
  }
  const rotulo = { online: '⚔ JOGAR', ia: '▶ JOGAR', treino: '▶ TREINAR', sala: '＋ CRIAR SALA', historia: '▶ VER', tutorial: '▶ COMEÇAR' }[modo];
  caixa.innerHTML = `<div class="lb-modo-tit"><span>${m.icone}</span><div><small>Modo</small><h3>${m.nome}</h3></div></div>
    ${corpo}
    <button id="jogar" class="lb-jogar c-${m.cor}">${S.naFila ? '✖ CANCELAR' : rotulo}</button>
    <div id="fila-status" class="lb-fila"></div>`;
  caixa.querySelectorAll('[data-tipo]').forEach((b) => (b.onclick = () => { localStorage.setItem('tipo_online', b.dataset.tipo); acaoLobby('online'); }));
  caixa.querySelectorAll('[data-nivel-tr]').forEach((b) => (b.onclick = () => {
    localStorage.setItem('nivel_treino', b.dataset.nivelTr);
    caixa.querySelectorAll('[data-nivel-tr]').forEach((x) => x.classList.toggle('ativo', x === b));
  }));
  const ta = $('#tr-anime');
  if (ta) ta.onchange = () => localStorage.setItem('treino_anime', ta.value);
  caixa.querySelectorAll('[data-nivel]').forEach((b) => (b.onclick = () => {
    localStorage.setItem('nivel_ia', b.dataset.nivel);
    caixa.querySelectorAll('[data-nivel]').forEach((x) => x.classList.toggle('ativo', x === b));
    $('#lb-nivel-desc').textContent = NIVEIS_IA.find((n) => n.id === b.dataset.nivel)?.desc || '';
  }));
  const jogar = $('#jogar');
  jogar.dataset.rotulo = rotulo;
  jogar.onclick = async () => {
    if (modo === 'online') return S.naFila ? sairFila() : entrarFila(tipo);
    if (modo === 'historia') return (location.hash = '#historia');
    if (modo === 'tutorial') return comecarTutorial(jogar);
    jogar.disabled = true;
    try {
      const j = modo === 'ia' ? await api('partida', 'nova_ia', { nivel: localStorage.getItem('nivel_ia') || 'normal' })
        : modo === 'treino' ? await api('partida', 'nova_treino', { slot: +($('#tr-deck')?.value || 0), anime: $('#tr-anime').value, nivel: localStorage.getItem('nivel_treino') || 'normal' })
        : await api('online', 'criar_sala', {});
      location.hash = '#partida/' + j.partida.id;
    } catch (e) { aviso(e.message); jogar.disabled = false; }
  };
  if (modo === 'sala') lobbyAmigos();
  const fs = $('#f-sala');
  if (fs) fs.onsubmit = async (ev) => {
    ev.preventDefault();
    try {
      const j = await api('online', 'entrar_sala', { codigo: new FormData(ev.target).get('codigo') });
      location.hash = '#partida/' + j.partida.id;
    } catch (e) { aviso(e.message); }
  };
}

async function entrarFila(tipo = 'ranqueado') {
  try {
    const j = await api('online', 'entrar_fila', { tipo });
    S.naFila = true;
    if ($('#jogar')) $('#jogar').textContent = '✖ CANCELAR';
    document.querySelectorAll('[data-tipo]').forEach((b) => (b.disabled = true));
    acompanharFila(j);
  } catch (e) { aviso(e.message); }
}

async function sairFila() {
  S.naFila = false;
  pararTimer();
  await api('online', 'sair_fila', {}).catch(() => {});
  if ($('#jogar')) {
    $('#jogar').textContent = $('#jogar').dataset.rotulo || '⚔ JOGAR';
    $('#fila-status').textContent = '';
    document.querySelectorAll('[data-tipo]').forEach((b) => (b.disabled = false));
  }
}

function acompanharFila(j) {
  if (j.partida) {
    S.naFila = false;
    location.hash = '#partida/' + j.partida;
    return;
  }
  if (!j.na_fila || !$('#fila-status')) {
    S.naFila = false;
    return;
  }
  $('#fila-status').innerHTML = `<span class="lb-radar"></span> Procurando adversário… <b>${j.espera || 0}s</b>`;
  S.timer = setTimeout(async () => {
    try { acompanharFila(await api('online', 'status_fila', { _get: {} })); } catch (e) { S.timer = setTimeout(() => acompanharFila(j), 2000); }
  }, 1500);
}

// ---------- Faixa "Hoje": ir para a tela, resgatar aqui mesmo, ver evento ----------
function irPara(alvo) {
  if (alvo !== 'conquistas') { location.hash = '#' + alvo; return; }
  location.hash = '#perfil';
  let n = 0;
  const rolar = () => { const el = document.querySelector('.pf-conq'); if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' }); else if (n++ < 30) setTimeout(rolar, 100); };
  setTimeout(rolar, 100);
}

function janelaLobby(html, cls = '') {
  document.querySelectorAll('#ampliada').forEach((x) => x.remove());
  const div = document.createElement('div');
  div.id = 'ampliada';
  div.innerHTML = `<div class="amp-caixa lb-janela ${cls}"><button class="lb-fechar" title="Fechar">✕</button><div class="lb-janela-corpo">${html}</div></div>`;
  document.body.appendChild(div);
  const fechar = () => { div.remove(); novidadesLobby(); };
  div.onclick = (e) => { if (e.target === div || e.target.closest('.lb-fechar') || e.target.closest('[data-fechar]')) fechar(); };
  return div;
}

function verEvento(e) {
  if (!e) return;
  janelaLobby(`<h2>🎉 ${esc(e.nome)}</h2>
    <p class="lb-ev-valor">${e.tipo === 'moedas' ? `+${e.valor}% de moedas em todas as partidas que dão prêmio` : `${e.valor}% de desconto nos pacotes da Loja`}</p>
    ${e.descricao ? `<p>${esc(e.descricao)}</p>` : ''}<p class="sub">Vale até ${dataBR(e.fim)}.</p>
    <div class="lb-janela-bts">${e.tipo === 'moedas' ? '<button class="principal" data-fechar>Bora jogar!</button>' : '<button class="principal" data-ir="loja" data-fechar>Ir para a Loja</button>'}</div>`);
}

// Lista do que dá para coletar (missões do dia, especiais ou conquistas), cada um com o seu botão.
async function abrirResgate(tipo) {
  const div = janelaLobby('<p class="sub">Carregando…</p>', 'lb-resgate');
  const corpo = div.querySelector('.lb-janela-corpo');
  const desenhar = async () => {
    let itens = [];
    if (tipo === 'missoes') {
      const j = await api('extras', 'missoes', { _get: {} });
      const pr = (m) => m.progresso >= m.meta && !m.resgatada;
      const RAR = { rara: 'Rara', epica: 'Épica', lendaria: 'Lendária', mitica: 'Mítica' };
      itens = [...(j.diarias || []), ...(j.semanais || [])].filter(pr)
        .map((d) => ({ ico: d.bau ? '🎁' : d.idx >= 10 ? '🗓️' : '📅', nome: d.texto, sub: d.bau ? (d.idx >= 10 ? 'Baú da semana' : 'Baú do dia') : d.idx >= 10 ? 'Missão da semana' : 'Missão do dia',
          moedas: d.premio, chave: { tipo: 'd', id: d.idx } }))
        .concat((j.nivel || []).filter((m) => m.liberada && pr(m))
          .map((m) => ({ ico: '⭐', nome: m.texto, sub: `Missão de nível ${m.nivel}${m.carta_raridade ? ` · + carta ${RAR[m.carta_raridade]}` : ''}${m.avatar ? ` · + avatar ${m.avatar.nome}` : ''}`, moedas: m.premio, chave: { tipo: 'n', id: m.id } })))
        .concat((j.missoes || []).filter(pr)
          .map((m) => ({ ico: '✨', nome: m.titulo, sub: m.premio_carta ? `+ ${nomeCarta(m.premio_carta)}` : 'Missão especial', moedas: m.premio_moedas, chave: { tipo: 'm', id: m.id } })));
      itens.forEach((i) => (i.acao = async () => { const r = await coletarMissoes([i.chave]); return { moedas: r.moedas }; }));
      itens.sort((a, b) => (a.ico === '🎁') - (b.ico === '🎁'));
    } else {
      const p = (await api('conta', 'perfil', { _get: {} })).perfil;
      itens = p.conquistas.filter((c) => c.para_resgatar).map((c) => {
        const lv = c.niveis.filter((l) => l.alcancado && !l.resgatado);
        return { ico: c.icone, nome: c.nome, sub: `${lv.length} nível(is): ${lv.map((l) => l.rotulo || l.meta.toLocaleString('pt-BR')).join(', ')}`,
          moedas: lv.reduce((s, l) => s + l.moedas, 0), acao: () => api('conta', 'resgatar_conquista', { id: c.id }) };
      });
    }
    const total = itens.reduce((s, i) => s + (i.moedas || 0), 0);
    corpo.innerHTML = `<h2>${tipo === 'missoes' ? '🎯 Prêmios das missões' : '🏅 Prêmios das conquistas'}</h2>
      ${itens.length ? `<div class="lb-premios">${itens.map((i, k) => `<div class="lb-premio"><span class="lb-premio-ico">${i.ico}</span>
          <div><b>${esc(i.nome)}</b><small>${esc(i.sub)}</small></div><span class="lb-premio-moedas">🪙 ${i.moedas || 0}</span>
          <button class="lb-bt-forte" data-coletar="${k}">Coletar</button></div>`).join('')}</div>
        <div class="lb-janela-bts"><button class="principal" id="lb-coletar-tudo">Coletar tudo · 🪙 ${total}</button>
          <button data-ir="${tipo === 'missoes' ? 'missoes' : 'perfil'}" data-fechar>Ir para ${tipo === 'missoes' ? 'Missões' : 'Conquistas'}</button></div>`
      : `<p class="sub">Tudo coletado! ✅</p><div class="lb-janela-bts"><button class="principal" data-fechar>Fechar</button></div>`}`;
    const coletar = async (lista, botao) => {
      if (botao) botao.disabled = true;
      let ganho = 0;
      try {
        for (const i of lista) {
          const r = await i.acao();
          ganho += r.moedas ?? r.premio?.moedas ?? i.moedas ?? 0;
          if (r.usuario) atualizarPerfil(r.usuario);
        }
        aviso(`+${ganho} moedas!`, 'ok');
      } catch (e) { aviso(e.message); }
      api('conta', 'eu', { _get: {} }).then((r) => r.usuario && atualizarPerfil(r.usuario)).catch(() => {});
      desenhar();
    };
    corpo.querySelectorAll('[data-coletar]').forEach((b) => (b.onclick = () => coletar([itens[+b.dataset.coletar]], b)));
    const tudo = corpo.querySelector('#lb-coletar-tudo');
    if (tudo) tudo.onclick = () => coletar(itens, tudo);
  };
  try { await desenhar(); } catch (e) { corpo.innerHTML = `<p>${esc(e.message)}</p>`; }
}

// Modo Sala: amigos online com botão de convite direto.
async function lobbyAmigos() {
  const l = $('#lb-amigos');
  if (!l) return;
  try {
    const j = await api('amigos', 'lista', { _get: {} });
    if (!$('#lb-amigos')) return;
    const on = j.amigos.filter((a) => a.situacao === 'online');
    l.innerHTML = `<small>${on.length ? 'Amigos online, convite direto:' : j.amigos.length ? 'Nenhum amigo online agora.' : 'Adicione amigos na aba <a class="bt-txt" href="#amigos">Amigos</a> para convidar direto.'}</small>
      ${on.map((a) => `<button class="am-mini" data-cv-amigo="${a.id}">🟢 ${esc(a.nome)}</button>`).join('')}`;
    l.querySelectorAll('[data-cv-amigo]').forEach((b) => (b.onclick = async () => {
      b.disabled = true;
      try { await convidarAmigo(+b.dataset.cvAmigo); } catch (e) { aviso(e.message); b.disabled = false; }
    }));
  } catch (e) { /* sem amigos: fica vazio */ }
}
