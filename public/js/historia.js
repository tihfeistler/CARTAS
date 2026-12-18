// Modo história: um caminho por anime (11 duelos + chefe). A 1ª vitória em cada fase paga moedas;
// vencer o chefe dá a carta básica dele. Cada anime tem 2 regras próprias.
// Enredo: anime com capítulos (arcos reais) mostra os duelos por capítulo, a narração ao abrir um capítulo
// e as falas do rival antes e depois do duelo.
const NIVEL_NOME = { facil: 'Fácil', normal: 'Normal', dificil: 'Difícil' };
let HIST_FILTRO = 'todos';
let HIST_DECKS = []; // decks completos do jogador (para fase com regra de deck)

async function telaHistoria(animeAberto) {
  const j = await api('partida', 'historia', { _get: {} });
  HIST_DECKS = j.decks || [];
  j.animes.sort((x, y) => (y.anime === j.destaque) - (x.anime === j.destaque));
  tela.innerHTML = `<section class="historia">
    <div class="cabecalho"><h2>📖 Modo História <small>${j.concluidos} de ${j.animes.length} animes concluídos</small></h2>
      <div class="barra"><span style="width:${(100 * j.concluidos / j.animes.length).toFixed(1)}%"></span></div>
      <p class="sub">Escolha um anime e enfrente <b>11 duelos</b> contra personagens dele e depois o <b>chefe</b>, um de cada vez. A 1ª vitória em cada fase paga moedas extras,
        e vencer o chefe dá a <b>carta do chefe</b>. Cada anime tem <b>2 regras próprias</b> 📜 que mudam a estratégia: atributo proibido, menor valor vence, sem golpes...</p>
      <p class="sub hist-est-ajuda">⭐ Estrelas por fase: ★ vencer · ★★ vencer 60% das rodadas · ★★★ vencer 75%. Cada estrela nova vale 🪙 ${j.moedas_estrela};
        todas as estrelas de um anime abrem o baú dele (🪙 ${j.bau_anime}). Você tem <b>${j.estrelas} de ${j.estrelas_max} ★</b>.</p>
      ${filtroBuscaHTML()}
      <div class="filtros">${[['todos', 'Todos'], ['andamento', 'Em andamento'], ['novos', 'Não começados'], ['feitos', 'Concluídos']].map(([k, n]) => `<button data-hf="${k}">${n}</button>`).join('')}</div>
    </div>
    <div id="hist-grade" class="hist-grade"></div>
  </section>`;
  const desenhar = () => {
    const busca = buscaCartas();
    const txtOk = (a) => busca({ nome: a.anime, titulo: a.anime });
    const l = j.animes.filter((a) => txtOk(a) && (HIST_FILTRO === 'todos' || (HIST_FILTRO === 'feitos' ? a.vencidas >= a.total
      : HIST_FILTRO === 'novos' ? a.vencidas === 0 : a.vencidas > 0 && a.vencidas < a.total)));
    $('#hist-grade').innerHTML = l.map((a) => {
      const chefe = S.cartas[a.fases[a.total - 1].lider];
      const feito = a.vencidas >= a.total;
      return `<button class="hist-anime ${feito ? 'feito' : ''} ${a.anime === j.destaque ? 'dq' : ''}" data-anime="${esc(a.anime)}">${a.anime === j.destaque ? '<span class="hist-dq">⭐ Anime da semana</span>' : ''}
        <span class="hist-chefe">${chefe ? miniCarta(chefe) : ''}</span>
        <span class="hist-txt"><b>${esc(a.emblema)} ${esc(a.anime)}</b>
          <span class="hist-pips">${a.fases.map((f) => `<i class="${f.vencida ? 'ok' : ''} ${f.chefe ? 'chefe' : ''}">${f.chefe ? '👑' : ''}</i>`).join('')}</span>
          <small>${feito ? '✅ Concluído' : a.vencidas ? `Fase ${a.vencidas + 1} de ${a.total}` : 'Não começado'}${chefe ? ` · Chefe: ${esc(chefe.nome)}` : ''}</small>
          <small class="hist-mini-est">★ ${a.estrelas}/${a.estrelas_max}${a.regras.length ? ` · 📜 ${a.regras.map((r) => esc(r.nome)).join(' · ')}` : ''}</small></span></button>`;
    }).join('') || '<p class="vazio">Nenhum anime com esse filtro.</p>';
  };
  tela.querySelectorAll('[data-hf]').forEach((b) => {
    b.classList.toggle('ativa', b.dataset.hf === HIST_FILTRO);
    b.onclick = () => { HIST_FILTRO = b.dataset.hf; tela.querySelectorAll('[data-hf]').forEach((x) => x.classList.toggle('ativa', x === b)); desenhar(); };
  });
  ligarBusca(desenhar);
  $('#hist-grade').onclick = (e) => {
    const b = e.target.closest('[data-anime]');
    if (b) abrirCaminho(j.animes.find((a) => a.anime === b.dataset.anime));
  };
  desenhar();
  if (animeAberto) {
    const a = j.animes.find((x) => x.anime === decodeURIComponent(animeAberto));
    if (a) {
      const div = abrirCaminho(a);
      const prox = S.histProxima; // "Próxima fase" no fim da partida: abre direto a conversa antes do duelo
      S.histProxima = null;
      const f = prox && prox.anime === a.anime && a.fases[prox.fase - 1];
      if (f && f.liberada) falaAntes(div, a, f, () => {});
    }
  }
}

// Capítulo de uma fase (anime com enredo) e se a fase abre o capítulo
const histCapitulo = (a, f) => (a.capitulos && a.capitulos.length && f.capitulo != null ? a.capitulos[f.capitulo] : null);

const REGRA_ICONE = { bonus: '💪', bloqueio: '🚫', energia: '⚡', invertido: '🔃', casa: '🏠', elemento: '🔥', sem_capita: '👑', sem_golpe: '💥', forte: '😈', sem_efeito: '⛔' };
// Peculiaridades de um combate (regras só dele + regra do deck), em ícones na lista ou por extenso antes da luta
const pecIcones = (f) => [...(f.regras || []).map((r) => `<i title="${esc(r.nome + ': ' + r.texto)}">${REGRA_ICONE[r.tipo] || '📜'}</i>`),
  f.entrada_texto ? `<i title="${esc(f.entrada_texto)}">🚪</i>` : ''].join('');
const pecHTML = (f) => ((f.regras || []).length || f.entrada_texto ? `<h4 class="hist-regras-tit">⚠️ Peculiaridades deste combate</h4>${regrasHTML(f.regras)}
  ${f.entrada_texto ? `<div class="hist-regra deck"><b>🚪 Regra do deck</b><span>${esc(f.entrada_texto)}</span></div>` : ''}` : '');
const regrasHTML = (regras) => (regras || []).map((r) => `<div class="hist-regra"><b>${REGRA_ICONE[r.tipo] || '📜'} ${esc(r.nome)}</b><span>${esc(r.texto)}</span></div>`).join('');

// Janela com o caminho do anime: os 11 duelos em grade e o chefe ao lado, com as regras e o prêmio final
function abrirCaminho(a) {
  fecharAmpliada();
  const div = document.createElement('div');
  div.id = 'ampliada';
  const duelos = a.fases.filter((f) => !f.chefe);
  const chefe = a.fases[a.fases.length - 1];
  const cc = S.cartas[chefe.lider];
  const premio = S.cartas[a.premio];
  const botao = (f) => (f.liberada ? `<button class="${f.vencida ? '' : 'principal'}" data-fase="${f.fase}">${f.vencida ? '↻ De novo' : '▶ Jogar'}</button>` : '<span class="hist-estado">🔒</span>');
  const estrelas = (f) => `<span class="hist-est">${[1, 2, 3].map((i) => `<i class="${i <= f.estrelas ? 'on' : ''}">★</i>`).join('')}</span>`;
  div.innerHTML = `<div class="amp-caixa hist-caminho">
    <h2>${esc(a.emblema)} ${esc(a.anime)} <small>${a.vencidas} de ${a.total} fases vencidas · ★ ${a.estrelas}/${a.estrelas_max}${a.capitulos && a.capitulos.length ? ` · 📖 ${a.capitulos.length} capítulos` : ''}</small></h2>
    <div class="hist-mapa">
      <div class="hist-duelos ${a.capitulos && a.capitulos.length ? 'com-enredo' : ''}">${duelos.map((f) => {
        const c = S.cartas[f.lider];
        const cap = histCapitulo(a, f);
        const titulo = cap && cap.de === f.fase ? `<h4 class="hist-cap-tit ${f.liberada ? '' : 'bloqueada'}"><small>Capítulo ${f.capitulo + 1}</small> ${esc(cap.titulo)}</h4>` : '';
        return `${titulo}<div class="hist-duelo ${f.liberada ? '' : 'bloqueada'} ${f.vencida ? 'vencida' : ''} ${f.liberada && !f.vencida ? 'atual' : ''}">
          <span class="hist-num">${f.fase}</span>${c ? miniCarta(c) : ''}
          <span class="hist-duelo-txt"><b>${esc(c ? c.nome : '?')}</b>${c && c.versao ? `<small>${esc(c.versao)}</small>` : ''}
            <small>${NIVEL_NOME[f.nivel] || f.nivel} · ${f.vencida ? '✅' : `🪙 ${f.moedas}`}</small>${estrelas(f)}<span class="hist-pec">${pecIcones(f)}</span></span>${botao(f)}</div>`;
      }).join('')}</div>
      <div class="hist-lado">
        <div class="hist-fase chefe ${chefe.liberada ? '' : 'bloqueada'} ${chefe.vencida ? 'vencida' : ''}">
          <div class="hist-fase-topo">👑 Chefe ${estrelas(chefe)} <span class="hist-pec">${pecIcones(chefe)}</span></div>
          ${cc ? cartaHTML(cc, { atributos: S.atributos, pequena: true }) : ''}
          <div class="hist-fase-info"><small>Nível ${NIVEL_NOME[chefe.nivel] || chefe.nivel} · ${chefe.vencida ? 'Prêmio já recebido' : `1ª vitória: 🪙 +${chefe.moedas}`}</small>
            ${chefe.liberada ? botao(chefe) : '<span class="hist-estado">🔒 Vença os 11 duelos</span>'}</div>
        </div>
        ${premio ? `<div class="hist-premio-final"><small>🎁 Prêmio por vencer o chefe</small><div class="hist-premio-linha">${miniCarta(premio)}<span><b>${esc(premio.nome)}</b>${premio.versao ? ` <small>${esc(premio.versao)}</small>` : ''}<br>
          <small>${RARIDADE_NOME[premio.raridade]}${premio.mestra ? ' · 👑 Mestre' : ''}${a.premio_tem ? ' · você já tem (vem repetida)' : ''}</small></span></div></div>` : ''}
        <h4 class="hist-regras-tit">📜 Regras de ${esc(a.anime)}</h4>${regrasHTML(a.regras)}
      </div>
    </div>
    <button data-fechar>Fechar</button></div>`;
  document.body.appendChild(div);
  div.onclick = async (e) => {
    if (e.target === div || e.target.closest('[data-fechar]')) return div.remove();
    const b = e.target.closest('[data-fase]');
    if (!b) return;
    b.disabled = true;
    falaAntes(div, a, a.fases[+b.dataset.fase - 1], () => { b.disabled = false; });
  };
  return div;
}

// Antes da partida: o líder da fase fala, a regra do anime aparece, e o jogador confirma
function falaAntes(div, a, f, voltar) {
  const c = S.cartas[f.lider];
  const caixa = div.querySelector('.amp-caixa');
  const antes = caixa.innerHTML;
  const cap = histCapitulo(a, f);
  // a narração aparece ao abrir um capítulo (1º duelo dele) e antes do chefe
  const narra = cap && cap.narracao && (cap.de === f.fase || f.chefe)
    ? `<div class="hist-narracao"><small>📖 Capítulo ${f.capitulo + 1} de ${a.capitulos.length}</small><b>${esc(cap.titulo)}</b><p>${esc(cap.narracao)}</p></div>` : '';
  // fase com regra de deck: escolher um dos decks completos que cumpra a regra
  let deckHTML = '';
  let podeLutar = true;
  if (f.entrada_texto) {
    const erros = f.decks_erro || {};
    const bons = HIST_DECKS.filter((d) => !erros[d.slot]);
    const sel = (bons.find((d) => d.ativo) || bons[0] || {}).slot;
    podeLutar = bons.length > 0;
    deckHTML = `<div class="cx-decks hist-decks">${HIST_DECKS.map((d) => `<label class="cx-deck ${erros[d.slot] ? 'nao' : ''}"><input type="radio" name="hist-deck" value="${d.slot}" ${erros[d.slot] ? 'disabled' : ''} ${d.slot === sel ? 'checked' : ''}>
      <b>${esc(d.nome)}</b> <small>força ${d.forca}</small>${erros[d.slot] ? `<small class="cx-erro">${esc(erros[d.slot])}</small>` : ''}</label>`).join('') || '<p class="vazio">Você ainda não tem um deck completo.</p>'}</div>
      ${podeLutar ? '' : '<p class="sub">Nenhum deck seu cumpre a regra. Monte um em <b>Deck</b> (você tem vários espaços de deck).</p>'}`;
  }
  caixa.innerHTML = `${narra}<div class="hist-dialogo ${f.chefe ? 'chefe' : ''}">
    <div class="hist-dlg-carta">${c ? cartaHTML(c, { atributos: S.atributos, pequena: true }) : ''}</div>
    <div class="hist-dlg-txt"><small>${f.chefe ? '👑 Chefe' : `${esc(f.nome)} de ${a.total - 1}`} · ${esc(a.anime)}${cap ? ` · ${esc(cap.titulo)}` : ''}</small><h3>${esc(c ? c.nome : '?')}</h3>
      <div class="hist-balao"><p>“${esc(f.fala)}”</p></div>
      ${pecHTML(f)}${deckHTML}
      <h4 class="hist-regras-tit">📜 Regras de ${esc(a.anime)}</h4>${regrasHTML(a.regras)}
      <div class="linha"><button class="principal" data-lutar ${podeLutar ? '' : 'disabled'}>⚔️ Lutar!</button>${f.entrada_texto ? '<button data-ir="deck">🃏 Montar deck</button>' : ''}<button data-voltar>Voltar</button></div></div></div>`;
  caixa.querySelector('[data-voltar]').onclick = (e) => { e.stopPropagation(); caixa.innerHTML = antes; voltar(); };
  caixa.querySelector('[data-lutar]').onclick = async (e) => {
    e.stopPropagation();
    e.target.disabled = true;
    try {
      const slot = f.entrada_texto ? +(caixa.querySelector('input[name="hist-deck"]:checked') || {}).value || 0 : 0;
      const r = await api('partida', 'nova_historia', { anime: a.anime, fase: f.fase, slot });
      div.remove();
      location.hash = '#partida/' + r.partida.id;
    } catch (err) { aviso(err.message); e.target.disabled = false; }
  };
}
