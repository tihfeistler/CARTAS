// ---------- Crossover: chefes do evento, fichas e loja do evento ----------
// Jogador: seções dentro do cartão do evento (tela #eventos) e o fim da partida contra o chefe.
// Admin: chefes e loja dentro do formulário do evento temático (aba "🎪 Eventos temáticos").
const CX_NIVEL = { facil: 'Fácil', normal: 'Normal', dificil: 'Difícil' };
const CX_REGRAS = {
  bonus: 'Chefe com bônus num atributo', forte: 'Chefe mais forte em tudo', bloqueio: 'Atributo bloqueado', invertido: 'Menor valor vence',
  casa: 'Bônus para as cartas de um anime (do jogador)', elemento: 'Vantagem de elemento maior', energia: 'Chefe começa com energia cheia',
  sem_capita: 'Carta Mestre sem poder', sem_golpe: 'Ninguém usa golpes',
};
const CX_REGRA_VALOR = ['bonus', 'forte', 'casa', 'elemento'];
const CX_REGRA_ATRIB = ['bonus', 'bloqueio', 'invertido'];
const cxEstrelas = (n) => [1, 2, 3].map((i) => `<i class="${i <= n ? 'on' : ''}">★</i>`).join('');

function cxItemTxt(it, cls = 'av-xs') {
  if (!it) return '';
  return `${it.tipo === 'avatar' ? avatarHTML({ tipo: 'item', ...it }, it.nome, cls) : esc(it.icone || '')} ${{ arena: 'arena', verso: 'verso', avatar: 'avatar' }[it.tipo] || ''} ${esc(it.nome)}`;
}

function cxPremios(ch, f) {
  const p = [];
  if (ch.premio_moedas) p.push(`🪙 ${ch.premio_moedas}`);
  if (ch.premio_carta) p.push(`🎴 ${esc(nomeCarta(ch.premio_carta))}${S.cartas[ch.premio_carta] && S.cartas[ch.premio_carta].exclusiva ? ' <small class="cx-excl">exclusiva</small>' : ''}`);
  if (ch.premio_item) p.push(cxItemTxt(ch.premio_item));
  if (ch.premio_fichas) p.push(`${esc(f.emblema)} ${ch.premio_fichas}`);
  return p.join(' + ');
}

function chefesHTML(e) {
  if (!e.chefes || !e.chefes.length) return '';
  const f = e.ficha;
  const venc = e.chefes.filter((c) => c.vitorias > 0).length;
  return `<h4>⚔️ Chefes do evento · ${venc}/${e.chefes.length}</h4><div class="cx-chefes">${e.chefes.map((ch) => {
    const c = S.cartas[ch.lider];
    const prem = cxPremios(ch, f);
    let bt = '';
    if (e.ativo) {
      bt = ch.bloqueado ? '<span class="sub">🔒 Vença o chefe anterior</span>'
        : ch.restam === 0 ? '<span class="sub">⏳ Sem tentativas hoje. Volte amanhã!</span>'
          : `<button class="principal" data-cx-chefe="${ch.id}">⚔️ ${ch.vitorias ? 'Enfrentar de novo' : 'Enfrentar'}</button>`;
    }
    return `<div class="cx-chefe ${ch.vitorias ? 'vencido' : ''} ${ch.bloqueado ? 'bloqueado' : ''}">
      <div class="cx-lider">${c ? cartaHTML(c, { atributos: S.atributos, pequena: true }) : ''}</div>
      <div class="cx-info"><div class="cx-cab"><b>${esc(ch.nome)}</b><span class="tag">${CX_NIVEL[ch.nivel] || ch.nivel}${ch.estrelas > 1 ? ' · cartas ' + '★'.repeat(ch.estrelas - 1) : ''}</span>
        ${ch.vitorias ? `<span class="cx-feito">✅ ${ch.vitorias}× <span class="hist-estrelas-fim mini">${cxEstrelas(ch.melhor)}</span></span>` : ''}</div>
        ${ch.intro ? `<p class="cx-fala">“${esc(ch.intro)}”</p>` : ''}
        ${ch.regras.length ? `<div class="chips">${ch.regras.map((r) => `<span class="chip regra" title="${esc(r.texto)}">📜 ${esc(r.nome)}: ${esc(r.texto)}</span>`).join('')}</div>` : ''}
        ${ch.entrada_texto ? `<p class="cx-entrada">🚪 <b>Regra de entrada:</b> ${esc(ch.entrada_texto)}</p>` : ''}
        <p class="cx-premios">${prem ? `🏆 1ª vitória: <span class="ev-premio">${prem}</span>` : ''}${ch.fichas_vitoria ? ` · depois: <span class="ev-premio">${esc(f.emblema)} ${ch.fichas_vitoria}</span> por vitória` : ''}</p>
        <div class="cx-pe">${ch.restam != null && e.ativo ? `<small class="sub">Tentativas hoje: ${ch.restam}/${ch.tentativas_dia}</small>` : '<span></span>'}${bt}</div>
      </div></div>`;
  }).join('')}</div>`;
}

function lojaEvHTML(e) {
  if (!e.loja || !e.loja.length) return '';
  const f = e.ficha;
  return `<h4>🛒 Loja do evento <span class="cx-saldo">${esc(f.emblema)} ${e.fichas} ${esc(f.nome)}</span></h4>
    <p class="sub">Ganhe ${esc(f.nome)} vencendo os chefes e nas missões do evento. Elas só valem enquanto o evento durar.</p>
    <div class="cx-loja">${e.loja.map((it) => {
      const c = it.tipo === 'carta' && S.cartas[it.ref];
      const arte = c ? miniCarta(c) : it.tipo === 'item' ? (it.item.tipo === 'avatar' ? avatarHTML({ tipo: 'item', ...it.item }, it.item.nome, 'av-md') : `<span class="cx-ico">${esc(it.item.icone || '🎁')}</span>`) : '<span class="cx-ico">🪙</span>';
      const nome = c ? `${esc(nomeCarta(it.ref))}${it.qtd > 1 ? ` ×${it.qtd}` : ''}` : it.tipo === 'item' ? `${{ arena: 'Arena', verso: 'Verso', avatar: 'Avatar' }[it.item.tipo]} ${esc(it.item.nome)}` : `${it.qtd} moedas`;
      const sub = c ? `${RARIDADE_NOME[c.raridade]} · ${esc(c.titulo)}${c.exclusiva ? ' · <b class="cx-excl">exclusiva do evento</b>' : ''}` : '';
      const lim = it.limite ? `<small>${it.compradas}/${it.limite}</small>` : '';
      const pode = e.ativo && !it.esgotado && e.fichas >= it.preco;
      return `<div class="cx-item ${it.esgotado ? 'esgotado' : ''}">${arte}<div><b>${nome}</b>${sub ? `<small>${sub}</small>` : ''}${lim}</div>
        ${it.esgotado ? '<span class="ok">✅</span>' : `<button ${pode ? '' : 'disabled'} data-cx-comprar="${it.id}" title="${pode ? '' : e.fichas < it.preco ? 'Fichas insuficientes' : ''}">${esc(f.emblema)} ${it.preco}</button>`}</div>`;
    }).join('')}</div>`;
}

/** Liga os botões de chefe e loja da tela de eventos. */
function ligarCrossover(lista, redesenhar) {
  tela.querySelectorAll('[data-cx-chefe]').forEach((b) => (b.onclick = () => {
    const id = +b.dataset.cxChefe;
    let ch = null;
    lista.forEach((e) => (e.chefes || []).forEach((c) => { if (c.id === id) ch = c; }));
    if (ch) cxEscolherDeck(ch);
  }));
  tela.querySelectorAll('[data-cx-comprar]').forEach((b) => (b.onclick = async () => {
    b.disabled = true;
    try {
      const r = await api('extras', 'evento_loja', { id: +b.dataset.cxComprar });
      if (r.usuario) atualizarPerfil(r.usuario);
      if (typeof Som !== 'undefined') Som.tocar('premio');
      const g = r.ganhou;
      aviso(g.carta ? `🎴 ${nomeCarta(g.carta)}${g.qtd > 1 ? ' ×' + g.qtd : ''} na coleção!` : g.item ? `${g.item.nome}: escolha na Loja › Visual.` : `+${g.qtd} moedas!`, 'ok');
      if (g.carta) recarregarCatalogo().catch(() => {});
      redesenhar(r.eventos);
    } catch (e) { aviso(e.message); b.disabled = false; }
  }));
}

/** Escolhe o deck (só os que cumprem a regra de entrada) e começa a partida contra o chefe. */
function cxEscolherDeck(ch) {
  const div = document.createElement('div');
  div.id = 'ampliada';
  const ult = +localStorage.getItem('cx_slot') || 0;
  const bons = ch.decks.filter((d) => !d.erro);
  const sel = (bons.find((d) => d.slot === ult) || bons.find((d) => d.ativo) || bons[0] || {}).slot;
  div.innerHTML = `<div class="amp-caixa cx-modal"><div class="amp-info"><h2>⚔️ ${esc(ch.nome)}</h2>
    ${ch.entrada_texto ? `<p class="cx-entrada">🚪 ${esc(ch.entrada_texto)}</p>` : '<p class="sub">Qualquer deck completo vale.</p>'}
    <div class="cx-decks">${ch.decks.map((d) => `<label class="cx-deck ${d.erro ? 'nao' : ''}"><input type="radio" name="cx-deck" value="${d.slot}" ${d.erro ? 'disabled' : ''} ${d.slot === sel ? 'checked' : ''}>
      <b>${esc(d.nome)}</b> <small>força ${d.forca}</small>${d.erro ? `<small class="cx-erro">${esc(d.erro)}</small>` : ''}</label>`).join('') || '<p class="vazio">Você ainda não tem um deck completo.</p>'}</div>
    ${bons.length ? '' : '<p class="sub">Monte um deck que cumpra a regra em <b>Deck</b> (você tem vários espaços de deck).</p>'}
    <div class="linha"><button class="principal" id="cx-ir" ${bons.length ? '' : 'disabled'}>⚔️ Começar</button><button data-ir="deck" id="cx-deck">Montar deck</button><button id="amp-fechar">Cancelar</button></div></div></div>`;
  document.body.appendChild(div);
  div.onclick = (e) => { if (e.target === div || e.target.id === 'amp-fechar' || e.target.id === 'cx-deck') div.remove(); };
  div.querySelector('#cx-ir').onclick = async (e) => {
    const slot = +(div.querySelector('input[name="cx-deck"]:checked') || {}).value || 0;
    e.target.disabled = true;
    try {
      const r = await api('partida', 'nova_chefe', { chefe: ch.id, slot });
      localStorage.setItem('cx_slot', slot);
      div.remove();
      location.hash = '#partida/' + r.partida.id;
    } catch (err) { aviso(err.message); e.target.disabled = false; }
  };
}

/** Fim da partida contra o chefe do evento. */
function crossoverFim(p, g, pr) {
  const h = p.historia;
  const cx = h.crossover;
  const r = (pr && pr.chefe) || {};
  const venceu = g.fim.resultado === 'vitoria';
  const f = r.ficha || { nome: 'Fichas', emblema: '🎟️' };
  let txt = '';
  const fala = venceu ? (h.fala_derrota || '') : 'Volte quando estiver mais forte.';
  if (fala) txt += `<div class="hist-balao fim">${S.cartas[h.lider] ? miniCarta(S.cartas[h.lider]) : ''}<p>“${esc(fala)}”</p></div>`;
  if (venceu && r.estrelas) txt += `<p class="hist-estrelas-fim">${cxEstrelas(r.estrelas)}</p>`;
  if (r.primeira) {
    txt += `<p class="hist-ganhou">⚔️ ${esc(h.nome.replace(/^⚔️\s*/, ''))} derrotado pela 1ª vez!</p>`;
    if (r.moedas) txt += `<p class="hist-ganhou">Prêmio do chefe: 🪙 +${r.moedas}</p>`;
    const c = r.carta && S.cartas[r.carta];
    if (c) txt += `<p>🎁 Carta nova:</p><div class="hist-premio">${cartaHTML(c, { atributos: S.atributos, pequena: true, nova: true })}</div>`;
    if (r.item) txt += `<p class="hist-ganhou hist-avatar">${cxItemTxt(r.item, 'av-md')}: escolha na Loja › Visual.</p>`;
  }
  if (r.fichas) txt += `<p class="hist-ganhou">${esc(f.emblema)} +${r.fichas} ${esc(f.nome)} (você tem ${r.saldo})</p>`;
  setTimeout(() => {
    const b = document.querySelector('[data-cx-de-novo]');
    if (b) b.onclick = async () => {
      b.disabled = true;
      try {
        const n = await api('partida', 'nova_chefe', { chefe: cx.chefe, slot: +localStorage.getItem('cx_slot') || 0 });
        location.hash = '#partida/' + n.partida.id;
      } catch (e) { aviso(e.message); b.disabled = false; }
    };
  });
  return `${txt}<div class="linha"><button class="principal" data-cx-de-novo>⚔️ Enfrentar de novo</button>
    <button data-ir="eventos/${cx.evento}">${esc(cx.emblema || '🎪')} Voltar ao evento</button><button data-ir="lobby">Início</button></div>`;
}

// ---------- Admin ----------

/** Seções "Chefes" e "Loja do evento" do formulário. j = resposta do admin (desenhos, classes); optItens = <option> dos visuais. */
function cxAdmHTML(optItens) {
  return `<h4>⚔️ Chefes do evento <small class="sub">(até 8; partida contra o computador com regras próprias)</small></h4>
    <div id="cx-chefes"></div><button type="button" id="cx-add-chefe">+ Chefe</button>
    <h4>🛒 Loja do evento <small class="sub">(paga com as fichas do evento; até 16 itens)</small></h4>
    <div class="campos"><label>Nome das fichas<input name="ficha_nome" maxlength="30" placeholder="Fichas"></label>
      <label>Emblema<input name="ficha_emblema" maxlength="4" placeholder="🎟️" class="ev-emb-in"></label></div>
    <p class="sub">Fichas vêm dos chefes (1ª vitória e cada vitória depois) e das missões do evento (campo Fichas). Cartas marcadas como <b>exclusivas de evento</b> (em Cartas) só saem assim.</p>
    <div id="cx-loja"></div><button type="button" id="cx-add-loja">+ Item na loja</button>
    <select hidden id="cx-opt-itens">${optItens}</select>`;
}

function cxAdmLigar(f, j, animesSel) {
  const optItens = $('#cx-opt-itens').innerHTML;
  const animesTodos = [...new Set(S.catalogo.cartas.map((c) => c.titulo))].sort();
  const elementos = S.catalogo.elementos || [];
  const chips = (lista, onTirar, rot = (x) => x) => lista.map((a, i) => `<span class="ev-chip">${esc(rot(a))} <button type="button" data-tirar="${i}">×</button></span>`).join('') || '<small class="sub">nenhum</small>';

  const linhaChefe = (ch = {}) => {
    const st = {
      deck: [...(ch.deck || [])],
      regras: (ch.regras || []).map((r) => ({ ...r })),
      ent: { animes: [], classes: [], raridade_max: '', elementos: [], minimo: 0, ...(ch.entrada || {}) },
    };
    st.ent = { ...st.ent, animes: [...st.ent.animes], classes: [...st.ent.classes], elementos: [...st.ent.elementos] };
    const div = document.createElement('div');
    div.className = 'painel cx-adm-chefe';
    div.dataset.id = ch.id || '';
    div.innerHTML = `<div class="cx-adm-topo"><b class="cx-adm-n"></b><input data-k="nome" maxlength="80" placeholder="Nome do chefe (ex.: Rei dos Vilões)" value="${esc(ch.nome || '')}">
        <label class="check"><input type="checkbox" data-k="ativo" ${ch.ativo === false ? '' : 'checked'}> ativo</label>
        <button type="button" class="cx-sobe" title="Subir">▲</button><button type="button" class="cx-tirar" title="Tirar o chefe">🗑️</button></div>
      <div class="campos">${campoCarta('c_lider', 'Carta do chefe', false)}
        <label>Nível<select data-k="nivel">${Object.entries(CX_NIVEL).map(([k, n]) => `<option value="${k}" ${k === (ch.nivel || 'normal') ? 'selected' : ''}>${n}</option>`).join('')}</select></label>
        <label>Estrelas das cartas do chefe<select data-k="estrelas">${[1, 2, 3, 4, 5, 6].map((n) => `<option value="${n}" ${n === (ch.estrelas || 1) ? 'selected' : ''}>${n === 1 ? 'normal' : '★'.repeat(n - 1)}</option>`).join('')}</select></label>
        <label>Tentativas por dia<input type="number" data-k="tentativas_dia" min="0" max="100" value="${ch.tentativas_dia ?? 0}" title="0 = sem limite"></label>
        <label class="check"><input type="checkbox" data-k="em_ordem" ${ch.em_ordem ? 'checked' : ''}> só depois de vencer o chefe anterior</label></div>
      <div class="campos cx-falas"><label>Fala antes da partida<input data-k="intro" maxlength="255" value="${esc(ch.intro || '')}" placeholder="ex.: Universos inteiros já caíram diante de mim."></label>
        <label>Fala quando perde<input data-k="derrota" maxlength="255" value="${esc(ch.derrota || '')}" placeholder="ex.: Impossível... vencido por um mortal?"></label></div>
      <div class="cx-bloco"><b>Deck do chefe</b> <small class="sub">(a carta do chefe já entra; o que faltar completa sozinho com cartas que cumprem a regra de entrada, senão dos animes do evento)</small>
        <div class="cx-deck-adm"></div><button type="button" class="cx-add-carta">+ Carta no deck</button></div>
      <div class="cx-bloco"><b>Regras especiais</b> <small class="sub">(até 4)</small><div class="cx-regras"></div><button type="button" class="cx-add-regra">+ Regra</button></div>
      <div class="cx-bloco"><b>Regra de entrada</b> <small class="sub">(que deck o jogador pode usar; vazio = qualquer deck)</small>
        <div class="cx-ent-linha"><span>Animes/desenhos:</span><span class="cx-ent-animes"></span>
          <select class="cx-ent-add-anime"><option value="">+ anime…</option>${animesTodos.map((a) => `<option>${esc(a)}</option>`).join('')}</select>
          <button type="button" class="cx-so-desenhos">Só desenhos</button><button type="button" class="cx-so-evento">Animes do evento</button></div>
        <div class="cx-ent-linha"><span>Classes:</span><span class="cx-ent-classes"></span>
          <select class="cx-ent-add-classe"><option value="">+ classe…</option>${(j.classes || []).map((a) => `<option>${esc(a)}</option>`).join('')}</select>
          <small class="sub">(ex.: crie a classe "Vilões" em Cartas e use aqui)</small></div>
        <div class="cx-ent-linha"><span>Elementos:</span>${elementos.map((el) => `<label class="check"><input type="checkbox" class="cx-ent-el" value="${esc(el.id)}" ${st.ent.elementos.includes(el.id) ? 'checked' : ''}> ${esc(el.icone || '')} ${esc(el.nome)}</label>`).join('')}</div>
        <div class="campos"><label>Raridade máxima<select class="cx-ent-rar"><option value="">qualquer</option>${Object.entries(RARIDADE_NOME).map(([k, n]) => `<option value="${k}" ${k === st.ent.raridade_max ? 'selected' : ''}>até ${n}</option>`).join('')}</select></label>
          <label>Quantas do deck precisam cumprir<input type="number" class="cx-ent-min" min="0" max="${S.catalogo.tamanho_deck || 12}" value="${st.ent.minimo || 0}" title="0 = todas"></label></div></div>
      <div class="cx-bloco"><b>Prêmios</b><div class="campos">
        <label>Moedas (1ª vitória)<input type="number" data-k="premio_moedas" min="0" value="${ch.premio_moedas ?? 300}"></label>
        ${campoCarta('c_carta', 'Carta (1ª vitória)')}
        <label>Avatar, verso ou arena (1ª vitória)<select data-k="premio_item"><option value="">— nenhum —</option>${optItens}</select></label>
        <label>Fichas (1ª vitória)<input type="number" data-k="premio_fichas" min="0" value="${ch.premio_fichas ?? 30}"></label>
        <label>Fichas por vitória depois<input type="number" data-k="fichas_vitoria" min="0" value="${ch.fichas_vitoria ?? 10}"></label></div></div>`;
    div.querySelector('input[name="c_lider"]').value = ch.lider || '';
    div.querySelector('input[name="c_carta"]').value = ch.premio_carta || '';
    div.querySelector('[data-k="premio_item"]').value = ch.premio_item ? ch.premio_item.ref : '';
    div._st = st;
    const desDeck = () => {
      const box = div.querySelector('.cx-deck-adm');
      box.innerHTML = st.deck.map((id, i) => `<span class="ev-chip cx-carta-chip">${miniCarta(S.cartas[id])} ${esc(nomeCarta(id))} <button type="button" data-tirar="${i}">×</button></span>`).join('') || '<small class="sub">só a carta do chefe (o resto automático)</small>';
      box.querySelectorAll('[data-tirar]').forEach((b) => (b.onclick = () => { st.deck.splice(+b.dataset.tirar, 1); desDeck(); }));
    };
    div.querySelector('.cx-add-carta').onclick = async () => {
      const id = await seletorCarta({ titulo: 'Carta para o deck do chefe' });
      if (id && !st.deck.includes(id) && st.deck.length < (S.catalogo.tamanho_deck || 12) - 1) { st.deck.push(id); desDeck(); }
    };
    const desRegras = () => {
      const box = div.querySelector('.cx-regras');
      box.innerHTML = '';
      st.regras.forEach((r, i) => {
        const l = document.createElement('div');
        l.className = 'cx-regra campos';
        l.innerHTML = `<label>Tipo<select data-r="tipo">${Object.entries(CX_REGRAS).map(([k, n]) => `<option value="${k}" ${k === r.tipo ? 'selected' : ''}>${n}</option>`).join('')}</select></label>
          <label class="cx-r-atr">Atributo<select data-r="atributo">${S.atributos.map((a) => `<option value="${a.id}" ${a.id === r.atributo ? 'selected' : ''}>${esc(a.nome)}</option>`).join('')}</select></label>
          <label class="cx-r-val">%<input type="number" data-r="valor" min="0.1" max="3" step="0.1" title="Até 3% (vale quebrado, como 2,4)" value="${r.valor || 1.5}"></label>
          <label class="cx-r-anime">Anime<select data-r="anime"><option value="">1º anime do evento</option>${animesTodos.map((a) => `<option ${a === r.anime ? 'selected' : ''}>${esc(a)}</option>`).join('')}</select></label>
          <label>Nome da regra<input data-r="nome" maxlength="40" value="${esc(r.nome || '')}" placeholder="ex.: Fúria Multiversal"></label>
          <button type="button" class="et-tirar" title="Tirar a regra">🗑️</button>`;
        const ver = () => {
          const t = l.querySelector('[data-r="tipo"]').value;
          l.querySelector('.cx-r-atr').hidden = !CX_REGRA_ATRIB.includes(t);
          l.querySelector('.cx-r-val').hidden = !CX_REGRA_VALOR.includes(t);
          l.querySelector('.cx-r-anime').hidden = t !== 'casa';
        };
        l.querySelectorAll('[data-r]').forEach((x) => (x.oninput = () => { r[x.dataset.r] = x.type === 'number' ? +x.value : x.value; ver(); }));
        l.querySelector('.et-tirar').onclick = () => { st.regras.splice(i, 1); desRegras(); };
        ver();
        box.appendChild(l);
      });
    };
    div.querySelector('.cx-add-regra').onclick = () => {
      if (st.regras.length >= 4) return aviso('No máximo 4 regras por chefe.');
      st.regras.push({ tipo: 'forte', atributo: S.atributos[0].id, valor: 10, nome: '' });
      desRegras();
    };
    const desEnt = () => {
      const a = div.querySelector('.cx-ent-animes');
      a.innerHTML = chips(st.ent.animes);
      a.querySelectorAll('[data-tirar]').forEach((b) => (b.onclick = () => { st.ent.animes.splice(+b.dataset.tirar, 1); desEnt(); }));
      const c = div.querySelector('.cx-ent-classes');
      c.innerHTML = chips(st.ent.classes);
      c.querySelectorAll('[data-tirar]').forEach((b) => (b.onclick = () => { st.ent.classes.splice(+b.dataset.tirar, 1); desEnt(); }));
    };
    div.querySelector('.cx-ent-add-anime').onchange = (e) => { const v = e.target.value; if (v && !st.ent.animes.includes(v)) st.ent.animes.push(v); e.target.value = ''; desEnt(); };
    div.querySelector('.cx-ent-add-classe').onchange = (e) => { const v = e.target.value; if (v && !st.ent.classes.includes(v)) st.ent.classes.push(v); e.target.value = ''; desEnt(); };
    div.querySelector('.cx-so-desenhos').onclick = () => { st.ent.animes = (j.desenhos || []).filter((d) => animesTodos.includes(d)); desEnt(); };
    div.querySelector('.cx-so-evento').onclick = () => { st.ent.animes = [...animesSel()]; desEnt(); };
    div.querySelector('.cx-tirar').onclick = () => { div.remove(); numerar(); };
    div.querySelector('.cx-sobe').onclick = () => { if (div.previousElementSibling) div.parentNode.insertBefore(div, div.previousElementSibling); numerar(); };
    $('#cx-chefes').appendChild(div);
    ligarCamposCarta(div);
    desDeck(); desRegras(); desEnt(); numerar();
  };
  const numerar = () => document.querySelectorAll('.cx-adm-chefe .cx-adm-n').forEach((b, i) => (b.textContent = `#${i + 1}`));

  const linhaLoja = (l = {}) => {
    const div = document.createElement('div');
    div.className = 'cx-adm-loja campos';
    div.dataset.id = l.id || '';
    div.innerHTML = `<label>Tipo<select data-k="tipo"><option value="carta">Carta</option><option value="item">Avatar, verso ou arena</option><option value="moedas">Moedas</option></select></label>
      <span class="cx-l-carta">${campoCarta('l_carta', 'Carta', false)}</span>
      <label class="cx-l-item">Item<select data-k="item">${optItens}</select></label>
      <label class="cx-l-qtd">Quantidade<input type="number" data-k="qtd" min="1" value="${l.qtd || 1}"></label>
      <label>Preço (fichas)<input type="number" data-k="preco" min="1" value="${l.preco || 20}"></label>
      <label class="cx-l-lim">Limite por jogador<input type="number" data-k="limite" min="0" value="${l.limite ?? 1}" title="0 = sem limite"></label>
      <button type="button" class="et-tirar" title="Tirar da loja">🗑️</button>`;
    const tipo = div.querySelector('[data-k="tipo"]');
    tipo.value = l.tipo || 'carta';
    div.querySelector('input[name="l_carta"]').value = l.tipo === 'carta' ? l.ref : '';
    if (l.tipo === 'item') div.querySelector('[data-k="item"]').value = l.ref;
    const ver = () => {
      div.querySelector('.cx-l-carta').hidden = tipo.value !== 'carta';
      div.querySelector('.cx-l-item').hidden = tipo.value !== 'item';
      div.querySelector('.cx-l-qtd').hidden = tipo.value === 'item';
      div.querySelector('.cx-l-lim').hidden = tipo.value === 'item';
      div.querySelector('.cx-l-qtd input').previousSibling.textContent = tipo.value === 'moedas' ? 'Moedas' : 'Cópias';
    };
    tipo.onchange = ver;
    div.querySelector('.et-tirar').onclick = () => div.remove();
    $('#cx-loja').appendChild(div);
    ligarCamposCarta(div);
    ver();
  };
  $('#cx-add-chefe').onclick = () => {
    if (document.querySelectorAll('.cx-adm-chefe').length >= 8) return aviso('No máximo 8 chefes por evento.');
    linhaChefe();
  };
  $('#cx-add-loja').onclick = () => {
    if (document.querySelectorAll('.cx-adm-loja').length >= 16) return aviso('No máximo 16 itens na loja.');
    linhaLoja();
  };

  return {
    preencher(e, copia) {
      $('#cx-chefes').innerHTML = '';
      $('#cx-loja').innerHTML = '';
      f.ficha_nome.value = e ? e.ficha_nome || '' : '';
      f.ficha_emblema.value = e ? e.ficha_emblema || '' : '';
      ((e && e.chefes) || []).forEach((c) => linhaChefe(copia ? { ...c, id: '' } : c));
      ((e && e.loja) || []).forEach((l) => linhaLoja(copia ? { ...l, id: '' } : l));
    },
    dados() {
      const chefes = [...document.querySelectorAll('.cx-adm-chefe')].map((d) => {
        const st = d._st;
        const k = (n) => d.querySelector(`[data-k="${n}"]`);
        return { id: d.dataset.id ? +d.dataset.id : 0, nome: k('nome').value, ativo: k('ativo').checked, lider: d.querySelector('input[name="c_lider"]').value,
          nivel: k('nivel').value, estrelas: +k('estrelas').value, tentativas_dia: +k('tentativas_dia').value, em_ordem: k('em_ordem').checked,
          intro: k('intro').value, derrota: k('derrota').value, deck: st.deck,
          regras: st.regras.map((r) => ({ tipo: r.tipo, atributo: r.atributo, valor: r.valor, nome: r.nome, anime: r.anime || '' })),
          entrada: { animes: st.ent.animes, classes: st.ent.classes, raridade_max: d.querySelector('.cx-ent-rar').value,
            elementos: [...d.querySelectorAll('.cx-ent-el:checked')].map((x) => x.value), minimo: +d.querySelector('.cx-ent-min').value },
          premio_moedas: +k('premio_moedas').value, premio_carta: d.querySelector('input[name="c_carta"]').value, premio_item: k('premio_item').value,
          premio_fichas: +k('premio_fichas').value, fichas_vitoria: +k('fichas_vitoria').value };
      });
      const loja = [...document.querySelectorAll('.cx-adm-loja')].map((d) => {
        const k = (n) => d.querySelector(`[data-k="${n}"]`);
        const tipo = k('tipo').value;
        return { id: d.dataset.id ? +d.dataset.id : 0, tipo, ref: tipo === 'carta' ? d.querySelector('input[name="l_carta"]').value : tipo === 'item' ? k('item').value : '',
          qtd: +k('qtd').value, preco: +k('preco').value, limite: +k('limite').value };
      });
      return { chefes, loja };
    },
  };
}

/** Resumo do crossover na tabela de eventos do painel. */
function cxAdmResumo(e) {
  if (!e.chefes.length && !e.loja.length) return '';
  const n = e.numeros || { chefes: {}, loja: {}, fichas: 0 };
  const ch = e.chefes.map((c) => { const x = n.chefes[c.id]; return `${esc(c.nome)}: ${x ? `${x.venceram}/${x.jogadores} venceram` : 'ninguém ainda'}`; }).join(' · ');
  const vend = Object.values(n.loja).reduce((a, b) => a + b, 0);
  return `<br><small>⚔️ ${ch || '-'}${e.loja.length ? ` · 🛒 ${vend} compra(s)` : ''}${n.fichas ? ` · ${n.fichas} fichas distribuídas` : ''}</small>`;
}
