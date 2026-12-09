// Passe da temporada: 100 níveis com tema por temporada, trilha grátis e premium (paga pelo Mercado Pago), prêmios para resgatar.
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
  const tm = ps.tema || {};
  const real = (v) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
  tela.innerHTML = `<section class="passe-tela" style="--tema1:${esc(tm.cor1 || '#a78bfa')};--tema2:${esc(tm.cor2 || '#140a1f')}">
    <div class="painel ps-topo ps-tema ${ps.premium ? 'premium' : ''}">
      <div class="ps-nivel"><small>NÍVEL</small><b>${ps.nivel}</b><small>de ${ps.max}</small></div>
      <div class="ps-info">
        <small class="ps-tema-nome">${esc(tm.icone || '')} Tema da temporada: <b>${esc(tm.nome || '')}</b></small>
        <h2>🎟️ Passe da ${esc(t.nome)} ${ps.premium ? '<span class="ps-tag">👑 PREMIUM</span>' : ''}</h2>
        ${tm.animes && tm.animes.length ? `<p class="ps-animes">As cartas do Passe saem de: ${tm.animes.map((a) => `<b>${esc(a)}</b>`).join(' · ')}</p>` : ''}
        <p class="sub">Termina em ${tempoRestante(t.segundos_restantes)} (junto com a temporada do ranqueado). Prêmios não resgatados se perdem.</p>
        <div class="ps-barra"><i style="width:${ps.nivel >= ps.max ? 100 : pct}%"></i><span>${ps.nivel >= ps.max ? 'Passe completo!' : `${ps.no_nivel}/${ps.pontos_nivel} pontos para o nível ${ps.nivel + 1}`}</span></div>
        <p class="ps-ganho">Cada partida dá pontos: vitória <b>+${g.vitorias}</b>, empate <b>+${g.empates}</b>, derrota <b>+${g.derrotas}</b>. Vale Online, Batalha, Treino e História (Sala e Tutorial não contam).</p>
      </div>
      <div class="ps-bts">
        ${ps.prontos ? `<button class="principal" id="ps-tudo">🎁 Resgatar tudo (${ps.prontos})</button>` : ''}
        ${ps.premium ? '' : `<button class="ps-comprar" id="ps-comprar">👑 Passe Premium<small>${real(ps.preco)} · Pix ou cartão</small></button>`}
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
  if (bc) bc.onclick = () => janelaPagamento(ps);
}

// Janela de compra do premium: abre o Mercado Pago numa aba nova e fica conferindo se o pagamento caiu.
function janelaPagamento(ps, depois) {
  const real = (v) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
  document.querySelectorAll('#ampliada').forEach((x) => x.remove());
  const div = document.createElement('div');
  div.id = 'ampliada';
  let timer = null;
  const fechar = () => { clearInterval(timer); div.remove(); };
  div.innerHTML = `<div class="amp-caixa ps-pagar"><div class="amp-info">
    <h2>👑 Passe Premium</h2>
    <p>${esc((ps.tema || {}).icone || '')} <b>${esc((ps.tema || {}).nome || '')}</b> · ${esc(ps.temporada.nome)}</p>
    <p class="ps-preco">${real(ps.preco)}</p>
    <p class="sub">Libera a trilha premium até o fim da temporada: mais moedas, cartas Épicas, Lendárias, uma Mítica e itens exclusivos do tema.
      Os prêmios premium dos níveis que você já passou ficam prontos para resgatar na hora.</p>
    ${ps.pagamento ? `<p>O pagamento é feito na página do <b>Mercado Pago</b> (Pix ou cartão). Depois de pagar, volte aqui: o jogo confere sozinho.</p>
      <div class="linha"><button class="principal" id="pg-ir">💳 Pagar com Mercado Pago</button><button id="pg-conferir">Já paguei, conferir</button></div>
      <p class="sub" id="pg-status"></p>`
    : '<p class="ps-aviso">O pagamento ainda não foi ligado neste jogo. Fale com o administrador para liberar o seu premium.</p>'}
    <button id="pg-fechar">Fechar</button></div></div>`;
  document.body.appendChild(div);
  div.onclick = (e) => { if (e.target === div || e.target.id === 'pg-fechar') fechar(); };
  const st = div.querySelector('#pg-status');
  const conferir = async (manual) => {
    try {
      const r = await api('passe', 'verificar', { _get: {} });
      const v = r.verificacao;
      if (v.premium) {
        fechar();
        Som.tocar('premio');
        aviso('Pagamento aprovado! Passe premium liberado 👑', 'ok');
        if (depois) depois(r.passe); else desenharPasse(r.passe);
        return;
      }
      if (st) st.textContent = { pendente: '⏳ Ainda esperando o pagamento...', recusado: '❌ O pagamento foi recusado. Tente de novo.', expirado: '⌛ O pedido expirou. Clique em pagar de novo.', sem_compra: '' }[v.status] || '';
      if (manual && v.status === 'pendente') aviso('Ainda não apareceu o pagamento. Pix costuma cair em segundos; cartão pode levar alguns minutos.');
    } catch (e) { if (manual) aviso(e.message); }
  };
  const ir = div.querySelector('#pg-ir');
  if (ir) ir.onclick = async () => {
    ir.disabled = true;
    const aba = window.open('', '_blank'); // abre já no clique, para o navegador não bloquear
    try {
      const r = await api('passe', 'pagar', {});
      if (aba) aba.location = r.compra.link; else location.href = r.compra.link;
      st.textContent = '⏳ Esperando o pagamento... (pode deixar esta tela aberta)';
      clearInterval(timer);
      timer = setInterval(() => (document.body.contains(div) ? conferir(false) : clearInterval(timer)), 5000);
    } catch (e) { if (aba) aba.close(); aviso(e.message); }
    ir.disabled = false;
  };
  const cf = div.querySelector('#pg-conferir');
  if (cf) cf.onclick = () => conferir(true);
  if (ps.compra) conferir(false);
}
