// Repetidas: para cada cópia a mais, as opções lado a lado. Fundir (ganha estrela), vender ao jogo (moedas na hora),
// anunciar no Mercado (outro jogador compra) ou oferecer numa troca. Também dá para fundir tudo ou vender em lote.
const REP_ORDEM = ['divina', 'mitica', 'lendaria', 'epica', 'rara', 'incomum', 'comum'];

// Cópias que faltam para a próxima estrela (null = já tem 5★) e quantas a próxima fusão gasta.
function repFusao(id, qtd, estrelas) {
  const est = Math.max(0, (estrelas || 1) - 1);
  const r = S.cartas[id] ? S.cartas[id].raridade : 'comum';
  const dois = (S.catalogo.fusao_2em2 || []).includes(r);
  const custo = ((dois ? S.catalogo.custo_estrela_2em2 : S.catalogo.custo_estrela) || {})[est + 2];
  return { est, custo: custo == null ? null : +custo, rep: Math.max(0, qtd - 1), n: dois ? 2 : 3 };
}

// Quantas fusões seguidas dá para fazer com as cópias de agora.
function repFusoesPossiveis(id, qtd, estrelas) {
  let q = qtd;
  let e = estrelas || 1;
  let n = 0;
  for (;;) {
    const f = repFusao(id, q, e);
    if (f.custo == null || f.rep < f.custo) return n;
    q -= f.custo;
    e++;
    n++;
  }
}

const repPreco = (id) => +((S.catalogo.venda_repetida || {})[S.cartas[id] ? S.cartas[id].raridade : 'comum'] || 0);

// Aba ♻️ Repetidas da Coleção: desenha dentro de 'alvo' (a Coleção põe a aba em #col-rep).
async function telaRepetidas(alvo) {
  if (!alvo || !alvo.isConnected) return telaColecao('repetidas');
  const recarregar = () => telaRepetidas(alvo);
  const [j, mc] = await Promise.all([api('colecao', 'minha', { _get: {} }), api('mercado', 'meus', { _get: {} }).catch(() => null)]);
  const col = j.colecao;
  const est = j.estrelas || {};
  const ids = Object.keys(col).filter((id) => col[id] > 1 && S.cartas[id]);
  ids.sort((a, b) => REP_ORDEM.indexOf(S.cartas[a].raridade) - REP_ORDEM.indexOf(S.cartas[b].raridade) || col[b] - col[a]);
  const totalRep = ids.reduce((s, id) => s + col[id] - 1, 0);
  const valorTudo = ids.reduce((s, id) => s + (col[id] - 1) * repPreco(id), 0);
  const fusoes = ids.reduce((s, id) => s + repFusoesPossiveis(id, col[id], est[id]), 0);
  const menor = (mc && mc.menor_preco) || {};
  const faixas = (mc && mc.faixas) || {};
  const regras = (mc && mc.regras) || { taxa: 10, max_anuncios: 10 };
  const anunciadas = mc ? mc.anuncios.length : 0;
  let filtro = 'todas';
  const lote = new Set(['comum', 'incomum']);

  const dica = (id) => {
    const f = repFusao(id, col[id], est[id]);
    const c = S.cartas[id];
    if (f.custo != null && f.rep >= f.custo) return ['fundir', '💡 Dá para fundir agora: a carta fica mais forte no deck.'];
    if (menor[id] && menor[id] >= repPreco(id) * 3) return ['mercado', `💡 No Mercado ela está à venda por 🪙 ${menor[id]}: vale mais lá do que vender ao jogo.`];
    if (['lendaria', 'mitica', 'divina'].includes(c.raridade)) return ['guardar', `💡 Rara de achar: guarde para fundir (${f.n} iguais = 1★) ou troque por uma que falta.`];
    if (f.custo != null && f.rep >= f.custo / 2) return ['guardar', `💡 Já tem ${f.rep} de ${f.custo} para a próxima estrela.`];
    return ['vender', ''];
  };

  const linha = (id) => {
    const c = S.cartas[id];
    const q = col[id];
    const f = repFusao(id, q, est[id]);
    const pode = f.custo != null && f.rep >= f.custo;
    const multi = repFusoesPossiveis(id, q, est[id]);
    const [tipo, txt] = dica(id);
    const fx = faixas[id];
    return `<div class="rep-item r-${c.raridade} dica-${tipo}" data-id="${esc(id)}">
      <div class="rep-carta">${cartaHTML(c, { atributos: S.atributos, qtd: q, pequena: true, estrelas: est[id] })}</div>
      <div class="rep-info">
        <b>${esc(c.nome)}</b>${c.versao ? ` <small>${esc(c.versao)}</small>` : ''}
        <small>${RARIDADE_NOME[c.raridade]} · ${esc(c.titulo)}</small>
        <span class="rep-qtd">${f.rep} repetida${f.rep > 1 ? 's' : ''} · ${'★'.repeat(f.est)}${'☆'.repeat(5 - f.est)}</span>
        ${f.custo == null ? '<small class="ok">5★: nível máximo</small>'
          : `<span class="rq-barra" title="Cópias para a próxima estrela"><i style="width:${Math.min(100, Math.round(100 * f.rep / f.custo))}%"></i></span>
             <small>${Math.min(f.rep, f.custo)}/${f.custo} para ${f.est + 1}★ (+${fmt((f.est + 1) * S.catalogo.bonus_estrela)}% nos atributos)</small>`}
        ${txt ? `<small class="rep-dica">${txt}</small>` : ''}
      </div>
      <div class="rep-opcoes">
        <button class="${tipo === 'fundir' ? 'principal' : ''}" data-rep="fundir" ${pode ? '' : 'disabled'} title="${f.n} cópias iguais viram 1 com estrela">⭐ Fundir${multi > 1 ? ` ×${multi}` : ''}</button>
        <button data-rep="vender" title="O jogo compra na hora pelo preço fixo da raridade">🪙 Vender 1 <small>+${repPreco(id)}</small></button>
        ${f.rep > 1 ? `<button data-rep="vender-todas" title="Vende as ${f.rep} cópias a mais (fica 1)">🪙 Vender ${f.rep} <small>+${f.rep * repPreco(id)}</small></button>` : ''}
        <button class="${tipo === 'mercado' ? 'principal' : ''}" data-rep="anunciar" title="Outro jogador compra pelo preço que você escolher${fx ? ` (de ${fx.min} a ${fx.max})` : ''}">🏪 Anunciar${menor[id] ? ` <small>mín. ${menor[id]}</small>` : ''}</button>
        <button data-rep="trocar" title="Ofereça esta cópia por uma carta que você não tem">🔁 Trocar</button>
      </div>
    </div>`;
  };

  const desenhar = () => {
    const busca = buscaCartas();
    const lista = ids.filter((id) => col[id] > 1 && busca(S.cartas[id]) && (filtro === 'todas' || (filtro === 'fundir'
      ? repFusoesPossiveis(id, col[id], est[id]) > 0 : S.cartas[id].raridade === filtro)));
    $('#rep-lista').innerHTML = lista.map(linha).join('') || `<p class="vazio">${ids.length ? 'Nenhuma repetida com esse filtro.' : 'Você não tem cartas repetidas agora. Elas aparecem quando um pacote, missão ou prêmio dá uma carta que você já tem.'}</p>`;
    const val = ids.filter((id) => lote.has(S.cartas[id].raridade)).reduce((s, id) => s + (col[id] - 1) * repPreco(id), 0);
    const qt = ids.filter((id) => lote.has(S.cartas[id].raridade)).reduce((s, id) => s + col[id] - 1, 0);
    $('#rep-vender-lote').disabled = !qt;
    $('#rep-vender-lote').innerHTML = `🪙 Vender ${qt} repetida${qt === 1 ? '' : 's'} <small>+${val}</small>`;
  };

  alvo.innerHTML = `<section class="repetidas">
    <div class="cabecalho">
      <h3 class="rep-titulo">♻️ Repetidas <small>${totalRep} cópia${totalRep === 1 ? '' : 's'} a mais em ${ids.length} carta${ids.length === 1 ? '' : 's'}</small></h3>
      <p class="sub">Você sempre fica com 1 de cada carta. As cópias a mais podem virar estrela, moedas ou outra carta. Escolha o que fazer com cada uma:</p>
      <div class="rep-caminhos">
        <div><b>⭐ Fundir</b><small>${(S.catalogo.fusao_2em2 || []).length ? '3 iguais (2 nas Lendárias ou melhores)' : '3 iguais'} viram 1 com estrela. Cada ★ dá +${fmt(S.catalogo.bonus_estrela)}% em todos os atributos, até 5★.</small></div>
        <div><b>🪙 Vender ao jogo</b><small>Moedas na hora, preço fixo: ${REP_ORDEM.slice().reverse().map((r) => `${RARIDADE_NOME[r]} ${(S.catalogo.venda_repetida || {})[r]}`).join(' · ')}.</small></div>
        <div><b>🏪 Anunciar no Mercado</b><small>Outro jogador compra pelo preço que você pedir (o jogo fica com ${regras.taxa}%). Até ${regras.max_anuncios} anúncios${anunciadas ? `, você tem ${anunciadas}` : ''}.</small></div>
        <div><b>🔁 Trocar</b><small>Ofereça a cópia (e moedas, se quiser) por uma repetida de outro jogador, de preferência uma que falta no seu álbum.</small></div>
      </div>
      <div class="rep-resumo">
        <span>🪙 Tudo vendido ao jogo: <b>${valorTudo}</b></span>
        <span>⭐ Fusões possíveis agora: <b>${fusoes}</b></span>
        <button class="principal" id="rep-fundir-tudo" ${fusoes ? '' : 'disabled'}>⭐ Fundir tudo que der (${fusoes})</button>
      </div>
      <div class="rep-lote">
        <span>Vender em lote só as raridades marcadas:</span>
        ${REP_ORDEM.slice().reverse().map((r) => `<label class="rep-rar r-${r}"><input type="checkbox" value="${r}" ${lote.has(r) ? 'checked' : ''}> ${RARIDADE_NOME[r]}</label>`).join('')}
        <button id="rep-vender-lote"></button>
      </div>
      <div class="filtros">
        <button data-f="todas" class="ativa">Todas</button><button data-f="fundir" class="bt-fundir">⭐ Pode fundir</button>
        ${REP_ORDEM.filter((r) => ids.some((id) => S.cartas[id].raridade === r)).map((r) => `<button data-f="${r}">${RARIDADE_NOME[r]}</button>`).join('')}
        <a class="botao" href="#mercado/vender">🏪 Meus anúncios</a>
      </div>
      ${filtroBuscaHTML()}
    </div>
    <div id="rep-lista" class="rep-lista"></div>
  </section>`;
  alvo.querySelectorAll('[data-f]').forEach((b) => (b.onclick = () => {
    filtro = b.dataset.f;
    alvo.querySelectorAll('[data-f]').forEach((x) => x.classList.toggle('ativa', x === b));
    desenhar();
  }));
  alvo.querySelectorAll('.rep-lote input').forEach((cb) => (cb.onchange = () => {
    if (cb.checked) lote.add(cb.value); else lote.delete(cb.value);
    desenhar();
  }));
  $('#rep-vender-lote').onclick = async () => {
    const caras = [...lote].filter((r) => ['lendaria', 'mitica', 'divina'].includes(r));
    if (caras.length && !confirm(`Vender também as ${caras.map((r) => RARIDADE_NOME[r]).join(', ')}? Elas valem mais fundidas ou no Mercado.`)) return;
    try {
      const r = await api('colecao', 'vender_repetidas', { raridades: [...lote] });
      atualizarPerfil(r.usuario);
      aviso(`Vendeu ${r.vendidas} carta(s) e ganhou ${r.ganhou} moedas.`, 'ok');
      recarregar();
    } catch (e) { aviso(e.message); }
  };
  $('#rep-fundir-tudo').onclick = async (ev) => {
    ev.target.disabled = true;
    try {
      const r = await api('colecao', 'fundir_tudo', {});
      if (typeof Som !== 'undefined') Som.tocar('premio');
      aviso(`${r.fusoes} fusão(ões) feita(s) em ${Object.keys(r.cartas).length} carta(s)!`, 'ok');
      recarregar();
    } catch (e) { aviso(e.message); ev.target.disabled = false; }
  };
  ligarBusca(desenhar);
  $('#rep-lista').onclick = async (ev) => {
    const b = ev.target.closest('[data-rep]');
    const item = ev.target.closest('.rep-item');
    if (!item) return;
    const id = item.dataset.id;
    if (!b) {
      if (ev.target.closest('.carta')) ampliarCarta(S.cartas[id], S.atributos, evoluirHTML(id, col[id], est[id] || 1));
      return;
    }
    await repAcao(b.dataset.rep, id, col[id], b, recarregar);
  };
  desenhar();
}

// Uma ação numa carta repetida (vale na tela Repetidas e na carta ampliada da Coleção). depois() redesenha.
async function repAcao(acao, id, qtd, botao, depois) {
  const nome = S.cartas[id] ? S.cartas[id].nome : id;
  try {
    if (acao === 'fundir') {
      if (botao) botao.disabled = true;
      const r = await api('colecao', 'fundir_tudo', { id });
      if (typeof Som !== 'undefined') Som.tocar('premio');
      aviso(`Fusão feita! ${nome} agora tem ${r.cartas[id] - 1}★.`, 'ok');
    } else if (acao === 'vender' || acao === 'vender-todas') {
      const n = acao === 'vender' ? 1 : qtd - 1;
      if (['lendaria', 'mitica', 'divina'].includes(S.cartas[id].raridade) && !confirm(`Vender ${n} cópia(s) de ${nome} ao jogo por ${n * repPreco(id)} moedas? No Mercado ela pode valer mais.`)) return;
      if (botao) botao.disabled = true;
      const r = await api('colecao', 'vender_carta', { id, qtd: n });
      atualizarPerfil(r.usuario);
      aviso(`Vendeu ${r.vendidas}x ${nome} por ${r.ganhou} moedas.`, 'ok');
    } else if (acao === 'anunciar') {
      if (!(await repAnunciar(id))) return;
    } else if (acao === 'trocar') {
      S.trocaDou = id;
      fecharAmpliada();
      location.hash = '#mercado/trocas';
      return;
    }
    fecharAmpliada();
    if (depois) depois();
  } catch (e) { aviso(e.message); if (botao) botao.disabled = false; }
}

// Janela para anunciar uma cópia no Mercado, com a faixa de preço e o menor preço à venda. Devolve true se anunciou.
async function repAnunciar(id) {
  const j = await api('mercado', 'meus', { _get: {} });
  const f = j.faixas[id];
  if (!f) { aviso('Esta carta não tem cópia repetida para anunciar.'); return false; }
  if (j.anuncios.length >= j.regras.max_anuncios) { aviso(`Você já tem ${j.regras.max_anuncios} anúncios abertos. Cancele um no Mercado › Vender.`); return false; }
  const menor = j.menor_preco[id];
  const sugestao = menor ? Math.max(f.min, Math.min(f.max, menor)) : Math.min(f.max, f.min * 3);
  const c = S.cartas[id];
  return new Promise((ok) => {
    fecharAmpliada();
    const div = document.createElement('div');
    div.id = 'ampliada';
    div.innerHTML = `<div class="amp-caixa rep-anuncio"><div class="amp-info">
      <h2>🏪 Anunciar ${esc(c.nome)}</h2>
      <div class="rep-anuncio-corpo">${cartaHTML(c, { atributos: S.atributos, pequena: true })}
        <form><p class="sub">A cópia sai da sua coleção enquanto estiver à venda e volta se você cancelar. Quando alguém comprar, você recebe o valor menos ${j.regras.taxa}%.</p>
          <label>Preço <input type="number" name="preco" min="${f.min}" max="${f.max}" value="${sugestao}" required></label>
          <small>De ${f.min} a ${f.max} moedas.${menor ? ` A mais barata à venda agora custa ${menor}.` : ' Ninguém está vendendo esta carta agora.'} Vendendo ao jogo seriam ${repPreco(id)}.</small>
          <p class="rep-liquido"></p>
          <div class="linha"><button class="principal">Anunciar</button><button type="button" data-fechar>Cancelar</button></div></form></div>
    </div></div>`;
    document.body.appendChild(div);
    const form = div.querySelector('form');
    const liq = () => { const p = +form.preco.value || 0; div.querySelector('.rep-liquido').innerHTML = `Você recebe <b>🪙 ${p - Math.floor(p * j.regras.taxa / 100)}</b> quando vender.`; };
    form.preco.oninput = liq;
    liq();
    const fechar = (v) => { div.remove(); ok(v); };
    div.onclick = (e) => { if (e.target === div || e.target.closest('[data-fechar]')) fechar(false); };
    form.onsubmit = async (e) => {
      e.preventDefault();
      try {
        await api('mercado', 'anunciar', { carta: id, preco: +form.preco.value });
        aviso('Carta anunciada no Mercado!', 'ok');
        fechar(true);
      } catch (err) { aviso(err.message); }
    };
  });
}

// Opções das repetidas na carta ampliada (Coleção e Álbum), ao lado da fusão.
function repOpcoesHTML(id, qtd) {
  const rep = Math.max(0, (qtd || 0) - 1);
  if (!rep) return '';
  return `<div class="rep-amp"><b>♻️ ${rep} repetida${rep > 1 ? 's' : ''}: o que fazer?</b>
    <div class="rep-opcoes">
      <button data-rep-amp="vender" data-id="${esc(id)}" data-qtd="${qtd}">🪙 Vender 1 <small>+${repPreco(id)}</small></button>
      <button data-rep-amp="anunciar" data-id="${esc(id)}" data-qtd="${qtd}">🏪 Anunciar</button>
      <button data-rep-amp="trocar" data-id="${esc(id)}" data-qtd="${qtd}">🔁 Trocar</button>
      <a class="botao" href="#repetidas">Ver todas</a>
    </div></div>`;
}
document.addEventListener('click', (e) => {
  const b = e.target.closest('[data-rep-amp]');
  if (!b) return;
  const voltar = () => { if (location.hash.startsWith('#colecao')) telaColecao(); else if (location.hash.startsWith('#album')) telaAlbum(); else if (location.hash.startsWith('#repetidas')) telaColecao('repetidas'); };
  repAcao(b.dataset.repAmp, b.dataset.id, +b.dataset.qtd, b, voltar);
});
