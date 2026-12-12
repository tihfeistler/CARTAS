// ---------- Eventos temáticos (programados pelo admin) ----------
// Jogador: tela #eventos com os eventos ativos e anunciados, missões e prêmio final. Admin: aba "🎪 Eventos temáticos".
const quandoEv = (seg) => {
  const d = Math.floor(seg / 86400);
  const h = Math.floor((seg % 86400) / 3600);
  const m = Math.floor((seg % 3600) / 60);
  return d ? `${d}d ${h}h` : h ? `${h}h ${m}min` : `${Math.max(1, m)}min`;
};
const RAR_EV = { rara: 'Rara', epica: 'Épica', lendaria: 'Lendária' };

async function telaEventos(arg) {
  tela.innerHTML = '<section><p class="sub">Carregando os eventos…</p></section>';
  let j;
  try { j = await api('extras', 'eventos_tema', { _get: {} }); } catch (e) { tela.innerHTML = `<section><p class="vazio">${esc(e.message)}</p></section>`; return; }
  desenharEventos(j.eventos, arg ? +arg : null);
}

function desenharEventos(lista, foco) {
  tela.innerHTML = `<section class="ev-tela"><div class="cabecalho"><h2>🎪 Eventos</h2>
    <p class="sub">Eventos especiais com tempo para acabar: pacote próprio na Loja, moedas extras, missões com um prêmio final para quem completar todas e, nos crossovers, chefes com regras próprias e uma loja de fichas com coisas que só existem no evento.</p></div>
    ${lista.map(eventoHTML).join('') || '<p class="vazio">Nenhum evento agora. Fique de olho no Início!</p>'}</section>`;
  tela.querySelectorAll('[data-ev-missao]').forEach((b) => (b.onclick = async () => {
    b.disabled = true;
    try {
      const r = await api('extras', 'resgatar', { id: +b.dataset.evMissao });
      if (r.usuario) atualizarPerfil(r.usuario);
      if (typeof Som !== 'undefined') Som.tocar('premio');
      aviso(`+${r.premio.moedas} moedas${r.premio.carta ? ' + ' + nomeCarta(r.premio.carta) : ''}${r.premio.item ? ' + ' + r.premio.item.nome : ''}${r.premio.fichas ? ` + ${r.premio.fichas} fichas` : ''}!`, 'ok');
      telaEventos();
    } catch (e) { aviso(e.message); b.disabled = false; }
  }));
  tela.querySelectorAll('[data-ev-final]').forEach((b) => (b.onclick = async () => {
    b.disabled = true;
    try {
      const r = await api('extras', 'evento_final', { id: +b.dataset.evFinal });
      if (r.usuario) atualizarPerfil(r.usuario);
      if (typeof Som !== 'undefined') Som.tocar('premio');
      const div = document.createElement('div');
      div.id = 'ampliada';
      div.innerHTML = `<div class="amp-caixa presentes"><div class="amp-info"><h2>🏆 Prêmio final do evento!</h2>
        ${r.moedas ? `<p class="lb-ev-valor">+🪙 ${r.moedas}</p>` : ''}
        ${r.carta && S.cartas[r.carta] ? `<div class="grade">${cartaHTML(S.cartas[r.carta], { atributos: S.atributos, pequena: true, nova: true })}</div>` : ''}
        ${r.item ? `<p class="hist-avatar">${r.item.tipo === 'avatar' ? avatarHTML({ tipo: 'item', ...r.item }, r.item.nome, 'av-md') : esc(r.item.icone || '')} ${{ arena: 'Arena', verso: 'Verso', avatar: 'Avatar' }[r.item.tipo]} <b>${esc(r.item.nome)}</b>: escolha na Loja › Visual.</p>` : ''}
        <button class="principal" id="amp-fechar">Legal!</button></div></div>`;
      document.body.appendChild(div);
      div.onclick = (e) => { if (e.target === div || e.target.id === 'amp-fechar') div.remove(); };
      desenharEventos(r.eventos);
    } catch (e) { aviso(e.message); b.disabled = false; }
  }));
  ligarCrossover(lista, (l) => desenharEventos(l));
  if (foco) document.querySelector(`[data-ev="${foco}"]`)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function eventoHTML(e) {
  const efeitos = [];
  (e.pacotes_loja || []).forEach((p) => efeitos.push(`📦 <b>${esc(p.nome)}</b> na Loja: ${p.qtd_cartas} cartas, ${p.chance_anime >= 100 ? 'só cartas do evento' : `${p.chance_anime}% de chance de cada uma ser do evento`}, por 🪙 ${p.preco}`));
  if (e.visuais_venda) efeitos.push(`🎨 ${e.visuais_venda} arena(s), verso(s) ou avatar(es) do evento à venda na Loja`);
  if (e.bonus_moedas) efeitos.push(`🪙 +${e.bonus_moedas}% de moedas ao vencer${e.animes.length ? ` com 3+ cartas de ${esc(e.animes.join(' ou '))} no deck` : ''}`);
  if (e.chance_pacotes) efeitos.push(`🎴 Nos pacotes normais, ${e.chance_pacotes}% de chance de cada carta virar uma do evento`);
  const final = e.final_moedas || e.final_carta || e.final_item;
  const fi = e.final_item;
  const itemTxt = fi ? `${fi.tipo === 'avatar' ? avatarHTML({ tipo: 'item', ...fi }, fi.nome, 'av-xs') : esc(fi.icone || '')} ${{ arena: 'arena', verso: 'verso', avatar: 'avatar' }[fi.tipo] || ''} ${esc(fi.nome)}` : '';
  return `<div class="painel ev-card ${e.ativo ? '' : 'em-breve'}" data-ev="${e.id}" style="--ev-cor:${esc(e.cor)}">
    <div class="ev-topo"><span class="ev-emb">${esc(e.emblema)}</span>
      <div><h3>${esc(e.nome)}${e.crossover ? ' <span class="cx-selo">⚔️ CROSSOVER</span>' : ''}</h3>${e.animes.length ? `<div class="ev-animes">${e.animes.map((a) => `<span>${esc(a)}</span>`).join('')}</div>` : ''}</div>
      <span class="ev-tempo">${e.ativo ? `⏳ acaba em <b>${quandoEv(e.segundos_fim)}</b>` : `🔜 começa em <b>${quandoEv(e.segundos_inicio)}</b>`}<small>${dataBR(e.inicio)} → ${dataBR(e.fim)}</small></span></div>
    ${e.descricao ? `<p>${esc(e.descricao)}</p>` : ''}
    ${efeitos.length ? `<ul class="ev-efeitos">${efeitos.map((x) => `<li>${x}</li>`).join('')}</ul>` : ''}
    ${e.ativo && (e.pacote_loja || e.visuais_venda) ? '<button data-ir="loja/evento">🛍️ Ver na Loja (aba Evento)</button>' : ''}
    ${chefesHTML(e)}
    ${e.missoes.length ? `<h4>Missões do evento · ${e.feitas}/${e.missoes.length}</h4><div class="ev-missoes">${e.missoes.map((m) => {
      const pronta = m.progresso >= m.meta;
      return `<div class="ev-missao ${m.resgatada ? 'pega' : pronta ? 'pronta' : ''}"><div><b>${esc(m.titulo)}</b><small>${esc(m.objetivo_nome)}</small>
        <i class="ev-barra"><span style="width:${Math.round((100 * m.progresso) / m.meta)}%"></span></i></div>
        <span class="ev-prog">${m.progresso}/${m.meta}</span><span class="ev-premio">🪙 ${m.premio_moedas}${m.premio_carta ? ` + ${esc(nomeCarta(m.premio_carta))}` : ''}${m.premio_fichas ? ` + ${esc(e.ficha.emblema)} ${m.premio_fichas}` : ''}</span>
        ${m.resgatada ? '<span class="ok">✅</span>' : pronta && e.ativo ? `<button class="lb-bt-forte" data-ev-missao="${m.id}">Coletar</button>` : '<span></span>'}</div>`;
    }).join('')}</div>` : ''}
    ${final ? `<div class="ev-final ${e.final_pego ? 'pego' : e.final_pronto ? 'pronto' : ''}"><span class="ev-emb">🏆</span>
      <div><b>Prêmio final</b><small>Complete todas as missões do evento</small></div>
      <span class="ev-premio">${e.final_moedas ? `🪙 ${e.final_moedas}` : ''}${e.final_moedas && e.final_carta ? ' + ' : ''}${e.final_carta ? esc(nomeCarta(e.final_carta)) : ''}${itemTxt ? ((e.final_moedas || e.final_carta) ? ' + ' : '') + itemTxt : ''}</span>
      ${e.final_pego ? '<span class="ok">✅ Pego</span>' : e.final_pronto ? `<button class="principal" data-ev-final="${e.id}">Pegar</button>` : `<span class="sub">${e.feitas}/${e.missoes.length}</span>`}</div>` : ''}
    ${lojaEvHTML(e)}
  </div>`;
}

// Linhas da faixa "Hoje" do Início
function eventosHoje(lista, linha) {
  return (lista || []).map((e) => linha(esc(e.emblema),
    `<small class="lb-semana-tag">${e.crossover ? '⚔️ Crossover' : '🎪 Evento'}${e.ativo ? ` · acaba em ${quandoEv(e.segundos_fim)}` : ` em breve · começa em ${quandoEv(e.segundos_inicio)}`}</small><b>${esc(e.nome)}</b>`,
    e.prontas ? `${e.prontas} prêmio(s) para coletar!` : [e.chefes ? `⚔️ Chefes ${e.chefes_vencidos}/${e.chefes}` : '', e.missoes ? `Missões ${e.feitas}/${e.missoes}` : '', e.pacote ? 'pacote na Loja' : '',
      e.loja ? `🛒 ${e.ficha.emblema} ${e.fichas}` : '', e.bonus_moedas ? `+${e.bonus_moedas}% moedas` : ''].filter(Boolean).join(' · '),
    [[e.prontas ? 'Coletar' : 'Ver', 'ir:eventos/' + e.id, !!e.prontas]], `ev-linha ${e.prontas ? 'pronta' : ''}`));
}

// ---------- Admin ----------
async function admEventosTema() {
  const j = await api('admin', 'eventos_tema', { _get: {} });
  const vis = (await api('admin', 'visuais', { _get: {} })).itens.filter((i) => i.ativo);
  ADM.evTema = j;
  const optItens = Object.entries({ avatar: 'Avatares', verso: 'Versos', arena: 'Arenas' }).map(([t, n]) => `<optgroup label="${n}">${vis.filter((i) => i.tipo === t)
    .map((i) => `<option value="${t}:${esc(i.id)}">${esc(i.icone)} ${esc(i.nome)}${i.anime && i.anime !== i.nome ? ` (${esc(i.anime)})` : ''}${i.preco < 0 ? ' · exclusivo' : ''}</option>`).join('')}</optgroup>`).join('');
  const agora = new Date(Date.now() - new Date().getTimezoneOffset() * 60000);
  const ini = new Date(agora.getTime() + 864e5);
  const fim = new Date(agora.getTime() + 8 * 864e5);
  const animes = [...new Set(S.catalogo.cartas.map((c) => c.titulo))].sort();
  const objs = Object.entries(j.objetivos);
  $('#adm').innerHTML = `<form class="painel form-adm ev-form" id="f-et"><h3 id="et-titulo">Novo evento temático</h3><input type="hidden" name="id">
    <p class="sub">Programe com antecedência: o evento começa e acaba sozinho nas datas. Os jogadores veem o anúncio alguns dias antes. Enquanto for rascunho, ninguém vê.</p>
    <div class="campos">
      <label>Nome<input name="nome" required maxlength="80" placeholder="ex.: Festival da Folha"></label>
      <label>Emblema<input name="emblema" maxlength="4" value="🎪" class="ev-emb-in"></label>
      <label>Cor<input type="color" name="cor" value="#8a5cff"></label>
      <label>Início<input type="datetime-local" name="inicio" value="${ini.toISOString().slice(0, 11)}14:00" required></label>
      <label>Fim<input type="datetime-local" name="fim" value="${fim.toISOString().slice(0, 11)}23:59" required></label>
      <label>Avisar quantos dias antes<input type="number" name="aviso_dias" min="0" max="14" value="3"></label>
    </div>
    <label>Descrição<input name="descricao" maxlength="255" placeholder="O que é o evento, em uma frase"></label>
    <label class="check cx-check"><input type="checkbox" name="crossover"> <b>⚔️ Crossover</b> <small class="sub">(junta até 12 animes e desenhos, mostra o selo de crossover; chefes e loja do evento ficam lá embaixo)</small></label>
    <div class="ev-animes-adm"><b>Animes do evento</b> <small class="sub">(até 6, ou 12 no crossover; vazio = evento geral, sem pacote nem missões de anime)</small>
      <div id="et-animes"></div>
      <select id="et-add-anime"><option value="">+ adicionar anime…</option>${animes.map((a) => `<option>${esc(a)}</option>`).join('')}</select></div>
    <h4>Bônus</h4>
    <div class="campos">
      <label>Moedas extras ao vencer (%)<input type="number" name="bonus_moedas" min="0" max="50" value="10"></label>
      <label>Chance nos pacotes normais (%)<input type="number" name="chance_pacotes" min="0" max="30" value="10"></label>
    </div>
    <h4>🛍️ Aba Evento da Loja <small class="sub">(com moedas normais; aparece na Loja só enquanto o evento durar)</small></h4>
    <b>Pacotes do evento</b> <small class="sub">(até 6)</small>
    <div id="et-pacotes"></div><button type="button" id="et-add-pacote">+ Pacote</button>
    <div class="cx-bloco"><b>Arenas, versos e avatares à venda</b> <small class="sub">(pode vender até os "só como prêmio"; crie o item em Arenas e versos)</small>
      <div id="et-visuais"></div><button type="button" id="et-add-visual">+ Item à venda</button></div>
    <h4>Missões do evento</h4>
    <div id="et-missoes"></div><button type="button" id="et-add-missao">+ Missão</button>
    <h4>Prêmio final (completar todas as missões)</h4>
    <div class="campos"><label>Moedas<input type="number" name="final_moedas" min="0" value="500"></label>${campoCarta('final_carta', 'Carta (opcional)')}
      <label>Avatar, verso ou arena (opcional)<select name="final_item"><option value="">— nenhum —</option>${optItens}</select></label></div>
    ${cxAdmHTML(optItens)}
    <label class="check ev-pub"><input type="checkbox" name="publicado"> <b>Publicar</b> (programado: aparece para os jogadores nas datas)</label>
    <div class="ev-bts"><button class="principal">Salvar evento</button> <button type="button" id="et-limpar">Novo / limpar</button></div></form>
    <h3>Eventos</h3>
    <table class="ranking adm-tab"><tr><th>Evento</th><th>Período</th><th>O que tem</th><th>Jogadores</th><th></th></tr>
    ${j.eventos.map((e) => `<tr class="${e.situacao === 'encerrado' ? 'off' : ''}"><td><span class="ev-mini" style="background:${esc(e.cor)}">${esc(e.emblema)}</span> <b>${esc(e.nome)}</b>
        <small class="tag ev-sit-${e.situacao}">${{ rascunho: 'rascunho', programado: 'programado', ativo: 'ativo agora', encerrado: 'encerrado' }[e.situacao]}</small><br><small>${esc(e.animes.join(', ') || 'geral')}</small></td>
      <td>${dataBR(e.inicio)} → ${dataBR(e.fim)}</td>
      <td><small>${[e.crossover ? '⚔️ crossover' : '', e.pacotes.length ? `${e.pacotes.length} pacote(s)` : e.pacote ? `pacote 🪙${e.pacote_preco}` : '', e.visuais_venda.length ? `${e.visuais_venda.length} item(ns) à venda` : '', e.bonus_moedas ? `+${e.bonus_moedas}% moedas` : '', e.chance_pacotes ? `${e.chance_pacotes}% nos pacotes` : '', `${e.missoes.length} missões`,
        e.chefes.length ? `${e.chefes.length} chefe(s)` : '', e.loja.length ? `${e.loja.length} na loja` : ''].filter(Boolean).join(' · ')}</small>${cxAdmResumo(e)}</td>
      <td><small>${e.missoes.length ? `${Math.max(0, ...e.missoes.map((m) => m.completas))} completaram alguma · ${e.finais} prêmio(s) final(is)` : '-'}</small></td>
      <td><button data-et-ed="${e.id}">Editar</button> <button data-et-dup="${e.id}" title="Copiar para um evento novo">Duplicar</button> <button data-et-del="${e.id}">Apagar</button></td></tr>`).join('') || '<tr><td colspan="5">Nenhum evento temático ainda.</td></tr>'}</table>`;
  const f = $('#f-et');
  ligarCamposCarta(f);
  let animesSel = [];
  const desenharAnimes = () => {
    $('#et-animes').innerHTML = animesSel.map((a, i) => `<span class="ev-chip">${esc(a)} <button type="button" data-tirar="${i}">×</button></span>`).join('') || '<small class="sub">Nenhum (evento geral)</small>';
    $('#et-animes').querySelectorAll('[data-tirar]').forEach((b) => (b.onclick = () => { animesSel.splice(+b.dataset.tirar, 1); desenharAnimes(); }));
  };
  $('#et-add-anime').onchange = (e) => {
    const a = e.target.value;
    const max = f.crossover.checked ? 12 : 6;
    if (a && !animesSel.includes(a)) { if (animesSel.length < max) animesSel.push(a); else aviso(`No máximo ${max} animes${max === 6 ? ' (marque Crossover para juntar até 12)' : ''}.`); }
    e.target.value = '';
    desenharAnimes();
  };
  const cx = cxAdmLigar(f, j, () => animesSel);
  const RAR_PAC = { ...RAR_EV, mitica: 'Mítica' };
  const linhaPacote = (pc = {}) => {
    const div = document.createElement('div');
    div.className = 'et-pacote-l cx-adm-loja';
    div.dataset.id = pc.id || '';
    const so = (pc.chance ?? 70) >= 100;
    div.innerHTML = `<label>Nome<input data-k="nome" maxlength="80" value="${esc(pc.nome || '')}" placeholder="ex.: Pacote Choque de Universos"></label>
      <label>Preço (moedas)<input type="number" data-k="preco" min="10" value="${pc.preco ?? 400}"></label>
      <label class="cx-l-qtd">Cartas<input type="number" data-k="qtd" min="1" max="10" value="${pc.qtd ?? 5}"></label>
      <label>Garante pelo menos<select data-k="garantia">${Object.entries(RAR_PAC).map(([k, n]) => `<option value="${k}" ${k === (pc.garantia || 'rara') ? 'selected' : ''}>${n}</option>`).join('')}</select></label>
      <label>Cartas do evento<select data-k="modo"><option value="so" ${so ? 'selected' : ''}>Só cartas dos animes do evento</option><option value="chance" ${so ? '' : 'selected'}>Mais chance (o resto normal)</option></select></label>
      <label class="cx-l-qtd et-chance">Chance (%)<input type="number" data-k="chance" min="10" max="99" value="${so ? 70 : pc.chance ?? 70}"></label>
      <label>Só destes animes <small>(vazio = os do evento)</small><select data-k="animes" multiple size="3">${[...new Set(S.catalogo.cartas.map((c) => c.titulo))].sort().map((a) => `<option ${(pc.animes || []).includes(a) ? 'selected' : ''}>${esc(a)}</option>`).join('')}</select></label>
      <label>Descrição (opcional)<input data-k="descricao" maxlength="255" value="${esc(pc.descricao || '')}"></label>
      <button type="button" class="et-tirar" title="Tirar o pacote">🗑️</button>`;
    const modo = div.querySelector('[data-k="modo"]');
    const ver = () => { div.querySelector('.et-chance').hidden = modo.value === 'so'; };
    modo.onchange = ver;
    ver();
    div.querySelector('.et-tirar').onclick = () => div.remove();
    $('#et-pacotes').appendChild(div);
  };
  const linhaVisual = (v = {}) => {
    const div = document.createElement('div');
    div.className = 'et-visual-l cx-adm-loja';
    div.innerHTML = `<label>Item<select data-k="ref">${optItens}</select></label>
      <label class="cx-l-qtd">Preço (moedas)<input type="number" data-k="preco" min="0" value="${v.preco ?? 800}"></label>
      <button type="button" class="et-tirar" title="Tirar da venda">🗑️</button>`;
    if (v.ref) div.querySelector('[data-k="ref"]').value = v.ref;
    div.querySelector('.et-tirar').onclick = () => div.remove();
    $('#et-visuais').appendChild(div);
  };
  $('#et-add-pacote').onclick = () => { if (document.querySelectorAll('.et-pacote-l').length >= 6) return aviso('No máximo 6 pacotes por evento.'); linhaPacote({ nome: 'Pacote ' + (f.nome.value || 'do evento') }); };
  $('#et-add-visual').onclick = () => linhaVisual();
  const linhaMissao = (m = {}) => {
    const div = document.createElement('div');
    div.className = 'et-missao campos';
    div.dataset.id = m.id || '';
    div.innerHTML = `<label>Título<input data-k="titulo" maxlength="80" value="${esc(m.titulo || '')}" placeholder="ex.: Vença 3 com o time da Folha"></label>
      <label>Objetivo<select data-k="objetivo">${objs.map(([k, n]) => `<option value="${k}" ${k === (m.objetivo || 'vencer_tema') ? 'selected' : ''}>${esc(n)}</option>`).join('')}</select></label>
      <label>Quantidade<input type="number" data-k="meta" min="1" value="${m.meta || 3}"></label>
      <label>Moedas<input type="number" data-k="premio_moedas" min="0" value="${m.premio_moedas ?? 150}"></label>
      <label title="Fichas da loja do evento">Fichas<input type="number" data-k="premio_fichas" min="0" value="${m.premio_fichas ?? 0}"></label>
      <span class="et-m-carta">${campoCarta('m_carta', 'Carta (opcional)')}</span>
      <button type="button" class="et-tirar" title="Tirar a missão">🗑️</button>`;
    div.querySelector('input[name="m_carta"]').value = m.premio_carta || '';
    div.querySelector('.et-tirar').onclick = () => div.remove();
    $('#et-missoes').appendChild(div);
    ligarCamposCarta(div);
  };
  $('#et-add-missao').onclick = () => linhaMissao();
  const preencher = (e, copia = false) => {
    f.reset();
    $('#et-missoes').innerHTML = '';
    f.id.value = copia ? '' : e.id;
    ['nome', 'emblema', 'cor', 'descricao', 'aviso_dias', 'bonus_moedas', 'chance_pacotes', 'final_moedas']
      .forEach((k) => (f[k].value = e[k] ?? ''));
    if (copia) f.nome.value = e.nome + ' (cópia)';
    f.inicio.value = paraInput(e.inicio);
    f.fim.value = paraInput(e.fim);
    f.final_carta.value = e.final_carta || '';
    f.final_item.value = e.final_item ? e.final_item.ref : '';
    $('#et-pacotes').innerHTML = '';
    $('#et-visuais').innerHTML = '';
    (e.pacotes || []).forEach((pc) => linhaPacote(copia ? { ...pc, id: '' } : pc));
    if (e.pacote && !(e.pacotes || []).length) linhaPacote({ nome: e.pacote_nome || 'Pacote ' + e.nome, preco: e.pacote_preco, qtd: e.pacote_qtd, chance: e.pacote_chance, garantia: e.pacote_garantia });
    (e.visuais_venda || []).forEach(linhaVisual);
    f.crossover.checked = e.crossover;
    f.publicado.checked = copia ? false : e.publicado;
    cx.preencher(e, copia);
    animesSel = [...e.animes];
    desenharAnimes();
    e.missoes.forEach((m) => linhaMissao(copia ? { ...m, id: '' } : m));
    atualizarCamposCarta(f);
    $('#et-titulo').textContent = copia ? 'Novo evento (cópia)' : `Editando: ${e.nome}`;
    f.scrollIntoView({ behavior: 'smooth' });
  };
  $('#et-limpar').onclick = () => { f.reset(); f.id.value = ''; f.final_carta.value = ''; atualizarCamposCarta(f); animesSel = []; desenharAnimes(); $('#et-missoes').innerHTML = ''; $('#et-pacotes').innerHTML = ''; $('#et-visuais').innerHTML = ''; cx.preencher(null); $('#et-titulo').textContent = 'Novo evento temático'; };
  desenharAnimes();
  [{ titulo: 'Jogue com o time do evento', objetivo: 'jogar_tema', meta: 5, premio_moedas: 100 }, { titulo: 'Vença com o time do evento', objetivo: 'vencer_tema', meta: 3, premio_moedas: 200 },
    { titulo: 'Abra pacotes', objetivo: 'abrir_pacote', meta: 2, premio_moedas: 100 }].forEach(linhaMissao);
  f.onsubmit = async (ev) => {
    ev.preventDefault();
    const o = form2obj(f);
    const missoes = [...document.querySelectorAll('.et-missao')].map((d) => ({ id: d.dataset.id ? +d.dataset.id : 0,
      ...Object.fromEntries([...d.querySelectorAll('[data-k]')].map((x) => [x.dataset.k, x.value])), premio_carta: d.querySelector('input[name="m_carta"]').value }));
    const pacotes = [...document.querySelectorAll('.et-pacote-l')].map((d) => {
      const k = (n) => d.querySelector(`[data-k="${n}"]`);
      return { id: d.dataset.id ? +d.dataset.id : 0, nome: k('nome').value, preco: +k('preco').value, qtd: +k('qtd').value, garantia: k('garantia').value,
        so_evento: k('modo').value === 'so', chance: +k('chance').value, animes: [...k('animes').selectedOptions].map((o) => o.value), descricao: k('descricao').value };
    });
    const visuais_venda = [...document.querySelectorAll('.et-visual-l')].map((d) => ({ ref: d.querySelector('[data-k="ref"]').value, preco: +d.querySelector('[data-k="preco"]').value }));
    const dados = { ...o, animes: animesSel, missoes, pacote: false, pacotes, visuais_venda, publicado: f.publicado.checked, crossover: f.crossover.checked, ...cx.dados() };
    ['m_carta', 'c_lider', 'c_carta', 'l_carta'].forEach((k) => delete dados[k]);
    try {
      await api('admin', 'salvar_evento_tema', dados);
      aviso(f.publicado.checked ? 'Evento salvo e programado!' : 'Rascunho salvo (os jogadores ainda não veem).', 'ok');
      admEventosTema();
    } catch (err) { aviso(err.message); }
  };
  const achar = (id) => j.eventos.find((x) => x.id === +id);
  $('#adm').querySelectorAll('[data-et-ed]').forEach((b) => (b.onclick = () => preencher(achar(b.dataset.etEd))));
  $('#adm').querySelectorAll('[data-et-dup]').forEach((b) => (b.onclick = () => preencher(achar(b.dataset.etDup), true)));
  $('#adm').querySelectorAll('[data-et-del]').forEach((b) => (b.onclick = async () => {
    const e = achar(b.dataset.etDel);
    if (b.dataset.certeza !== '1') { b.dataset.certeza = '1'; b.textContent = 'Certeza?'; return; }
    try { await api('admin', 'apagar_evento_tema', { id: e.id }); aviso('Evento apagado.', 'ok'); admEventosTema(); } catch (err) { aviso(err.message); }
  }));
}

// ---------- Loja › aba Evento (moedas normais): pacotes do evento e arenas/versos/avatares do evento ----------
function lojaEventoHTML(lista, j) {
  const pacs = Object.fromEntries(j.pacotes.map((p) => [p.id, p]));
  const visual = (v) => v.tipo === 'arena'
    ? `<div class="vis-arena partida-mini${semDesenho(v) ? ' sem-desenho' : ''}" data-arena="${esc(v.id)}" ${v.imagem ? `style="background-image:url('${esc(v.imagem)}')"` : semDesenho(v) ? `style="background:${fundoReserva(v, 'arena')}"` : ''}><span>${esc(v.icone)}</span></div>`
    : v.tipo === 'verso' ? versoHTML('', v) : avatarHTML({ tipo: 'item', ...v }, v.nome, 'av-lg');
  return `<p class="sub">Coisas que só ficam à venda enquanto o evento durar. Paga com moedas normais. (As fichas do evento são gastas na loja do próprio evento, em Eventos.)</p>
    ${lista.map((e) => `<div class="painel ev-card ev-loja" style="--ev-cor:${esc(e.cor)}">
      <div class="ev-topo"><span class="ev-emb">${esc(e.emblema)}</span><div><h3>${esc(e.nome)}${e.crossover ? ' <span class="cx-selo">⚔️ CROSSOVER</span>' : ''}</h3>
        ${e.animes.length ? `<div class="ev-animes">${e.animes.map((a) => `<span>${esc(a)}</span>`).join('')}</div>` : ''}</div>
        <span class="ev-tempo">⏳ acaba em <b>${quandoEv(e.segundos_fim)}</b><small>até ${dataBR(e.fim)}</small></span></div>
      ${e.pacotes.length ? `<h4>📦 Pacotes do evento</h4><div class="pacotes">${e.pacotes.map((id) => (pacs[id] ? pacoteHTML(pacs[id], j) : '')).join('')}</div>` : ''}
      ${e.visuais.length ? `<h4>🎨 Arenas, versos e avatares do evento</h4><div class="visuais-grade ev-vis">${e.visuais.map((v) => `<div class="vis-item ${v.tenho ? 'usando' : 'bloq'}">
        ${visual(v)}<b>${esc(v.icone && v.tipo !== 'arena' && v.tipo !== 'avatar' ? v.icone + ' ' : '')}${esc(v.nome)}</b><small>${{ arena: 'Arena', verso: 'Verso', avatar: 'Avatar' }[v.tipo]}${v.preco < 0 ? ' · exclusivo do evento' : ''}</small>
        ${v.tenho ? '<span class="ok">✓ Você já tem</span>' : `<button class="principal" data-ev-vis="${e.id}|${v.tipo}|${esc(v.id)}">Comprar por ${v.preco_evento} 🪙</button>`}</div>`).join('')}</div>` : ''}
    </div>`).join('')}
    <div id="abertura-ev"></div>`;
}

function ligarLojaEvento(recarregar) {
  tela.querySelectorAll('[data-ev-vis]').forEach((b) => (b.onclick = async () => {
    const [evento, tipo, id] = b.dataset.evVis.split('|');
    if (!confirmarClique(b, 'Clique de novo para pagar')) return;
    b.disabled = true;
    try {
      const r = await api('loja', 'comprar_visual_evento', { evento: +evento, tipo, id });
      if (r.usuario) atualizarPerfil(r.usuario);
      aviso('Comprado e já em uso!', 'ok');
      recarregar();
    } catch (err) { aviso(err.message); b.disabled = false; }
  }));
}
