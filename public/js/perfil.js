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
    <div class="painel pf-conq"><div class="pf-conq-topo"><h3>🏅 Conquistas <small>${p.conquistas_feitas} de ${p.conquistas_total}</small></h3>
      ${p.proprio && p.conquistas.some((c) => c.para_resgatar) ? `<button class="principal" id="pf-resgatar">Resgatar ${p.conquistas.reduce((s, c) => s + c.niveis.filter((l) => l.alcancado && !l.resgatado).reduce((a, l) => a + l.moedas, 0), 0)} moedas</button>` : ''}</div>
      <div class="pf-conq-grade">${p.conquistas.map((c) => {
        const prox = c.proxima;
        const pct = prox ? Math.min(100, Math.round(100 * c.valor / prox.meta)) : 100;
        return `<div class="pf-cq ${c.alcancados === c.total ? 'completa' : ''} ${c.para_resgatar && p.proprio ? 'pronta' : ''}">
          <span class="pf-cq-icone">${c.icone}</span>
          <div class="pf-cq-txt"><b>${esc(c.nome)}</b><small>${esc(c.descricao)}</small>
            <span class="pf-niveis">${c.niveis.map((l) => `<i class="${l.alcancado ? 'ok' : ''}" title="${esc(nivelTxt(c, l))}: ${l.moedas} moedas${l.resgatado ? ' (resgatado)' : ''}">${esc(nivelTxt(c, l))}</i>`).join('')}</span>
            ${prox ? `<span class="rq-barra"><i style="width:${pct}%"></i></span><small>${c.id === 'ranqueado' ? `${c.valor} de ${prox.meta} pontos` : `${c.valor.toLocaleString('pt-BR')} de ${prox.meta.toLocaleString('pt-BR')}`} · próximo: 🪙 ${prox.moedas}</small>` : '<small class="ok">✅ Completa!</small>'}
          </div></div>`;
      }).join('')}</div>
    </div>
    ${p.proprio ? `<div class="painel"><h3>Últimas partidas</h3>
      ${p.historico.length ? `<table class="ranking pf-hist"><tr><th>Quando</th><th>Modo</th><th>Contra</th><th>Resultado</th><th>Rodadas</th><th>Prêmio</th></tr>
      ${p.historico.map((h) => `<tr class="res-${h.resultado}"><td>${dataBR(h.quando)}</td><td>${esc(h.modo)}</td><td>${esc(h.oponente)}</td>
        <td><b>${RES_NOME[h.resultado]}</b>${h.motivo && h.motivo !== 'cartas' && h.motivo !== 'rodadas' ? ` <small>(${esc(MOTIVOS[h.motivo] || h.motivo)})</small>` : ''}</td>
        <td>${h.rodadas} × ${h.rodadas_dele}</td><td>🪙 ${h.moedas}${h.pontos ? ` · ${h.pontos > 0 ? '+' : ''}${h.pontos} pts` : ''}</td></tr>`).join('')}</table>` : '<p class="sub">Nenhuma partida terminada ainda.</p>'}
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
  const b = $('#pf-resgatar');
  if (b) b.onclick = async () => {
    b.disabled = true;
    try {
      const r = await api('conta', 'resgatar_conquista', {});
      aviso(`Você ganhou ${r.moedas} moedas com as conquistas!`, 'ok');
      desenharPerfil(r.perfil);
    } catch (e) { aviso(e.message); b.disabled = false; }
  };
}
