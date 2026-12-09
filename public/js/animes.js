// ---------- Animes e partes (arcos) ----------
// Cada parte é um anime separado no jogo. A série só agrupa as partes no painel.
async function admAnimes(foco) {
  const j = await api('admin', 'animes', { _get: {} });
  desenharAdmAnimes(j, foco);
}

function desenharAdmAnimes(j, foco) {
  const series = [...new Set(j.animes.map((a) => a.serie))].sort((x, y) => x.localeCompare(y));
  const grupos = series.map((s) => [s, j.animes.filter((a) => a.serie === s)]);
  const agora = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16);
  $('#adm').innerHTML = `<form class="painel form-adm an-form" id="f-an"><h3 id="an-titulo">Nova parte (ou anime novo)</h3><input type="hidden" name="novo" value="1">
    <p class="sub">Cada parte é um <b>anime separado</b> no jogo: tem a sua sinergia, a sua carta Mestre, o seu álbum e a sua História. A série só junta as partes aqui no painel.
      Para ir para a História e ter deck temático, a parte precisa de <b>${j.tamanho_deck} cartas e uma carta Mestre</b>.</p>
    <div class="campos">
      <label>Série<input name="serie" list="an-series" maxlength="80" placeholder="ex.: Naruto" required></label>
      <label>Parte / arco<input name="parte" maxlength="80" placeholder="ex.: Clássico"></label>
      <label>Nome no jogo<input name="nome" maxlength="80" placeholder="ex.: Naruto Clássico" required></label>
      <label>Emblema<input name="emblema" maxlength="4" class="ev-emb-in" placeholder="🍥"></label>
      <label>Cor 1<input type="color" name="cor1" value="#7c3aed"></label>
      <label>Cor 2<input type="color" name="cor2" value="#f59e0b"></label>
      <label>Nome do 6º atributo<input name="sexto" maxlength="30" placeholder="ex.: Chakra"></label>
      <label>Lançamento (vazio = já)<input type="datetime-local" name="lancamento" min="${agora.slice(0, 10)}T00:00"></label>
    </div>
    <p class="sub">Com data de lançamento no futuro, as cartas da parte ficam escondidas dos jogadores até o dia. Você já pode criar as cartas antes.</p>
    <button class="principal">Salvar</button> <button type="button" id="an-limpar">Nova / limpar</button></form>
    <datalist id="an-series">${series.map((s) => `<option value="${esc(s)}">`).join('')}</datalist>
    <div class="filtros busca"><input id="an-busca" type="search" placeholder="Buscar anime ou série..."></div>
    <div id="an-lista">${grupos.map(([s, l]) => `<div class="painel an-serie" data-serie="${esc(s.toLowerCase())}"><h3>${esc(s)} <small class="sub">${l.length} parte${l.length > 1 ? 's' : ''}</small>
        <button class="discreto" data-an-nova="${esc(s)}">+ parte</button></h3>
      <table class="ranking adm-tab an-tab">${l.map((a) => `<tr class="${a.lancado ? '' : 'an-futuro'}" data-an="${esc(a.nome)}">
        <td><span class="an-emb" style="background:linear-gradient(140deg,${esc(a.cor1 || '#444')},${esc(a.cor2 || '#222')})">${esc(a.emblema || '?')}</span></td>
        <td><b>${esc(a.nome)}</b>${a.parte ? ` <small class="tag">${esc(a.parte)}</small>` : ''}${a.nome_original ? `<br><small class="sub">antes: ${esc(a.nome_original)}</small>` : ''}</td>
        <td>${a.cartas} carta${a.cartas === 1 ? '' : 's'}${a.capita ? `<br><small>Mestre: ${esc(a.capita)}</small>` : ''}</td>
        <td>${a.lancado ? (a.pronto ? '<small class="tag ok">no jogo</small>' : '<small class="tag">no jogo, incompleta</small>') : `<small class="tag ev-sit-programado">sai ${dataBR(a.lancamento)}</small>`}
          ${a.falta.length ? `<br><small class="an-falta">${esc(a.falta.join(' · '))}</small>` : ''}</td>
        <td class="an-bts"><button data-an-carta="${esc(a.nome)}">+ Carta</button> <button data-an-ed="${esc(a.nome)}">Editar</button> <button data-an-ren="${esc(a.nome)}">Renomear</button>
          ${a.cartas ? '' : `<button data-an-del="${esc(a.nome)}">Apagar</button>`}</td></tr>`).join('')}</table></div>`).join('')}</div>`;
  const f = $('#f-an');
  const achar = (n) => j.animes.find((a) => a.nome === n);
  let nomeManual = false;
  f.nome.oninput = () => (nomeManual = true);
  const autoNome = () => { if (!nomeManual && f.novo.value === '1') f.nome.value = [f.serie.value, f.parte.value].filter(Boolean).join(' ').trim(); };
  f.serie.oninput = () => {
    autoNome();
    const base = j.animes.find((a) => a.serie === f.serie.value); // copia o visual da série
    if (base && f.novo.value === '1') { f.emblema.value = base.emblema || ''; f.cor1.value = base.cor1 || '#7c3aed'; f.cor2.value = base.cor2 || '#f59e0b'; f.sexto.value = base.sexto || ''; }
  };
  f.parte.oninput = autoNome;
  const limpar = () => { f.reset(); f.novo.value = '1'; f.nome.readOnly = false; nomeManual = false; $('#an-titulo').textContent = 'Nova parte (ou anime novo)'; };
  $('#an-limpar').onclick = limpar;
  f.onsubmit = async (e) => {
    e.preventDefault();
    try {
      const r = await api('admin', 'salvar_anime', form2obj(f));
      aviso(f.novo.value === '1' ? `Parte criada: ${f.nome.value}. Agora crie as cartas dela (+ Carta).` : 'Salvo.', 'ok');
      const nome = f.nome.value;
      limpar();
      desenharAdmAnimes({ ...j, animes: r.animes }, nome);
    } catch (err) { aviso(err.message); }
  };
  $('#an-busca').oninput = (e) => {
    const t = e.target.value.toLowerCase();
    document.querySelectorAll('.an-serie').forEach((d) => (d.hidden = t && !d.dataset.serie.includes(t) && ![...d.querySelectorAll('[data-an]')].some((r) => r.dataset.an.toLowerCase().includes(t))));
  };
  const lista = $('#an-lista');
  lista.onclick = async (e) => {
    const b = e.target.closest('button');
    if (!b) return;
    if (b.dataset.anNova) {
      limpar();
      f.serie.value = b.dataset.anNova;
      f.serie.oninput();
      f.parte.focus();
      f.scrollIntoView({ behavior: 'smooth' });
    } else if (b.dataset.anEd) {
      const a = achar(b.dataset.anEd);
      limpar();
      f.novo.value = '';
      Object.entries({ serie: a.serie, parte: a.parte, nome: a.nome, emblema: a.emblema, sexto: a.sexto, lancamento: paraInput(a.lancamento) }).forEach(([k, v]) => (f[k].value = v || ''));
      if (a.cor1) f.cor1.value = a.cor1;
      if (a.cor2) f.cor2.value = a.cor2;
      f.nome.readOnly = true;
      $('#an-titulo').textContent = `Editando: ${a.nome} (para trocar o nome, use Renomear)`;
      f.scrollIntoView({ behavior: 'smooth' });
    } else if (b.dataset.anCarta) {
      formCarta(null, { titulo: b.dataset.anCarta }, () => admAnimes(b.dataset.anCarta));
    } else if (b.dataset.anRen) {
      const tr = b.closest('tr');
      const nome = b.dataset.anRen;
      const td = tr.querySelector('td:nth-child(2)');
      td.innerHTML = `<form class="an-ren"><input value="${esc(nome)}" maxlength="80" required><button class="principal">Trocar</button><button type="button" data-cancelar>✕</button>
        <small class="sub">Troca o nome em todo lugar (cartas, História, álbum, eventos). O progresso dos jogadores continua.</small></form>`;
      const fr = td.querySelector('form');
      fr.querySelector('input').select();
      fr.querySelector('[data-cancelar]').onclick = () => desenharAdmAnimes(j);
      fr.onsubmit = async (ev) => {
        ev.preventDefault();
        try {
          const novo = fr.querySelector('input').value.trim();
          const r = await api('admin', 'renomear_anime', { antigo: nome, novo });
          aviso(`Agora se chama ${novo}.`, 'ok');
          await recarregarCatalogo();
          desenharAdmAnimes({ ...j, animes: r.animes }, novo);
        } catch (err) { aviso(err.message); }
      };
    } else if (b.dataset.anDel) {
      if (b.dataset.certeza !== '1') { b.dataset.certeza = '1'; b.textContent = 'Certeza?'; return; }
      try { const r = await api('admin', 'apagar_anime', { nome: b.dataset.anDel }); desenharAdmAnimes({ ...j, animes: r.animes }); } catch (err) { aviso(err.message); }
    }
  };
  if (foco) {
    const tr = lista.querySelector(`[data-an="${CSS.escape(foco)}"]`);
    if (tr) { tr.classList.add('an-foco'); tr.scrollIntoView({ block: 'center' }); }
  }
}

// Faixa "Hoje": parte nova lançada (ou chegando)
function partesHoje(lista, linha) {
  return (lista || []).map((a) => linha(esc(a.emblema), `<small class="lb-semana-tag">✨ ${a.lancado ? 'Parte nova!' : `Chega em ${quandoEv(a.segundos)}`}</small><b>${esc(a.nome)}</b>`,
    a.lancado ? 'Cartas novas nos pacotes da Loja' : `Lançamento ${dataBR(a.lancamento)}`, a.lancado ? [['Ver na Loja', 'ir:loja', true]] : [], 'ev-linha'));
}
