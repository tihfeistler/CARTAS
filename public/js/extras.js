// Telas de missões, campeonatos, avisos do início (eventos e presentes) e o painel do administrador.

const dataBR = (s) => (s ? new Date(s.replace(' ', 'T')).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '');
const paraInput = (s) => (s ? s.replace(' ', 'T').slice(0, 16) : '');
const nomeCarta = (id) => { const c = S.cartas[id]; return c ? `${c.nome}${c.versao ? ' (' + c.versao + ')' : ''}` : id; };

async function recarregarCatalogo() {
  const c = await api('colecao', 'catalogo', { _get: {} });
  S.catalogo = c;
  S.cartas = {};
  c.cartas.forEach((k) => (S.cartas[k.id] = k));
  if (S.usuario) atualizarPerfil(S.usuario); // o avatar de carta precisa do catálogo
}

// ---------- Mestre de boas-vindas: escolher 1 de 3 sorteadas ----------
function escolherCapita(ids) {
  const div = document.createElement('div');
  div.id = 'ampliada';
  div.innerHTML = `<div class="amp-caixa presentes escolha-capita"><div class="amp-info">
    <h2>★ Escolha sua carta Mestre</h2>
    <p>Sorteamos 3 cartas Mestre para você. A carta Mestre vence qualquer carta, menos as do grupo A (código terminado em A). Só cabe 1 por deck. Clique na que você quer e confirme:</p>
    <div class="grade">${ids.filter((id) => S.cartas[id]).map((id) => cartaHTML(S.cartas[id], { atributos: S.atributos, pequena: true })).join('')}</div>
    <button class="principal" id="capita-ok" disabled>Clique numa carta</button>
  </div></div>`;
  document.body.appendChild(div);
  let escolhida = null;
  div.onclick = async (e) => {
    if (e.target.closest('[data-ampliar]')) return;
    if (e.target.id === 'capita-ok' && escolhida) {
      try {
        await api('conta', 'escolher_capita', { id: escolhida });
        div.remove();
        aviso(`${S.cartas[escolhida].nome} é sua carta Mestre! Ela já está na sua coleção.`, 'ok');
        rotear();
      } catch (err) { aviso(err.message); }
      return;
    }
    const c = e.target.closest('.carta[data-id]');
    if (!c) return;
    escolhida = c.dataset.id;
    div.querySelectorAll('.carta').forEach((x) => x.classList.toggle('escolhida', x === c));
    const b = $('#capita-ok');
    b.disabled = false;
    b.textContent = `Ficar com ${S.cartas[escolhida].nome}`;
  };
}

// ---------- Início: eventos ativos, presentes recebidos e missões prontas ----------
async function novidadesLobby() {
  const caixa = $('#novidades');
  if (!caixa) return;
  let j;
  try { j = await api('extras', 'novidades', { _get: {} }); } catch (e) { return; }
  const partes = [];
  // Faixa "Hoje" do início: linhas curtas, cada uma com um atalho.
  // botões: [rótulo, ação, principal?] — ação "ir:rota", "resgatar:missoes|conquistas" ou "evento:índice"
  const linha = (ico, tit, txt, botoes, cls = '') => `<div class="lb-nov ${cls}"><span class="lb-nov-ico">${ico}</span>
    <div>${tit}${txt ? `<small>${txt}</small>` : ''}</div>
    <div class="lb-nov-bts">${botoes.map(([r, a, p]) => `<button class="${p ? 'lb-bt-forte' : ''}" data-nov="${a}">${r}</button>`).join('')}</div></div>`;
  if (j.iniciante) partes.push(linhaIniciante(j.iniciante, linha)); // Passe de Iniciante (contas novas), logo no alto
  if (j.destaque) {
    const d = j.destaque;
    partes.push(linha(esc(d.emblema), `<small class="lb-semana-tag">⭐ Anime da semana · ${tempoRestante(d.segundos_restantes)}</small><b class="lb-semana-nome">${esc(d.anime)}</b>`,
      `Pacote temático na Loja · +${d.bonus_moedas}% moedas com ${d.cartas_bonus}+ cartas dele`, [['Ver', 'ir:loja']], 'lb-semana'));
  }
  partes.push(...partesHoje(j.partes, linha));
  partes.push(...eventosHoje(j.eventos_tema, linha));
  j.eventos.forEach((e, i) => partes.push(linha('🎉', `<b>${esc(e.nome)}</b>`, `${e.tipo === 'moedas' ? `+${e.valor}% de moedas` : `${e.valor}% de desconto nos pacotes`} · até ${dataBR(e.fim)}`,
    [['Ver', e.tipo === 'moedas' ? 'evento:' + i : 'ir:loja']], 'evento')));
  if (typeof csVitrineLobby === 'function') csVitrineLobby(j.semanal); // campeonato semanal: propaganda no alto da coluna
  if (j.semanal && j.semanal.status === 'mata' && j.semanal.meu_jogo) {
    const mj = j.semanal.meu_jogo;
    const pode = j.semanal.agora >= mj.abre;
    partes.push(linha('🏆', '<b>Campeonato semanal</b>', pode ? `Sua partida: ${esc(mj.fase)} contra ${esc(mj.rival)}!` : `${esc(mj.fase)} contra ${esc(mj.rival)} · abre ${csQuando(mj.abre)}`,
      [[pode ? 'Jogar' : 'Ver', 'ir:semanal', pode]], pode ? 'pronta' : ''));
  }
  if (j.torneio && j.torneio.status !== 'cancelado') {
    const tn = j.torneio;
    const txt = tn.status === 'inscricoes' ? (tn.inscrito ? `Você está inscrito · começa ${quandoTn(tn.inicio)}` : `Inscrições abertas · ${tn.inscritos}/${tn.vagas} · 🪙 ${tn.inscricao}`)
      : tn.status === 'andamento' ? (tn.situacao === 'jogar' ? `Sua partida: ${esc(tn.meu_jogo.fase)} contra ${esc(tn.meu_jogo.rival)}!` : tn.situacao === 'classificado' ? 'Você passou de fase!' : `${esc(tn.fase)} em andamento`)
      : `Campeão: ${esc(tn.campeao || '?')}`;
    const pronto = tn.status === 'andamento' && tn.situacao === 'jogar';
    partes.push(linha('🏆', `<b>Torneio de ${esc((tn.dia_nome || 'fim de semana').toLowerCase())}</b>`, txt, [[pronto ? 'Jogar' : tn.status === 'inscricoes' && !tn.inscrito ? 'Inscrever' : 'Ver', 'ir:campeonatos', pronto]], pronto ? 'pronta' : ''));
  }
  if (j.atualizacao) {
    const a = j.atualizacao;
    partes.push(linha('📢', `<b>${a.status === 'agendada' ? 'Atualização chegando' : 'Atualização nova'}</b>`,
      `${esc(a.titulo)} · ${a.cartas} carta${a.cartas > 1 ? 's' : ''} · ${a.status === 'agendada' ? `vale ${quandoAtu(a.vigor)}` : 'já em vigor'}`, [['Ver notas', 'ir:notas', a.status === 'agendada']], 'atu-linha'));
  }
  if (j.passe) {
    const ps = j.passe;
    partes.push(linha('🎟️', `<b>Passe · nível ${ps.nivel}/${ps.max}</b>${ps.premium ? ' 👑' : ''}`,
      `${ps.prontos ? `${ps.prontos} prêmio(s) para resgatar!` : ps.nivel >= ps.max ? 'Passe completo!' : `${ps.progresso}% para o próximo nível`}<i class="lb-ps-barra"><span style="width:${ps.nivel >= ps.max ? 100 : ps.progresso}%"></span></i>`,
      [[ps.prontos ? 'Resgatar' : 'Ver', 'ir:passe', !!ps.prontos]], ps.prontos ? 'pronta' : ''));
  }
  if (j.diarias) {
    const pr = j.missoes_prontas;
    partes.push(linha('🎯', `<b>Missões do dia ${j.diarias.feitas}/${j.diarias.total}</b>`, pr ? `${pr} prêmio(s) para resgatar!` : 'Complete as 3 para abrir o baú',
      [...(pr ? [['Resgatar', 'resgatar:missoes', true]] : []), ['Ir para', 'ir:missoes']], pr ? 'pronta' : ''));
  }
  const cq = j.conquistas_prontas;
  partes.push(linha('🏅', '<b>Conquistas</b>', cq ? `${cq} prêmio(s) para resgatar!` : 'Nenhum prêmio pronto agora',
    [...(cq ? [['Resgatar', 'resgatar:conquistas', true]] : []), ['Ir para', 'ir:conquistas']], cq ? 'pronta' : ''));
  caixa.innerHTML = partes.join('') || '<p class="sub">Nada de novo hoje.</p>';
  caixa.querySelectorAll('[data-nov]').forEach((b) => (b.onclick = (ev) => {
    ev.stopPropagation();
    const [tipo, alvo] = b.dataset.nov.split(':');
    if (tipo === 'ir') irPara(alvo);
    else if (tipo === 'resgatar') abrirResgate(alvo);
    else if (tipo === 'evento') verEvento(j.eventos[+alvo]);
  }));
  if (j.login && j.login.pode) {
    const rec = j.login.recuperar && j.login.recuperar.pode;
    partes.unshift(linha('📆', `<b>Prêmio do dia ${j.login.dia}/7</b>`, rec ? `Você faltou ontem: dá para manter a sequência de ${j.login.recuperar.sequencia} dia(s)`
      : `${loginPremioTxt(j.login.premios[j.login.dia - 1])}${j.login.sequencia > 1 ? ` · 🔥 ${j.login.sequencia} dias seguidos` : ''} · pegue antes da meia-noite`, [['Pegar', 'login:', true]], 'pronta lb-login-linha'));
    caixa.innerHTML = partes.join('');
    caixa.querySelector('[data-nov="login:"]').onclick = (ev) => { ev.stopPropagation(); janelaLogin(j.login); };
  }
  if (!j.presentes.length && j.login && j.login.pode && localStorage.getItem('login_visto') !== j.login.hoje && !document.querySelector('#ampliada')) {
    localStorage.setItem('login_visto', j.login.hoje);
    janelaLogin(j.login);
  } else if (!j.presentes.length && j.atualizacao) avisoAtualizacao(j.atualizacao);
  if (j.presentes.length) {
    const div = document.createElement('div');
    div.id = 'ampliada';
    div.innerHTML = `<div class="amp-caixa presentes"><div class="amp-info">
      <h2>${j.presentes.some((p) => p.carta || p.moedas) ? '🎁 Você recebeu presentes!' : '📬 Novidades para você'}</h2>
      ${j.presentes.map((p) => `<p><b>${esc(p.mensagem)}</b><br>${p.carta ? `${p.quantidade}x ${esc(nomeCarta(p.carta))}` : ''}${p.carta && p.moedas ? ' + ' : ''}${p.moedas ? `${p.moedas} moedas` : ''}</p>`).join('')}
      <div class="grade">${j.presentes.filter((p) => p.carta && S.cartas[p.carta]).map((p) => cartaHTML(S.cartas[p.carta], { atributos: S.atributos, pequena: true, nova: true })).join('')}</div>
      <button class="principal" id="amp-fechar">Legal!</button></div></div>`;
    document.body.appendChild(div);
    const fechar = () => div.remove();
    div.onclick = (e) => { if (e.target === div || e.target.id === 'amp-fechar') fechar(); };
    api('extras', 'presentes_vistos', {}).catch(() => {});
    api('conta', 'eu', { _get: {} }).catch(() => {});
  }
  return j;
}

// ---------- Prêmio de login diário: 7 dias seguidos, o 7º é o maior ----------
const LOGIN_RAR = { rara: 'Rara', epica: 'Épica', lendaria: 'Lendária', mitica: 'Mítica' };
const loginPremioTxt = (p) => (p ? `🪙 ${p.moedas}${p.carta ? ` + carta ${LOGIN_RAR[p.carta] || p.carta}` : ''}` : '');
const horasMin = (seg) => `${Math.floor(seg / 3600)}h${String(Math.floor((seg % 3600) / 60)).padStart(2, '0')}`;

function janelaLogin(l) {
  const caixas = l.premios.map((p) => {
    const est = p.dia < l.dia || (p.dia === l.dia && l.pegou_hoje) ? 'pego' : p.dia === l.dia ? 'hoje' : 'depois';
    return `<div class="ld-dia ${est} ${p.carta ? 'grande' : ''} ${p.especial ? 'especial' : ''}"><small>Dia ${p.dia}</small>
      <span class="ld-ico">${est === 'pego' ? '✅' : p.especial ? '🌟' : p.carta ? '🎁' : '🪙'}</span><b>${p.moedas}</b>${p.carta ? `<i>+ ${LOGIN_RAR[p.carta] || p.carta}</i>` : ''}</div>`;
  }).join('');
  const n = l.semana_especial || 0;
  const semanas = n ? `<div class="ld-semanas" title="A cada ${n} semanas seguidas sem faltar, o 7º dia dá uma carta ${LOGIN_RAR[l.carta_especial] || ''}">
      ${Array.from({ length: n }, (_, i) => `<i class="${i + 1 < l.semana ? 'ok' : i + 1 === l.semana ? 'agora' : ''}">${i + 1 === n ? '🌟' : ''}Semana ${i + 1}</i>`).join('')}</div>
    <p class="sub ld-explica">${l.semana === n ? `<b>Semana especial!</b> Complete o 7º dia e a carta vira <b>${LOGIN_RAR[l.carta_especial] || l.carta_especial}</b>.`
      : `Na ${n}ª semana seguida sem faltar, o 7º dia dá uma carta <b>${LOGIN_RAR[l.carta_especial] || l.carta_especial}</b> no lugar da Épica.`}</p>` : '';
  const pm = l.proximo_marco;
  const marcos = (l.marcos || []).length ? `<div class="ld-marcos"><b>📅 Marcos de presença</b> <small>(total de dias, não precisam ser seguidos: você tem ${l.total})</small>
      <div class="ld-marcos-linha">${l.marcos.map((m) => `<span class="${m.feito ? 'ok' : m === pm || (pm && m.dias === pm.dias) ? 'prox' : ''}" title="${m.dias} dias: 🪙 ${m.moedas}${m.carta ? ` + carta ${LOGIN_RAR[m.carta] || m.carta}` : ''}${m.avatar ? ' + avatar exclusivo' : ''}">
        ${m.feito ? '✅' : m.avatar ? '🖼️' : m.carta ? '🎁' : '🪙'}<b>${m.dias}</b><small>dias</small></span>`).join('')}</div>
      ${pm ? `<span class="rq-barra"><i style="width:${Math.round(100 * l.total / pm.dias)}%"></i></span><small>Faltam ${pm.dias - l.total} dia(s) para ${loginPremioTxt(pm)}${pm.avatar ? ' + avatar exclusivo' : ''}.</small>` : '<small class="ok">Todos os marcos feitos!</small>'}</div>` : '';
  const rec = l.recuperar || {};
  const recuperar = rec.pode ? `<div class="ld-recuperar">😬 Você faltou ontem e a sequência de <b>${rec.sequencia} dia(s)</b> ia zerar.
      <button id="ld-recuperar">Manter a sequência por 🪙 ${rec.custo}</button><small>Só dá quando falta 1 dia, e no máximo 1 vez por semana.</small></div>` : '';
  const div = janelaLobby(`<h2>📆 Prêmio de login</h2>
    <p class="ld-seq">${l.sequencia > 1 ? `🔥 <b>${l.sequencia} dias seguidos</b>` : l.sequencia === 1 ? '🔥 1 dia seguido' : 'Comece a sua sequência hoje!'}
      <small>${l.pegou_hoje ? `Próximo prêmio em ${horasMin(l.segundos_amanha)}` : `Pegue antes da meia-noite (faltam ${horasMin(l.segundos_amanha)})`}</small></p>
    ${recuperar}
    <p class="sub">${l.perdeu && !rec.pode ? 'Você perdeu um dia e a sequência recomeçou. ' : ''}Entre todo dia para seguir a sequência. No 7º dia o prêmio é maior. Se faltar um dia, volta para o dia 1.</p>
    <div class="ld-dias">${caixas}</div>
    ${semanas}
    <div class="ld-ganho" id="ld-ganho"></div>
    <div class="lb-janela-bts">${l.pode ? `<button class="principal" id="ld-pegar">Pegar prêmio do dia ${l.dia}</button>` : `<button class="principal" data-fechar>Volte amanhã! (${horasMin(l.segundos_amanha)})</button>`}</div>
    ${marcos}`, 'ld-janela');
  const br = div.querySelector('#ld-recuperar');
  if (br) br.onclick = async () => {
    br.disabled = true;
    try {
      const r = await api('extras', 'login_recuperar', {});
      if (r.usuario) atualizarPerfil(r.usuario);
      aviso('Sequência mantida! Agora pegue o prêmio de hoje.', 'ok');
      janelaLogin(r.login);
    } catch (e) { aviso(e.message); br.disabled = false; }
  };
  const bt = div.querySelector('#ld-pegar');
  if (!bt) return;
  bt.onclick = async () => {
    bt.disabled = true;
    try {
      const r = await api('extras', 'login_resgatar', {});
      if (r.usuario) atualizarPerfil(r.usuario);
      if (typeof Som !== 'undefined') Som.tocar('premio');
      const dia = div.querySelector('.ld-dia.hoje');
      if (dia) { dia.className = dia.className.replace('hoje', 'pego'); dia.querySelector('.ld-ico').textContent = '✅'; }
      const cartas = [r.carta, r.marco && r.marco.carta].filter((x) => x && S.cartas[x]);
      const amanha = r.login && r.login.premios[r.login.dia % 7];
      div.querySelector('#ld-ganho').innerHTML = `<p class="lb-ev-valor">+🪙 ${r.moedas}${r.especial ? ' 🌟' : ''}</p>
        ${r.marco ? `<p class="ld-marco-ganho">📅 <b>Marco de ${r.marco.dias} dias!</b> +🪙 ${r.marco.moedas}${r.marco.avatar ? ' e um <b>avatar exclusivo</b> (troque na Loja › Avatares)' : ''}</p>` : ''}
        ${cartas.length ? `<p>${cartas.length > 1 ? 'Cartas novas:' : 'E uma carta nova:'}</p><div class="grade">${cartas.map((x) => cartaHTML(S.cartas[x], { atributos: S.atributos, pequena: true, nova: true })).join('')}</div>` : ''}
        <p class="sub">🔥 ${r.sequencia} dia(s) seguido(s).${amanha ? ` Amanhã: ${loginPremioTxt(amanha)}.` : ''}</p>`;
      bt.outerHTML = '<button class="principal" data-fechar>Legal!</button>';
    } catch (e) { aviso(e.message); bt.disabled = false; }
  };
}

// Faixa do anime da semana (início e Loja)
function tempoRestante(seg) {
  const d = Math.floor(seg / 86400);
  const h = Math.floor((seg % 86400) / 3600);
  return d ? `${d} dia${d > 1 ? 's' : ''} e ${h}h` : `${h}h`;
}
function destaqueHTML(d, naLoja = false) {
  const cap = d.capita && S.cartas[d.capita];
  return `<div class="nov destaque-semana">
    <span class="dq-emblema">${esc(d.emblema)}</span>
    <div class="dq-txt"><small>⭐ Anime da semana · termina em ${tempoRestante(d.segundos_restantes)}</small><b>${esc(d.anime)}</b>
      <span>Pacote temático na Loja · +${d.chance_pacotes}% de chance de ${esc(d.anime)} nos outros pacotes · +${d.bonus_moedas}% de moedas ao vencer com ${d.cartas_bonus}+ cartas dele no deck</span></div>
    ${cap ? `<span class="dq-capita">${miniCarta(cap)}</span>` : ''}
    ${naLoja ? '' : '<button data-ir="loja" class="principal">Ver o pacote</button>'}
  </div>`;
}

// ---------- Missões ----------
const ICONE_OBJ = { vencer_ranqueado: '🏆', vencer_historia: '📖', jogar: '🎮', vencer: '⚔️', vencer_ia: '🤖', vencer_dificil: '💀', vencer_online: '🌐', rodadas: '🃏', usar_golpe: '💥',
  sinergia: '🔗', abrir_pacote: '🛒', evoluir: '⭐', album: '📚' };

// Tempo até a meia-noite de Brasília (missões do dia) ou até a próxima segunda (missões da semana).
function tempoAte(semana = false) {
  const agora = new Date();
  const sp = new Date(agora.toLocaleString('en-US', { timeZone: 'America/Sao_Paulo' }));
  const fim = new Date(sp);
  fim.setHours(24, 0, 0, 0);
  if (semana) fim.setDate(fim.getDate() + ((8 - fim.getDay()) % 7)); // até segunda 00:00
  const seg = Math.max(0, Math.floor((fim - sp) / 1000));
  const d = Math.floor(seg / 86400);
  const h = Math.floor((seg % 86400) / 3600);
  return d ? `${d}d ${h}h` : `${h}h ${String(Math.floor((seg % 3600) / 60)).padStart(2, '0')}min`;
}

async function telaMissoes() {
  const j = await api('extras', 'missoes', { _get: {} });
  const pronta = (m) => m.progresso >= m.meta && !m.resgatada;
  const diarias = j.diarias || [];
  const semanais = j.semanais || [];
  const nivel = j.nivel || [];
  const prontas = [...diarias.filter(pronta).map((d) => ({ tipo: 'd', id: d.idx, moedas: d.premio })),
    ...semanais.filter(pronta).map((d) => ({ tipo: 'd', id: d.idx, moedas: d.premio })),
    ...nivel.filter((m) => m.liberada && pronta(m)).map((m) => ({ tipo: 'n', id: m.id, moedas: m.premio })),
    ...j.missoes.filter(pronta).map((m) => ({ tipo: 'm', id: m.id, moedas: m.premio_moedas || 0 }))];
  const totalPronto = prontas.reduce((s, x) => s + x.moedas, 0);
  const pct = (m) => Math.min(100, Math.round(100 * m.progresso / m.meta));
  const estado = (m) => (m.resgatada ? 'feita' : m.progresso >= m.meta ? 'pronta' : 'andando');
  const botao = (m, attr) => (m.resgatada ? '<span class="ms-ok">✓ Coletado</span>'
    : m.progresso >= m.meta ? `<button class="lb-bt-forte ms-coletar" ${attr}>Coletar</button>` : '<span class="ms-andando">Em andamento</span>');
  const RAR = { rara: 'Rara', epica: 'Épica', lendaria: 'Lendária', mitica: 'Mítica' };
  // bloco de missões que viram (dia ou semana), com o baú no fim
  const bloco = (lista, titulo, quando, nomeBau) => {
    const ms = lista.filter((d) => !d.bau);
    const bau = lista.find((d) => d.bau);
    const feitas = ms.filter((d) => d.progresso >= d.meta).length;
    return `<h3 class="ms-tit">${titulo} <small>${feitas}/${ms.length} completas · novas em ⏱ ${quando}</small></h3>
    <div class="ms-diarias c${ms.length}">${ms.map((d) => `
      <div class="ms-card ${estado(d)}">
        <span class="ms-ico">${ICONE_OBJ[d.objetivo] || '🎯'}</span>
        <b class="ms-nome">${esc(d.texto)}</b>
        <div class="ms-barra"><span style="width:${pct(d)}%"></span><i>${d.progresso} / ${d.meta}</i></div>
        <div class="ms-pe"><span class="ms-premio">🪙 ${d.premio}</span>${botao(d, `data-diaria="${d.idx}"`)}</div>
      </div>`).join('')}</div>
    ${bau ? `<div class="ms-bau ${estado(bau)}">
      <span class="ms-bau-ico">${bau.resgatada ? '📭' : '🎁'}</span>
      <div class="ms-bau-txt"><b>${nomeBau}</b><small>${esc(bau.texto)}</small>
        <div class="ms-passos">${ms.map((d) => `<i class="${d.progresso >= d.meta ? 'ok' : ''}">${d.progresso >= d.meta ? '✓' : ''}</i>`).join('')}</div></div>
      <span class="ms-premio grande">🪙 ${bau.premio}</span>
      ${bau.resgatada ? '<span class="ms-ok">✓ Aberto</span>' : bau.progresso >= bau.meta ? `<button class="lb-bt-forte ms-coletar" data-diaria="${bau.idx}">Abrir baú</button>` : '<span class="ms-andando">🔒 Trancado</span>'}
    </div>` : ''}`;
  };
  tela.innerHTML = `<section class="ms">
    <div class="ms-topo">
      <div><h2>🎯 Missões</h2><p>Do dia, da semana, de nível e especiais. Complete todas do dia ou da semana para abrir o baú.</p></div>
      <div class="ms-relogio"><small>Seu nível</small><b>⭐ ${j.meu_nivel || 1}${j.nivel_max && j.meu_nivel >= j.nivel_max ? ' · MÁX' : ''}</b></div>
      <div class="ms-resumo"><small>Para coletar</small><b>🪙 ${totalPronto}</b>
        <button class="lb-bt-forte" id="ms-tudo" ${prontas.length ? '' : 'disabled'}>Coletar tudo</button></div>
    </div>
    ${bloco(diarias, 'Missões do dia', tempoAte(false), 'Baú do dia')}
    ${bloco(semanais, 'Missões da semana', tempoAte(true), 'Baú da semana')}
    <h3 class="ms-tit">Missões de nível <small>liberam quando você sobe de nível · o progresso conta a partir daí</small></h3>
    <div class="ms-niveis">${nivel.map((m) => `
      <div class="ms-card ms-nv ${m.liberada ? estado(m) : 'bloq'}">
        <span class="ms-nv-selo">Nv ${m.nivel}</span>
        <span class="ms-ico">${m.liberada ? ICONE_OBJ[m.objetivo] || '⭐' : '🔒'}</span>
        <b class="ms-nome">${esc(m.texto)}</b>
        ${m.liberada ? `<div class="ms-barra"><span style="width:${pct(m)}%"></span><i>${m.progresso} / ${m.meta}</i></div>` : `<small class="ms-bloq">Libera no nível ${m.nivel}</small>`}
        <div class="ms-pe"><span class="ms-premio">🪙 ${m.premio}${m.carta_raridade ? ` <i class="r-${m.carta_raridade}">+ carta ${RAR[m.carta_raridade] || ''}</i>` : ''}${m.avatar ? ` <i title="Avatar exclusivo">+ ${avatarHTML(m.avatar, '', 'av-xs')} avatar ${esc(m.avatar.nome)}</i>` : ''}</span>
          ${m.liberada ? botao(m, `data-nivel-m="${m.id}"`) : ''}</div>
      </div>`).join('')}</div>
    <h3 class="ms-tit">Missões especiais <small>criadas pelo administrador · o progresso conta a partir do início de cada uma</small></h3>
    <div class="ms-especiais">${j.missoes.map((m) => `
      <div class="ms-card ms-esp ${estado(m)}">
        <span class="ms-ico">${ICONE_OBJ[m.objetivo] || '⭐'}</span>
        <div class="ms-esp-txt"><b class="ms-nome">${esc(m.titulo)}</b><small>${esc(m.descricao || m.objetivo_nome)}</small>
          <div class="ms-barra"><span style="width:${pct(m)}%"></span><i>${m.progresso} / ${m.meta}</i></div>
          ${m.fim ? `<small class="ms-prazo">⏳ até ${dataBR(m.fim)}</small>` : ''}</div>
        <div class="ms-esp-premio">${m.premio_moedas ? `<span class="ms-premio">🪙 ${m.premio_moedas}</span>` : ''}
          ${m.premio_carta && S.cartas[m.premio_carta] ? `<span class="ms-carta" data-ampliar="${esc(m.premio_carta)}" title="${esc(nomeCarta(m.premio_carta))}">${miniCarta(S.cartas[m.premio_carta])}<small>+ ${esc(nomeCarta(m.premio_carta))}</small></span>` : ''}
          ${botao(m, `data-resgatar="${m.id}"`)}</div>
      </div>`).join('') || '<p class="vazio">Nenhuma missão especial no momento.</p>'}</div>
  </section>`;
  const coletar = async (lista, b) => {
    if (b) b.disabled = true;
    try {
      const r = await coletarMissoes(lista);
      aviso(`+${r.moedas} moedas${r.cartas.length ? ' + ' + r.cartas.join(', ') : ''}!`, 'ok');
    } catch (e) { aviso(e.message); }
    api('conta', 'eu', { _get: {} }).then((r) => r.usuario && atualizarPerfil(r.usuario)).catch(() => {});
    telaMissoes();
  };
  tela.querySelectorAll('[data-diaria]').forEach((b) => (b.onclick = () => coletar([{ tipo: 'd', id: +b.dataset.diaria }], b)));
  tela.querySelectorAll('[data-nivel-m]').forEach((b) => (b.onclick = () => coletar([{ tipo: 'n', id: b.dataset.nivelM }], b)));
  tela.querySelectorAll('[data-resgatar]').forEach((b) => (b.onclick = () => coletar([{ tipo: 'm', id: +b.dataset.resgatar }], b)));
  $('#ms-tudo').onclick = (e) => coletar(prontas, e.target);
}

// Resgata uma lista de missões ({tipo: d = do dia/semana, n = de nível, m = especial, id}). Baús por último.
async function coletarMissoes(lista) {
  const ordem = [...lista].sort((a, b) => (a.tipo === 'd' && (a.id === 0 || a.id === 10)) - (b.tipo === 'd' && (b.id === 0 || b.id === 10)));
  let moedas = 0;
  const cartas = [];
  for (const x of ordem) {
    if (x.tipo === 'd') moedas += (await api('extras', 'resgatar_diaria', { idx: x.id })).moedas;
    else {
      const r = x.tipo === 'n' ? await api('extras', 'resgatar_nivel', { id: x.id }) : await api('extras', 'resgatar', { id: x.id });
      moedas += r.premio.moedas || 0;
      if (r.premio.carta) cartas.push(nomeCarta(r.premio.carta));
      if (r.premio.avatar) cartas.push('avatar ' + r.premio.avatar);
    }
  }
  return { moedas, cartas };
}

// ---------- Campeonatos ----------
function tabelaCamp(c) {
  return `<table class="ranking"><tr><th>#</th><th>Jogador</th><th>Pts</th><th>V</th><th>E</th><th>D</th></tr>
    ${c.tabela.map((r, i) => `<tr class="${r.nome === S.usuario.nome ? 'eu' : ''}"><td>${i + 1}</td><td>${esc(r.nome)}</td><td>${r.pontos}</td><td>${r.vitorias}</td><td>${r.empates}</td><td>${r.derrotas}</td></tr>`).join('')
    || '<tr><td colspan="6">Ninguém inscrito ainda.</td></tr>'}</table>`;
}
function premiosCamp(c) {
  return c.premios.map((p, i) => `${i + 1}º: ${p.moedas ? p.moedas + ' moedas' : ''}${p.moedas && p.carta ? ' + ' : ''}${p.carta ? esc(nomeCarta(p.carta)) : ''}`).join(' · ');
}
async function telaCampeonatos() {
  const j = await api('extras', 'campeonatos', { _get: {} });
  tela.innerHTML = `<section><div id="semanal-caixa"><p class="sub">Carregando o campeonato...</p></div><div id="torneio-caixa"></div>
    ${j.campeonatos.length ? `<div class="cabecalho"><h2>Campeonatos</h2>
    <p class="sub">Inscreva-se e jogue partidas <b>online ou em sala</b> contra outros inscritos durante o campeonato. Vitória vale 3 pontos e empate 1. No fim, os primeiros colocados ganham os prêmios.</p></div>` : ''}
    ${j.campeonatos.map((c) => `<div class="painel camp">
      <h3>${esc(c.nome)} ${c.status === 'encerrado' ? '<small class="tag">encerrado</small>' : ''}</h3>
      <p>${esc(c.descricao)}</p><p class="sub">${dataBR(c.inicio)} até ${dataBR(c.fim)}${c.premios.length ? ' · Prêmios: ' + premiosCamp(c) : ''}</p>
      ${c.status === 'aberto' ? (c.inscrito ? '<p class="ok">Você está inscrito.</p>' : `<button class="principal" data-inscrever="${c.id}">Inscrever-me</button>`) : ''}
      ${tabelaCamp(c)}</div>`).join('')}</section>`;
  csVitrineCaixa($('#semanal-caixa'));
  painelTorneio($('#torneio-caixa'));
  tela.querySelectorAll('#semanal-caixa').forEach((c) => c.addEventListener('click', (e) => { const b = e.target.closest('[data-ir]'); if (b) irPara(b.dataset.ir); }));
  tela.querySelectorAll('[data-inscrever]').forEach((b) => (b.onclick = async () => {
    try { await api('extras', 'inscrever', { id: +b.dataset.inscrever }); aviso('Inscrição feita!', 'ok'); telaCampeonatos(); } catch (e) { aviso(e.message); }
  }));
}

// ---------- Painel do administrador ----------
const ADM = { aba: 'estatisticas' };
async function telaAdmin(aba) {
  if (!S.usuario.admin) { tela.innerHTML = '<section><p class="vazio">Só o administrador pode ver esta tela.</p></section>'; return; }
  ADM.aba = aba || ADM.aba;
  const abas = { estatisticas: '📊 Estatísticas', cartas: 'Cartas', enviar: 'Enviar cartas', visual: '🎨 Arenas, versos e avatares', animes: '📚 Animes e partes', eventos: '⚡ Eventos rápidos', temas: '🎪 Eventos temáticos', missoes: 'Missões', campeonatos: 'Campeonatos', jogadores: 'Jogadores', mercado: '🛒 Mercado', temporada: '🏆 Temporada e Passe', config: '⚙️ Configurações', torneios: '🥊 Torneios', historia: '📖 História', compras: '💳 Passe e compras' };
  tela.innerHTML = `<section class="admin"><div class="cabecalho"><h2>Painel do administrador</h2><div id="adm-resumo" class="sub"></div>
    <div class="filtros">${Object.entries(abas).map(([k, n]) => `<button data-aba-adm="${k}" class="${k === ADM.aba ? 'ativa' : ''}">${n}</button>`).join('')}
      <a class="adm-link" href="prompts.html" target="_blank" rel="noopener" title="Todas as cartas, com o prompt para gerar a imagem no Gemini e colar">🖼️ Imagens das cartas (prompts) ↗</a>
      <a class="adm-link" href="fundos.html" target="_blank" rel="noopener" title="Imagem de fundo das folhas de cada álbum (prompts para o Gemini)">📖 Fundos do álbum ↗</a>
      <a class="adm-link" href="miniaturas.html" target="_blank" rel="noopener" title="Versões leves das imagens para o celular (quando o PHP não tem GD)">📱 Miniaturas ↗</a></div></div>
    <div id="adm"></div></section>
    <datalist id="dl-cartas">${S.catalogo.cartas.map((c) => `<option value="${esc(c.id)}">${esc(nomeCarta(c.id))} · ${esc(c.titulo)} · ${RARIDADE_NOME[c.raridade]}</option>`).join('')}</datalist>
    <datalist id="dl-animes">${[...new Set(S.catalogo.cartas.map((c) => c.titulo))].sort().map((a) => `<option value="${esc(a)}">`).join('')}</datalist>`;
  tela.querySelectorAll('[data-aba-adm]').forEach((b) => (b.onclick = () => (location.hash = '#admin/' + b.dataset.abaAdm)));
  api('admin', 'resumo', { _get: {} }).then((r) => {
    ADM.objetivos = r.objetivos;
    if (r.animes) $('#dl-animes').innerHTML = r.animes.map((a) => `<option value="${esc(a)}">`).join(''); // com as partes ainda não lançadas
    $('#adm-resumo').textContent = `${r.jogadores} jogadores · ${r.cartas} cartas ativas (${r.cartas_criadas} criadas aqui) · ${r.partidas} partidas · ${r.eventos_ativos} evento(s) rápido(s), ${r.eventos_tema_ativos ?? 0} temático(s) e ${r.crossovers_ativos ?? 0} crossover(s) ativo(s)`;
  }).catch((e) => aviso(e.message));
  try {
    await ({ estatisticas: admEstatisticas, cartas: admCartas, enviar: admEnviar, visual: admVisual, animes: admAnimes, eventos: admEventos, temas: admEventosTema, missoes: admMissoes, campeonatos: admCampeonatos, jogadores: admJogadores, mercado: admMercado, temporada: admTemporada, config: admConfiguracoes, torneios: admTorneios, historia: admHistoria, compras: admCompras }[ADM.aba] || admCartas)();
  } catch (e) { aviso(e.message); }
}
const form2obj = (f) => Object.fromEntries(new FormData(f));

// Miniatura da carta (imagem ou emblema do anime) para listas do painel
function miniCarta(c) {
  if (!c) return '<span class="adm-mini vazia">?</span>';
  const v = c.visual || {};
  return c.imagem ? `<img class="adm-mini" src="${esc(c.mini || c.imagem)}" loading="lazy" alt="">`
    : `<span class="adm-mini vazia" style="background:linear-gradient(160deg,${esc(v.cor1 || '#333')},${esc(v.cor2 || '#555')})">${esc(v.emblema || '?')}</span>`;
}
// Campo de carta com seletor visual (no lugar de digitar o id)
function campoCarta(nome, rotulo, opcional = true) {
  return `<label>${rotulo}<span class="campo-carta" data-campo="${nome}"><input type="hidden" name="${nome}">
    <button type="button" class="esc-carta"></button>${opcional ? '<button type="button" class="limpar-carta" title="Tirar a carta">×</button>' : ''}</span></label>`;
}
function mostrarCampoCarta(span) {
  const c = S.cartas[span.querySelector('input').value];
  span.querySelector('.esc-carta').innerHTML = c ? `${miniCarta(c)}<span><b>${esc(c.nome)}</b>${c.versao ? ` <small>${esc(c.versao)}</small>` : ''}<br><small>${esc(c.codigo)} · ${esc(c.titulo)} · ${RARIDADE_NOME[c.raridade]}</small></span>`
    : '<span class="sub">Escolher carta...</span>';
}
// Liga os seletores de um formulário; chamar de novo (ou atualizarCampos) depois de preencher pelo código
function ligarCamposCarta(form) {
  form.querySelectorAll('.campo-carta').forEach((span) => {
    const inp = span.querySelector('input');
    span.querySelector('.esc-carta').onclick = async () => {
      const id = await seletorCarta();
      if (id) { inp.value = id; mostrarCampoCarta(span); form.dispatchEvent(new Event('input')); }
    };
    const x = span.querySelector('.limpar-carta');
    if (x) x.onclick = () => { inp.value = ''; mostrarCampoCarta(span); form.dispatchEvent(new Event('input')); };
    mostrarCampoCarta(span);
  });
}
const atualizarCamposCarta = (form) => form.querySelectorAll('.campo-carta').forEach(mostrarCampoCarta);
// o.ids = { id: quantidade } limita a lista (ex.: só repetidas) e mostra "x2"; o.titulo aparece no topo
function seletorCarta(o = {}) {
  return new Promise((ok) => {
    const div = document.createElement('div');
    div.id = 'ampliada';
    div.innerHTML = `<div class="amp-caixa seletor-carta"><div class="filtros busca">${o.titulo ? `<b class="sel-titulo">${esc(o.titulo)}</b>` : ''}<input type="search" placeholder="Buscar carta (nome, versão, anime, código)..."><button type="button" data-fechar>Fechar</button></div>
      <div class="sel-grade"></div><p class="sub sel-info"></p></div>`;
    document.body.appendChild(div);
    const busca = div.querySelector('input');
    const fechar = (id) => { div.remove(); document.removeEventListener('keydown', tecla); ok(id || null); };
    const tecla = (e) => e.key === 'Escape' && fechar();
    document.addEventListener('keydown', tecla);
    const desenhar = () => {
      const t = busca.value.toLowerCase().trim();
      const l = S.catalogo.cartas.filter((c) => (!o.ids || o.ids[c.id]) && (!t || `${c.id} ${c.nome} ${c.versao || ''} ${c.titulo} ${c.codigo}`.toLowerCase().includes(t)));
      div.querySelector('.sel-grade').innerHTML = l.slice(0, 60).map((c) => `<button type="button" class="sel-item r-${c.raridade}" data-id="${esc(c.id)}">${miniCarta(c)}${o.ids ? `<i class="sel-qtd">x${o.ids[c.id]}</i>` : ''}
        <b>${esc(c.nome)}</b><small>${esc(c.versao || '')}</small><small>${esc(c.codigo)} · ${RARIDADE_NOME[c.raridade]}</small></button>`).join('') || '<p class="sub">Nenhuma carta.</p>';
      div.querySelector('.sel-info').textContent = l.length > 60 ? `Mostrando 60 de ${l.length}. Digite para filtrar.` : `${l.length} carta(s).`;
    };
    busca.oninput = desenhar;
    div.onclick = (e) => {
      if (e.target === div || e.target.closest('[data-fechar]')) return fechar();
      const b = e.target.closest('[data-id]');
      if (b) fechar(b.dataset.id);
    };
    desenhar();
    busca.focus();
  });
}

// Cartas: lista (com desativadas), filtros por anime/parte e arco, ações em lote, criar e editar
async function admCartas() {
  const j = await api('admin', 'cartas', { _get: {} });
  const el = $('#adm');
  const sel = new Set();
  const animes = [...new Set(j.cartas.map((c) => c.titulo))].sort((a, b) => a.localeCompare(b));
  const filtro = { busca: '', anime: ADM.cartasAnime || '', arco: '', grupo: '' };
  const lista = () => j.cartas.filter((c) => (!filtro.anime || c.titulo === filtro.anime) && (!filtro.arco || (filtro.arco === '-' ? !c.arco : c.arco === filtro.arco))
    && (!filtro.grupo || (filtro.grupo === '-' ? !(c.tags || []).length : (c.tags || []).includes(filtro.grupo)))
    && (!filtro.busca || `${c.id} ${c.nome} ${c.versao || ''} ${c.titulo} ${c.arco || ''}`.toLowerCase().includes(filtro.busca)));
  const arcosDe = (an) => [...new Set(j.cartas.filter((c) => (!an || c.titulo === an) && c.arco).map((c) => c.arco))].sort((a, b) => a.localeCompare(b));
  const desenharFiltros = () => {
    const arcos = arcosDe(filtro.anime);
    $('#f-arco').innerHTML = `<option value="">Todos os arcos</option><option value="-" ${filtro.arco === '-' ? 'selected' : ''}>Sem arco</option>${arcos.map((a) => `<option ${a === filtro.arco ? 'selected' : ''}>${esc(a)}</option>`).join('')}`;
    $('#dl-arcos').innerHTML = arcosDe('').map((a) => `<option value="${esc(a)}">`).join('');
  };
  const desenhar = () => {
    const l = lista();
    const resumo = filtro.anime ? (() => {
      const da = j.cartas.filter((c) => c.ativa && c.titulo === filtro.anime);
      const porArco = {};
      da.forEach((c) => (porArco[c.arco || 'sem arco'] = (porArco[c.arco || 'sem arco'] || 0) + 1));
      return `<p class="sub cl-resumo"><b>${esc(filtro.anime)}</b>: ${da.length} cartas ativas${da.some((c) => c.mestra) ? '' : ' · <span class="an-falta">sem Mestre</span>'} · ${Object.entries(porArco).map(([a, n]) => `${esc(a)} ${n}`).join(' · ')}</p>`;
    })() : '';
    $('#adm-lista').innerHTML = `${resumo}<table class="ranking adm-tab"><tr><th><input type="checkbox" id="cl-todas" title="Marcar todas as da lista"></th><th></th><th>Cód.</th><th>Carta</th><th>Anime / parte</th><th>Arco</th><th>Grupos</th><th>Raridade</th><th>Golpe</th><th></th></tr>
      ${l.slice(0, 300).map((c) => `<tr class="${c.ativa ? '' : 'off'} ${sel.has(c.id) ? 'cl-sel' : ''}"><td><input type="checkbox" data-sel="${esc(c.id)}" ${sel.has(c.id) ? 'checked' : ''}></td>
        <td><button class="mini-btn" data-ver="${esc(c.id)}" title="Ver carta">${miniCarta(c)}</button></td><td>${esc(c.codigo)}</td><td><b>${esc(c.nome)}</b>${c.versao ? ` <small>${esc(c.versao)}</small>` : ''}${c.mestra ? ' <small class="tag capita-tag">Mestre</small>' : ''}${c.criada_admin ? ' <small class="tag">criada aqui</small>' : ''}${c.exclusiva ? ' <small class="tag cx-excl-tag">exclusiva de evento</small>' : ''}<br><small>${esc(c.id)}</small></td>
        <td>${esc(c.titulo)}</td><td>${c.arco ? `<small class="tag">${esc(c.arco)}</small>` : '<small class="sub">—</small>'}</td>
        <td>${(c.tags || []).map((t) => `<small class="tag grupo-tag">${esc(t)}</small>`).join(' ') || '<small class="sub">—</small>'}</td><td>${RARIDADE_NOME[c.raridade]}</td><td>${c.habilidade ? esc(c.habilidade.nome) : ''}</td>
        <td><button data-ver="${esc(c.id)}">Ver</button> <button data-editar="${esc(c.id)}">Editar</button> <button data-capita="${esc(c.id)}" title="Uma carta Mestre por anime/parte">${c.mestra ? 'Tirar Mestre' : 'Mestre'}</button> <button data-ativar="${esc(c.id)}">${c.ativa ? 'Desativar' : 'Ativar'}</button></td></tr>`).join('')}
      </table>${l.length > 300 ? `<p class="sub">Mostrando 300 de ${l.length}. Use a busca ou os filtros.</p>` : ''}`;
    $('#cl-todas').checked = l.length > 0 && l.slice(0, 300).every((c) => sel.has(c.id));
    desenharLote();
  };
  const desenharLote = () => {
    const bar = $('#cl-lote');
    bar.hidden = !sel.size;
    $('#cl-n').textContent = `${sel.size} carta${sel.size > 1 ? 's' : ''} marcada${sel.size > 1 ? 's' : ''}`;
  };
  el.innerHTML = `<div class="filtros busca"><input id="adm-busca" type="search" placeholder="Buscar carta (nome, versão, anime, arco, id)...">
      <select id="f-anime"><option value="">Todos os animes</option>${animes.map((a) => `<option ${a === filtro.anime ? 'selected' : ''}>${esc(a)}</option>`).join('')}</select>
      <select id="f-arco"></select>
      <select id="f-grupo"><option value="">Todos os grupos</option><option value="-">Sem grupo</option>${Object.entries(j.grupos || {}).map(([g, n]) => `<option value="${esc(g)}">${esc(g)} (${n})</option>`).join('')}</select>
      <button class="principal" id="nova-carta">+ Nova carta</button></div>
    <datalist id="dl-arcos"></datalist><datalist id="dl-grupos">${Object.keys(j.grupos || {}).map((g) => `<option value="${esc(g)}">`).join('')}</datalist>
    <div class="painel cl-lote" id="cl-lote" hidden><b id="cl-n"></b>
      <span class="cl-acao"><input id="cl-arco" list="dl-arcos" maxlength="80" placeholder="Arco (vazio = tirar)"><button id="cl-def-arco">Definir arco</button></span>
      <span class="cl-acao"><input id="cl-grupo" list="dl-grupos" maxlength="40" placeholder="Grupo (ex.: Akatsuki)"><button id="cl-add-grupo">+ Pôr no grupo</button><button id="cl-tira-grupo">− Tirar do grupo</button></span>
      <span class="cl-acao"><select id="cl-parte">${animes.map((a) => `<option>${esc(a)}</option>`).join('')}</select><button id="cl-mover">Mover para esta parte</button></span>
      <button class="discreto" id="cl-limpar">Desmarcar</button><p class="sub cl-aviso" id="cl-aviso"></p></div>
    <p class="sub">${j.cartas.length} cartas no banco. Desativar tira a carta dos pacotes e da coleção visível, sem apagar de quem já tem. O <b>arco</b> é uma etiqueta para organizar e vira álbum; a <b>parte</b> (anime) muda o jogo: sinergia, Mestre, álbum e História. Os <b>grupos</b> (Akatsuki, Kage...) dão sinergia de grupo e têm álbum próprio.</p><div id="adm-lista"></div>`;
  // partes criadas no painel que ainda não têm cartas também podem receber cartas
  api('admin', 'animes', { _get: {} }).then((r) => {
    const todos = [...new Set([...animes, ...r.animes.map((a) => a.nome)])].sort((a, b) => a.localeCompare(b));
    $('#cl-parte').innerHTML = todos.map((a) => `<option>${esc(a)}</option>`).join('');
  }).catch(() => {});
  $('#adm-busca').oninput = (e) => { filtro.busca = e.target.value.toLowerCase(); desenhar(); };
  $('#f-anime').onchange = (e) => { filtro.anime = e.target.value; ADM.cartasAnime = filtro.anime; filtro.arco = ''; desenharFiltros(); desenhar(); };
  $('#f-arco').onchange = (e) => { filtro.arco = e.target.value; desenhar(); };
  $('#f-grupo').onchange = (e) => { filtro.grupo = e.target.value; desenhar(); };
  $('#nova-carta').onclick = () => formCarta(null, filtro.anime ? { titulo: filtro.anime, arco: filtro.arco && filtro.arco !== '-' ? filtro.arco : '' } : {});
  $('#cl-limpar').onclick = () => { sel.clear(); desenhar(); };
  const aplicar = async (dados, msg) => {
    try {
      const r = await api('admin', 'cartas_lote', { ids: [...sel], ...dados });
      aviso(`${msg}: ${r.alteradas} carta(s).`, 'ok');
      sel.clear();
      await recarregarCatalogo();
      admCartas();
    } catch (err) { aviso(err.message); }
  };
  $('#cl-def-arco').onclick = () => aplicar({ arco: $('#cl-arco').value.trim() }, $('#cl-arco').value.trim() ? `Arco "${$('#cl-arco').value.trim()}" definido` : 'Arco tirado');
  const grupoLote = (modo) => {
    const g = $('#cl-grupo').value.trim();
    if (!g) return aviso('Escreva o nome do grupo.');
    aplicar({ grupo: g, modo }, modo === 'tirar' ? `Tiradas do grupo ${g}` : `Postas no grupo ${g}`);
  };
  $('#cl-add-grupo').onclick = () => grupoLote('somar');
  $('#cl-tira-grupo').onclick = () => grupoLote('tirar');
  // mover de parte: avisa antes se alguma parte fica com menos cartas que um deck ou sem Mestre
  const btMover = $('#cl-mover');
  btMover.onclick = () => {
    const destino = $('#cl-parte').value;
    const mov = j.cartas.filter((c) => sel.has(c.id) && c.titulo !== destino);
    if (!mov.length) return aviso('As cartas marcadas já estão nesta parte.');
    const tam = S.catalogo.tamanho_deck || 12;
    const avisos = [];
    const origens = [...new Set(mov.map((c) => c.titulo))];
    origens.forEach((o) => {
      const fica = j.cartas.filter((c) => c.ativa && c.titulo === o && !sel.has(c.id));
      if (fica.length && fica.length < tam) avisos.push(`${o} fica com ${fica.length} carta(s): sai da História e do deck temático até ter ${tam}.`);
      if (fica.length && !fica.some((c) => c.mestra)) avisos.push(`${o} fica sem Mestre.`);
    });
    const dest = j.cartas.filter((c) => c.ativa && (c.titulo === destino || (sel.has(c.id) && c.titulo !== destino)));
    if (dest.length < tam) avisos.push(`${destino} fica com ${dest.length} carta(s): ainda faltam ${tam - dest.length} para a História e o deck temático.`);
    if (!dest.some((c) => c.mestra)) avisos.push(`${destino} ainda não tem Mestre.`);
    if (avisos.length && btMover.dataset.certeza !== destino) {
      $('#cl-aviso').innerHTML = `⚠️ ${avisos.map(esc).join('<br>⚠️ ')}<br>Clique de novo em "Mover" para confirmar.`;
      btMover.dataset.certeza = destino;
      btMover.textContent = 'Mover mesmo assim';
      return;
    }
    aplicar({ parte: destino }, `Movidas para ${destino}`);
  };
  $('#cl-parte').onchange = () => { btMover.dataset.certeza = ''; btMover.textContent = 'Mover para esta parte'; $('#cl-aviso').innerHTML = ''; };
  el.onclick = async (e) => {
    const cb = e.target.closest('[data-sel]');
    if (cb) { cb.checked ? sel.add(cb.dataset.sel) : sel.delete(cb.dataset.sel); cb.closest('tr').classList.toggle('cl-sel', cb.checked); $('#cl-parte').onchange(); desenharLote(); return; }
    if (e.target.id === 'cl-todas') { lista().slice(0, 300).forEach((c) => (e.target.checked ? sel.add(c.id) : sel.delete(c.id))); desenhar(); return; }
    const b = e.target.closest('button');
    if (!b) return;
    const c = j.cartas.find((x) => x.id === (b.dataset.ver || b.dataset.editar || b.dataset.ativar || b.dataset.capita));
    if (b.dataset.ver && c) ampliarCarta(c, S.atributos);
    if (b.dataset.editar && c) formCarta(c);
    if (b.dataset.capita && c) {
      try { await api('admin', 'definir_capita', { id: c.id, capita: !c.mestra }); c.mestra = !c.mestra; aviso(c.mestra ? `${c.nome} agora é a carta Mestre de ${c.titulo}.` : 'Carta Mestre tirada.', 'ok'); desenhar(); await recarregarCatalogo(); } catch (err) { aviso(err.message); }
    }
    if (b.dataset.ativar && c) {
      try {
        if (c.ativa && !b.dataset.certeza) { // antes de tirar do jogo: mostra quem usa e pede o 2º clique
          const u = await api('admin', 'uso_carta', { _get: { id: c.id } });
          if (u.donos || u.decks || u.anuncios || u.trocas) {
            certeza(b, '⚠️ Desativar mesmo?');
            aviso(`${u.donos} jogador(es) têm esta carta e ${u.decks} deck(s) usam. Os decks trocam por outra carta da coleção, ${u.anuncios} anúncio(s) e ${u.trocas} troca(s) são cancelados e todos recebem um aviso. Clique de novo para desativar.`, 'ok');
            return;
          }
        }
        const r = await api('admin', 'ativar_carta', { id: c.id, ativa: !c.ativa }); c.ativa = !c.ativa; desenhar(); await recarregarCatalogo();
        if (r.retirada && r.retirada.avisados) aviso(`Carta desativada: ${r.retirada.decks} deck(s) trocaram a carta${r.retirada.sem_troca ? `, ${r.retirada.sem_troca} ficaram com vaga` : ''}, ${r.retirada.anuncios} anúncio(s) e ${r.retirada.trocas} troca(s) cancelados, ${r.retirada.avisados} jogador(es) avisados.`, 'ok');
      } catch (err) { aviso(err.message); }
    }
  };
  desenharFiltros();
  desenhar();
}

function formCarta(c, pre = {}, depois = admCartas) {
  const v = c || { ...{ nome: '', versao: '', titulo: '', raridade: 'rara', grupo: 'D', elemento: 'fogo', mestra: false, descricao: '',
    valores: Object.fromEntries(S.atributos.map((a) => [a.id, 60])), habilidade: { nome: '', efeito: 'bonus', valor: 5, custo: 3 }, imagem: '' }, ...pre };
  const div = document.createElement('div');
  div.id = 'ampliada';
  div.innerHTML = `<div class="amp-caixa form-carta form-larga"><div id="fc-previa"></div>
    <form class="amp-info" id="fc">
      <h2>${c ? 'Editar carta' : 'Nova carta'}${c ? ` <small>${esc(c.codigo)} · ${esc(c.id)}</small>` : ''}</h2>
      <div class="campos c4">
        <label>Nome<input name="nome" value="${esc(v.nome)}" required maxlength="60"></label>
        <label>Versão (opcional)<input name="versao" value="${esc(v.versao || '')}" maxlength="60" placeholder="ex.: Super Saiyajin 4"></label>
        <label>Anime / parte<input name="titulo" list="dl-animes" value="${esc(v.titulo)}" required maxlength="80"></label>
        <label>Arco (etiqueta, opcional)<input name="arco" list="dl-arcos" value="${esc(v.arco || '')}" maxlength="80" placeholder="ex.: Dressrosa"></label>
        <label>Grupos (separe por vírgula)<input name="tags" value="${esc((v.tags || []).join(', '))}" maxlength="250" placeholder="ex.: Akatsuki, Vila da Folha"></label>
        ${c ? '<span></span>' : campoCarta('personagem', 'É versão de qual carta? (opcional)')}
        <label>Raridade<select name="raridade">${Object.keys(RARIDADE_NOME).map((r) => `<option value="${r}" ${v.raridade === r ? 'selected' : ''}>${RARIDADE_NOME[r]}</option>`).join('')}</select></label>
        <label>Grupo (A = mais fortes)<select name="grupo">${'ABCDEFGH'.split('').map((g) => `<option ${v.grupo === g ? 'selected' : ''}>${g}</option>`).join('')}</select></label>
        <label>Elemento<select name="elemento">${DADOS.lista_elementos.map((e) => `<option value="${e.id}" ${v.elemento === e.id ? 'selected' : ''}>${e.icone} ${esc(e.nome)}</option>`).join('')}</select></label>
        <label class="check"><input type="checkbox" name="mestra" ${v.mestra ? 'checked' : ''}> Carta Mestre (1 por anime)</label>
        <label class="check" title="Não sai em pacotes, no computador, na História nem nos álbuns: só como prêmio de evento (chefe, loja do evento, missão ou prêmio final)"><input type="checkbox" name="exclusiva" ${v.exclusiva ? 'checked' : ''}> ⚔️ Exclusiva de evento</label>
      </div>
      <h3>Atributos (1 a 100)</h3>
      <div class="campos c6">${S.atributos.map((a) => `<label>${esc(a.id === 'espirito' ? 'Energia (Chakra, Ki...)' : a.nome)}<input type="number" min="1" max="100" name="v_${a.id}" value="${v.valores[a.id]}" required></label>`).join('')}</div>
      <h3>Golpe</h3>
      <div class="campos c4">
        <label>Nome do golpe<input name="h_nome" value="${esc(v.habilidade?.nome || '')}" required maxlength="40"></label>
        <label>Efeito<select name="h_efeito">${Object.values(DADOS.efeitos).map((h) => `<option value="${h.id}" ${v.habilidade?.efeito === h.id ? 'selected' : ''}>${esc(h.nome)}</option>`).join('')}</select></label>
        <label>Bônus % (só Golpe, até ${DADOS.golpe_max || 10})<input type="number" name="h_valor" min="1" max="${DADOS.golpe_max || 10}" value="${v.habilidade?.valor || 5}"></label>
        <label>Custo de energia<input type="number" name="h_custo" min="1" max="5" value="${v.habilidade?.custo || 1}"></label>
      </div>
      <h3>Texto e imagem</h3>
      <div class="campos c2">
        <label>Descrição<input name="descricao" value="${esc(v.descricao || '')}" maxlength="255"></label>
        <label>Imagem (endereço https://, opcional)<input name="imagem" value="${esc(v.imagem && v.imagem.startsWith('http') ? v.imagem : '')}" placeholder="https://..."></label>
      </div>
      <div class="filtros fc-botoes"><button class="principal">${c ? 'Salvar' : 'Criar carta'}</button><button type="button" id="fc-cancelar">Cancelar</button>
      ${c && !c.criada_admin ? '<span class="sub">Esta carta vem do arquivo de cartas: se rodar o instalar.php de novo, ela volta ao original.</span>' : ''}</div>
    </form></div>`;
  document.body.appendChild(div);
  const f = $('#fc');
  ligarCamposCarta(f);
  const montar = () => {
    const o = form2obj(f);
    return {
      id: c ? c.id : undefined, nome: o.nome, versao: o.versao, titulo: o.titulo, arco: o.arco, tags: o.tags || '', personagem: o.personagem, raridade: o.raridade, grupo: o.grupo,
      elemento: o.elemento, mestra: !!o.mestra && !o.exclusiva, exclusiva: !!o.exclusiva, descricao: o.descricao, imagem: o.imagem,
      valores: Object.fromEntries(S.atributos.map((a) => [a.id, +o['v_' + a.id]])),
      habilidade: { nome: o.h_nome, efeito: o.h_efeito, valor: +o.h_valor, custo: +o.h_custo },
    };
  };
  const previa = () => {
    const k = montar();
    const h = { ...k.habilidade, descricao: k.habilidade.efeito === 'bonus' ? `+${k.habilidade.valor}% no atributo escolhido.` : (DADOS.efeitos[k.habilidade.efeito] || {}).descricao };
    const vis = (S.catalogo.cartas.find((x) => x.titulo === k.titulo) || {}).visual || { cor1: '#7c3aed', cor2: '#f59e0b', emblema: '⭐' };
    $('#fc-previa').innerHTML = cartaHTML({ ...k, codigo: c ? c.codigo : '?' + k.grupo, habilidade: h, imagem: k.imagem || (c && c.imagem), visual: vis, nome: k.nome || 'Nome' }, { atributos: S.atributos, grande: true });
  };
  f.oninput = previa;
  previa();
  $('#fc-cancelar').onclick = () => div.remove();
  f.onsubmit = async (e) => {
    e.preventDefault();
    try {
      const r = await api('admin', c ? 'editar_carta' : 'criar_carta', montar());
      aviso(c ? 'Carta salva.' : `Carta criada: ${r.codigo}.`, 'ok');
      div.remove();
      await recarregarCatalogo();
      depois();
    } catch (err) { aviso(err.message); }
  };
}

// Enviar cartas e moedas
async function admEnviar() {
  const j = await api('admin', 'jogadores_nomes', { _get: {} });
  $('#adm').innerHTML = `<form class="painel form-adm" id="f-enviar">
    <h3>Enviar cartas e/ou moedas</h3>
    <label>Para (nomes separados por vírgula)<input name="para" list="dl-jog" placeholder="ex.: protego, amigo"></label>
    <label class="check"><input type="checkbox" name="todos"> Enviar para todos os ${j.jogadores.length} jogadores</label>
    <div class="campos">
      ${campoCarta('carta', 'Carta')}
      <label>Quantidade<input type="number" name="quantidade" min="1" max="99" value="1"></label>
      <label>Moedas (pode ser negativo)<input type="number" name="moedas" value="0"></label>
    </div>
    <label>Mensagem<input name="mensagem" maxlength="255" placeholder="Presente do administrador"></label>
    <div id="env-previa" class="grade"></div>
    <button class="principal">Enviar</button>
    <datalist id="dl-jog">${j.jogadores.map((u) => `<option value="${esc(u.nome)}">`).join('')}</datalist></form>`;
  const f = $('#f-enviar');
  ligarCamposCarta(f);
  f.oninput = () => { const id = f.carta.value.trim(); $('#env-previa').innerHTML = S.cartas[id] ? cartaHTML(S.cartas[id], { atributos: S.atributos, pequena: true }) : ''; };
  f.onsubmit = async (e) => {
    e.preventDefault();
    const o = form2obj(f);
    try {
      const r = await api('admin', 'enviar', { ...o, todos: !!o.todos, quantidade: +o.quantidade, moedas: +o.moedas });
      aviso(`Enviado para ${r.enviados} jogador(es). Eles verão o aviso ao abrir o início.`, 'ok');
    } catch (err) { aviso(err.message); }
  };
}

// Eventos
async function admEventos() {
  const j = await api('admin', 'eventos', { _get: {} });
  const agora = new Date(Date.now() - new Date().getTimezoneOffset() * 60000);
  const semana = new Date(agora.getTime() + 7 * 864e5);
  $('#adm').innerHTML = `<form class="painel form-adm" id="f-ev"><h3>Novo evento</h3><input type="hidden" name="id">
    <div class="campos">
      <label>Nome<input name="nome" required maxlength="80" placeholder="ex.: Fim de semana dourado"></label>
      <label>Tipo<select name="tipo"><option value="moedas">Moedas extras nas partidas (%)</option><option value="desconto">Desconto nos pacotes (%)</option></select></label>
      <label>Valor %<input type="number" name="valor" min="1" max="500" value="50" required></label>
      <label>Início<input type="datetime-local" name="inicio" value="${agora.toISOString().slice(0, 16)}" required></label>
      <label>Fim<input type="datetime-local" name="fim" value="${semana.toISOString().slice(0, 16)}" required></label>
    </div>
    <label>Descrição<input name="descricao" maxlength="255"></label>
    <button class="principal">Salvar evento</button> <button type="button" id="ev-limpar">Limpar</button></form>
    <table class="ranking adm-tab"><tr><th>Evento</th><th>Efeito</th><th>Período</th><th></th></tr>
    ${j.eventos.map((e) => `<tr><td><b>${esc(e.nome)}</b> ${e.ativo ? '<small class="tag ok">ativo</small>' : ''}<br><small>${esc(e.descricao)}</small></td>
      <td>${e.tipo === 'moedas' ? `+${e.valor}% moedas` : `${e.valor}% desconto`}</td><td>${dataBR(e.inicio)} → ${dataBR(e.fim)}</td>
      <td><button data-ed="${e.id}">Editar</button> <button data-del="${e.id}">Apagar</button></td></tr>`).join('') || '<tr><td colspan="4">Nenhum evento.</td></tr>'}</table>`;
  const f = $('#f-ev');
  $('#ev-limpar').onclick = () => { f.reset(); f.id.value = ''; };
  f.onsubmit = async (e) => { e.preventDefault(); try { await api('admin', 'salvar_evento', form2obj(f)); aviso('Evento salvo.', 'ok'); admEventos(); } catch (err) { aviso(err.message); } };
  $('#adm').querySelectorAll('[data-ed]').forEach((b) => (b.onclick = () => {
    const e = j.eventos.find((x) => x.id === +b.dataset.ed);
    Object.entries({ id: e.id, nome: e.nome, tipo: e.tipo, valor: e.valor, inicio: paraInput(e.inicio), fim: paraInput(e.fim), descricao: e.descricao }).forEach(([k, v]) => (f[k].value = v));
    f.scrollIntoView({ behavior: 'smooth' });
  }));
  $('#adm').querySelectorAll('[data-del]').forEach((b) => (b.onclick = async () => { if (!certeza(b)) return; try { await api('admin', 'apagar_evento', { id: +b.dataset.del }); admEventos(); } catch (err) { aviso(err.message); } }));
}

// Missões
async function admMissoes() {
  const j = await api('admin', 'missoes', { _get: {} });
  $('#adm').innerHTML = `<form class="painel form-adm" id="f-mi"><h3>Nova missão</h3><input type="hidden" name="id">
    <div class="campos">
      <label>Título<input name="titulo" required maxlength="80" placeholder="ex.: Vença 5 partidas"></label>
      <label>Objetivo<select name="objetivo">${Object.entries(j.objetivos).map(([k, n]) => `<option value="${k}">${esc(n)}</option>`).join('')}</select></label>
      <label>Quantidade<input type="number" name="meta" min="1" value="5" required></label>
      <label>Prêmio em moedas<input type="number" name="premio_moedas" min="0" value="200"></label>
      ${campoCarta('premio_carta', 'Prêmio em carta (opcional)')}
      <label>Início (vazio = agora)<input type="datetime-local" name="inicio"></label>
      <label>Fim (vazio = sem prazo)<input type="datetime-local" name="fim"></label>
      <label class="check"><input type="checkbox" name="ativa" checked> Ativa</label>
    </div>
    <label>Descrição<input name="descricao" maxlength="255"></label>
    <button class="principal">Salvar missão</button> <button type="button" id="mi-limpar">Limpar</button></form>
    <table class="ranking adm-tab"><tr><th>Missão</th><th>Objetivo</th><th>Prêmio</th><th>Prazo</th><th>Completas</th><th></th></tr>
    ${j.missoes.map((m) => `<tr class="${m.ativa ? '' : 'off'}"><td><b>${esc(m.titulo)}</b><br><small>${esc(m.descricao)}</small></td><td>${esc(m.objetivo_nome)}: ${m.meta}</td>
      <td>${m.premio_moedas} moedas${m.premio_carta ? ' + ' + esc(nomeCarta(m.premio_carta)) : ''}</td><td>${m.fim ? 'até ' + dataBR(m.fim) : 'sem prazo'}</td>
      <td>${m.completas} (${m.resgatadas} resgataram)</td><td><button data-ed="${m.id}">Editar</button> <button data-del="${m.id}">Apagar</button></td></tr>`).join('') || '<tr><td colspan="6">Nenhuma missão.</td></tr>'}</table>`;
  const f = $('#f-mi');
  ligarCamposCarta(f);
  $('#mi-limpar').onclick = () => { f.reset(); f.id.value = ''; f.premio_carta.value = ''; atualizarCamposCarta(f); };
  f.onsubmit = async (e) => { e.preventDefault(); const o = form2obj(f); try { await api('admin', 'salvar_missao', { ...o, ativa: !!o.ativa }); aviso('Missão salva.', 'ok'); admMissoes(); } catch (err) { aviso(err.message); } };
  $('#adm').querySelectorAll('[data-ed]').forEach((b) => (b.onclick = () => {
    const m = j.missoes.find((x) => x.id === +b.dataset.ed);
    Object.entries({ id: m.id, titulo: m.titulo, objetivo: m.objetivo, meta: m.meta, premio_moedas: m.premio_moedas, premio_carta: m.premio_carta || '',
      inicio: paraInput(m.inicio), fim: paraInput(m.fim), descricao: m.descricao }).forEach(([k, v]) => (f[k].value = v));
    f.ativa.checked = m.ativa;
    atualizarCamposCarta(f);
    f.scrollIntoView({ behavior: 'smooth' });
  }));
  $('#adm').querySelectorAll('[data-del]').forEach((b) => (b.onclick = async () => { if (!certeza(b)) return; try { await api('admin', 'apagar_missao', { id: +b.dataset.del }); admMissoes(); } catch (err) { aviso(err.message); } }));
}

// Campeonatos
async function admCampeonatos() {
  const j = await api('admin', 'campeonatos', { _get: {} });
  const agora = new Date(Date.now() - new Date().getTimezoneOffset() * 60000);
  const fim = new Date(agora.getTime() + 14 * 864e5);
  $('#adm').innerHTML = `<form class="painel form-adm" id="f-ca"><h3>Novo campeonato</h3><input type="hidden" name="id">
    <p class="sub">Pontos corridos: partidas online ou em sala entre dois inscritos, dentro do período, valem 3 pontos a vitória e 1 o empate. Ao encerrar, os prêmios vão para os primeiros colocados.</p>
    <div class="campos">
      <label>Nome<input name="nome" required maxlength="80" placeholder="ex.: Copa de Dezembro"></label>
      <label>Início<input type="datetime-local" name="inicio" value="${agora.toISOString().slice(0, 16)}" required></label>
      <label>Fim<input type="datetime-local" name="fim" value="${fim.toISOString().slice(0, 16)}" required></label>
    </div>
    <label>Descrição<input name="descricao" maxlength="255"></label>
    <h3>Prêmios por colocação</h3>
    <div class="campos">${[1, 2, 3].map((i) => `<label>${i}º lugar: moedas<input type="number" name="pm${i}" min="0" value="${[1000, 500, 250][i - 1]}"></label>
      ${campoCarta('pc' + i, i + 'º lugar: carta')}`).join('')}</div>
    <button class="principal">Salvar campeonato</button></form>
    ${j.campeonatos.map((c) => `<div class="painel camp"><h3>${esc(c.nome)} <small class="tag">${c.status}</small></h3>
      <p class="sub">${dataBR(c.inicio)} até ${dataBR(c.fim)} · ${c.tabela.length} inscritos${c.premios.length ? ' · Prêmios: ' + premiosCamp(c) : ''}</p>
      ${tabelaCamp(c)}
      ${c.status === 'aberto' ? `<button data-ed="${c.id}">Editar</button> <button class="principal" data-enc="${c.id}">Encerrar e pagar prêmios</button>` : ''} <button data-del="${c.id}">Apagar</button></div>`).join('')}`;
  const f = $('#f-ca');
  ligarCamposCarta(f);
  f.onsubmit = async (e) => {
    e.preventDefault();
    const o = form2obj(f);
    const premios = [1, 2, 3].map((i) => ({ moedas: +o['pm' + i] || 0, carta: o['pc' + i] || '' })).filter((p) => p.moedas || p.carta);
    try { await api('admin', 'salvar_campeonato', { id: o.id, nome: o.nome, descricao: o.descricao, inicio: o.inicio, fim: o.fim, premios }); aviso('Campeonato salvo.', 'ok'); admCampeonatos(); } catch (err) { aviso(err.message); }
  };
  $('#adm').querySelectorAll('[data-ed]').forEach((b) => (b.onclick = () => {
    const c = j.campeonatos.find((x) => x.id === +b.dataset.ed);
    Object.entries({ id: c.id, nome: c.nome, descricao: c.descricao, inicio: paraInput(c.inicio), fim: paraInput(c.fim) }).forEach(([k, v]) => (f[k].value = v));
    [1, 2, 3].forEach((i) => { f['pm' + i].value = c.premios[i - 1]?.moedas || 0; f['pc' + i].value = c.premios[i - 1]?.carta || ''; });
    atualizarCamposCarta(f);
    f.scrollIntoView({ behavior: 'smooth' });
  }));
  $('#adm').querySelectorAll('[data-enc]').forEach((b) => (b.onclick = async () => {
    if (!certeza(b, 'Encerrar e premiar? Clique de novo')) return;
    try { const r = await api('admin', 'encerrar_campeonato', { id: +b.dataset.enc }); aviso(`Encerrado. Premiados: ${r.premiados.map((p) => p.posicao + 'º ' + p.nome).join(', ') || 'ninguém'}.`, 'ok'); admCampeonatos(); } catch (err) { aviso(err.message); }
  }));
  $('#adm').querySelectorAll('[data-del]').forEach((b) => (b.onclick = async () => { if (!certeza(b)) return; try { await api('admin', 'apagar_campeonato', { id: +b.dataset.del }); admCampeonatos(); } catch (err) { aviso(err.message); } }));
}

// Jogadores
// admJogadores: public/js/jogadores.js

// ---------- Passe premium: compras pelo Mercado Pago e liberação à mão ----------
const COMPRA_STATUS = { pendente: '⏳ Esperando pagamento', aprovado: '✅ Pago', estornado: '↩️ Estornado (devolvido)', recusado: '❌ Recusado', expirado: '⌛ Expirou', liberado: '🎁 Liberado pelo admin', retirado: '↩️ Retirado pelo admin' };
async function admCompras() {
  const j = await api('admin', 'compras', { _get: {} });
  const real = (v) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
  const pagos = j.compras.filter((c) => c.status === 'aprovado');
  $('#adm').innerHTML = `<div class="est-totais">${esc(j.temporada)} · tema <b>${esc(j.tema)}</b> · <b>${j.premium}</b> jogador(es) com premium ·
      ${pagos.length} pagamento(s), ${real(pagos.reduce((a, c) => a + c.valor, 0))} no total · preço atual ${real(j.preco)}</div>
    <div class="painel adm-pg ${j.configurado ? 'ok' : ''}">${j.configurado
      ? '<b>✅ Mercado Pago ligado.</b> O jogador paga com Pix ou cartão na página do Mercado Pago e o jogo libera sozinho quando o pagamento é aprovado.'
      : `<b>⚠️ Mercado Pago ainda não ligado.</b> Os jogadores veem o botão, mas o pagamento não abre. Para ligar, crie as credenciais na sua conta do Mercado Pago
        (Suas integrações → Criar aplicação → Credenciais de produção) e coloque o <i>Access Token</i> no arquivo <code>config.local.php</code>:
        <code>'pagamento' => ['access_token' => 'APP_USR-...', 'preco_passe' => 9.90]</code>. Enquanto isso, libere à mão aqui embaixo.`}</div>
    <form id="adm-lib" class="painel linha adm-lib"><b>Liberar Passe premium à mão</b>
      <input name="nome" list="dl-jog-pg" placeholder="Nome do jogador" required><input name="obs" placeholder="Observação (ex.: pagou por Pix direto)" maxlength="200">
      <button class="principal" name="dar" value="1">👑 Dar premium</button><button name="dar" value="0">Tirar</button></form>
    <datalist id="dl-jog-pg"></datalist>
    <h3>Histórico <button id="adm-estornos" title="Pergunta ao Mercado Pago se algum pagamento aprovado foi devolvido (reembolso ou contestação)">↩️ Conferir estornos</button></h3>
    <table class="ranking adm-tab"><tr><th>Quando</th><th>Jogador</th><th>Valor</th><th>Situação</th><th>Detalhe</th><th></th></tr>
    ${j.compras.map((c) => `<tr><td>${new Date(c.criado * 1000).toLocaleString('pt-BR')}</td><td><b>${esc(c.jogador)}</b><br><small>${String(c.produto).startsWith('moedas-') ? '🪙 Pacote de moedas' : '👑 Passe premium'}</small></td><td>${c.valor ? real(c.valor) : '-'}</td>
      <td>${COMPRA_STATUS[c.status] || esc(c.status)}</td><td><small>${c.pagamento ? `Pagamento MP ${esc(c.pagamento)}` : ''}${c.admin ? `por ${esc(c.admin)}` : ''}${c.obs ? ` · ${esc(c.obs)}` : ''}</small></td>
      <td>${c.status === 'pendente' ? `<button data-pg-ver="${c.id}">Conferir</button>` : ''}</td></tr>`).join('') || '<tr><td colspan="6" class="sub">Nenhuma compra ainda.</td></tr>'}</table>
    <h3>🛡️ Proteção contra trapaça</h3>
    <p class="sub">Tentativas barradas: negociação entre contas da mesma conexão e partidas demais contra o mesmo rival no dia.</p>
    <table class="ranking adm-tab"><tr><th>Quando</th><th>O quê</th><th>Conta</th><th>Outra conta</th><th>Detalhe</th></tr>
    ${(j.suspeitas || []).map((x) => `<tr><td>${new Date(x.criado * 1000).toLocaleString('pt-BR')}</td><td>${{ negociacao: '🤝 Mercado/troca', mesmo_rival: '⚔️ Mesmo rival', estorno: '↩️ Estorno' }[x.tipo] || esc(x.tipo)}</td>
      <td>${esc(x.conta || '-')}</td><td>${esc(x.outra || '-')}</td><td><small>${esc(x.obs)}</small></td></tr>`).join('') || '<tr><td colspan="5" class="sub">Nada suspeito até agora.</td></tr>'}</table>`;
  api('admin', 'jogadores_nomes', { _get: {} }).then((r) => { $('#dl-jog-pg').innerHTML = r.jogadores.map((u) => `<option value="${esc(u.nome)}">`).join(''); }).catch(() => {});
  const f = $('#adm-lib');
  f.onsubmit = async (e) => {
    e.preventDefault();
    const dar = e.submitter ? e.submitter.value === '1' : true;
    try {
      const r = await api('admin', 'liberar_premium', { nome: f.nome.value, obs: f.obs.value, dar });
      aviso(`${r.jogador}: premium ${r.premium ? 'liberado' : 'retirado'}.`, 'ok');
      admCompras();
    } catch (err) { aviso(err.message); }
  };
  $('#adm-estornos').onclick = async () => {
    try {
      const r = await api('admin', 'conferir_estornos', {});
      aviso(r.estornos.length ? `${r.estornos.length} estorno(s): moedas ou premium retirados.` : 'Nenhum pagamento estornado.', 'ok');
      admCompras();
    } catch (err) { aviso(err.message); }
  };
  $('#adm').querySelectorAll('[data-pg-ver]').forEach((b) => (b.onclick = async () => {
    try { const r = await api('admin', 'verificar_compra', { id: +b.dataset.pgVer }); aviso('Situação: ' + (COMPRA_STATUS[r.status] || r.status), 'ok'); admCompras(); } catch (err) { aviso(err.message); }
  }));
}

// ---------- Estatísticas de balanceamento ----------
const EST = { modo: 'valendo', dias: 30, todos: false, sub: 'alertas', min: 10, busca: '', ord: {}, alerta: 'todos' };
const EST_SUBS = { alertas: '🚨 Alertas', simulador: '🧪 Simulador', cartas: '🃏 Cartas', animes: '🎌 Animes', atributos: '🎯 Atributos e raridades', capitas: '👑 Mestres', decks: '🗂️ Decks', golpes: '💥 Golpes', ajustes: '📝 Ajustes', atualizacoes: '📅 Atualizações' };
const EFEITO_NOME = { bonus: 'Bônus no atributo', espiar: 'Espiar', trocar: 'Trocar carta', foco: 'Foco', escudo: 'Escudo', furia: 'Fúria', dobro: 'Dobro' };
async function admEstatisticas() {
  const caixa = $('#adm');
  caixa.innerHTML = '<p class="sub">Carregando estatísticas…</p>';
  const j = await api('admin', 'estatisticas', { _get: { modo: EST.modo, dias: EST.dias, todos: EST.todos ? 1 : '' } });
  EST.dados = j;
  const modos = { valendo: 'Tudo que vale (sem Treino e Tutorial)', todos: 'Todos os modos', ...j.modos };
  const porModo = j.totais.por_modo.map((m) => `${esc(j.modos[m.modo] || m.modo)} ${m.n}`).join(' · ');
  caixa.innerHTML = `<div class="est-filtros">
      <label>Modo <select id="est-modo">${Object.entries(modos).map(([k, n]) => `<option value="${k}" ${k === EST.modo ? 'selected' : ''}>${esc(n)}</option>`).join('')}</select></label>
      <label>Período <select id="est-dias">${[[1, 'Último dia'], [7, '7 dias'], [30, '30 dias'], [90, '90 dias'], [0, 'Desde o começo']].map(([d, n]) => `<option value="${d}" ${d === EST.dias ? 'selected' : ''}>${n}</option>`).join('')}</select></label>
      <label>Mínimo de jogos <input id="est-min" type="number" min="1" value="${EST.min}" style="width:70px"></label>
      <label class="est-chk"><input type="checkbox" id="est-todos" ${EST.todos ? 'checked' : ''}> Contar também o lado do computador</label>
    </div>
    <div class="est-totais"><b>${j.totais.partidas}</b> partidas · <b>${j.totais.rodadas}</b> rodadas${porModo ? ` <small>(${porModo})</small>` : ''}
      ${j.totais.vit_sem_golpe !== null ? ` · rodadas sem golpe vencidas: <b>${j.totais.vit_sem_golpe}%</b>` : ''}</div>
    <p class="sub est-ajuda">Taxas perto de 50% = equilibrado. <span class="est-alta">Vermelho</span>: acima de 60% (forte demais?) · <span class="est-baixa">Azul</span>: abaixo de 40% (fraco?). Só pinta quando tem pelo menos o mínimo de jogos.
      As rodadas contam a partir de hoje; partidas antigas entram só com o deck e o resultado.</p>
    <div class="filtros est-subs">${Object.entries(EST_SUBS).map(([k, n]) => `<button data-est-sub="${k}" class="${k === EST.sub ? 'ativa' : ''}">${n}</button>`).join('')}</div>
    <div id="est-corpo"></div>`;
  $('#est-modo').onchange = (ev) => { EST.modo = ev.target.value; admEstatisticas(); };
  $('#est-dias').onchange = (ev) => { EST.dias = +ev.target.value; admEstatisticas(); };
  $('#est-todos').onchange = (ev) => { EST.todos = ev.target.checked; admEstatisticas(); };
  $('#est-min').onchange = (ev) => { EST.min = Math.max(1, +ev.target.value || 1); estCorpo(); };
  caixa.querySelectorAll('[data-est-sub]').forEach((b) => (b.onclick = () => {
    EST.sub = b.dataset.estSub;
    caixa.querySelectorAll('[data-est-sub]').forEach((x) => x.classList.toggle('ativa', x === b));
    estCorpo();
  }));
  estCorpo();
}
// pinta a taxa: vermelha se alta, azul se baixa (com amostra suficiente)
function estTaxa(t, n) {
  if (t === null || t === undefined) return '<span class="sub">–</span>';
  const cls = n >= EST.min ? (t > 60 ? 'est-alta' : t < 40 ? 'est-baixa' : '') : 'est-pouco';
  return `<span class="est-taxa ${cls}"><i style="width:${Math.max(2, t)}%"></i><b>${t}%</b></span>`;
}
function estCartaCel(id) {
  const c = S.cartas[id];
  return `<span class="est-carta" data-det-carta="${esc(id)}" title="Ver o cruzamento desta carta">${miniCarta(c)}<span><b>${esc(c ? c.nome : id)}</b>${c && c.versao ? ` <small>${esc(c.versao)}</small>` : ''}<br>
    <small>${c ? `${esc(c.titulo)} · ${RARIDADE_NOME[c.raridade]}${c.mestra ? ' · 👑 Mestre' : ''}` : ''}</small></span></span>`;
}
// tabela ordenável: cols = [[chave, título, render(l), numérico?]]
function estTabela(nome, linhas, cols, padrao) {
  const o = EST.ord[nome] || padrao;
  const val = (l, k) => (l[k] === null || l[k] === undefined ? -1 : l[k]);
  const ord = [...linhas].sort((a, b) => {
    const x = val(a, o.k), y = val(b, o.k);
    return (typeof x === 'string' ? x.localeCompare(y) : x - y) * (o.d ? -1 : 1);
  }).slice(0, 300);
  return `<table class="adm-tab est-tab" data-est-tab="${nome}"><thead><tr>${cols.map(([k, t]) => `<th data-k="${k}" class="${o.k === k ? 'ord' : ''}">${t}${o.k === k ? (o.d ? ' ▾' : ' ▴') : ''}</th>`).join('')}</tr></thead>
    <tbody>${ord.map((l) => `<tr>${cols.map(([, , r]) => `<td>${r(l)}</td>`).join('')}</tr>`).join('') || `<tr><td colspan="${cols.length}" class="sub">Ainda sem dados neste filtro.</td></tr>`}</tbody>
    ${linhas.length > 300 ? `<caption class="sub">Mostrando 300 de ${linhas.length}</caption>` : ''}</table>`;
}
function estCorpo() {
  const j = EST.dados, c = $('#est-corpo');
  if (!j || !c) return;
  const atrNome = (id) => nomeAtributo(id);
  let h = '';
  if (EST.sub === 'cartas') {
    const q = EST.busca.toLowerCase();
    const linhas = j.cartas.filter((l) => !q || `${(S.cartas[l.id] || {}).nome} ${(S.cartas[l.id] || {}).titulo}`.toLowerCase().includes(q))
      .map((l) => {
        const b = estBaseRar(j.cartas)[estGrupoRar(l.id)];
        return { ...l, nome: (S.cartas[l.id] || {}).nome || l.id, dif_rar: l.vit_rodada === null || b === undefined || b === null ? null : Math.round((l.vit_rodada - b) * 10) / 10 };
      });
    h = `<p><input id="est-busca" placeholder="Buscar carta ou anime…" value="${esc(EST.busca)}"></p>
      <p class="sub">Vitória na rodada = quantas rodadas a carta ganhou quando foi jogada. Comparado à raridade = vitória da carta menos a média das cartas da mesma raridade (uma Comum não precisa vencer 50%; a carta Mestre é comparada com as outras Mestres). Vitória com ela no deck = partidas vencidas por quem levou a carta.</p>` +
      estTabela('cartas', linhas, [
        ['nome', 'Carta', (l) => estCartaCel(l.id)],
        ['jogadas', 'Rodadas jogadas', (l) => l.jogadas],
        ['vit_rodada', 'Vitória na rodada', (l) => estTaxa(l.vit_rodada, l.jogadas)],
        ['dif_rar', 'Comparado à raridade', (l) => estDif(l.dif_rar, l.jogadas)],
        ['partidas', 'Partidas no deck', (l) => l.partidas],
        ['vit_partida', 'Vitória com ela no deck', (l) => estTaxa(l.vit_partida, l.partidas)],
      ], { k: 'jogadas', d: true });
  } else if (EST.sub === 'animes') {
    h = `<p class="sub">Rodadas = cartas do anime jogadas. Deck do anime = partidas em que ele era o anime com mais cartas no deck (média de cartas dele no deck).</p>` +
      estTabela('animes', j.animes, [
        ['anime', 'Anime', (l) => `<b class="est-link" data-det-anime="${esc(l.anime)}" title="Ver o cruzamento deste anime">${esc(l.anime)} 🔎</b>`],
        ['jogadas', 'Rodadas', (l) => l.jogadas],
        ['vit_rodada', 'Vitória na rodada', (l) => estTaxa(l.vit_rodada, l.jogadas)],
        ['decks', 'Partidas como deck principal', (l) => `${l.decks}${l.media_cartas ? ` <small class="sub">(~${l.media_cartas} cartas)</small>` : ''}`],
        ['vit_deck', 'Vitória do deck', (l) => estTaxa(l.vit_deck, l.decks)],
      ], { k: 'jogadas', d: true });
  } else if (EST.sub === 'atributos') {
    h = `<h3>Atributo escolhido</h3><p class="sub">Quantas vezes cada atributo foi escolhido e quanto quem escolheu venceu a rodada.</p>` +
      estTabela('atributos', j.atributos, [
        ['atributo', 'Atributo', (l) => `<b>${esc(atrNome(l.atributo))}</b>`],
        ['n', 'Escolhas', (l) => l.n],
        ['taxa', 'Vitória de quem escolheu', (l) => estTaxa(l.taxa, l.n)],
        ['empates', 'Empates', (l) => (l.empates ?? 0) + '%'],
      ], { k: 'n', d: true }) +
      `<h3>Raridade</h3>` + estTabela('raridades', j.raridades, [
        ['raridade', 'Raridade', (l) => `<b>${esc(RARIDADE_NOME[l.raridade] || l.raridade)}</b>`],
        ['n', 'Rodadas', (l) => l.n],
        ['taxa', 'Vitória na rodada', (l) => estTaxa(l.taxa, l.n)],
      ], { k: 'n', d: true });
  } else if (EST.sub === 'capitas') {
    h = `<p class="sub">Partidas com a carta Mestre no deck e quanto esses decks venceram.</p>` + estTabela('capitas', j.capitas.map((l) => ({ ...l, nome: (S.cartas[l.carta] || {}).nome || l.carta })), [
      ['nome', 'Mestre', (l) => estCartaCel(l.carta)],
      ['partidas', 'Partidas', (l) => l.partidas],
      ['taxa', 'Vitória', (l) => estTaxa(l.taxa, l.partidas)],
    ], { k: 'partidas', d: true });
  } else if (EST.sub === 'decks') {
    h = `<p class="sub">Decks iguais (as mesmas 12 cartas) são somados. Clique no deck para ver as cartas.</p>` + estTabela('decks', j.decks.map((l, i) => ({ ...l, i })), [
      ['i', 'Deck', (l) => `<button class="est-deck" data-deck="${l.i}">${Object.entries(l.animes).map(([a, n]) => `${esc(a)} ×${n}`).join(' · ')}</button>`],
      ['capita', 'Mestre', (l) => (l.capita ? esc(nomeCarta(l.capita)) : '<span class="sub">sem</span>')],
      ['partidas', 'Partidas', (l) => l.partidas],
      ['taxa', 'Vitória', (l) => estTaxa(l.taxa, l.partidas)],
    ], { k: 'partidas', d: true });
  } else if (EST.sub === 'golpes') {
    h = `<h3>Por tipo de golpe</h3>` + estTabela('efeitos', j.efeitos, [
      ['efeito', 'Tipo', (l) => `<b>${esc(EFEITO_NOME[l.efeito] || l.efeito)}</b>`],
      ['usos', 'Usos', (l) => l.usos],
      ['taxa', 'Vitória na rodada com golpe', (l) => estTaxa(l.taxa, l.usos)],
    ], { k: 'usos', d: true }) +
    `<h3>Por golpe</h3><p class="sub">Efeito = vitória com o golpe menos a vitória da mesma carta sem golpe (ou a média geral, se a carta tem poucas rodadas sem golpe).</p>` +
    estTabela('golpes', j.golpes.map((l) => ({ ...l, cn: (S.cartas[l.carta] || {}).nome || l.carta })), [
      ['cn', 'Carta', (l) => estCartaCel(l.carta)],
      ['nome', 'Golpe', (l) => `<b>${esc(l.nome)}</b><br><small class="sub">${esc(EFEITO_NOME[l.efeito] || l.efeito)}${l.valor ? ` +${l.valor}%` : ''}</small>`],
      ['usos', 'Usos', (l) => l.usos],
      ['taxa', 'Vitória com golpe', (l) => estTaxa(l.taxa, l.usos)],
      ['ganho', 'Efeito', (l) => (l.ganho === null ? '–' : `<b class="${l.ganho > 15 ? 'est-alta' : l.ganho < 0 ? 'est-baixa' : ''}">${l.ganho > 0 ? '+' : ''}${l.ganho} pts</b>`)],
    ], { k: 'usos', d: true });
  }
  if (EST.sub === 'alertas') { estAlertasAba(c); return; }
  if (EST.sub === 'simulador') { estSimuladorAba(c); return; }
  if (EST.sub === 'ajustes') { estAjustesAba(c); return; }
  if (EST.sub === 'atualizacoes') { estAtualizacoesAba(c); return; }
  c.innerHTML = `<p class="sub est-dica">🔎 Clique numa carta, Mestre ou anime para cruzar: atributos, golpe, rivais e parceiras de deck.</p>` + h;
  ligarDetalhe(c);
  c.querySelectorAll('.est-tab th').forEach((th) => (th.onclick = () => {
    const nome = th.closest('table').dataset.estTab, k = th.dataset.k;
    const at = EST.ord[nome];
    EST.ord[nome] = { k, d: at && at.k === k ? !at.d : true };
    estCorpo();
  }));
  const b = $('#est-busca');
  if (b) b.oninput = () => { EST.busca = b.value; const pos = b.selectionStart; estCorpo(); const n = $('#est-busca'); n.focus(); n.setSelectionRange(pos, pos); };
  c.querySelectorAll('[data-deck]').forEach((bt) => (bt.onclick = () => {
    const d = j.decks[+bt.dataset.deck];
    document.querySelectorAll('#ampliada').forEach((x) => x.remove());
    const div = document.createElement('div');
    div.id = 'ampliada';
    div.onclick = (e) => { if (e.target === div || e.target.closest('.lb-fechar')) div.remove(); };
    document.body.appendChild(div);
    div.innerHTML = `<div class="amp-caixa lb-janela est-janela"><button class="lb-fechar" title="Fechar">✕</button><div class="lb-janela-corpo"><h3>Deck · ${d.partidas} partidas · ${d.taxa}% de vitória</h3><div class="est-deck-cartas">${d.cartas.map((id) => estCartaCel(id)).join('')}</div></div></div>`;
    ligarDetalhe(div);
  }));
}

function ligarDetalhe(raiz) {
  raiz.querySelectorAll('[data-det-carta]').forEach((el) => (el.onclick = (ev) => { ev.stopPropagation(); estDetalhe('carta', el.dataset.detCarta); }));
  raiz.querySelectorAll('[data-det-anime]').forEach((el) => (el.onclick = (ev) => { ev.stopPropagation(); estDetalhe('anime', el.dataset.detAnime); }));
}
// tabelinha do detalhe: linhas [{chave, n, taxa}], nome(l) = célula do nome
function estMini(titulo, linhas, nome, rotN = 'Rodadas', vazio = 'Sem dados ainda.') {
  return `<div class="est-bloco"><h4>${titulo}</h4>${linhas.length ? `<table class="adm-tab est-tab est-mini"><thead><tr><th></th><th>${rotN}</th><th>Vitória</th></tr></thead><tbody>
    ${linhas.map((l) => `<tr><td>${nome(l)}</td><td>${l.n}</td><td>${estTaxa(l.taxa, l.n)}</td></tr>`).join('')}</tbody></table>` : `<p class="sub">${vazio}</p>`}</div>`;
}
async function estDetalhe(tipo, id) {
  document.querySelectorAll('#ampliada').forEach((x) => x.remove());
  const div = document.createElement('div');
  div.id = 'ampliada';
  div.onclick = (e) => { if (e.target === div || e.target.closest('.lb-fechar')) div.remove(); };
  div.innerHTML = '<div class="amp-caixa lb-janela est-janela est-det"><div class="lb-janela-corpo"><p class="sub">Cruzando os dados…</p></div></div>';
  document.body.appendChild(div);
  let j;
  try { j = await api('admin', 'estatisticas_detalhe', { _get: { tipo, id, modo: EST.modo, dias: EST.dias, todos: EST.todos ? 1 : '' } }); }
  catch (e) { div.remove(); aviso(e.message); return; }
  const min = Math.min(EST.min, 3);
  const cartaMini = (cid) => { const c = S.cartas[cid]; return `<span class="est-carta est-carta-p" data-det-carta="${esc(cid)}">${miniCarta(c)}<span><b>${esc(c ? c.nome : cid)}</b>${c && c.versao ? ` <small>${esc(c.versao)}</small>` : ''}<br><small>${c ? `${esc(c.titulo)} · ${RARIDADE_NOME[c.raridade]}` : ''}</small></span></span>`; };
  const animeLink = (a) => `<b class="est-link" data-det-anime="${esc(a)}">${esc(a)}</b>`;
  const com = j.rivais.filter((l) => l.n >= min);
  const perde = [...com].sort((a, b) => a.taxa - b.taxa).slice(0, 8);
  const vence = [...com].sort((a, b) => b.taxa - a.taxa).slice(0, 8);
  const filtro = `${({ valendo: 'Tudo que vale', todos: 'Todos os modos', ...(EST.dados ? EST.dados.modos : {}) })[EST.modo] || EST.modo} · ${EST.dias ? `${EST.dias} dia(s)` : 'desde o começo'}`;
  const cab = tipo === 'carta' ? estCartaCel(id) : `<span class="est-anime-cab">${esc((S.cartas[Object.keys(S.cartas).find((k) => S.cartas[k].titulo === id)] || { visual: {} }).visual.emblema || '🎌')} <b>${esc(id)}</b></span>`;
  div.querySelector('.est-det').innerHTML = `<button class="lb-fechar" title="Fechar">✕</button><div class="lb-janela-corpo">
    <div class="est-det-cab">${cab}<small class="sub">${esc(filtro)}</small></div>
    <div class="est-chips">
      <span><small>Rodadas</small><b>${j.rodadas}</b></span><span><small>Vitória na rodada</small>${estTaxa(j.vit_rodada, j.rodadas)}</span>
      <span><small>Partidas no deck</small><b>${j.partidas}</b></span><span><small>Vitória no deck</small>${estTaxa(j.vit_partida, j.partidas)}</span>
    </div>
    <div class="est-det-grade">
      ${estMini('🎯 Atributo quando ' + (tipo === 'carta' ? 'ela escolhe' : 'o anime escolhe'), j.ataque, (l) => esc(nomeAtributo(l.atributo)), 'Vezes')}
      ${estMini('🛡️ Atributo quando o rival escolhe', j.defesa, (l) => esc(nomeAtributo(l.atributo)), 'Vezes')}
      ${estMini('💥 Golpe', j.golpe, (l) => (l.uso === 'com' ? 'Com golpe' : 'Sem golpe'), 'Rodadas')}
      ${estMini('💎 Raridade do rival', j.rival_raridade, (l) => esc(RARIDADE_NOME[l.raridade] || l.raridade))}
      ${estMini(`😵 Mais perde para <small>(${min}+ rodadas)</small>`, perde, (l) => cartaMini(l.carta), 'Rodadas', 'Poucos dados: nenhum rival enfrentado ' + min + '+ vezes.')}
      ${estMini(`😎 Mais vence de <small>(${min}+ rodadas)</small>`, vence, (l) => cartaMini(l.carta), 'Rodadas', 'Poucos dados: nenhum rival enfrentado ' + min + '+ vezes.')}
      ${estMini('⚔️ Contra qual anime', j.rival_anime.slice(0, 10), (l) => animeLink(l.anime))}
      ${tipo === 'anime' ? estMini('🃏 Cartas do anime', j.cartas.slice(0, 15), (l) => cartaMini(l.carta)) : ''}
      ${estMini('🤝 No deck junto com (cartas)', j.junto_cartas.slice(0, 10), (l) => cartaMini(l.carta), 'Partidas')}
      ${estMini('🤝 No deck junto com (animes)', j.junto_animes.slice(0, 10), (l) => animeLink(l.anime), 'Partidas')}
    </div>${tipo === 'carta' ? '<div id="aj-painel" class="aj-painel"><p class="sub">Carregando o ajuste…</p></div>' : ''}</div>`;
  ligarDetalhe(div);
  if (tipo === 'carta') ajPainel(div.querySelector('#aj-painel'), id, j);
}

// ---------- Ajustes de balanceamento (atributos e golpe) ----------
const AJ_CAMPO = (k) => (k === 'golpe_valor' ? 'Golpe: força' : k === 'golpe_custo' ? 'Golpe: custo' : nomeAtributo(k));
const ajFmt = (k, v) => (k === 'golpe_valor' ? `${v}%` : k === 'golpe_custo' ? `${v} ⚡` : v);
function ajStats(s) {
  const um = (x) => (x.taxa === null ? '<span class="sub">sem jogos</span>' : `${estTaxa(x.taxa, x.n)} <small class="sub">${x.n} rod.</small>`);
  return `<div class="aj-stat">${um(s.geral)}${s.atributo ? `<small class="sub">no atributo:</small> ${um(s.atributo)}` : ''}</div>`;
}
function ajLinhas(lista, comCarta) {
  if (!lista.length) return '<p class="sub">Nenhum ajuste ainda.</p>';
  return `<table class="adm-tab est-tab aj-hist"><thead><tr>${comCarta ? '<th>Carta</th>' : ''}<th>Mudança</th><th>Motivo</th><th>Quando</th><th>Antes do ajuste</th><th>Depois do ajuste</th><th></th></tr></thead><tbody>
    ${lista.map((a) => `<tr class="${a.desfeito ? 'aj-desfeito' : ''}">${comCarta ? `<td>${estCartaCel(a.carta)}</td>` : ''}
      <td><b>${esc(AJ_CAMPO(a.campo))}</b><br>${ajFmt(a.campo, a.antes)} → <b class="${(a.depois > a.antes) !== (a.campo === 'golpe_custo') ? 'aj-sobe' : 'aj-desce'}" title="Verde = carta mais forte · vermelho = mais fraca">${ajFmt(a.campo, a.depois)}</b></td>
      <td>${esc(a.motivo || '')}${a.desfeito ? '<br><small class="tag">desfeito</small>' : ''}</td>
      <td><small>${esc(dataBR(a.criado))}<br>${esc(a.admin || '')}</small></td>
      <td>${ajStats(a.antes_stats)}</td><td>${ajStats(a.depois_stats)}</td>
      <td>${a.desfeito ? '' : `<button data-aj-desfazer="${a.id}">Desfazer</button>`}</td></tr>`).join('')}</tbody></table>`;
}
function ajLigarDesfazer(raiz, depois) {
  raiz.querySelectorAll('[data-aj-desfazer]').forEach((b) => (b.onclick = async () => {
    try { await api('admin', 'desfazer_ajuste', { id: +b.dataset.ajDesfazer }); aviso('Ajuste desfeito.', 'ok'); depois(); } catch (e) { aviso(e.message); }
  }));
}
// atualiza a carta na memória da página depois de um ajuste
function ajAplicarLocal(id, atual) {
  const c = S.cartas[id];
  if (!c) return;
  for (const [k, v] of Object.entries(atual)) {
    if (k === 'golpe_valor' && c.habilidade) c.habilidade.valor = v;
    else if (k === 'golpe_custo' && c.habilidade) c.habilidade.custo = v;
    else if (c.valores) c.valores[k] = v;
  }
}
async function ajPainel(el, id, det) {
  if (!el) return;
  let j;
  try { j = await api('admin', 'ajustes', { _get: { carta: id, dias: 14 } }); } catch (e) { el.innerHTML = `<p class="sub">${esc(e.message)}</p>`; return; }
  const min = EST.min;
  const ata = Object.fromEntries((det.ataque || []).map((l) => [l.atributo, l]));
  const def = Object.fromEntries((det.defesa || []).map((l) => [l.atributo, l]));
  const g = Object.fromEntries((det.golpe || []).map((l) => [l.uso, l]));
  const dica = (l, rot) => `<small class="aj-dica"><span>${rot}</span>${l ? `${estTaxa(l.taxa, l.n)}<span>${l.n}×</span>` : '<span class="sub">–</span><span></span>'}</small>`;
  const campos = Object.keys(j.atual);
  const hab = (S.cartas[id] || {}).habilidade;
  const lim = (k) => (k === 'golpe_valor' || k === 'golpe_custo' ? j.limites[k] : j.limites.atributo);
  const cel = (k) => `<label class="aj-campo" data-k="${k}"><span><b>${esc(AJ_CAMPO(k))}</b></span>
      <input type="number" data-aj="${k}" min="${lim(k)[0]}" max="${lim(k)[1]}" value="${j.atual[k]}">
      ${k === 'golpe_valor' || k === 'golpe_custo' ? '' : dica(ata[k], 'escolhendo') + dica(def[k], 'rival escolhe')}</label>`;
  el.innerHTML = `<h3>⚖️ Ajustar esta carta</h3>
    <p class="sub">Mude os números e salve: vale na hora para todo mundo, ou na data de uma atualização planejada (📅). Tudo fica no histórico (dá para desfazer). Atributos de ${j.limites.atributo[0]} a ${j.limites.atributo[1]}.
      "Sugerir" mexe só onde há pelo menos ${min} jogos e no máximo 3 pontos: tira do atributo que vence bem acima da média e dá ao que vence bem abaixo.</p>
    <div class="aj-grade">${campos.filter((k) => k !== 'golpe_valor' && k !== 'golpe_custo').map(cel).join('')}</div>
    ${hab ? `<div class="aj-grade aj-golpe"><div class="aj-golpe-nome">💥 <b>${esc(hab.nome || 'Golpe')}</b><br><small class="sub">${esc(EFEITO_NOME[hab.efeito] || hab.efeito || '')}</small><br>
      ${dica(g.com, 'com golpe')}${dica(g.sem, 'sem golpe')}</div>${campos.filter((k) => k === 'golpe_valor' || k === 'golpe_custo').map(cel).join('')}</div>` : ''}
    <div class="aj-acoes"><button id="aj-sugerir">💡 Sugerir pelos números</button><button id="aj-voltar">↺ Voltar aos atuais</button>
      <input id="aj-motivo" maxlength="200" placeholder="Motivo (ex.: vence 70% com Força)">
      <label class="aj-quando">Quando vale <select id="aj-quando"><option value="">Agora (na hora, para todo mundo)</option>
        ${(j.atualizacoes ? j.atualizacoes.abertas : []).map((a) => `<option value="${a.id}">📅 ${esc(a.titulo)} · ${quandoAtu(a.vigor)}${a.status === 'rascunho' ? ' (rascunho)' : ''}</option>`).join('')}</select></label>
      <button class="principal" id="aj-salvar">Salvar ajuste</button></div>
    ${j.atualizacoes && !j.atualizacoes.abertas.length ? '<p class="sub">Para agendar com data e notas, crie uma atualização na aba 📅 Atualizações.</p>' : ''}
    ${j.atualizacoes && j.atualizacoes.planejado.length ? `<h4>📅 Já planejado para esta carta</h4><ul class="aj-planejado">${j.atualizacoes.planejado.map((p) => `<li>
      <b>${esc(AJ_CAMPO(p.campo))}</b> ${ajFmt(p.campo, p.antes)} → <b class="${(p.depois > p.antes) !== (p.campo === 'golpe_custo') ? 'aj-sobe' : 'aj-desce'}">${ajFmt(p.campo, p.depois)}</b>
      <small class="sub">em "${esc(p.titulo)}" · ${quandoAtu(p.vigor)}</small> <button class="discreto" data-aj-tirar="${p.id}">✕ tirar</button></li>`).join('')}</ul>` : ''}
    <h4>Histórico desta carta</h4><div id="aj-hist">${ajLinhas(j.ajustes, false)}</div>`;
  const inputs = () => [...el.querySelectorAll('[data-aj]')];
  const marcar = () => inputs().forEach((i) => i.closest('.aj-campo').classList.toggle('aj-mudou', +i.value !== j.atual[i.dataset.aj]));
  inputs().forEach((i) => (i.oninput = marcar));
  el.querySelector('#aj-voltar').onclick = () => { inputs().forEach((i) => (i.value = j.atual[i.dataset.aj])); marcar(); };
  el.querySelector('#aj-sugerir').onclick = () => {
    const motivos = [];
    for (const i of inputs()) {
      const k = i.dataset.aj, [lo, hi] = lim(k);
      let d = 0;
      if (k === 'golpe_valor' || (k === 'golpe_custo' && !('golpe_valor' in j.atual))) {
        // golpe forte demais: menos força (ou, se o golpe não tem força, mais caro); fraco: o contrário
        if (g.com && g.sem && g.com.n >= min && g.sem.n >= min) {
          const ganho = g.com.taxa - g.sem.taxa;
          d = ganho > 15 ? -1 : ganho < 0 ? 1 : 0;
          if (k === 'golpe_custo') d = -d;
          if (d) motivos.push(`golpe ${ganho > 0 ? '+' : ''}${Math.round(ganho)} pts`);
        }
      } else if (k !== 'golpe_custo' && ata[k] && ata[k].n >= min) {
        // compara com a média de quem escolhe este atributo (quem escolhe já vence mais que 50%), mexendo no máximo 3 pontos
        const media = ((EST.dados && EST.dados.atributos || []).find((a) => a.atributo === k) || {}).taxa ?? 50;
        if (Math.abs(ata[k].taxa - media) > 8) {
          d = Math.max(-3, Math.min(3, Math.round((media - ata[k].taxa) / 4)));
          motivos.push(`${nomeAtributo(k)} ${ata[k].taxa}% (média ${media}%)`);
        }
      }
      i.value = Math.max(lo, Math.min(hi, j.atual[k] + d));
    }
    marcar();
    if (motivos.length) el.querySelector('#aj-motivo').value = 'Vitória: ' + motivos.join(', ');
    else aviso(`Nada a sugerir: nenhum atributo a mais de 8 pontos da média com ${min}+ jogos.`, 'ok');
  };
  // veio de um alerta: já preenche a sugestão (não salva sozinho)
  if (EST.prefill && EST.prefill.carta === id) {
    for (const [k, v] of Object.entries(EST.prefill.ajuste || {})) { const i = el.querySelector(`[data-aj="${k}"]`); if (i) i.value = v; }
    el.querySelector('#aj-motivo').value = EST.prefill.motivo || '';
    EST.prefill = null;
    marcar();
    el.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  const quando = el.querySelector('#aj-quando');
  quando.onchange = () => (el.querySelector('#aj-salvar').textContent = quando.value ? 'Colocar na atualização' : 'Salvar ajuste');
  el.querySelectorAll('[data-aj-tirar]').forEach((b) => (b.onclick = async () => {
    try { await api('admin', 'atu_tirar', { item: +b.dataset.ajTirar }); ajPainel(el, id, det); } catch (e) { aviso(e.message); }
  }));
  el.querySelector('#aj-salvar').onclick = async () => {
    const valores = Object.fromEntries(inputs().map((i) => [i.dataset.aj, +i.value]));
    if (quando.value) {
      try {
        const mudou = Object.fromEntries(Object.entries(valores).filter(([k, v]) => v !== j.atual[k])); // só o que mudou (o resto já planejado fica)
        const r = await api('admin', 'atu_planejar', { id: +quando.value, carta: id, valores: mudou, motivo: el.querySelector('#aj-motivo').value });
        aviso(`Planejado (${r.mudou} mudança${r.mudou > 1 ? 's' : ''}): vale na data da atualização.`, 'ok');
        ajPainel(el, id, det);
      } catch (e) { aviso(e.message); }
      return;
    }
    try {
      const r = await api('admin', 'ajustar', { carta: id, valores, motivo: el.querySelector('#aj-motivo').value });
      ajAplicarLocal(id, r.atual);
      aviso(`Ajuste salvo (${r.mudou} mudança${r.mudou > 1 ? 's' : ''}).`, 'ok');
      ajPainel(el, id, det);
    } catch (e) { aviso(e.message); }
  };
  ajLigarDesfazer(el, async () => { const r = await api('admin', 'ajustes', { _get: { carta: id } }); ajAplicarLocal(id, r.atual); ajPainel(el, id, det); });
}
async function estAjustesAba(c) {
  c.innerHTML = '<p class="sub">Carregando os ajustes…</p>';
  let j;
  try { j = await api('admin', 'ajustes', { _get: { dias: 14 } }); } catch (e) { c.innerHTML = `<p class="sub">${esc(e.message)}</p>`; return; }
  c.innerHTML = `<p class="sub est-dica">📝 Todo ajuste feito pelo painel. "Antes" = vitória da carta nos 14 dias antes do ajuste · "Depois" = desde o ajuste até agora (sem Treino e Tutorial).
    Para ajustar, clique numa carta nas outras abas. Desfazer só vale para o ajuste mais novo de cada carta e atributo.</p>${ajLinhas(j.ajustes, true)}`;
  ligarDetalhe(c);
  ajLigarDesfazer(c, () => estAjustesAba(c));
}

// ---------- Arenas, versos e avatares (itens visuais), cada um na sua aba ----------
const TIPO_VIS = { arena: 'Arena', verso: 'Verso', avatar: 'Avatar' };
function previaVisual(it) {
  if (it.tipo === 'avatar') return avatarHTML({ tipo: 'item', ...it }, it.nome, 'av-lg');
  return it.tipo === 'arena'
    ? `<div class="vis-arena partida-mini${semDesenho(it) ? ' sem-desenho' : ''}" data-arena="${esc(it.id || '')}" style="${it.imagem ? `background-image:url('${esc(it.imagem)}')` : semDesenho(it) ? `background:${fundoReserva(it, 'arena')}` : ''}"><span>${esc(it.icone || '')}</span></div>`
    : versoHTML('', it);
}

async function admVisual() {
  const j = await api('admin', 'visuais', { _get: {} });
  const jog = await api('admin', 'jogadores_nomes', { _get: {} });
  const el = $('#adm');
  let aba = localStorage.getItem('adm_aba_visual');
  if (!TIPO_VIS[aba]) aba = 'arena';
  const filtro = localStorage.getItem('adm_filtro_avatar') || 'todos';
  const linha = (it) => `<tr class="${it.ativo ? '' : 'off'}"><td class="adm-vis-previa">${previaVisual(it)}</td>
    <td><b>${esc(it.icone)} ${esc(it.nome)}</b>${it.criado_admin ? ' <small class="tag">criado aqui</small>' : ''}<br><small>${esc(it.id)}</small></td>
    <td>${esc(it.anime || '-')}</td><td>${it.preco > 0 ? it.preco + ' 🪙' : it.preco < 0 ? 'Só prêmio' : 'Grátis'}</td>
    <td>${it.imagem ? 'Imagem' : it.desenho ? 'Desenho pronto' : '<span class="sub">Cores + ícone</span>'}</td><td>${it.preco ? it.donos : 'todos'}</td>
    <td><button data-ed="${it.tipo}:${esc(it.id)}">Editar</button> <button data-dar="${it.tipo}:${esc(it.id)}">Dar</button>
      <button data-at="${it.tipo}:${esc(it.id)}">${it.ativo ? 'Desativar' : 'Ativar'}</button></td></tr>`;
  const doTipo = (t) => j.itens.filter((i) => i.tipo === t);
  let lista = doTipo(aba);
  if (aba === 'avatar') {
    lista = lista.filter((i) => filtro === 'todos' || (filtro === 'sem' ? !i.imagem : filtro === 'com' ? !!i.imagem : filtro === 'animes' ? i.id.startsWith('an-') : !i.id.startsWith('an-')));
  }
  const textos = {
    arena: 'Arenas são o fundo da partida (imagem deitada 16:9).',
    verso: 'Versos são as costas das cartas (imagem em pé 5:7, sem texto).',
    avatar: `Avatares são a bolinha do perfil (imagem quadrada, recortada em 512x512). Cada anime ganha um avatar sozinho (id "an-..."), vendido na Loja e dado de graça a quem vence o chefe dele na História.
      Sem imagem, o jogo usa o ícone e as cores. Em Editar há um prompt pronto para gerar a imagem no Gemini.`,
  };
  el.innerHTML = `<div class="abas-visual">${Object.entries(TIPO_VIS).map(([k, n]) => `<button data-aba-av="${k}" class="${k === aba ? 'ativa' : ''}">${{ arena: '🏟️ Arenas', verso: '🎴 Versos', avatar: '🙂 Avatares' }[k]} <small>${doTipo(k).length}</small></button>`).join('')}</div>
    <div class="filtros"><button class="principal" data-novo="${aba}">+ ${aba === 'arena' ? 'Nova arena' : aba === 'verso' ? 'Novo verso' : 'Novo avatar'}</button>
      ${aba === 'avatar' ? `<label>Mostrar <select id="adm-av-filtro">${Object.entries({ todos: 'Todos', sem: 'Sem imagem (para fazer)', com: 'Com imagem', animes: 'Dos animes', outros: 'Gerais e prêmios' })
        .map(([k, n]) => `<option value="${k}" ${k === filtro ? 'selected' : ''}>${n}</option>`).join('')}</select></label>
        <small class="sub">${doTipo('avatar').filter((i) => i.imagem).length} de ${doTipo('avatar').length} com imagem</small>` : ''}</div>
    <p class="sub">${textos[aba]} Só visual, não muda o jogo. Preço 0 = todo mundo já tem; -1 = só como prêmio.
      Desativar tira da Loja e de quem usa (volta para o padrão), sem apagar.</p>
    <table class="ranking adm-tab adm-vis"><tr><th></th><th>${TIPO_VIS[aba]}</th><th>Anime</th><th>Preço</th><th>Visual</th><th>Donos</th><th></th></tr>
      ${lista.map(linha).join('') || '<tr><td colspan="7">Nada aqui.</td></tr>'}</table>
    <datalist id="dl-jog">${jog.jogadores.map((u) => `<option value="${esc(u.nome)}">`).join('')}</datalist>`;
  el.querySelectorAll('[data-aba-av]').forEach((b) => (b.onclick = () => { localStorage.setItem('adm_aba_visual', b.dataset.abaAv); admVisual(); }));
  const fil = $('#adm-av-filtro');
  if (fil) fil.onchange = () => { localStorage.setItem('adm_filtro_avatar', fil.value); admVisual(); };
  const achar = (k) => { const t = k.slice(0, k.indexOf(':')), id = k.slice(k.indexOf(':') + 1); return j.itens.find((i) => i.tipo === t && i.id === id); };
  el.onclick = async (e) => {
    const b = e.target.closest('button');
    if (!b) return;
    if (b.dataset.novo) formVisual({ tipo: b.dataset.novo });
    if (b.dataset.ed) formVisual(achar(b.dataset.ed));
    if (b.dataset.dar) formDarVisual(achar(b.dataset.dar), jog.jogadores.length);
    if (b.dataset.at) {
      const it = achar(b.dataset.at);
      try { await api('admin', 'ativar_visual', { tipo: it.tipo, id: it.id, ativo: !it.ativo }); admVisual(); } catch (err) { aviso(err.message); }
    }
  };
}

// Prompt pronto (em inglês, que a IA entende melhor) para gerar a imagem de um avatar no app gratuito do Gemini.
function promptAvatar(v) {
  const tema = v.anime && v.anime !== v.nome ? `"${v.nome}" from the anime "${v.anime}"` : v.anime ? `the anime "${v.anime}"` : `"${v.nome}"`;
  return `Square 1:1 image: a round profile avatar badge for an anime card game, themed on ${tema}. `
    + `One bold, iconic symbol or emblem of this theme${v.icone ? ` (idea: ${v.icone})` : ''}, centered and big, easy to recognize even when shown very small (64 pixels). `
    + (v.anime ? `Use the real symbols, colors and colorful official art style of ${v.anime}. ` : 'Colorful anime game art style. ')
    + `Main color ${v.cor1 || '#7c3aed'}, background color ${v.cor2 || '#0f172a'}, soft glow and light texture behind the symbol. `
    + 'The whole design must fit inside a circle (it will be cropped round). No text, no letters, no numbers, no watermark, no outer frame.';
}

// Recorta no centro e reduz para um quadrado (avatares): menos peso e sempre redondo certinho.
function quadradoImagem(img, lado = 512) {
  return new Promise((ok) => {
    const im = new Image();
    im.onload = () => {
      const t = Math.min(im.width, im.height);
      const cv = document.createElement('canvas');
      cv.width = cv.height = Math.min(lado, t);
      cv.getContext('2d').drawImage(im, (im.width - t) / 2, (im.height - t) / 2, t, t, 0, 0, cv.width, cv.height);
      const url = cv.toDataURL('image/webp', 0.9);
      const webp = url.startsWith('data:image/webp');
      const final = webp ? url : cv.toDataURL('image/png');
      ok({ url: final, tipo: webp ? 'image/webp' : 'image/png', dados: final.split(',')[1] });
    };
    im.onerror = () => ok(img);
    im.src = img.url;
  });
}

function lerImagem(arquivo) {
  return new Promise((ok, erro) => {
    if (!arquivo || !/^image\/(png|jpeg|webp)$/.test(arquivo.type)) { erro(new Error('Use uma imagem PNG, JPG ou WEBP.')); return; }
    const r = new FileReader();
    r.onload = () => ok({ url: r.result, tipo: arquivo.type, dados: String(r.result).split(',')[1] });
    r.onerror = () => erro(new Error('Não deu para ler a imagem.'));
    r.readAsDataURL(arquivo);
  });
}

function formVisual(it) {
  const novo = !it.id;
  const v = { nome: '', anime: '', icone: { arena: '🏟️', verso: '🎴', avatar: '⭐' }[it.tipo], preco: 0, ordem: 50, cor1: '#7c3aed', cor2: '#0f172a', ...it };
  const av = v.tipo === 'avatar';
  const titulo = { arena: ['Nova arena', 'Editar arena'], verso: ['Novo verso', 'Editar verso'], avatar: ['Novo avatar', 'Editar avatar'] }[v.tipo][novo ? 0 : 1];
  let imagemNova = null;
  let remover = false;
  const div = document.createElement('div');
  div.id = 'ampliada';
  div.innerHTML = `<div class="amp-caixa form-carta form-visual form-larga"><div id="fv-previa" class="fv-previa ${v.tipo}${av ? ' avatar-prev' : ''}"></div>
    <form class="amp-info" id="fv">
      <h2>${titulo}</h2>
      <div class="campos c3">
        <label>Nome<input name="nome" value="${esc(v.nome)}" required maxlength="60" placeholder="${{ arena: 'ex.: Floresta da Morte', verso: 'ex.: Akatsuki', avatar: 'ex.: Máscara Hollow' }[v.tipo]}"></label>
        <label>Anime (opcional)<input name="anime" list="dl-animes" value="${esc(v.anime || '')}" maxlength="80"></label>
        <label>Ícone (emoji)<input name="icone" value="${esc(v.icone)}" maxlength="8"></label>
        <label>Preço em moedas (0 = grátis, -1 = só como prêmio)<input type="number" name="preco" min="-1" value="${v.preco}"></label>
        <label>Ordem na Loja<input type="number" name="ordem" min="0" max="9999" value="${v.ordem}"></label>
      </div>
      <h3>Imagem</h3>
      <div class="fv-imagem" tabindex="0" id="fv-colar"><span>Clique aqui e cole (Ctrl+V) uma imagem, ou <label class="link">escolha um arquivo<input type="file" id="fv-arquivo" accept="image/png,image/jpeg,image/webp" hidden></label></span>
        <small>${{ arena: 'Deitada 16:9 (ex.: 1920x1080).', verso: 'Em pé 5:7 (ex.: 500x700), sem texto escrito.', avatar: 'Quadrada: o jogo recorta o centro em 512x512 e mostra em círculo.' }[v.tipo]}</small></div>
      ${av ? `<h3>Prompt para o Gemini</h3><p class="sub fv-nota">Copie, cole no app gratuito do Gemini, copie a imagem pronta e cole aqui em cima (Ctrl+V). Pode ajustar o texto antes.</p>
        <textarea class="fv-prompt" id="fv-prompt"></textarea><div class="filtros"><button type="button" id="fv-copiar">📋 Copiar prompt</button><button type="button" id="fv-refazer" title="Gera de novo com o nome, anime, ícone e cores atuais">↻ Refazer pelo formulário</button></div>` : ''}
      ${!novo && v.imagem ? '<label class="check"><input type="checkbox" id="fv-remover"> Tirar a imagem atual</label>' : ''}
      <h3>Desenho de reserva</h3>
      <p class="sub fv-nota">${v.desenho ? 'Este item tem desenho pronto do jogo, usado quando não há imagem.' : 'Sem imagem, o jogo desenha com estas cores e o ícone.'}</p>
      <div class="campos c2">
        <label>Cor principal<input type="color" name="cor1" value="${esc(v.cor1)}"></label>
        <label>Cor de fundo<input type="color" name="cor2" value="${esc(v.cor2)}"></label>
      </div>
      <div class="filtros"><button class="principal">${novo ? 'Criar' : 'Salvar'}</button><button type="button" id="fv-cancelar">Cancelar</button></div>
    </form></div>`;
  document.body.appendChild(div);
  const f = $('#fv');
  const previa = () => {
    const o = form2obj(f);
    const p = { ...v, ...o, preco: +o.preco, imagem: imagemNova ? imagemNova.url : remover ? null : v.imagem };
    if (novo || !v.desenho) p.desenho = false;
    $('#fv-previa').innerHTML = previaVisual(p);
  };
  const usar = async (arquivo) => {
    try { imagemNova = await lerImagem(arquivo); if (av) imagemNova = await quadradoImagem(imagemNova); remover = false; $('#fv-colar').classList.add('ok'); previa(); } catch (err) { aviso(err.message); }
  };
  f.oninput = previa;
  $('#fv-arquivo').onchange = (e) => usar(e.target.files[0]);
  div.addEventListener('paste', (e) => {
    const item = [...(e.clipboardData || {}).items || []].find((i) => i.type.startsWith('image/'));
    if (item) { e.preventDefault(); usar(item.getAsFile()); }
  });
  if ($('#fv-remover')) $('#fv-remover').onchange = (e) => { remover = e.target.checked; if (remover) imagemNova = null; previa(); };
  $('#fv-cancelar').onclick = () => div.remove();
  if (av) {
    const refazer = () => { $('#fv-prompt').value = promptAvatar({ ...v, ...form2obj(f) }); };
    refazer();
    $('#fv-refazer').onclick = refazer;
    $('#fv-copiar').onclick = async () => {
      try { await navigator.clipboard.writeText($('#fv-prompt').value); aviso('Prompt copiado! Cole no Gemini.', 'ok'); }
      catch (e) { $('#fv-prompt').select(); document.execCommand('copy'); aviso('Prompt copiado!', 'ok'); }
    };
  }
  previa();
  f.onsubmit = async (e) => {
    e.preventDefault();
    const o = form2obj(f);
    try {
      await api('admin', 'salvar_visual', { tipo: v.tipo, id: novo ? '' : v.id, nome: o.nome, anime: o.anime, icone: o.icone, preco: +o.preco,
        ordem: +o.ordem, cor1: o.cor1, cor2: o.cor2, remover_imagem: remover, imagem: imagemNova ? { dados: imagemNova.dados, tipo: imagemNova.tipo } : null });
      aviso(novo ? 'Criado! Já aparece na Loja.' : 'Salvo.', 'ok');
      div.remove();
      admVisual();
    } catch (err) { aviso(err.message); }
  };
}

function formDarVisual(it, total) {
  const div = document.createElement('div');
  div.id = 'ampliada';
  div.innerHTML = `<div class="amp-caixa form-carta form-visual"><div class="fv-previa ${it.tipo}${it.tipo === 'avatar' ? ' avatar-prev' : ''}">${previaVisual(it)}</div>
    <form class="amp-info form-adm" id="fd">
      <h2>Dar ${{ arena: 'a arena', verso: 'o verso', avatar: 'o avatar' }[it.tipo]} ${esc(it.nome)}</h2>
      <label>Para (nomes separados por vírgula)<input name="para" list="dl-jog" placeholder="ex.: protego, amigo"></label>
      <label class="check"><input type="checkbox" name="todos"> Dar para todos os ${total} jogadores</label>
      <label>Mensagem (opcional)<input name="mensagem" maxlength="200" placeholder="Você ganhou ${{ arena: 'a arena', verso: 'o verso', avatar: 'o avatar' }[it.tipo]} ${esc(it.nome)}!"></label>
      ${it.preco ? '' : '<p class="sub">Este item é grátis: todo mundo já tem. Dar só manda o aviso.</p>'}
      <div class="filtros"><button class="principal">Dar</button><button type="button" id="fd-cancelar">Cancelar</button></div>
    </form></div>`;
  document.body.appendChild(div);
  $('#fd-cancelar').onclick = () => div.remove();
  $('#fd').onsubmit = async (e) => {
    e.preventDefault();
    const o = form2obj(e.target);
    try {
      const r = await api('admin', 'dar_visual', { tipo: it.tipo, id: it.id, para: o.para, todos: !!o.todos, mensagem: o.mensagem });
      aviso(`Entregue para ${r.enviados} jogador(es).`, 'ok');
      div.remove();
      admVisual();
    } catch (err) { aviso(err.message); }
  };
}

// ---------- Equilíbrio: alertas e simulador ----------
const BONUS_NOME = { sinergia: '🔗 Sinergia (anime e grupo)', estrelas: '⭐ Estrelas (fusão)', elemento: '🔥 Elemento', golpe: '💥 Golpe (força e foco)', regra: '📜 Regra da História' };
const ALERTA_TIPO = { carta: '🃏 Carta', anime: '🎌 Anime', golpe: '💥 Golpe', bonus: '🎚️ Bônus', mestre: '👑 Mestre', mestre_geral: '👑 Mestre', atributo: '🎯 Atributo', comeca: '🎲 Quem começa' };
// média de vitória na rodada por raridade (Mestres à parte), a partir da tabela de cartas
const estGrupoRar = (id) => { const c = S.cartas[id] || {}; return c.mestra ? 'mestre' : c.raridade; };
function estBaseRar(cartas) {
  if (estBaseRar.de === cartas) return estBaseRar.val;
  const t = {};
  for (const l of cartas) {
    if (l.vit_rodada === null || !l.jogadas) continue;
    const k = estGrupoRar(l.id);
    t[k] = t[k] || [0, 0];
    t[k][0] += (l.vit_rodada * l.jogadas) / 100; t[k][1] += l.jogadas;
  }
  estBaseRar.de = cartas;
  estBaseRar.val = Object.fromEntries(Object.entries(t).map(([k, [v, n]]) => [k, Math.round((1000 * v) / n) / 10]));
  return estBaseRar.val;
}
// diferença em pontos de %: vermelho se bem acima, azul se bem abaixo
function estDif(d, n) {
  if (d === null || d === undefined) return '<span class="sub">–</span>';
  const cls = n >= EST.min ? (d > 8 ? 'est-alta' : d < -8 ? 'est-baixa' : '') : 'est-pouco';
  return `<b class="${cls}">${d > 0 ? '+' : ''}${d} pts</b>`;
}
async function estAlertasAba(c) {
  c.innerHTML = '<p class="sub">Procurando o que está fora do equilíbrio…</p>';
  let j;
  try { j = await api('admin', 'equilibrio', { _get: { modo: EST.modo, dias: EST.dias, todos: EST.todos ? 1 : '' } }); }
  catch (e) { c.innerHTML = `<p class="sub">${esc(e.message)}</p>`; return; }
  EST.eq = j;
  const cfg = j.config;
  const pouco = j.totais.rodadas < cfg.min_rodadas * 20;
  const barra = (v, lim) => `<span class="est-taxa ${v > lim ? 'est-alta' : ''}"><i style="width:${Math.max(2, Math.min(100, (v / Math.max(lim * 2, 1)) * 100))}%"></i><b>${v}%</b></span>`;
  const tipos = ['todos', 'forte', 'fraco', ...new Set(j.alertas.map((a) => a.tipo))];
  const lista = j.alertas.filter((a) => EST.alerta === 'todos' || a.nivel === EST.alerta || a.tipo === EST.alerta);
  const nome = (a) => {
    if (a.tipo === 'carta' || a.tipo === 'mestre' || a.tipo === 'golpe') return estCartaCel(a.id) + (a.tipo === 'golpe' ? `<br><small>💥 <b>${esc(a.nome || '')}</b></small>` : '');
    if (a.tipo === 'anime') return `<b class="est-link" data-det-anime="${esc(a.id)}">${esc(a.id)} 🔎</b>`;
    if (a.tipo === 'bonus') return `<b>${esc(BONUS_NOME[a.id] || a.id)}</b>`;
    if (a.tipo === 'atributo') return `<b>${esc(nomeAtributo(a.id))}</b>`;
    return `<b>${esc(ALERTA_TIPO[a.tipo] || a.tipo)}</b>`;
  };
  c.innerHTML = `
    <div class="est-chips">
      <span><small>Partidas no filtro</small><b>${j.totais.partidas}</b></span>
      <span><small>Rodadas</small><b>${j.totais.rodadas}</b></span>
      <span><small>👑 Rodadas decididas pela Mestre</small>${j.mestre.pct_rodadas === null ? '<b>–</b>' : barra(j.mestre.pct_rodadas, cfg.mestre_max)}<small>limite ${cfg.mestre_max}%</small></span>
      <span><small>Decks com Mestre × sem</small><b>${j.mestre.com.taxa ?? '–'}% × ${j.mestre.sem.taxa ?? '–'}%</b><small>${j.mestre.com.n} × ${j.mestre.sem.n} decks</small></span>
      <span><small>🎲 Quem começa vence</small><b>${j.comeca.taxa ?? '–'}%</b><small>limite ${cfg.comeca_max}% · ${j.comeca.n} partidas</small></span>
      <span><small>🧪 Simulações guardadas</small><b>${j.simuladas}</b><small>de ${j.simulacao_max}</small></span>
    </div>
    ${pouco ? `<p class="est-aviso">Poucos dados neste filtro para julgar com segurança. Rode o <button class="discreto" data-ir-sim>🧪 Simulador</button> (o computador joga contra ele mesmo) ou escolha o modo "Simulação" no filtro.</p>` : ''}
    <details class="est-como"><summary>Como os alertas funcionam</summary><p class="sub">
      Uma carta é comparada com a <b>média da própria raridade</b> (hoje: ${Object.entries(j.raridades).map(([r, t]) => `${r === 'mestre' ? '👑 Mestre' : esc(RARIDADE_NOME[r] || r)} ${t}%`).join(' · ')}), não com 50%. A carta Mestre vence quase tudo pela regra, então é comparada com as outras Mestres.
      Ela só acende quando passa de ${cfg.margem} pontos da média <b>mesmo descontando a sorte</b> (intervalo de 95%) e com ${cfg.min_rodadas}+ rodadas.
      Os bônus são medidos assim: em cada rodada o jogo refaz a conta sem aquele bônus; se o vencedor mudaria, o bônus <b>decidiu</b> a rodada.
      As sugestões mexem no máximo ${cfg.passo_max} pontos por vez, de propósito: ajuste, simule de novo e veja se voltou ao normal.</p></details>
    <h3>🎚️ Quanto cada bônus decide</h3>
    <table class="adm-tab est-tab"><thead><tr><th>Bônus</th><th>Rodadas em que estava</th><th>Mudou o resultado (quando estava)</th><th>Limite</th><th>Em todas as rodadas</th></tr></thead><tbody>
    ${j.bonus.map((b) => `<tr><td><b>${esc(BONUS_NOME[b.bonus] || b.bonus)}</b></td><td>${b.presente} <small class="sub">(${b.pct_presente}%)</small></td>
      <td>${barra(b.pct_decidiu, b.limite)}</td><td>${b.limite}%</td><td>${b.pct_todas}%</td></tr>`).join('') || '<tr><td colspan="5" class="sub">Sem rodadas novas ainda (os bônus começam a contar a partir desta versão).</td></tr>'}</tbody></table>
    <h3>🚨 Fora do equilíbrio <small class="sub">(${j.alertas.length}${j.alertas.length >= 150 ? '+' : ''}, os mais graves primeiro)</small></h3>
    <div class="filtros est-subs">${tipos.map((t) => `<button data-alerta="${t}" class="${t === EST.alerta ? 'ativa' : ''}">${t === 'todos' ? 'Todos' : t === 'forte' ? '🔴 Forte demais' : t === 'fraco' ? '🔵 Fraco demais' : ALERTA_TIPO[t] || t}</button>`).join('')}</div>
    <table class="adm-tab est-tab"><thead><tr><th>O quê</th><th></th><th>Números</th><th>Sugestão</th><th></th></tr></thead><tbody>
    ${lista.map((a, i) => `<tr><td>${nome(a)}</td><td><b class="${a.nivel === 'forte' ? 'est-alta' : 'est-baixa'}">${a.nivel === 'forte' ? '🔴 forte' : '🔵 fraco'}</b><br><small class="sub">${esc(ALERTA_TIPO[a.tipo] || a.tipo)}</small></td>
      <td>${esc(a.texto)}<br><small class="sub">${a.n} jogos · faixa ${a.faixa[0]}–${a.faixa[1]}%</small></td>
      <td>${esc(a.sugestao)}</td>
      <td>${a.ajuste ? `<button data-alerta-aj="${i}">⚖️ Ajustar</button>` : ''}</td></tr>`).join('') || `<tr><td colspan="5" class="sub">${pouco ? 'Ainda sem dados suficientes.' : 'Nada fora do equilíbrio neste filtro. 🎉'}</td></tr>`}</tbody></table>
    <h3>👑 Mestres</h3><p class="sub">Vitória dos decks com cada Mestre (média: ${j.mestre.media ?? '–'}%). Só para consulta: o deck depende muito do anime dela. A carta Mestre em si é julgada rodada a rodada nos alertas, contra as outras Mestres.</p>
    ${estTabela('eq_mestres', j.mestre.lista.map((l) => ({ ...l, nome: (S.cartas[l.carta] || {}).nome || l.carta })), [
      ['nome', 'Mestre', (l) => estCartaCel(l.carta)],
      ['n', 'Partidas', (l) => l.n],
      ['taxa', 'Vitória', (l) => estTaxa(l.taxa, l.n)],
    ], { k: 'n', d: true })}
    <h3>🎯 Atributos</h3><p class="sub">Quem escolhe o atributo vence mais que 50% (escolhe o melhor da carta). Compare cada um com a média.</p>
    ${estTabela('eq_atr', j.atributos, [
      ['atributo', 'Atributo', (l) => `<b>${esc(nomeAtributo(l.atributo))}</b>`],
      ['n', 'Escolhas', (l) => l.n],
      ['taxa', 'Vitória de quem escolheu', (l) => `${l.taxa}% ${estDif(Math.round((l.taxa - l.media) * 10) / 10, l.n)}`],
    ], { k: 'n', d: true })}`;
  ligarDetalhe(c);
  c.querySelectorAll('[data-alerta]').forEach((b) => (b.onclick = () => { EST.alerta = b.dataset.alerta; estAlertasAba(c); }));
  c.querySelectorAll('[data-ir-sim]').forEach((b) => (b.onclick = () => { EST.sub = 'simulador'; document.querySelectorAll('[data-est-sub]').forEach((x) => x.classList.toggle('ativa', x.dataset.estSub === 'simulador')); estCorpo(); }));
  c.querySelectorAll('[data-alerta-aj]').forEach((b) => (b.onclick = () => {
    const a = lista[+b.dataset.alertaAj];
    EST.prefill = { carta: a.id, ajuste: a.ajuste, motivo: `${a.texto} ${a.sugestao}`.slice(0, 200) };
    estDetalhe('carta', a.id);
  }));
  c.querySelectorAll('.est-tab th').forEach((th) => (th.onclick = () => {
    const nomeT = th.closest('table').dataset.estTab, k = th.dataset.k;
    if (!nomeT) return;
    const at = EST.ord[nomeT];
    EST.ord[nomeT] = { k, d: at && at.k === k ? !at.d : true };
    estAlertasAba(c);
  }));
}

const SIM = { n: 1000, decks: 'misto', nivel: 'dificil', estrelas: false, carta: '', anime: '', rodando: false };
function estSimuladorAba(c) {
  const animes = [...new Set(Object.values(S.cartas).map((x) => x.titulo))].sort((a, b) => a.localeCompare(b));
  const opcoesCartas = Object.entries(S.cartas).map(([id, x]) => `<option value="${esc(nomeCarta(id))} · ${esc(x.titulo)}" data-id="${esc(id)}">`).join('');
  c.innerHTML = `<h3>🧪 Simulador de equilíbrio</h3>
    <p class="sub">O computador joga contra ele mesmo, com decks montados ao acaso (no máximo 1 Mestre e 1 Divina), e as rodadas entram nas Estatísticas no modo
      <b>Simulação</b>, separado de "Tudo que vale" (não mistura com partidas de verdade e não conta no antes/depois dos ajustes).
      Bom para ter números antes de ter muitos jogadores, e para conferir um ajuste: ajuste a carta e simule de novo com ela no deck.</p>
    <form id="sim-form" class="est-filtros sim-form">
      <label>Partidas <select name="n">${[200, 1000, 2000, 5000].map((n) => `<option ${n === SIM.n ? 'selected' : ''}>${n}</option>`).join('')}</select></label>
      <label>Decks <select name="decks">${Object.entries({ misto: 'Misturado (tema, meio a meio e livre)', tema: '12 do mesmo anime', meio: '6 de um anime + 6 livres', livre: 'Livres (qualquer carta)' }).map(([k, n]) => `<option value="${k}" ${k === SIM.decks ? 'selected' : ''}>${n}</option>`).join('')}</select></label>
      <label>Computador <select name="nivel">${Object.entries({ dificil: 'Difícil (joga o melhor)', normal: 'Normal', facil: 'Fácil' }).map(([k, n]) => `<option value="${k}" ${k === SIM.nivel ? 'selected' : ''}>${n}</option>`).join('')}</select></label>
      <label class="est-chk"><input type="checkbox" name="estrelas" ${SIM.estrelas ? 'checked' : ''}> Estrelas sorteadas (0 a 5★) para medir a fusão</label>
      <label>Sempre com esta carta <input name="carta" list="sim-cartas" placeholder="(opcional) nome da carta" value="${esc(SIM.carta)}"><datalist id="sim-cartas">${opcoesCartas}</datalist></label>
      <label>Ou um deck deste anime <select name="anime"><option value="">(qualquer)</option>${animes.map((a) => `<option ${a === SIM.anime ? 'selected' : ''}>${esc(a)}</option>`).join('')}</select></label>
      <div class="aj-acoes"><button class="principal" id="sim-ir">▶ Simular</button><button type="button" id="sim-ver">🚨 Ver alertas da simulação</button>
        <button type="button" class="discreto" id="sim-apagar">🗑️ Apagar todas as simulações</button></div>
    </form>
    <div id="sim-prog"></div>`;
  const f = $('#sim-form');
  const idCarta = (txt) => { const o = [...f.querySelectorAll('#sim-cartas option')].find((x) => x.value === txt); return o ? o.dataset.id : ''; };
  f.onsubmit = async (ev) => {
    ev.preventDefault();
    if (SIM.rodando) return;
    Object.assign(SIM, { n: +f.n.value, decks: f.decks.value, nivel: f.nivel.value, estrelas: f.estrelas.checked, carta: f.carta.value, anime: f.anime.value });
    const carta = SIM.carta ? idCarta(SIM.carta) : '';
    if (SIM.carta && !carta) { aviso('Escolha a carta pela lista.'); return; }
    SIM.rodando = true;
    const prog = $('#sim-prog');
    let feitas = 0, v1 = 0, v2 = 0, emp = 0;
    const t0 = Date.now();
    try {
      while (feitas < SIM.n) {
        prog.innerHTML = `<div class="sim-barra"><i style="width:${(100 * feitas) / SIM.n}%"></i></div><p class="sub">Simulando… ${feitas} de ${SIM.n}</p>`;
        const r = await api('admin', 'simular', { n: Math.min(1000, SIM.n - feitas), decks: SIM.decks, nivel: SIM.nivel, estrelas: SIM.estrelas, carta, anime: SIM.anime });
        if (!r.feitas) break;
        feitas += r.feitas; v1 += r.vitorias_lado1; v2 += r.vitorias_lado2; emp += r.empates;
        if (r.total >= r.limite) { aviso(`Chegou ao limite de ${r.limite} simulações guardadas.`); break; }
      }
      prog.innerHTML = `<div class="sim-barra"><i style="width:100%"></i></div><p>✅ <b>${feitas}</b> partidas em ${Math.round((Date.now() - t0) / 1000)} s.
        ${carta || SIM.anime ? `Lado com ${carta ? esc(nomeCarta(carta)) : esc(SIM.anime)} venceu <b>${feitas ? Math.round((100 * v1) / feitas) : 0}%</b> (${v1} × ${v2}, ${emp} empates).` : `Empates: ${emp}.`}</p>`;
    } catch (e) { aviso(e.message); prog.innerHTML = ''; }
    SIM.rodando = false;
  };
  $('#sim-ver').onclick = () => {
    EST.modo = 'simulacao'; EST.sub = 'alertas'; EST.alerta = 'todos';
    admEstatisticas();
  };
  const ap = $('#sim-apagar');
  ap.onclick = async () => {
    if (!ap.dataset.certeza) { ap.dataset.certeza = '1'; ap.textContent = '⚠️ Clique de novo para apagar'; setTimeout(() => { delete ap.dataset.certeza; ap.textContent = '🗑️ Apagar todas as simulações'; }, 4000); return; }
    try { const r = await api('admin', 'simular_apagar', {}); aviso(`${r.apagadas} partidas simuladas apagadas.`, 'ok'); } catch (e) { aviso(e.message); }
    delete ap.dataset.certeza; ap.textContent = '🗑️ Apagar todas as simulações';
  };
}
