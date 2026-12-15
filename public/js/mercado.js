// Mercado entre jogadores: comprar, vender repetidas e trocar cartas.
let MC_ABA = 'comprar';

async function telaMercado(aba) {
  if (aba) MC_ABA = aba;
  tela.innerHTML = `<section class="mercado">
    <div class="cabecalho"><h2>🏪 Mercado <small>compre, venda e troque cartas repetidas com outros jogadores</small></h2>
      <div class="filtros mc-abas">
        <button data-aba="comprar">🛒 Comprar</button><button data-aba="vender">💰 Vender</button><button data-aba="trocas">🔁 Trocas <i id="mc-badge" hidden></i></button>
      </div>
    </div>
    <div id="mc-corpo"><p class="sub">Carregando...</p></div>
  </section>`;
  tela.querySelectorAll('[data-aba]').forEach((b) => {
    b.classList.toggle('ativa', b.dataset.aba === MC_ABA);
    b.onclick = () => telaMercado(b.dataset.aba);
  });
  try {
    await ({ comprar: mcComprar, vender: mcVender, trocas: mcTrocas }[MC_ABA] || mcComprar)();
  } catch (e) { $('#mc-corpo').innerHTML = `<p class="vazio">${esc(e.message)}</p>`; }
}

// Linha com a miniatura e o nome da carta (clicar abre a carta grande)
function mcCarta(id, extra = '', ampliar = true) {
  const c = S.cartas[id];
  if (!c) return `<span class="mc-carta">${esc(id)}</span>`;
  return `<span class="mc-carta r-${c.raridade}" ${ampliar ? `data-ampliar="${esc(id)}" title="Ver a carta"` : ''}>${miniCarta(c)}
    <span><b>${esc(c.nome)}</b>${c.versao ? ` <small>${esc(c.versao)}</small>` : ''}<br><small>${esc(c.titulo)} · ${RARIDADE_NOME[c.raridade]}</small>${extra}</span></span>`;
}

async function mcComprar() {
  const corpo = $('#mc-corpo');
  corpo.innerHTML = `${filtroBuscaHTML()}
    <div class="filtros mc-filtros"><select id="mc-rar"><option value="">Todas as raridades</option>${Object.entries(RARIDADE_NOME).map(([k, v]) => `<option value="${k}">${v}</option>`).join('')}</select>
      <select id="mc-ordem"><option value="recentes">Mais recentes</option><option value="barato">Mais baratas</option><option value="caro">Mais caras</option></select>
      <label class="mc-check"><input type="checkbox" id="mc-faltam"> Só cartas que não tenho</label></div>
    <div id="mc-lista" class="mc-lista"></div>`;
  const [lista, minha] = await Promise.all([api('mercado', 'lista', { _get: {} }), api('colecao', 'minha', { _get: {} })]);
  const col = minha.colecao;
  const desenhar = () => {
    const busca = buscaCartas();
    const rar = $('#mc-rar').value;
    const ordem = $('#mc-ordem').value;
    const faltam = $('#mc-faltam').checked;
    let l = lista.anuncios.filter((a) => S.cartas[a.carta] && busca(S.cartas[a.carta]) && (!rar || S.cartas[a.carta].raridade === rar) && (!faltam || !col[a.carta]));
    if (ordem === 'barato') l = [...l].sort((x, y) => x.preco - y.preco);
    if (ordem === 'caro') l = [...l].sort((x, y) => y.preco - x.preco);
    $('#mc-lista').innerHTML = l.map((a) => `<div class="mc-linha">
      ${mcCarta(a.carta, col[a.carta] ? `<br><small class="mc-tenho">Você tem ${col[a.carta]}</small>` : '<br><small class="mc-nova">✨ Você não tem</small>')}
      <span class="mc-vend">por <b>${esc(a.vendedor)}</b></span>
      <span class="mc-preco">🪙 ${a.preco.toLocaleString('pt-BR')}</span>
      <button class="principal" data-comprar="${a.id}" ${S.usuario.moedas < a.preco ? 'disabled title="Moedas insuficientes"' : ''}>Comprar</button></div>`).join('')
      || `<p class="vazio">${lista.anuncios.length ? 'Nenhum anúncio com esse filtro.' : 'Ninguém está vendendo cartas agora. Anuncie as suas repetidas na aba Vender!'}</p>`;
  };
  ligarBusca(desenhar);
  $('#mc-rar').onchange = desenhar;
  $('#mc-ordem').onchange = desenhar;
  $('#mc-faltam').onchange = desenhar;
  $('#mc-lista').onclick = async (e) => {
    const b = e.target.closest('[data-comprar]');
    if (!b) return;
    b.disabled = true;
    try {
      const r = await api('mercado', 'comprar', { id: +b.dataset.comprar });
      atualizarPerfil(r.usuario);
      aviso(`Comprou ${S.cartas[r.carta]?.nome || 'a carta'} por ${r.preco} moedas!`, 'ok');
      mcComprar();
    } catch (err) { aviso(err.message); b.disabled = false; }
  };
  desenhar();
}

async function mcVender() {
  const j = await api('mercado', 'meus', { _get: {} });
  const rep = j.repetidas;
  const nRep = Object.values(rep).reduce((s, n) => s + n, 0);
  $('#mc-corpo').innerHTML = `<div class="mc-colunas">
    <div class="painel mc-novo"><h3>Anunciar uma carta</h3>
      <p class="sub">Só cartas repetidas: você sempre fica com 1 cópia. A cópia anunciada sai da coleção e volta se você cancelar.
        O jogo fica com ${j.regras.taxa}% de cada venda. Até ${j.regras.max_anuncios} anúncios ao mesmo tempo.</p>
      ${nRep ? `<form id="mc-form">
        <span class="campo-carta"><button type="button" class="esc-carta" id="mc-esc"><span class="sub">Escolher carta repetida (${nRep})...</span></button></span>
        <label>Preço <input type="number" name="preco" min="1" required> <small id="mc-faixa"></small></label>
        <button class="principal" disabled>Anunciar</button></form>` : '<p class="vazio">Você não tem cartas repetidas agora. Abra pacotes ou jogue para conseguir.</p>'}
    </div>
    <div class="painel"><h3>Meus anúncios (${j.anuncios.length}/${j.regras.max_anuncios})</h3>
      <div class="mc-lista">${j.anuncios.map((a) => `<div class="mc-linha">${mcCarta(a.carta)}<span class="mc-preco">🪙 ${a.preco}</span>
        <button data-cancelar="${a.id}">Cancelar</button></div>`).join('') || '<p class="sub">Nenhum anúncio aberto.</p>'}</div>
      ${j.vendidas.length ? `<h3>Vendidas</h3><div class="mc-lista">${j.vendidas.slice(0, 10).map((a) => `<div class="mc-linha mc-fechada">${mcCarta(a.carta)}
        <span class="mc-vend">para <b>${esc(a.comprador || '?')}</b></span><span class="mc-preco">+${a.preco - Math.floor(a.preco * j.regras.taxa / 100)}</span></div>`).join('')}</div>` : ''}
      ${j.compradas.length ? `<h3>Compradas</h3><div class="mc-lista">${j.compradas.slice(0, 10).map((a) => `<div class="mc-linha mc-fechada">${mcCarta(a.carta)}
        <span class="mc-vend">de <b>${esc(a.vendedor || '?')}</b></span><span class="mc-preco">−${a.preco}</span></div>`).join('')}</div>` : ''}
    </div></div>`;
  const form = $('#mc-form');
  if (form) {
    let escolhida = '';
    $('#mc-esc').onclick = async () => {
      const id = await seletorCarta({ ids: rep, titulo: 'Suas repetidas' });
      if (!id) return;
      escolhida = id;
      const f = j.faixas[id];
      const menor = j.menor_preco[id];
      $('#mc-esc').innerHTML = mcCarta(id, `<br><small>${rep[id]} repetida(s)</small>`, false);
      form.preco.min = f.min;
      form.preco.max = f.max;
      form.preco.value = menor ? Math.max(f.min, Math.min(f.max, menor)) : f.min * 3;
      $('#mc-faixa').textContent = `de ${f.min} a ${f.max} moedas${menor ? ` · mais barata à venda: ${menor}` : ''}`;
      form.querySelector('.principal').disabled = false;
    };
    form.onsubmit = async (e) => {
      e.preventDefault();
      try {
        await api('mercado', 'anunciar', { carta: escolhida, preco: +form.preco.value });
        aviso('Carta anunciada no mercado!', 'ok');
        mcVender();
      } catch (err) { aviso(err.message); }
    };
  }
  $('#mc-corpo').querySelectorAll('[data-cancelar]').forEach((b) => (b.onclick = async () => {
    b.disabled = true;
    try {
      await api('mercado', 'cancelar', { id: +b.dataset.cancelar });
      aviso('Anúncio cancelado. A carta voltou para a coleção.', 'ok');
      mcVender();
    } catch (err) { aviso(err.message); b.disabled = false; }
  }));
}

const MC_STATUS = { aceita: '✅ Aceita', recusada: '❌ Recusada', cancelada: '↩️ Cancelada' };

async function mcTrocas() {
  const j = await api('mercado', 'trocas', { _get: {} });
  const rep = j.repetidas;
  const moedasTxt = (t) => (t.moedas ? `<span class="mc-preco">+ 🪙 ${t.moedas}</span>` : '');
  $('#mc-corpo').innerHTML = `<div class="mc-colunas">
    <div class="painel mc-novo"><h3>Propor uma troca</h3>
      <p class="sub">Você dá uma carta repetida sua (e, se quiser, moedas) e pede uma carta repetida do outro jogador. A sua carta fica guardada até ele responder.</p>
      <div class="tr-procurar"><button type="button" id="tr-procurar">🔎 Procurar quem tem uma carta que me falta</button><div id="tr-quem"></div></div>
      <form id="tr-form">
        <label>Jogador <span class="mc-linha-form"><input name="para" placeholder="Nome do jogador" required autocomplete="off"><button type="button" id="tr-ver">Ver repetidas</button></span></label>
        <label>Eu dou <span class="campo-carta"><button type="button" class="esc-carta" id="tr-dou"><span class="sub">Escolher uma repetida sua...</span></button></span></label>
        <label>Eu quero <span class="campo-carta"><button type="button" class="esc-carta" id="tr-quero" disabled><span class="sub">Primeiro digite o jogador e clique em "Ver repetidas"</span></button></span></label>
        <label>Moedas extras (opcional) <input type="number" name="moedas" min="0" value="0"></label>
        <button class="principal" disabled>Enviar proposta</button>
      </form>
    </div>
    <div class="painel"><h3>Propostas recebidas (${j.recebidas.length})</h3>
      <div class="mc-lista">${j.recebidas.map((t) => `<div class="mc-troca"><p><b>${esc(t.de)}</b> oferece:</p>
        <div class="tr-par">${mcCarta(t.dou)}${moedasTxt(t)}<span class="tr-seta">⇄</span>${mcCarta(t.quero, '<br><small>sua</small>')}</div>
        <div class="tr-botoes">${t.posso ? `<button class="principal" data-resp="aceitar" data-id="${t.id}">Aceitar</button>` : '<small class="sub">Você não tem mais essa carta repetida.</small>'}
          <button data-resp="recusar" data-id="${t.id}">Recusar</button></div></div>`).join('') || '<p class="sub">Nenhuma proposta para você.</p>'}</div>
      <h3>Propostas enviadas (${j.enviadas.length})</h3>
      <div class="mc-lista">${j.enviadas.map((t) => `<div class="mc-troca"><p>Para <b>${esc(t.para)}</b>, esperando resposta:</p>
        <div class="tr-par">${mcCarta(t.dou)}${moedasTxt(t)}<span class="tr-seta">⇄</span>${mcCarta(t.quero)}</div>
        <div class="tr-botoes"><button data-resp="cancelar" data-id="${t.id}">Cancelar proposta</button></div></div>`).join('') || '<p class="sub">Nenhuma proposta esperando.</p>'}</div>
      ${j.historico.length ? `<h3>Últimas trocas</h3><div class="mc-lista">${j.historico.map((t) => `<div class="mc-linha mc-fechada">
        <span class="mc-vend">${t.minha ? `Para <b>${esc(t.para)}</b>` : `De <b>${esc(t.de)}</b>`}: ${esc(S.cartas[t.dou]?.nome || t.dou)} ⇄ ${esc(S.cartas[t.quero]?.nome || t.quero)}${t.moedas ? ` + ${t.moedas} moedas` : ''}</span>
        <span>${MC_STATUS[t.status] || t.status}</span></div>`).join('')}</div>` : ''}
    </div></div>`;
  const badge = $('#mc-badge');
  if (j.recebidas.length) { badge.hidden = false; badge.textContent = j.recebidas.length; }
  const form = $('#tr-form');
  const sel = { dou: '', quero: '', dele: null, nome: '' };
  const pronto = () => (form.querySelector('.principal').disabled = !(sel.dou && sel.quero && sel.nome === form.para.value.trim()));
  $('#tr-dou').onclick = async () => {
    if (!Object.keys(rep).length) return aviso('Você não tem cartas repetidas para trocar.');
    const id = await seletorCarta({ ids: rep, titulo: 'O que você dá' });
    if (!id) return;
    sel.dou = id;
    $('#tr-dou').innerHTML = mcCarta(id, '', false);
    pronto();
  };
  const verDele = async () => {
    const nome = form.para.value.trim();
    if (!nome) return aviso('Digite o nome do jogador.');
    try {
      const r = await api('mercado', 'repetidas_de', { _get: { nome } });
      sel.dele = r.repetidas;
      sel.nome = nome;
      sel.quero = '';
      const n = Object.keys(r.repetidas).length;
      const b = $('#tr-quero');
      b.disabled = !n;
      b.innerHTML = `<span class="sub">${n ? `Escolher uma das ${n} repetidas de ${esc(r.jogador)}...` : `${esc(r.jogador)} não tem cartas repetidas.`}</span>`;
      pronto();
    } catch (err) { aviso(err.message); }
  };
  $('#tr-ver').onclick = verDele;
  // veio da tela Repetidas com a carta escolhida
  if (S.trocaDou && rep[S.trocaDou]) {
    sel.dou = S.trocaDou;
    $('#tr-dou').innerHTML = mcCarta(sel.dou, '', false);
  }
  S.trocaDou = null;
  // procurar quem tem: escolhe uma carta (as que faltam primeiro) e lista quem tem cópia repetida dela
  $('#tr-procurar').onclick = async () => {
    const col = (await api('colecao', 'minha', { _get: {} })).colecao;
    const faltam = {};
    S.catalogo.cartas.forEach((c) => { if (!col[c.id]) faltam[c.id] = 1; });
    const id = await seletorCarta({ ids: Object.keys(faltam).length ? faltam : null, titulo: 'Cartas que faltam na sua coleção' });
    if (!id) return;
    try {
      const r = await api('mercado', 'quem_tem', { _get: { carta: id } });
      $('#tr-quem').innerHTML = `<div class="tr-quem-topo">${mcCarta(id)}</div>${r.jogadores.length
        ? `<p class="sub">Quem tem repetida (clique para preparar a proposta):</p><div class="tr-quem-lista">${r.jogadores.map((x) => `<button type="button" data-quem="${esc(x.nome)}">${esc(x.nome)} <small>x${x.repetidas}</small></button>`).join('')}</div>`
        : '<p class="sub">Ninguém tem esta carta repetida agora. Tente o Mercado › Comprar ou abra pacotes.</p>'}`;
      $('#tr-quem').querySelectorAll('[data-quem]').forEach((b) => (b.onclick = async () => {
        form.para.value = b.dataset.quem;
        await verDele();
        if (sel.dele && sel.dele[id]) {
          sel.quero = id;
          $('#tr-quero').innerHTML = mcCarta(id, '', false);
          pronto();
        }
        form.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }));
    } catch (err) { aviso(err.message); }
  };
  form.para.onkeydown = (e) => { if (e.key === 'Enter') { e.preventDefault(); verDele(); } };
  form.para.oninput = pronto;
  $('#tr-quero').onclick = async () => {
    const id = await seletorCarta({ ids: sel.dele, titulo: `Repetidas de ${sel.nome}` });
    if (!id) return;
    sel.quero = id;
    $('#tr-quero').innerHTML = mcCarta(id, '', false);
    pronto();
  };
  form.onsubmit = async (e) => {
    e.preventDefault();
    try {
      const r = await api('mercado', 'propor', { para: sel.nome, dou: sel.dou, quero: sel.quero, moedas: +form.moedas.value || 0 });
      atualizarPerfil(r.usuario);
      aviso('Proposta enviada! Sua carta fica guardada até a resposta.', 'ok');
      mcTrocas();
    } catch (err) { aviso(err.message); }
  };
  $('#mc-corpo').querySelectorAll('[data-resp]').forEach((b) => (b.onclick = async () => {
    b.disabled = true;
    try {
      const r = await api('mercado', 'responder', { id: +b.dataset.id, resposta: b.dataset.resp });
      atualizarPerfil(r.usuario);
      aviso({ aceita: 'Troca feita! A carta nova já está na sua coleção.', recusada: 'Proposta recusada.', cancelada: 'Proposta cancelada. Sua carta voltou.' }[r.status], 'ok');
      mcTrocas();
    } catch (err) { aviso(err.message); b.disabled = false; }
  }));
}
