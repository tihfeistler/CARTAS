// Passe da temporada: 30 níveis, trilha grátis e premium (comprada com moedas), prêmios para resgatar.
async function telaPasse() {
  tela.innerHTML = '<p class="sub">Carregando...</p>';
  try { desenharPasse((await api('passe', 'tela', { _get: {} })).passe); } catch (e) { aviso(e.message); }
}

function premioPasseHTML(pr, tr, n, ps) {
  const trancado = tr === 'p' && !ps.premium;
  const estado = pr.resgatado ? 'feito' : pr.pronto ? 'pronto' : trancado ? 'trancado' : n <= ps.nivel ? '' : 'futuro';
  const vis = pr.tipo === 'item' ? `<span class="ps-item ${esc(pr.item_tipo)}" style="background:linear-gradient(150deg,${esc(pr.cor1)},${esc(pr.cor2)})">${esc(pr.icone)}</span>`
    : pr.tipo === 'carta' ? `<span class="ps-carta r-${esc(pr.raridade)}">🃏</span>` : `<span class="ps-moeda">🪙</span>`;
  return `<button class="ps-premio ${estado} t-${pr.tipo}" ${pr.pronto ? `data-ps="${tr}:${n}"` : 'disabled'} title="${esc(pr.nome)}">
    ${vis}<small>${esc(pr.tipo === 'moedas' ? String(pr.moedas) : pr.nome)}</small>
    ${pr.resgatado ? '<i class="ps-ok">✔</i>' : trancado ? '<i class="ps-cad">🔒</i>' : ''}</button>`;
}

function desenharPasse(ps) {
  const t = ps.temporada;
  const pct = Math.round(100 * ps.no_nivel / ps.pontos_nivel);
  const g = ps.ganho || {};
  tela.innerHTML = `<section class="passe-tela">
    <div class="painel ps-topo ${ps.premium ? 'premium' : ''}">
      <div class="ps-nivel"><small>NÍVEL</small><b>${ps.nivel}</b><small>de ${ps.max}</small></div>
      <div class="ps-info">
        <h2>🎟️ Passe da ${esc(t.nome)} ${ps.premium ? '<span class="ps-tag">👑 PREMIUM</span>' : ''}</h2>
        <p class="sub">Termina em ${tempoRestante(t.segundos_restantes)} (junto com a temporada do ranqueado). Prêmios não resgatados se perdem.</p>
        <div class="ps-barra"><i style="width:${ps.nivel >= ps.max ? 100 : pct}%"></i><span>${ps.nivel >= ps.max ? 'Passe completo!' : `${ps.no_nivel}/${ps.pontos_nivel} pontos para o nível ${ps.nivel + 1}`}</span></div>
        <p class="ps-ganho">Cada partida dá pontos: vitória <b>+${g.vitorias}</b>, empate <b>+${g.empates}</b>, derrota <b>+${g.derrotas}</b>. Vale Online, Batalha, Treino e História (Sala e Tutorial não contam).</p>
      </div>
      <div class="ps-bts">
        ${ps.prontos ? `<button class="principal" id="ps-tudo">🎁 Resgatar tudo (${ps.prontos})</button>` : ''}
        ${ps.premium ? '' : `<button class="ps-comprar" id="ps-comprar">👑 Liberar Premium<small>🪙 ${ps.preco.toLocaleString('pt-BR')} moedas</small></button>`}
      </div>
    </div>
    <div class="painel ps-trilha-caixa">
      <div class="ps-rotulos"><span>Grátis</span><span>Nível</span><span>👑 Premium</span></div>
      <div class="ps-trilha" id="ps-trilha">${ps.niveis.map((l) => `<div class="ps-col ${l.liberado ? 'liberado' : ''} ${l.nivel === ps.nivel ? 'atual' : ''}">
        ${premioPasseHTML(l.g, 'g', l.nivel, ps)}<div class="ps-num">${l.nivel}</div>${premioPasseHTML(l.p, 'p', l.nivel, ps)}</div>`).join('')}</div>
    </div>
  </section>`;
  const tr = $('#ps-trilha');
  const atual = tr.querySelector('.ps-col.atual') || tr.querySelector('.ps-col');
  if (atual) tr.scrollLeft = Math.max(0, atual.offsetLeft - tr.clientWidth / 2 + atual.clientWidth / 2);
  const mostrar = (r) => {
    const gs = r.ganhos;
    const partes = [];
    if (gs.moedas) partes.push(`🪙 ${gs.moedas} moedas`);
    if (gs.cartas.length) partes.push(gs.cartas.map((id) => nomeCarta(id)).join(', '));
    if (gs.itens.length) partes.push(gs.itens.join(', '));
    aviso('Você ganhou: ' + partes.join(' · '), 'ok');
    Som.tocar('premio');
    if (gs.cartas.length) {
      const div = document.createElement('div');
      div.id = 'ampliada';
      div.innerHTML = `<div class="amp-caixa presentes"><div class="amp-info"><h2>🎟️ Prêmios do Passe</h2>
        ${gs.moedas ? `<p><b>🪙 +${gs.moedas} moedas</b></p>` : ''}${gs.itens.length ? `<p><b>✨ ${gs.itens.map(esc).join(', ')}</b> (escolha na Loja, em Visual)</p>` : ''}
        <div class="grade">${gs.cartas.filter((id) => S.cartas[id]).map((id) => cartaHTML(S.cartas[id], { atributos: S.atributos, pequena: true, nova: true })).join('')}</div>
        <button class="principal" id="amp-fechar">Legal!</button></div></div>`;
      document.body.appendChild(div);
      div.onclick = (e) => { if (e.target === div || e.target.id === 'amp-fechar') div.remove(); };
    }
    desenharPasse(r.passe);
  };
  tela.querySelectorAll('[data-ps]').forEach((b) => (b.onclick = async () => {
    const [trilha, nivel] = b.dataset.ps.split(':');
    b.disabled = true;
    try { mostrar(await api('passe', 'resgatar', { trilha, nivel: +nivel })); } catch (e) { aviso(e.message); b.disabled = false; }
  }));
  const bt = $('#ps-tudo');
  if (bt) bt.onclick = async () => {
    bt.disabled = true;
    try { mostrar(await api('passe', 'resgatar', {})); } catch (e) { aviso(e.message); bt.disabled = false; }
  };
  const bc = $('#ps-comprar');
  if (bc) bc.onclick = async () => {
    if (!confirmarClique(bc, `Gastar ${ps.preco} moedas?`)) return;
    try {
      const r = await api('passe', 'comprar', {});
      aviso('Passe premium liberado! 👑', 'ok');
      desenharPasse(r.passe);
    } catch (e) { aviso(e.message); }
  };
}
