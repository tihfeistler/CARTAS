// Painel do admin, aba "Temporada e Passe": nome e fim da temporada atual, tema do Passe (nome, cores, animes em destaque,
// 4 itens exclusivos), prêmios por divisão do ranqueado e a PRÓXIMA temporada preparada com antecedência.
// API: admin.php temporadas / salvar_temporada / apagar_temporada_proxima (lib/temporada_admin.php).

const TIPO_ITEM_NOME = { arena: 'Arena', verso: 'Verso', avatar: 'Avatar' };

async function admTemporada() {
  const j = await api('admin', 'temporadas', { _get: {} });
  const itens = Object.fromEntries(j.itens.map((i) => [i.ref, i]));
  const nomeItem = (ref) => (itens[ref] ? `${itens[ref].icone} ${TIPO_ITEM_NOME[itens[ref].tipo] || ''} ${itens[ref].nome}` : ref);
  const opcoesItens = (sel) => `<option value="">— nenhum —</option>` + ['arena', 'verso', 'avatar'].map((tp) => `<optgroup label="${TIPO_ITEM_NOME[tp]}s">${j.itens.filter((i) => i.tipo === tp)
    .map((i) => `<option value="${esc(i.ref)}" ${i.ref === sel ? 'selected' : ''}>${esc(i.icone)} ${esc(i.nome)}${i.preco < 0 ? ' (exclusivo)' : i.preco === 0 ? ' (grátis)' : ` (${i.preco} moedas na Loja)`}${i.ativo ? '' : ' [desativado]'}</option>`).join('')}</optgroup>`).join('');
  const dias = (s) => { const d = Math.floor(s / 86400); return `${d} dia${d === 1 ? '' : 's'} e ${Math.floor((s % 86400) / 3600)}h`; };

  const chips = (lista, attr) => lista.map((v, i) => `<span class="tag ta-chip">${esc(attr === 'item' ? nomeItem(v) : v)} <button type="button" data-ta-tirar="${attr}" data-i="${i}" title="Tirar">✕</button></span>`).join('') || '<small class="sub">nenhum</small>';

  const RARIDADES = { comum: 'Comum', incomum: 'Incomum', rara: 'Rara', epica: 'Épica', lendaria: 'Lendária', mitica: 'Mítica', divina: 'Divina' };
  const celulaTrilha = (n, tr, v) => {
    const [tipo, val] = (v || '').split(':');
    const sel = (opts, cur) => `<select data-tr-tipo="${n}:${tr}">${opts}</select>`;
    const tipos = `<option value="">— moedas padrão —</option><option value="moedas" ${tipo === 'moedas' ? 'selected' : ''}>Moedas</option>
      <option value="carta" ${tipo === 'carta' ? 'selected' : ''}>Carta</option><option value="item" ${tipo === 'item' ? 'selected' : ''}>Item do tema</option>`;
    const extra = tipo === 'carta' ? `<select data-tr-val="${n}:${tr}">${Object.entries(RARIDADES).map(([k, l]) => `<option value="${k}" ${k === val ? 'selected' : ''}>${l}</option>`).join('')}</select>`
      : tipo === 'item' ? `<select data-tr-val="${n}:${tr}">${[0, 1, 2, 3].map((i) => `<option value="${i}" ${String(i) === val ? 'selected' : ''}>Item ${i + 1}</option>`).join('')}</select>`
      : `<input type="number" min="1" max="100000" data-tr-val="${n}:${tr}" value="${tipo === 'moedas' ? esc(val) : ''}" placeholder="moedas" style="width:6em">`;
    return `${sel(tipos)} ${extra}`;
  };
  const linhasTrilha = (rows) => rows.sort((a, b) => a[0] - b[0]).map(([n, g, p]) => `<tr data-nivel="${n}"><td><input type="number" min="1" max="100" value="${n}" data-tr-nivel style="width:5em"></td>
    <td>${celulaTrilha(n, 'g', g)}</td><td>${celulaTrilha(n, 'p', p)}</td><td><button type="button" data-tr-tirar="${n}">✕</button></td></tr>`).join('');
  // Formulário de uma temporada (atual ou próxima). Estado em memória para chips (animes e itens por divisão).
  const estado = {};
  const formHTML = (t, alvo) => {
    estado[alvo] = { animes: [...t.tema.animes], premios: JSON.parse(JSON.stringify(t.premios)), trilhas: (t.trilhas || []).map((r) => [...r]) };
    const tm = t.tema;
    return `<form class="painel form-adm ta-form" data-alvo="${alvo}">
      <h3>${alvo === 'atual' ? `🏆 Temporada atual <small class="tag ok">em andamento</small>` : '📅 Próxima temporada <small class="tag">preparada</small>'}</h3>
      ${alvo === 'atual' ? `<p class="sub">Começou em ${dataBR(t.inicio)}. Termina em <b>${dias(t.segundos_restantes)}</b>. ${t.jogadores} jogador(es) no ranqueado. <b>${t.premium}</b> compraram o Passe premium desta temporada.</p>`
        : '<p class="sub">Começa sozinha quando a temporada atual acabar e dura os dias escolhidos aqui. Enquanto isso, ninguém vê.</p>'}
      <div class="campos">
        <label>Nome da temporada<input name="nome" maxlength="60" required value="${esc(t.nome)}"></label>
        ${alvo === 'atual' ? `<label>Termina em<input type="datetime-local" name="fim" required value="${paraInput(t.fim)}"></label>`
          : `<label>Duração (dias)<input type="number" name="dias" min="1" max="180" required value="${t.dias || j.dias_padrao}"></label>`}
      </div>
      ${alvo === 'atual' && t.premium ? '<p class="sub">⚠️ Quem comprou o Passe premium paga pela temporada inteira: evite encurtar muito a data de fim.</p>' : ''}

      <h4>🎟️ Tema do Passe</h4>
      <label class="check"><input type="checkbox" name="tema_auto" ${t.tema_auto ? 'checked' : ''}> Automático (rodízio dos temas do config.php)</label>
      <div class="ta-tema" ${t.tema_auto ? 'hidden' : ''}>
        <label>Começar de um tema pronto <select name="tema_pronto"><option value="">—</option>${j.temas.map((x, i) => `<option value="${i}">${esc(x.icone)} ${esc(x.nome)}</option>`).join('')}</select></label>
        <div class="campos">
          <label>Nome do tema<input name="tema_nome" maxlength="40" value="${esc(tm.nome)}"></label>
          <label>Ícone<input name="tema_icone" maxlength="4" value="${esc(tm.icone)}"></label>
          <label>Cor 1<input type="color" name="tema_cor1" value="${esc(tm.cor1)}"></label>
          <label>Cor 2<input type="color" name="tema_cor2" value="${esc(tm.cor2)}"></label>
        </div>
        <label>Animes em destaque <small>(as cartas dos prêmios do Passe saem deles; até 8)</small></label>
        <div class="ta-chips" data-chips="animes">${chips(estado[alvo].animes, 'anime')}</div>
        <div class="campos"><label><input list="dl-animes" name="anime_novo" placeholder="nome do anime"></label><button type="button" data-ta-add-anime>+ Adicionar anime</button></div>
        <label>Itens exclusivos do Passe</label>
        <div class="campos">${[0, 1, 2, 3].map((i) => `<label>Item ${i + 1} <small>(${esc(j.itens_niveis[i] || 'não usado nos prêmios')})</small><select name="tema_item${i}">${opcoesItens(tm.itens[i] || '')}</select></label>`).join('')}</div>
        <p class="sub">Item vazio vira 300 moedas no nível dele. Para criar um item novo (com imagem), use a aba "Arenas, versos e avatares" com preço -1 (exclusivo).</p>
      </div>

      <h4>🥇 Prêmios por divisão <small>(no fim da temporada, para quem jogou pelo menos 1 ranqueada)</small></h4>
      <label class="check"><input type="checkbox" name="premios_auto" ${t.premios_auto ? 'checked' : ''}> Padrão (config.php)</label>
      <table class="ranking adm-tab ta-premios" ${t.premios_auto ? 'hidden' : ''}><tr><th>Divisão</th><th>Moedas</th><th>Itens</th></tr>
        ${j.divisoes.map((d) => `<tr><td>${d.icone} ${esc(d.nome)}<br><small>${d.min}+ pontos</small></td>
          <td><input type="number" min="0" max="100000" name="moedas_${d.id}" value="${estado[alvo].premios[d.id]?.moedas ?? 0}" style="width:7em"></td>
          <td><div class="ta-chips" data-chips="div:${d.id}">${chips(estado[alvo].premios[d.id]?.itens || [], 'item')}</div>
            <select data-ta-add-item="${d.id}">${opcoesItens('').replace('— nenhum —', '+ dar um item…')}</select></td></tr>`).join('')}
      </table>
      <h4>🎖️ Prêmios por nível do Passe</h4>
      <label class="check"><input type="checkbox" name="trilhas_auto" ${t.trilhas_auto ? 'checked' : ''}> Padrão (config.php)</label>
      <div class="ta-trilhas" ${t.trilhas_auto ? 'hidden' : ''}>
        <p class="sub">Os níveis que não aparecem aqui ganham moedas padrão do config.php.
          Em cada trilha: moedas (quantidade), carta (raridade) ou item do tema (1 a 4).</p>
        <table class="ranking adm-tab"><tr><th>Nível</th><th>Grátis</th><th>Premium</th><th></th></tr>
          <tbody data-trilhas>${linhasTrilha(estado[alvo].trilhas, t.itens_niveis)}</tbody></table>
        <button type="button" data-ta-add-nivel>+ Adicionar nível</button>
      </div>
      <button class="principal">${alvo === 'atual' ? 'Salvar temporada atual' : 'Salvar próxima temporada'}</button>
      ${alvo === 'proxima' ? ' <button type="button" data-ta-desfazer>Desfazer (volta a ser automática)</button>' : ''}
    </form>`;
  };

  $('#adm').innerHTML = formHTML(j.atual, 'atual')
    + (j.proxima ? formHTML(j.proxima, 'proxima')
      : `<div class="painel"><h3>📅 Próxima temporada</h3><p class="sub">Sem nada preparado, a próxima começa sozinha com ${j.dias_padrao} dias, nome automático e o próximo tema do rodízio.</p>
        <button id="ta-preparar">Preparar a próxima temporada</button></div>`)
    + `<div class="painel"><h3>Temporadas encerradas</h3>${j.historico.length ? `<table class="ranking adm-tab"><tr><th>Temporada</th><th>Período</th><th>Jogadores premiados</th></tr>
      ${j.historico.map((h) => `<tr><td>${esc(h.nome)}</td><td>${dataBR(h.inicio)} → ${dataBR(h.fim)}</td><td>${h.jogadores}</td></tr>`).join('')}</table>` : '<p class="sub">Nenhuma ainda.</p>'}
      <p class="sub">Para encerrar a atual agora (premia e zera os pontos), use o botão na tela Ranking.</p></div>`;

  const prep = $('#ta-preparar');
  if (prep) prep.onclick = () => {
    const base = { nome: '', dias: j.dias_padrao, tema: j.temas[0] || j.atual.tema, tema_auto: true, premios: j.atual.premios, premios_auto: true };
    prep.closest('.painel').outerHTML = formHTML(base, 'proxima');
    ligar($('#adm form[data-alvo="proxima"]'));
  };
  $('#adm').querySelectorAll('form.ta-form').forEach(ligar);

  function redesenharChips(f, alvo) {
    const e = estado[alvo];
    f.querySelector('[data-chips="animes"]').innerHTML = chips(e.animes, 'anime');
    j.divisoes.forEach((d) => { f.querySelector(`[data-chips="div:${d.id}"]`).innerHTML = chips(e.premios[d.id]?.itens || [], 'item'); });
    f.querySelectorAll('[data-chips^="div:"]').forEach((box) => box.querySelectorAll('[data-ta-tirar]').forEach((b) => (b.dataset.div = box.dataset.chips.slice(4))));
  }

  function ligar(f) {
    const alvo = f.dataset.alvo;
    const e = estado[alvo];
    redesenharChips(f, alvo);
    f.tema_auto.onchange = () => (f.querySelector('.ta-tema').hidden = f.tema_auto.checked);
    f.premios_auto.onchange = () => (f.querySelector('.ta-premios').hidden = f.premios_auto.checked);
    // Prêmios por nível: lê o que está na tela (tipo + valor de cada trilha) e redesenha a tabela.
    const lerTrilhas = () => [...f.querySelectorAll('tr[data-nivel]')].map((tr) => {
      const n = +tr.querySelector('[data-tr-nivel]').value;
      const ref = (tr2) => { const t = tr.querySelector(`[data-tr-tipo="${n}:${tr2}"]`)?.value; if (!t) return ''; return t + ':' + (tr.querySelector(`[data-tr-val="${n}:${tr2}"]`)?.value || ''); };
      return [n, ref('g'), ref('p')];
    });
    const desenharTrilhas = () => { e.trilhas = lerTrilhas(); f.querySelector('[data-trilhas]').innerHTML = linhasTrilha(e.trilhas); };
    f.querySelector('[data-trilhas]').onchange = (ev) => { if (ev.target.matches('[data-tr-tipo]')) desenharTrilhas(); };
    f.querySelector('[data-ta-add-nivel]').onclick = () => {
      const rows = lerTrilhas();
      const prox = rows.length ? Math.max(...rows.map((r) => r[0])) + 1 : 1;
      e.trilhas = [...rows, [prox, '', '']];
      f.querySelector('[data-trilhas]').innerHTML = linhasTrilha(e.trilhas);
    };
    f.querySelector('[data-trilhas]').onclick = (ev) => {
      const b = ev.target.closest('[data-tr-tirar]');
      if (!b) return;
      e.trilhas = lerTrilhas().filter((r) => r[0] !== +b.dataset.trTirar);
      f.querySelector('[data-trilhas]').innerHTML = linhasTrilha(e.trilhas);
    };
    f.trilhas_auto.onchange = () => (f.querySelector('.ta-trilhas').hidden = f.trilhas_auto.checked);
    f.tema_pronto.onchange = () => {
      const x = j.temas[+f.tema_pronto.value];
      if (!x) return;
      f.tema_nome.value = x.nome; f.tema_icone.value = x.icone; f.tema_cor1.value = x.cor1; f.tema_cor2.value = x.cor2;
      [0, 1, 2, 3].forEach((i) => (f['tema_item' + i].value = x.itens[i] || ''));
      e.animes = [...x.animes];
      redesenharChips(f, alvo);
    };
    f.querySelector('[data-ta-add-anime]').onclick = () => {
      const a = f.anime_novo.value.trim();
      if (!a) return;
      if (!e.animes.includes(a)) e.animes.push(a);
      f.anime_novo.value = '';
      redesenharChips(f, alvo);
    };
    f.querySelectorAll('[data-ta-add-item]').forEach((s) => (s.onchange = () => {
      const d = s.dataset.taAddItem;
      e.premios[d] ??= { moedas: 0, itens: [] };
      if (s.value && !e.premios[d].itens.includes(s.value)) e.premios[d].itens.push(s.value);
      s.value = '';
      redesenharChips(f, alvo);
    }));
    f.addEventListener('click', (ev) => {
      const b = ev.target.closest('[data-ta-tirar]');
      if (!b) return;
      if (b.dataset.taTirar === 'anime') e.animes.splice(+b.dataset.i, 1);
      else e.premios[b.dataset.div].itens.splice(+b.dataset.i, 1);
      redesenharChips(f, alvo);
    });
    const desf = f.querySelector('[data-ta-desfazer]');
    if (desf) desf.onclick = async () => {
      if (!certeza(desf)) return;
      try { await api('admin', 'apagar_temporada_proxima', {}); aviso('Próxima temporada volta a ser automática.', 'ok'); admTemporada(); } catch (err) { aviso(err.message); }
    };
    f.onsubmit = async (ev) => {
      ev.preventDefault();
      const premios = f.premios_auto.checked ? { auto: true } : Object.fromEntries(j.divisoes.map((d) => [d.id, { moedas: +f['moedas_' + d.id].value || 0, itens: e.premios[d.id]?.itens || [] }]));
      const tema = f.tema_auto.checked ? { auto: true } : { nome: f.tema_nome.value, icone: f.tema_icone.value, cor1: f.tema_cor1.value, cor2: f.tema_cor2.value,
        animes: e.animes, itens: [0, 1, 2, 3].map((i) => f['tema_item' + i].value) };
      const trilhas = f.trilhas_auto.checked ? { auto: true } : { niveis: lerTrilhas().filter((r) => r[0] > 0) };
      const dados = { alvo, nome: f.nome.value, tema, premios, trilhas };
      if (alvo === 'atual') dados.fim = f.fim.value; else dados.dias = +f.dias.value;
      try { await api('admin', 'salvar_temporada', dados); aviso(alvo === 'atual' ? 'Temporada atual salva.' : 'Próxima temporada salva.', 'ok'); admTemporada(); } catch (err) { aviso(err.message); }
    };
  }
}
