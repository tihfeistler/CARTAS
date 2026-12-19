// Replay: rever uma partida que acabou, rodada a rodada (#replay/<id>).
// Abre pelo Perfil (Últimas partidas), pelo fim da partida e pelo Ranking (Partidas do topo).
// Os dados vêm de api/partida.php?acao=replay (lib/replay.php). Quem jogou fica sempre à esquerda.

const RP = { dados: null, i: -1, tocando: false, vel: 1, timer: null };
const RP_PASSO = 2600; // ms por rodada na velocidade 1x

async function telaReplay(id) {
  rpParar();
  tela.innerHTML = '<section class="replay"><p class="sub">Carregando o replay…</p></section>';
  let r;
  try {
    r = (await api('partida', 'replay', { _get: { id } })).replay;
  } catch (e) {
    tela.innerHTML = `<section class="replay"><div class="painel"><h2>▶ Replay</h2><p>${esc(e.message)}</p>
      <button class="principal" data-ir="perfil">Voltar ao perfil</button></div></section>`;
    tela.querySelectorAll('[data-ir]').forEach((b) => (b.onclick = () => (location.hash = '#' + b.dataset.ir)));
    return;
  }
  RP.dados = r;
  RP.i = -1;
  const [a, b] = r.jogadores;
  const lado = (j, cls) => `<div class="rp-jog ${cls}">${avatarHTML(j.avatar, j.nome, 'av-md')}
    <div><b>${esc(j.nome)}</b>${j.divisao ? `<small>${esc(j.divisao)}${j.pontos != null ? ` · ${j.pontos} pts` : ''}</small>` : ''}</div></div>`;
  const venc = r.fim.vencedor;
  const resTxt = venc === 0 ? 'Empate' : r.meu ? (venc === 1 ? 'Você venceu' : 'Você perdeu') : `${esc(r.jogadores[venc - 1].nome)} venceu`;
  tela.innerHTML = `<section class="replay">
    <div class="painel rp-topo">
      <div class="rp-titulo"><h2>▶ Replay</h2><small>${esc(r.modo)} · ${dataBR(r.quando)} · ${r.rodadas.length} rodadas</small></div>
      <div class="rp-final ${venc === 0 ? 'empate' : !r.meu ? 'neutro' : venc === 1 ? 'vitoria' : 'derrota'}"><b>${resTxt}</b><small>${esc(MOTIVOS[r.fim.motivo] || '')}</small></div>
      <button class="discreto" id="rp-voltar">← Voltar</button>
    </div>
    <div class="rp-mesa partida-mini" ${r.arena ? `data-arena="${esc(r.arena.id)}"` : ''} ${r.arena && r.arena.imagem ? `style="background-image:linear-gradient(#12091f88,#12091fcc),url('${esc(r.arena.imagem)}')"` : ''}>
      <div class="rp-placar">
        ${lado(a, 'esq')}
        <div class="rp-num esq"><b id="rp-n0">${r.decks[0].length}</b><small>cartas</small><span>🏆 <b id="rp-v0">0</b></span></div>
        <div class="rp-rodada" id="rp-rodada">Início</div>
        <div class="rp-num dir"><b id="rp-n1">${r.decks[1].length}</b><small>cartas</small><span>🏆 <b id="rp-v1">0</b></span></div>
        ${lado(b, 'dir')}
      </div>
      <div class="rp-jogo">
        <div class="rp-carta" id="rp-c0"></div>
        <div class="rp-centro" id="rp-msg"></div>
        <div class="rp-carta" id="rp-c1"></div>
      </div>
    </div>
    <div class="painel rp-controles">
      <button id="rp-ini" title="Início (Home)">⏮</button>
      <button id="rp-ant" title="Rodada anterior (←)">◀</button>
      <button id="rp-play" class="principal" title="Tocar / pausar (espaço)">▶ Assistir</button>
      <button id="rp-prox" title="Próxima rodada (→)">▶▶</button>
      <button id="rp-fim" title="Fim (End)">⏭</button>
      <span class="rp-vel">${[1, 2, 4].map((v) => `<button data-vel="${v}" class="${v === RP.vel ? 'ativa' : ''}">${v}×</button>`).join('')}</span>
      <div class="rp-linha" id="rp-linha" title="Clique numa rodada para ir até ela">
        ${r.rodadas.map((x, i) => `<button data-i="${i}" class="v${x.vencedor}" title="Rodada ${x.n}: ${rpNomeAtr(x.atributo)} · ${x.vencedor === 0 ? 'empate' : esc(r.jogadores[x.vencedor - 1].nome)}"></button>`).join('')}
      </div>
    </div>
    ${r.completo ? '' : '<p class="sub rp-aviso">Partida jogada antes do replay existir: os valores aparecem sem os bônus (elemento, sinergia, golpes).</p>'}
    <div class="painel rp-decks"><h3>Decks</h3>
      ${r.decks.map((d, l) => `<div><h4>${esc(r.jogadores[l].nome)}</h4><div class="grade rp-grade">${d.filter((id) => S.cartas[id]).map((id) => cartaHTML(S.cartas[id], { pequena: true, estrelas: (r.estrelas[l] || {})[id] || 0 })).join('')}</div></div>`).join('')}
    </div>
  </section>`;
  $('#rp-voltar').onclick = () => (history.length > 1 ? history.back() : (location.hash = '#perfil'));
  $('#rp-ini').onclick = () => { rpParar(); rpIr(-1); };
  $('#rp-ant').onclick = () => { rpParar(); rpIr(RP.i - 1); };
  $('#rp-prox').onclick = () => { rpParar(); rpIr(RP.i + 1); };
  $('#rp-fim').onclick = () => { rpParar(); rpIr(r.rodadas.length); };
  $('#rp-play').onclick = () => (RP.tocando ? rpParar() : rpTocar());
  tela.querySelectorAll('[data-vel]').forEach((b) => (b.onclick = () => {
    RP.vel = +b.dataset.vel;
    tela.querySelectorAll('[data-vel]').forEach((x) => x.classList.toggle('ativa', x === b));
    if (RP.tocando) { rpParar(); rpTocar(); }
  }));
  $('#rp-linha').onclick = (e) => { const b = e.target.closest('[data-i]'); if (b) { rpParar(); rpIr(+b.dataset.i); } };
  rpIr(-1);
}

function rpNomeAtr(id) {
  const a = (S.atributos || []).find((x) => x.id === id);
  return esc(a ? a.nome : id);
}

// Mostra a rodada i (-1 = antes da 1ª, n = placar final).
function rpIr(i) {
  const r = RP.dados;
  if (!r || !$('#rp-msg')) return rpParar();
  const n = r.rodadas.length;
  i = Math.max(-1, Math.min(n, i));
  RP.i = i;
  tela.querySelectorAll('#rp-linha [data-i]').forEach((b) => b.classList.toggle('atual', +b.dataset.i === i));
  const verso = (l) => versoHTML('', r.jogadores[l].verso);
  if (i === -1 || i === n) {
    const u = i === n ? r.rodadas[n - 1] : null;
    $('#rp-n0').textContent = u ? u.montes[0] : r.decks[0].length;
    $('#rp-n1').textContent = u ? u.montes[1] : r.decks[1].length;
    $('#rp-v0').textContent = u ? u.placar[0] : 0;
    $('#rp-v1').textContent = u ? u.placar[1] : 0;
    $('#rp-c0').innerHTML = verso(0);
    $('#rp-c1').innerHTML = verso(1);
    $('#rp-rodada').textContent = i === n ? 'Fim' : 'Início';
    const v = r.fim.vencedor;
    $('#rp-msg').innerHTML = i === -1
      ? `<div class="rp-intro">${esc(r.jogadores[0].nome)} <i>×</i> ${esc(r.jogadores[1].nome)}</div><p class="sub">Aperte ▶ para assistir ou escolha uma rodada na linha abaixo.</p>`
      : `<div class="res grande ${v === 0 ? 'empate' : !r.meu ? 'neutro' : v === 1 ? 'vitoria' : 'derrota'}">${v === 0 ? 'Empate' : `${esc(r.jogadores[v - 1].nome)} venceu!`}</div>
         <p>${esc(MOTIVOS[r.fim.motivo] || '')}</p><p class="sub">Rodadas vencidas: ${u.placar[0]} × ${u.placar[1]}</p>
         <button id="rp-denovo">↺ Ver de novo</button>`;
    const dn = $('#rp-denovo');
    if (dn) dn.onclick = () => { rpIr(-1); rpTocar(); };
    if (i === n) rpParar();
    return;
  }
  const u = r.rodadas[i];
  $('#rp-rodada').textContent = `Rodada ${u.n} de ${n}`;
  $('#rp-n0').textContent = u.montes[0];
  $('#rp-n1').textContent = u.montes[1];
  $('#rp-v0').textContent = u.placar[0];
  $('#rp-v1').textContent = u.placar[1];
  const res = (l) => (u.vencedor === 0 ? 'empate' : u.vencedor === l + 1 ? 'vitoria' : 'derrota');
  const usados = (l) => u.golpes.filter((g) => g.lado === l + 1).map((g) => g.nome);
  [0, 1].forEach((l) => {
    const c = S.cartas[u.cartas[l]];
    const el = $('#rp-c' + l);
    if (!c) { el.innerHTML = verso(l); return; }
    const gs = usados(l);
    el.innerHTML = `<div class="virar">${cartaHTML(c, { atributos: S.atributos, destaque: u.motivo === 'mestra' || u.motivo === 'grupo_a' ? null : u.atributo, efetivo: u.valores ? u.valores[l] : null,
      resultado: res(l), estrelas: (r.estrelas[l] || {})[c.id] || 0, semHab: !gs.length })}</div>
      ${gs.map((g) => `<div class="rp-golpe">⚡ ${esc(g)}</div>`).join('')}`;
  });
  const nome = (l) => esc(r.jogadores[l].nome);
  const c0 = S.cartas[u.cartas[0]], c1 = S.cartas[u.cartas[1]];
  const escolhido = u.escolheu ? u.escolheu - 1 : 0;
  const mestreDecidiu = u.motivo === 'mestra' || u.motivo === 'grupo_a'; // nenhum atributo contou
  const mestre = mestreDecidiu && S.cartas[u.cartas[escolhido]] && S.cartas[u.cartas[escolhido]].mestra;
  const ef = [];
  if (u.motivo === 'mestra') ef.push('A carta Mestre vence!');
  if (u.motivo === 'grupo_a') ef.push('Carta do grupo A derruba a carta Mestre!');
  const elNome = (c) => (c && DADOS.elementos[c.elemento] || {}).nome;
  [0, 1].forEach((l) => {
    const bn = mestreDecidiu ? [] : u.bonus[l] || [], x = mestreDecidiu ? {} : u.extras[l] || {};
    if (bn.includes('elemento')) ef.push(`${elNome(l ? c1 : c0)} vence ${elNome(l ? c0 : c1)}: +${fmt(DADOS.bonus || 1.5)}% para ${nome(l)}`);
    if (bn.includes('elemento_anulado')) ef.push('Foco anulou a vantagem de elemento');
    if (x.sinergia) ef.push(`Sinergia: +${x.sinergia}% para ${nome(l)}`);
    if (x.estrelas) ef.push(`Estrelas: +${x.estrelas}% para ${nome(l)}`);
    if (x.regra) ef.push(`📜 Regra da fase: +${x.regra}% para ${nome(l)}`);
    if (x.casa) ef.push(`🏠 Regra da fase: +${x.casa}% para ${nome(l)}`);
    usados(l).forEach((g) => ef.push(`${nome(l)} usou ${esc(g)}`));
  });
  if (u.escudo) ef.push('O Escudo salvou a carta!');
  if (u.valores && u.atributo === 'espirito' && c0 && c1) {
    const a = S.atributos.find((x) => x.id === 'espirito');
    if (a) ef.unshift(`${esc(nomeAtr(c0, a).nome)} ${fmt(u.valores[0])} × ${esc(nomeAtr(c1, a).nome)} ${fmt(u.valores[1])}`);
  }
  const quem = u.escolheu ? nome(escolhido) : '';
  const texto = u.vencedor === 0 ? 'Empate! As cartas ficam na mesa.' : `${nome(u.vencedor - 1)} venceu a rodada`;
  $('#rp-msg').innerHTML = `${mestre ? `👑 ${quem} jogou a carta Mestre!` : mestreDecidiu ? `👑 A carta de ${nome(1 - escolhido)} é Mestre!` : `${quem} escolheu <b>${rpNomeAtr(u.atributo)}</b>`}
    ${u.valores && !mestreDecidiu ? `<div class="rp-valores"><span class="${res(0)}">${fmt(u.valores[0])}</span> × <span class="${res(1)}">${fmt(u.valores[1])}</span></div>` : ''}
    <div class="res ${u.vencedor === 0 ? 'empate' : !r.meu ? 'neutro' : u.vencedor === 1 ? 'vitoria' : 'derrota'}">${texto}</div>
    ${ef.length ? `<div class="efeitos">${ef.join('<br>')}</div>` : ''}
    ${u.mesa ? `<p class="sub">${u.mesa} carta${u.mesa > 1 ? 's' : ''} na mesa</p>` : ''}`;
  if (RP.tocando && !semAnimacao()) {
    setTimeout(() => {
      [0, 1].forEach((l) => {
        const c = $(`#rp-c${l} .carta`);
        if (c) c.classList.add(res(l) === 'vitoria' ? 'venceu-fx' : res(l) === 'derrota' ? 'perdeu-fx' : 'empate-fx');
      });
    }, 500);
    if (typeof Som !== 'undefined') Som.tocar('virar');
  }
}

function rpTocar() {
  const r = RP.dados;
  if (!r) return;
  if (RP.i >= r.rodadas.length) RP.i = -1;
  RP.tocando = true;
  const b = $('#rp-play');
  if (b) b.textContent = '⏸ Pausar';
  const passo = () => {
    if (!RP.tocando || !$('#rp-msg')) return rpParar();
    rpIr(RP.i + 1);
    if (RP.i < r.rodadas.length) RP.timer = setTimeout(passo, RP_PASSO / RP.vel);
  };
  passo();
}

function rpParar() {
  RP.tocando = false;
  clearTimeout(RP.timer);
  const b = document.getElementById('rp-play');
  if (b) b.textContent = '▶ Assistir';
}

document.addEventListener('keydown', (e) => {
  if (!document.getElementById('rp-msg') || /input|select|textarea/i.test((e.target.tagName || ''))) return;
  const n = RP.dados ? RP.dados.rodadas.length : 0;
  const mapa = { ArrowLeft: RP.i - 1, ArrowRight: RP.i + 1, Home: -1, End: n };
  if (e.key in mapa) { e.preventDefault(); rpParar(); rpIr(mapa[e.key]); }
  else if (e.key === ' ') { e.preventDefault(); RP.tocando ? rpParar() : rpTocar(); }
});
window.addEventListener('hashchange', () => { if (!location.hash.startsWith('#replay')) rpParar(); });

// Painel "Partidas do topo" no Ranking: ranqueadas recentes do Grão-Mestre e dos primeiros do ranking.
async function painelReplaysTopo(el) {
  if (!el) return;
  let j;
  try {
    j = await api('partida', 'replays_topo', { _get: {} });
  } catch (e) { el.innerHTML = `<h3>▶ Partidas do topo</h3><p class="sub">${esc(e.message)}</p>`; return; }
  el.innerHTML = `<h3>▶ Partidas do topo</h3>
    <p class="sub">Assista às partidas ranqueadas dos últimos ${j.dias} dias de quem é Grão-Mestre (${j.min_topo}+ pontos) ou está entre os ${j.top} primeiros do ranking.</p>
    ${j.partidas.length ? `<table class="ranking rp-topo-lista"><tr><th>Quando</th><th>Partida</th><th>Rodadas vencidas</th><th></th></tr>
    ${j.partidas.map((p) => `<tr><td>${dataBR(p.quando)}</td>
      <td class="rp-vs">${p.jogadores.map((x, l) => `<span class="${p.vencedor === l + 1 ? 'venc' : ''}">${avatarHTML(x.avatar, x.nome, 'av-sm')}${esc(x.nome)}${x.divisao ? ` <small>${esc(x.divisao)}</small>` : ''}${p.vencedor === l + 1 ? ' 🏆' : ''}</span>`).join('<i>×</i>')}</td>
      <td>${p.placar[0]} × ${p.placar[1]}${p.motivo && p.motivo !== 'cartas' && p.motivo !== 'rodadas' ? ` <small class="sub">(${esc(MOTIVOS[p.motivo] || p.motivo)})</small>` : ''}</td><td><a class="botao" href="#replay/${p.id}">▶ Assistir</a></td></tr>`).join('')}</table>`
    : '<p class="sub">Ainda não há partidas do topo nesse período.</p>'}`;
}
