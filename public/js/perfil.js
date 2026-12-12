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
  tela.innerHTML = `<section class="perfil-tela">
    <div class="painel pf-topo">
      <div class="pf-avatar" ${p.proprio ? 'data-ir="loja/avatar" title="Trocar o avatar" style="cursor:pointer"' : ''}>${avatarHTML(p.avatar, p.nome, 'av-fill')}</div>
      <div class="pf-nome"><h2>${esc(p.nome)}</h2><small>Jogando desde ${dataBR(p.desde)}</small>
        <span class="pf-div div-${d.id}">${d.icone} ${esc(d.rotulo || d.nome)} · ${n.pontos} pts</span>
        <span class="pf-medalhas" title="Medalhas das conquistas">${Object.values(p.medalhas || {}).filter((m) => m.qtd).map((m) => `<i>${m.icone}<b>${m.qtd}</b></i>`).join('')}
          <small>🏅 ${p.conquistas_pontos || 0} pontos de conquista</small></span>
        ${p.amizade ? `<span class="pf-amizade">${{ nenhuma: '<button class="principal" id="pf-amigo">➕ Adicionar amigo</button>',
          amigo: '<span class="ok">🤝 Vocês são amigos</span>', enviado: '<span class="sub">⏳ Pedido de amizade enviado</span>',
          recebido: '<button class="principal" id="pf-amigo">✅ Aceitar pedido de amizade</button>' }[p.amizade]}</span>` : ''}</div>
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
