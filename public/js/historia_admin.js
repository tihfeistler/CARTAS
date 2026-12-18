// Painel do admin, aba 📖 História. De cada anime:
//   - as 2 regras do anime (valem nos 12 combates);
//   - o chefe (carta, fala antes, fala quando perde) e o epílogo ao vencer o chefe;
//   - os capítulos (arcos reais: título, narração e em que duelo começa) — criar e excluir;
//   - os 12 combates: rival e falas de cada duelo, peculiaridades (regras da partida, até 4) e regra do deck.
// "Voltar ao padrão" volta ao data/historia.json (que vem de data/fonte/historia.txt).
// API: admin.php historia / historia_salvar / historia_padrao (lib/historia_admin.php).
const HA_COM_ATR = ['bonus', 'bloqueio', 'invertido'];
const HA_COM_VALOR = ['bonus', 'forte', 'casa', 'elemento'];

async function admHistoria(anime) {
  const j = await api('admin', 'historia', { _get: {} });
  const lista = j.anime;
  const atual = lista.find((x) => x.anime === anime) || lista[0];
  const st = JSON.parse(JSON.stringify(atual)); // tudo o que o formulário edita
  const atrs = j.atributos;
  const animesTodos = [...new Set(S.catalogo.cartas.map((c) => c.titulo))].sort();
  const elementos = S.catalogo.elementos || [];
  const nDuelos = j.fases_cfg.length - 1;
  const nomeC = (id) => { const c = S.cartas[id]; return c ? c.nome + (c.versao ? ` (${c.versao})` : '') : id; };
  const opt = (pares, sel) => pares.map(([k, n]) => `<option value="${esc(k)}" ${k === sel ? 'selected' : ''}>${esc(n)}</option>`).join('');

  $('#adm').innerHTML = `<p class="sub">Cada anime tem <b>12 combates</b> (11 duelos + chefe). Aqui você muda as regras do anime, o enredo (capítulos, rivais e falas)
      e as <b>peculiaridades</b> de cada combate. ${lista.filter((x) => x.mudado).length} anime(s) com ajuste do painel. Vale para a próxima partida.</p>
    <form class="painel form-adm ha-form" id="hist-form">
      <label>Anime <select name="anime">${lista.map((x) => `<option value="${esc(x.anime)}" ${x.anime === atual.anime ? 'selected' : ''}>${x.mudado ? '✏️ ' : ''}${x.capitulos.length ? '📖 ' : ''}${esc(x.anime)}</option>`).join('')}</select></label>
      <h4>📜 Regras do anime <small class="sub">(valem nos 12 combates; até 2)</small></h4>
      <div id="ha-regras-anime"></div>
      <h4>👑 Chefe (combate 12)</h4>
      <div class="campos">${campoCarta('ha_chefe', 'Carta do chefe (vazio = a de sempre)')}</div>
      <p class="sub">Chefe de sempre: <b>${esc(nomeC(atual.chefe_padrao))}</b>. O prêmio continua sendo a carta Mestre do anime.</p>
      <label>Fala antes do chefe<textarea name="intro" maxlength="400" rows="2">${esc(st.intro)}</textarea></label>
      <label>Fala quando o chefe perde<textarea name="derrota" maxlength="300" rows="2">${esc(st.derrota)}</textarea></label>
      <label>Epílogo (aparece ao vencer o chefe)<textarea name="final" maxlength="600" rows="2">${esc(st.final)}</textarea></label>
      <h4>📖 Capítulos <small class="sub">(arcos da história; a narração aparece antes do 1º duelo do capítulo. Sem capítulos = sem enredo)</small></h4>
      <div id="ha-caps"></div><button type="button" id="ha-add-cap">+ Capítulo</button>
      <h4>⚔️ Os 12 combates <small class="sub">(rival vazio = sorteado entre as cartas do anime)</small></h4>
      <div id="ha-fases"></div>
      <div class="linha"><button class="principal">Salvar ${esc(atual.anime)}</button>
      ${atual.mudado ? '<button type="button" id="hist-padrao">↩️ Voltar ao padrão</button>' : ''}</div>
    </form>`;
  const f = $('#hist-form');
  f.querySelector('input[name="ha_chefe"]').value = st.chefe || '';
  ligarCamposCarta(f);

  // ---- uma lista de regras (do anime ou peculiaridades de um combate) ----
  const regrasEditor = (box, regras, max, novo) => {
    const des = () => {
      box.innerHTML = '';
      regras.forEach((r, i) => {
        const l = document.createElement('div');
        l.className = 'cx-regra campos';
        l.innerHTML = `<label>Tipo<select data-r="tipo">${opt(Object.entries(j.tipos), r.tipo)}</select></label>
          <label class="ha-atr">Atributo<select data-r="atributo">${opt(atrs.map((a) => [a.id, a.nome]), r.atributo || '')}</select></label>
          <label class="ha-val">%<input type="number" data-r="valor" min="0" max="5" step="0.5" title="Até 5% (vale quebrado, como 3,5)" value="${r.valor || 0}"></label>
          <label class="ha-ef">Golpe proibido<select data-r="efeito">${opt(Object.entries(j.efeitos), r.efeito || '')}</select></label>
          <label>Nome na tela<input data-r="nome" maxlength="40" value="${esc(r.nome || '')}" placeholder="ex.: Névoa Oculta"></label>
          <button type="button" class="et-tirar" title="Excluir">🗑️</button>`;
        const ver = () => {
          l.querySelector('.ha-atr').hidden = !HA_COM_ATR.includes(r.tipo);
          l.querySelector('.ha-val').hidden = !HA_COM_VALOR.includes(r.tipo);
          l.querySelector('.ha-ef').hidden = r.tipo !== 'sem_efeito';
        };
        l.querySelectorAll('[data-r]').forEach((x) => (x.oninput = () => { r[x.dataset.r] = x.type === 'number' ? +x.value : x.value; ver(); box.dispatchEvent(new Event('mudou', { bubbles: true })); }));
        if (!r.atributo) r.atributo = atrs[0].id;
        if (!r.efeito) r.efeito = Object.keys(j.efeitos)[0];
        l.querySelector('.et-tirar').onclick = () => { regras.splice(i, 1); des(); box.dispatchEvent(new Event('mudou', { bubbles: true })); };
        ver();
        box.appendChild(l);
      });
      const b = document.createElement('button');
      b.type = 'button';
      b.textContent = novo;
      b.hidden = regras.length >= max;
      b.onclick = () => { regras.push({ tipo: 'sem_golpe', atributo: atrs[0].id, valor: 10, nome: '', efeito: Object.keys(j.efeitos)[0] }); des(); box.dispatchEvent(new Event('mudou', { bubbles: true })); };
      box.appendChild(b);
    };
    des();
  };
  regrasEditor($('#ha-regras-anime'), st.regras, 2, '+ Regra do anime');

  // ---- capítulos ----
  const desCaps = () => {
    const box = $('#ha-caps');
    box.innerHTML = '';
    st.capitulos.sort((a, b) => a.de - b.de).forEach((c, i) => {
      const l = document.createElement('div');
      l.className = 'ha-cap';
      l.innerHTML = `<div class="campos"><b>Capítulo ${i + 1}</b><label>Título<input data-c="titulo" maxlength="60" value="${esc(c.titulo)}" placeholder="ex.: Exame Chunin"></label>
        <label>Começa no duelo<select data-c="de">${Array.from({ length: nDuelos }, (_, k) => `<option ${k + 1 === +c.de ? 'selected' : ''}>${k + 1}</option>`).join('')}</select></label>
        <button type="button" class="et-tirar" title="Excluir capítulo">🗑️</button></div>
        <label>Narração<textarea data-c="narracao" maxlength="600" rows="2">${esc(c.narracao || '')}</textarea></label>`;
      l.querySelectorAll('[data-c]').forEach((x) => (x.oninput = () => { c[x.dataset.c] = x.dataset.c === 'de' ? +x.value : x.value; if (x.dataset.c === 'de') { desCaps(); desFases(); } }));
      l.querySelector('.et-tirar').onclick = () => { st.capitulos.splice(st.capitulos.indexOf(c), 1); desCaps(); desFases(); };
      box.appendChild(l);
    });
    if (!st.capitulos.length) box.innerHTML = '<p class="sub">Sem capítulos: este anime usa o caminho sem enredo.</p>';
  };
  $('#ha-add-cap').onclick = () => {
    if (st.capitulos.length >= nDuelos) return aviso('No máximo um capítulo por duelo.');
    const usados = st.capitulos.map((c) => +c.de);
    const de = Array.from({ length: nDuelos }, (_, k) => k + 1).find((n) => !usados.includes(n));
    st.capitulos.push({ titulo: '', narracao: '', de });
    desCaps(); desFases();
  };

  // ---- os 12 combates ----
  const chips = (lista, rot = (x) => x) => lista.map((a, i) => `<span class="ev-chip">${esc(rot(a))} <button type="button" data-tirar="${i}">×</button></span>`).join('') || '<small class="sub">nenhum</small>';
  const resumoFase = (fz) => {
    const chefe = fz.fase === nDuelos + 1;
    const cap = !chefe && [...st.capitulos].sort((a, b) => a.de - b.de).filter((c) => +c.de <= fz.fase).pop();
    const e = fz.entrada;
    const temDeck = e.animes.length || e.classes.length || e.elementos.length || e.raridade_max || e.proibidas.length;
    return `${chefe ? '👑 Chefe' : `Duelo ${fz.fase}`} · ${chefe ? esc(nomeC(st.chefe || atual.chefe_padrao)) : fz.lider ? esc(nomeC(fz.lider)) : '<i>sorteado</i>'}
      ${cap && cap.titulo ? ` · <small>📖 ${esc(cap.titulo)}</small>` : ''}${fz.regras.length ? ` · 📜 ${fz.regras.length}` : ''}${temDeck ? ' · 🚪 deck' : ''}`;
  };
  const abertos = new Set();
  const desFases = () => {
    const box = $('#ha-fases');
    box.innerHTML = '';
    st.fases.forEach((fz) => {
      const chefe = fz.fase === nDuelos + 1;
      const d = document.createElement('details');
      d.className = 'ha-fase painel';
      d.open = abertos.has(fz.fase);
      d.ontoggle = () => (d.open ? abertos.add(fz.fase) : abertos.delete(fz.fase));
      const e = fz.entrada;
      d.innerHTML = `<summary>${resumoFase(fz)}</summary>
        ${chefe ? '<p class="sub">Carta e falas do chefe ficam na seção 👑 Chefe, acima.</p>' : `<div class="campos">${campoCarta('ha_lider_' + fz.fase, 'Rival')}</div>
        <label>Fala antes do duelo<input data-f="antes" maxlength="300" value="${esc(fz.antes)}"></label>
        <label>Fala quando o rival perde<input data-f="depois" maxlength="300" value="${esc(fz.depois)}"></label>`}
        <b>📜 Peculiaridades da partida</b> <small class="sub">(até ${j.max_peculiaridades}; somam com as regras do anime)</small><div class="ha-pec"></div>
        <div class="cx-bloco"><b>🚪 Regra do deck</b> <small class="sub">(que deck o jogador pode usar; vazio = qualquer deck)</small>
          <div class="cx-ent-linha"><span>Animes:</span><span class="ha-animes"></span><select class="ha-add-anime"><option value="">+ anime…</option>${animesTodos.map((a) => `<option>${esc(a)}</option>`).join('')}</select></div>
          <div class="cx-ent-linha"><span>Classes:</span><span class="ha-classes"></span><select class="ha-add-classe"><option value="">+ classe…</option>${(j.classes || []).map((a) => `<option>${esc(a)}</option>`).join('')}</select></div>
          <div class="cx-ent-linha"><span>Elementos:</span>${elementos.map((el) => `<label class="check"><input type="checkbox" class="ha-el" value="${esc(el.id)}" ${e.elementos.includes(el.id) ? 'checked' : ''}> ${esc(el.icone || '')} ${esc(el.nome)}</label>`).join('')}</div>
          <div class="campos"><label>Raridade máxima<select class="ha-rar"><option value="">qualquer</option>${Object.entries(RARIDADE_NOME).map(([k, n]) => `<option value="${k}" ${k === e.raridade_max ? 'selected' : ''}>até ${n}</option>`).join('')}</select></label>
            <label>Quantas do deck precisam cumprir<input type="number" class="ha-min" min="0" max="${S.catalogo.tamanho_deck || 12}" value="${e.minimo || 0}" title="0 = todas"></label></div>
          <div class="cx-ent-linha"><span>Cartas proibidas:</span><span class="ha-proib"></span><button type="button" class="ha-add-proib">+ Carta proibida</button></div></div>`;
      const sum = d.querySelector('summary');
      const atualizarSum = () => (sum.innerHTML = resumoFase(fz));
      if (!chefe) {
        d.querySelector(`input[name="ha_lider_${fz.fase}"]`).value = fz.lider || '';
        ligarCamposCarta(d);
        d.addEventListener('input', () => { fz.lider = d.querySelector(`input[name="ha_lider_${fz.fase}"]`).value; atualizarSum(); });
        d.querySelectorAll('[data-f]').forEach((x) => (x.oninput = () => (fz[x.dataset.f] = x.value)));
      }
      regrasEditor(d.querySelector('.ha-pec'), fz.regras, j.max_peculiaridades, '+ Peculiaridade');
      d.addEventListener('mudou', atualizarSum);
      const desEnt = () => {
        const liga = (sel, lista, rot) => {
          const s = d.querySelector(sel);
          s.innerHTML = chips(lista, rot);
          s.querySelectorAll('[data-tirar]').forEach((b) => (b.onclick = () => { lista.splice(+b.dataset.tirar, 1); desEnt(); }));
        };
        liga('.ha-animes', e.animes);
        liga('.ha-classes', e.classes);
        liga('.ha-proib', e.proibidas, nomeC);
        atualizarSum();
      };
      d.querySelector('.ha-add-anime').onchange = (ev) => { const v = ev.target.value; if (v && !e.animes.includes(v)) e.animes.push(v); ev.target.value = ''; desEnt(); };
      d.querySelector('.ha-add-classe').onchange = (ev) => { const v = ev.target.value; if (v && !e.classes.includes(v)) e.classes.push(v); ev.target.value = ''; desEnt(); };
      d.querySelector('.ha-add-proib').onclick = async () => { const id = await seletorCarta({ titulo: 'Carta proibida neste combate' }); if (id && !e.proibidas.includes(id)) e.proibidas.push(id); desEnt(); };
      d.querySelectorAll('.ha-el').forEach((x) => (x.onchange = () => { e.elementos = [...d.querySelectorAll('.ha-el:checked')].map((y) => y.value); desEnt(); }));
      d.querySelector('.ha-rar').onchange = (ev) => { e.raridade_max = ev.target.value; desEnt(); };
      d.querySelector('.ha-min').oninput = (ev) => (e.minimo = +ev.target.value);
      desEnt();
      box.appendChild(d);
    });
  };
  desCaps();
  desFases();

  f.anime.onchange = () => admHistoria(f.anime.value);
  f.onsubmit = async (ev) => {
    ev.preventDefault();
    try {
      await api('admin', 'historia_salvar', {
        anime: atual.anime, intro: f.intro.value, derrota: f.derrota.value, final: f.final.value,
        chefe: f.querySelector('input[name="ha_chefe"]').value,
        regras: st.regras.filter((g) => (g.nome || '').trim() !== ''),
        capitulos: st.capitulos.map((c) => ({ titulo: c.titulo, narracao: c.narracao, de: +c.de })),
        fases: st.fases.map((fz) => ({ fase: fz.fase, lider: fz.lider || '', antes: fz.antes || '', depois: fz.depois || '', regras: fz.regras, entrada: fz.entrada })),
      });
      aviso('História salva.', 'ok');
      admHistoria(atual.anime);
    } catch (e) { aviso(e.message); }
  };
  const pad = $('#hist-padrao');
  if (pad) pad.onclick = async () => {
    if (!certeza(pad, 'Voltar este anime ao que está no arquivo? Os ajustes do painel saem.')) return;
    try { await api('admin', 'historia_padrao', { anime: atual.anime }); aviso('Voltou ao padrão.', 'ok'); admHistoria(atual.anime); } catch (e) { aviso(e.message); }
  };
}
