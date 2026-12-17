// Campeonato semanal: vitrine para todos (Início e Campeonatos) e a tela do campeonato (só quem está participando).
// Regras no lib/semanal.php: seg a sex 19h-22h no Online (vitória 3, empate 1), top 128 no mata-mata,
// sábado jogo único com sorteio a cada fase, domingo quartas/semi/final/3º lugar em melhor de 3.
const CS_DIA = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
function csQuando(unix) {
  const d = new Date(unix * 1000);
  return `${CS_DIA[d.getDay()]} ${d.getHours()}h${d.getMinutes() ? String(d.getMinutes()).padStart(2, '0') : ''}`;
}

function csStatus(v) {
  if (v.status === 'pontos') {
    if (v.janela && v.janela.agora) return `🟢 <b>Valendo pontos agora</b>, até ${csQuando(v.janela.fim).split(' ')[1]}`;
    if (v.janela && v.janela.inicio < v.sorteio) return `Próxima rodada de pontos: <b>${csQuando(v.janela.inicio)}</b> até ${csQuando(v.janela.fim).split(' ')[1]}`;
    return `Tabela fechada · sorteio do mata-mata <b>${csQuando(v.sorteio)}</b>`;
  }
  if (v.status === 'mata') {
    const f = v.fase;
    return `⚔️ <b>${esc(f.nome)}</b>${f.md3 ? ' (melhor de 3)' : ''} · ${v.agora < f.horario ? `começa ${csQuando(f.horario)}` : 'em andamento'}`;
  }
  if (v.status === 'fim') return `🏆 Campeão: <b>${esc((v.podio || {})[1] || '?')}</b>`;
  return 'Sem jogadores suficientes nesta semana. Na segunda começa outro!';
}

function csLado(p, g) {
  if (!p) return '<span class="cs-nome direto">passa direto</span>';
  const venceu = g.vencedor === p.id, perdeu = g.vencedor !== null && g.vencedor !== p.id;
  return `<span class="cs-nome ${p.eu ? 'eu' : ''} ${venceu ? 'venceu' : ''} ${perdeu ? 'perdeu' : ''}">${esc(p.nome)}</span>`;
}
function csDuelo(g, md3) {
  const placar = g.b ? (md3 || g.a.vit || g.b.vit ? `<b class="cs-placar">${g.a.vit} × ${g.b.vit}</b>` : '<b class="cs-placar">×</b>') : '';
  return `<div class="cs-duelo ${g.jogando ? 'jogando' : ''} ${g.terceiro ? 'terceiro' : ''}">${g.terceiro ? '<small>3º lugar</small>' : ''}
    ${csLado(g.a, g)}${placar}${csLado(g.b, g)}${g.wo ? '<small>W.O.</small>' : ''}${g.jogando ? '<i class="tn-ao-vivo">● jogando</i>' : ''}</div>`;
}

function csTabelaHTML(linhas, vagas, eu, curta) {
  return `<table class="ranking cs-tabela"><tr><th>#</th><th>Jogador</th><th>Pts</th>${curta ? '' : '<th>J</th><th>V</th><th>E</th><th>D</th>'}</tr>
    ${linhas.map((r) => `<tr class="${r.id === eu ? 'eu' : ''} ${r.pos === vagas ? 'cs-corte' : ''} ${r.pos > vagas ? 'cs-fora' : ''}">
      <td>${r.pos}</td><td>${esc(r.nome)}</td><td><b>${r.pontos}</b></td>${curta ? '' : `<td>${r.jogos}</td><td>${r.vitorias}</td><td>${r.empates}</td><td>${r.derrotas}</td>`}</tr>`).join('')
    || '<tr><td colspan="7">Ninguém pontuou ainda nesta semana.</td></tr>'}</table>`;
}

/** Cartão de propaganda (para todos). compacto = versão do Início. */
function csVitrineHTML(v, compacto) {
  let corpo = '';
  if (v.status === 'pontos') {
    corpo = csTabelaHTML(v.topo, v.vagas, S.usuario.id, compacto);
    corpo += v.eu && v.eu.pos > v.topo.length ? `<p class="cs-eu">Você: <b>${v.eu.pos}º</b> · ${v.eu.pontos} pts${v.eu.pos <= v.vagas ? ' · ✅ classificado por enquanto' : ''}</p>` : '';
    corpo += `<p class="sub">${v.jogadores} jogador(es) pontuaram · os ${v.vagas} melhores vão para o mata-mata.</p>`;
  } else if (v.status === 'mata') {
    const mostra = v.jogos.slice(0, compacto ? 4 : 8);
    corpo = `<div class="cs-duelos">${mostra.map((g) => csDuelo(g, v.fase.md3)).join('') || '<p class="sub">Esperando a próxima fase.</p>'}</div>
      ${v.total_jogos > mostra.length ? `<p class="sub">+ ${v.total_jogos - mostra.length} confrontos nesta fase</p>` : ''}`;
  } else if (v.status === 'fim' && v.podio) {
    corpo = `<ol class="cs-podio">${[1, 2, 3, 4].filter((i) => v.podio[i]).map((i) => `<li>${['', '🥇', '🥈', '🥉', '🎖️'][i]} ${esc(v.podio[i])}</li>`).join('')}</ol>`;
  }
  const regra = `Segunda a sexta, das ${v.hora_ini}h às ${v.hora_fim}h, toda partida do <b>Online</b> (casual ou ranqueado) vale pontos: vitória 3, empate 1.
    Os ${v.vagas} melhores vão para o mata-mata no sábado; domingo tem quartas, semifinal, final e 3º lugar em melhor de 3.`;
  const pr = v.premios || {};
  return `<div class="painel cs-vitrine ${compacto ? 'compacto' : ''}">
    <div class="cs-topo"><h3>🏆 Campeonato semanal</h3>${v.participa ? '<button class="lb-bt-forte" data-ir="semanal">Entrar</button>' : ''}</div>
    <p class="cs-status">${csStatus(v)}</p>
    ${corpo}
    ${compacto ? '' : `<p class="sub">${regra}</p><p class="cs-premios">🥇 🪙 ${pr.campeao} · 🥈 🪙 ${pr.vice} · 🥉 🪙 ${pr.terceiro} · 4º 🪙 ${pr.quarto} · quartas 🪙 ${pr.quartas}</p>`}
    ${!v.participa && v.status === 'mata' ? '<p class="sub">Só quem ainda está no mata-mata entra na tela do campeonato.</p>' : ''}
    ${!v.participa && v.status === 'pontos' ? `<p class="sub">Jogue o Online entre ${v.hora_ini}h e ${v.hora_fim}h para entrar na disputa.</p>` : ''}
    ${v.ultimo_campeao && v.status === 'pontos' ? `<p class="sub">Campeão da semana passada: <b>${esc(v.ultimo_campeao)}</b></p>` : ''}
  </div>`;
}

/** No Início: cartão compacto no alto da coluna "Hoje". */
function csVitrineLobby(v) {
  const caixa = $('#lb-semanal');
  if (!caixa) return;
  caixa.innerHTML = v ? csVitrineHTML(v, true) : '';
  caixa.querySelectorAll('[data-ir]').forEach((b) => (b.onclick = (e) => { e.stopPropagation(); irPara(b.dataset.ir); }));
}

/** Em Campeonatos: o cartão grande, para todos. */
async function csVitrineCaixa(caixa) {
  if (!caixa) return;
  try {
    const r = await api('semanal', 'vitrine', { _get: {} });
    caixa.innerHTML = r.vitrine ? csVitrineHTML(r.vitrine, false) : '';
  } catch (e) { caixa.innerHTML = `<p class="sub">${esc(e.message)}</p>`; }
}

// ---------- Tela do campeonato (só quem participa) ----------
async function telaSemanal() {
  tela.innerHTML = '<section><p class="sub">Carregando o campeonato...</p></section>';
  let j;
  try { j = await api('semanal', 'tela', { _get: {} }); } catch (e) {
    tela.innerHTML = `<section><div class="painel"><h2>🏆 Campeonato semanal</h2><p>${esc(e.message)}</p>
      <button class="principal" data-ir="campeonatos">Ver a classificação e a chave</button></div></section>`;
    return;
  }
  desenharSemanal(j);
}

function desenharSemanal(j) {
  let corpo = '';
  if (j.status === 'pontos') {
    corpo = `<h3>Classificação da semana</h3>${csTabelaHTML(j.tabela, j.vagas, S.usuario.id)}
      <p class="sub">A linha dourada é o corte: até o ${j.vagas}º vai para o mata-mata. Desempate: mais vitórias, menos derrotas, quem chegou antes.</p>`;
  } else {
    const mj = j.meu_jogo;
    if (mj) {
      corpo += `<div class="cs-meu">
        <p>Seu confronto: <b>${esc(mj.fase)}${mj.terceiro ? ' (3º lugar)' : ''}</b> contra <b>${esc(mj.rival)}</b>${mj.md3 ? ` · série ${mj.eu_vit} × ${mj.ele_vit} (melhor de 3)` : ''}</p>
        <p class="sub">${mj.eu_vit + mj.ele_vit ? 'Próxima partida da série: voltem ao lobby' : `Partida às <b>${csQuando(mj.horario)}</b> · o lobby abre ${csQuando(mj.abre)}`}.
          Os dois precisam estar aqui até <b>${csQuando(mj.limite)}</b>; quem não estiver perde por W.O.</p>
        <div id="cs-lobby" class="cs-lobby">${mj.jogando ? '<button class="principal tn-bt" id="cs-voltar">▶ Voltar para a partida</button>' : '<p class="sub">Conectando ao lobby...</p>'}</div></div>`;
    }
    const sab = j.fases.filter((f) => f.dia === 'sab');
    const dom = j.fases.filter((f) => f.dia === 'dom');
    if (sab.length) {
      corpo += `<h3>Sábado · jogo único, sorteio a cada fase</h3>${sab.map((f) => `<details class="painel cs-fase ${f.atual ? 'atual' : ''}" ${f.atual || (!f.jogos.length ? '' : sab.every((x) => !x.atual) && f === sab[sab.length - 1]) ? 'open' : ''}>
        <summary><b>${esc(f.nome)}</b> <small>às ${csQuando(f.horario)} · ${f.jogos.filter((g) => !g.direto).length || '—'} confrontos${f.jogos.some((g) => g.direto) ? ` · ${f.jogos.filter((g) => g.direto).length} passam direto` : ''}</small></summary>
        <div class="cs-duelos grade-duelos">${f.jogos.filter((g) => !g.direto).map((g) => csDuelo(g, false)).join('') || '<p class="sub">O sorteio sai quando a fase anterior terminar.</p>'}</div>
        ${f.jogos.some((g) => g.direto) ? `<p class="sub">Passam direto (melhores da tabela): ${f.jogos.filter((g) => g.direto).map((g) => esc(g.a.nome)).join(', ')}</p>` : ''}
      </details>`).join('')}`;
    }
    if (dom.length) {
      corpo += `<h3>Domingo · melhor de 3</h3><div class="tn-chave cs-chave">${dom.map((f) => `<div class="tn-fase ${f.atual ? 'atual' : ''}">
        <h4>${esc(f.nome)}<small>às ${csQuando(f.horario)}</small></h4>
        <div class="tn-jogos">${f.jogos.length ? f.jogos.map((g) => csDuelo(g, true)).join('') : '<div class="cs-duelo vazio">—</div>'.repeat(Math.max(1, Math.round((f.nome.startsWith('Quartas') ? 4 : f.nome.startsWith('Semi') ? 2 : 1))))}</div></div>`).join('')}
        <div class="tn-fase tn-final"><h4>🏆 Campeão</h4><div class="tn-jogos"><div class="tn-trofeu">${j.podio && j.podio[1] ? esc(j.podio[1]) : '?'}</div></div></div></div>`;
    }
  }
  tela.innerHTML = `<section class="semanal"><div class="painel cs-cabeca">
      <h2>🏆 Campeonato semanal <small>semana de ${j.semana.split('-').reverse().slice(0, 2).join('/')}</small></h2>
      <p class="cs-status">${csStatus(j)}</p>
      <p class="cs-premios">🥇 🪙 ${j.premios.campeao} · 🥈 🪙 ${j.premios.vice} · 🥉 🪙 ${j.premios.terceiro} · 4º 🪙 ${j.premios.quarto} · quartas 🪙 ${j.premios.quartas}</p>
      ${j.admin && ['pontos', 'mata'].includes(j.status) ? `<button class="discreto tn-admin" id="cs-adiantar">⏩ Admin: ${j.status === 'pontos' ? 'fechar a tabela e sortear agora' : 'encerrar esta fase agora'}</button>` : ''}
    </div>${corpo}</section>`;
  const bt = (id, fn) => { const b = tela.querySelector(id); if (b) b.onclick = async () => { b.disabled = true; try { await fn(b); } catch (e) { aviso(e.message); b.disabled = false; } }; };
  bt('#cs-adiantar', async (b) => { if (!certeza(b)) { b.disabled = false; return; } desenharSemanal(await api('semanal', 'adiantar', {})); });
  const voltar = tela.querySelector('#cs-voltar');
  if (voltar) voltar.onclick = () => csLobby(j, true);
  if (j.meu_jogo && !j.meu_jogo.jogando) csLobby(j);
}

// Lobby do confronto: enquanto a tela está aberta, avisa a presença a cada 3 s. Com os dois aqui, a partida é marcada
// para 2 minutos depois (dá para trocar o deck) e começa sozinha.
let csDecks = null;
async function csLobby(j, entrar) {
  const caixa = tela.querySelector('#cs-lobby');
  if (!caixa || !caixa.isConnected) return; // saiu da tela: sai do lobby
  let r;
  try { r = await api('semanal', 'lobby', {}); } catch (e) { caixa.innerHTML = `<p class="sub">${esc(e.message)}</p>`; return; }
  if (r.partida) { location.hash = '#partida/' + r.partida; return; }
  if (r.lobby === 'fim') { telaSemanal(); return; }
  if (r.lobby === 'fechado') {
    caixa.innerHTML = `<p>🕒 O lobby abre ${csQuando(r.abre)}. Deixe esta tela aberta ou volte nesse horário.</p>`;
  } else {
    const falta = r.inicio ? Math.max(0, r.inicio - r.agora) : null;
    const relogio = r.inicio ? `${Math.floor(falta / 60)}:${String(falta % 60).padStart(2, '0')}` : '';
    if (r.inicio && caixa.querySelector('#cs-falta')) { // só atualiza o relógio (não fecha a lista de decks aberta)
      caixa.querySelector('#cs-falta').textContent = relogio;
      setTimeout(() => csLobby(j), 1000);
      return;
    }
    if (!r.inicio) csDecks = null;
    if (r.inicio && !csDecks) { try { csDecks = await api('colecao', 'decks', { _get: {} }); } catch (e) { csDecks = null; } }
    caixa.innerHTML = r.inicio
      ? `<p class="cs-conta">⚔️ Partida marcada! Começa em <b id="cs-falta">${relogio}</b></p>
         ${csDecks ? `<label>🃏 Deck da partida <select id="cs-deck">${csDecks.decks.map((d) => `<option value="${d.slot}" ${d.ativo ? 'selected' : ''} ${d.valido ? '' : 'disabled'}>${esc(d.nome)}${d.valido ? ` · força ${d.forca}` : ' (incompleto)'}</option>`).join('')}</select></label>` : ''}`
      : `<p>✅ Você está no lobby. ${r.rival_aqui ? 'O rival também!' : `Esperando <b>${esc(j.meu_jogo.rival)}</b> chegar...`}</p>
         <p class="sub">Quando os dois estiverem aqui, a partida começa 2 minutos depois (tempo para escolher o deck).</p>`;
    const sel = caixa.querySelector('#cs-deck');
    if (sel) sel.onchange = async () => { try { csDecks = await api('colecao', 'ativar_deck', { slot: +sel.value }); aviso('Deck trocado!', 'ok'); } catch (e) { aviso(e.message); } };
  }
  setTimeout(() => csLobby(j), r.inicio ? 1000 : 3000);
}
