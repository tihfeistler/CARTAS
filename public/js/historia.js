// Modo história: um caminho por anime (3 desafios + chefe). A 1ª vitória em cada fase paga moedas;
// o chefe dá uma carta do anime que você ainda não tem.
const NIVEL_NOME = { facil: 'Fácil', normal: 'Normal', dificil: 'Difícil' };
let HIST_FILTRO = 'todos';

async function telaHistoria(animeAberto) {
  const j = await api('partida', 'historia', { _get: {} });
  const rar = RARIDADE_NOME[j.carta_max] || j.carta_max;
  j.animes.sort((x, y) => (y.anime === j.destaque) - (x.anime === j.destaque));
  tela.innerHTML = `<section class="historia">
    <div class="cabecalho"><h2>📖 Modo História <small>${j.concluidos} de ${j.animes.length} animes concluídos</small></h2>
      <div class="barra"><span style="width:${(100 * j.concluidos / j.animes.length).toFixed(1)}%"></span></div>
      <p class="sub">Escolha um anime e enfrente 3 desafios e o chefe (a Capitã do anime), um de cada vez. A 1ª vitória em cada fase paga moedas extras,
        e vencer o chefe dá uma carta desse anime que você ainda não tem (até ${rar}).</p>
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
          <small>${feito ? '✅ Concluído' : a.vencidas ? `Fase ${a.vencidas + 1} de ${a.total}` : 'Não começado'}${chefe ? ` · Chefe: ${esc(chefe.nome)}` : ''}</small></span></button>`;
    }).join('') || '<p class="vazio">Nenhum anime com esse filtro.</p>';
  };
  tela.querySelectorAll('[data-hf]').forEach((b) => {
    b.classList.toggle('ativa', b.dataset.hf === HIST_FILTRO);
    b.onclick = () => { HIST_FILTRO = b.dataset.hf; tela.querySelectorAll('[data-hf]').forEach((x) => x.classList.toggle('ativa', x === b)); desenhar(); };
  });
  ligarBusca(desenhar);
  $('#hist-grade').onclick = (e) => {
    const b = e.target.closest('[data-anime]');
    if (b) abrirCaminho(j.animes.find((a) => a.anime === b.dataset.anime), rar);
  };
  desenhar();
  if (animeAberto) {
    const a = j.animes.find((x) => x.anime === decodeURIComponent(animeAberto));
    if (a) abrirCaminho(a, rar);
  }
}

// Janela com o caminho do anime: as 4 fases lado a lado
function abrirCaminho(a, rar) {
  fecharAmpliada();
  const div = document.createElement('div');
  div.id = 'ampliada';
  div.innerHTML = `<div class="amp-caixa hist-caminho">
    <h2>${esc(a.emblema)} ${esc(a.anime)} <small>${a.vencidas} de ${a.total} fases vencidas</small></h2>
    <div class="hist-fases">${a.fases.map((f) => {
      const c = S.cartas[f.lider];
      const estado = f.vencida ? '<span class="hist-estado ok">✅ Vencida</span>' : f.liberada ? '' : '<span class="hist-estado">🔒 Vença a fase anterior</span>';
      return `<div class="hist-fase ${f.chefe ? 'chefe' : ''} ${f.liberada ? '' : 'bloqueada'} ${f.vencida ? 'vencida' : ''}">
        <div class="hist-fase-topo">${f.chefe ? '👑 Chefe' : esc(f.nome)}</div>
        ${c ? cartaHTML(c, { atributos: S.atributos, pequena: true }) : ''}
        <div class="hist-fase-info"><small>Nível ${NIVEL_NOME[f.nivel] || f.nivel}</small>
          <small>${f.vencida ? 'Prêmio já recebido' : `1ª vitória: 🪙 +${f.moedas}${f.chefe ? ` + 🎁 carta nova (até ${rar})` : ''}`}</small>
          ${estado}
          ${f.liberada ? `<button class="principal" data-fase="${f.fase}">${f.vencida ? '↻ Jogar de novo' : '▶ Jogar'}</button>` : ''}</div>
      </div>`;
    }).join('<span class="hist-seta">➜</span>')}</div>
    ${a.premio_faltam ? '' : '<p class="sub">Você já tem todas as cartas deste anime que o chefe pode dar: ele dá uma repetida.</p>'}
    <button data-fechar>Fechar</button></div>`;
  document.body.appendChild(div);
  div.onclick = async (e) => {
    if (e.target === div || e.target.closest('[data-fechar]')) return div.remove();
    const b = e.target.closest('[data-fase]');
    if (!b) return;
    b.disabled = true;
    try {
      const r = await api('partida', 'nova_historia', { anime: a.anime, fase: +b.dataset.fase });
      div.remove();
      location.hash = '#partida/' + r.partida.id;
    } catch (err) { aviso(err.message); b.disabled = false; }
  };
}
