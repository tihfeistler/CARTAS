// Torneios de sábado e de domingo: chave de 16, inscrição com moedas, jogar a partida da fase, prêmios.
const DIA_SEM = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
function quandoTn(unix) {
  const d = new Date(unix * 1000);
  return `${DIA_SEM[d.getDay()]} ${d.getHours()}h${d.getMinutes() ? String(d.getMinutes()).padStart(2, '0') : ''}`;
}

let tnDia = '';
async function painelTorneio(caixa, dia) {
  if (!caixa) return;
  if (dia !== undefined) tnDia = dia;
  let j;
  try { j = await api('torneio', 'tela', { _get: tnDia ? { dia: tnDia } : {} }); } catch (e) { caixa.innerHTML = `<p class="sub">${esc(e.message)}</p>`; return; }
  if (j.nenhum) { caixa.innerHTML = ''; return; } // torneio automático desligado (campeonato semanal) e nenhum especial
  desenharTorneio(caixa, j);
}

function desenharTorneio(caixa, j) {
  const t = j.torneio;
  const pr = j.premios;
  const dq = { dia: t.qual };
  tnDia = t.qual;
  const data = t.sabado.split('-').reverse().slice(0, 2).join('/');
  const ST_DIA = { inscricoes: '📝 inscrições', andamento: '⚔️ em andamento', fim: '🏁 terminou', cancelado: '— sem inscritos' };
  const abas = `<div class="tn-abas">${(j.dias || []).map((d) => `<button class="tn-aba ${d.qual === t.qual ? 'ativa' : ''}" data-dia="${d.qual}">
      ${esc(d.nome)} <small>${d.dia.split('-').reverse().slice(0, 2).join('/')} · ${ST_DIA[d.status] || ''}${d.inscrito ? ' · ✅ inscrito' : ''}</small></button>`).join('')}</div>`;
  let estado = '';
  if (t.status === 'inscricoes') {
    estado = `<p class="tn-status">📝 Inscrições abertas até <b>${quandoTn(t.inicio)}</b> · <b>${j.inscritos}</b>/${j.vagas} inscritos. As vagas que sobrarem são preenchidas automaticamente.</p>
      ${j.inscrito ? `<p class="ok">✅ Você está inscrito! A chave sai ${quandoTn(t.inicio)}.</p><button class="discreto" id="tn-sair">Desistir da inscrição (devolve 🪙 ${j.inscricao})</button>`
        : `<button class="principal tn-bt" id="tn-inscrever">Inscrever-me · 🪙 ${j.inscricao}</button>`}`;
  } else if (t.status === 'andamento') {
    const mj = j.meu_jogo;
    estado = `<p class="tn-status">⚔️ <b>${esc(t.fase)}</b> em andamento · prazo <b>${quandoTn(t.prazo)}</b>. Quem não jogar até o prazo perde por W.O.</p>
      ${j.situacao === 'jogar' && mj ? `<button class="principal tn-bt" id="tn-jogar">${mj.jogando ? '▶ Voltar para a partida' : `⚔ Jogar ${esc(mj.fase)} contra ${esc(mj.rival)}`}</button><div id="tn-espera" class="tn-espera"></div>`
        : j.situacao === 'classificado' ? '<p class="ok">✅ Você passou de fase! A próxima abre quando todos terminarem (ou no prazo).</p>'
        : j.situacao === 'eliminado' ? '<p class="sub">Você foi eliminado. Ainda dá para jogar o outro torneio do fim de semana, ou volte no próximo!</p>'
        : '<p class="sub">Você não se inscreveu neste torneio. As inscrições do próximo abrem na segunda.</p>'}`;
  } else if (t.status === 'fim') {
    estado = `<p class="tn-status tn-campeao">🏆 Campeão: <b>${esc(t.campeao || '?')}</b>. O próximo torneio abre inscrições na segunda.</p>`;
  } else {
    estado = '<p class="sub">Ninguém se inscreveu neste torneio. As inscrições do próximo abrem na segunda.</p>';
  }
  const fases = j.fases;
  const caixaJogo = (g) => {
    const lin = (p, outro) => {
      const venceu = g.vencedor === p.slot, perdeu = g.vencedor !== null && g.vencedor !== p.slot;
      return `<div class="tn-nome ${p.eu ? 'eu' : ''} ${venceu ? 'venceu' : ''} ${perdeu ? 'perdeu' : ''}">${esc(p.nome)}${venceu && g.wo ? ' <small>W.O.</small>' : ''}</div>`;
    };
    return `<div class="tn-jogo ${g.status === 'jogando' ? 'jogando' : ''}">${lin(g.a)}${lin(g.b)}${g.status === 'jogando' ? '<i class="tn-ao-vivo">● jogando</i>' : ''}</div>`;
  };
  const vazio = (n) => Array.from({ length: n }, () => '<div class="tn-jogo vazio"><div class="tn-nome">—</div><div class="tn-nome">—</div></div>').join('');
  const chave = `<div class="tn-chave">${fases.map((f, i) => `<div class="tn-fase ${t.rodada === f.rodada && t.status === 'andamento' ? 'atual' : ''}">
      <h4>${esc(f.nome)}<small>até ${quandoTn(f.prazo)}</small></h4>
      <div class="tn-jogos">${f.jogos.length ? f.jogos.map(caixaJogo).join('') : vazio(j.vagas / Math.pow(2, i + 1))}</div></div>`).join('')}
      <div class="tn-fase tn-final"><h4>🏆 Campeão</h4><div class="tn-jogos"><div class="tn-trofeu">${t.campeao ? esc(t.campeao) : '?'}</div></div></div></div>`;
  caixa.innerHTML = `<div class="painel torneio">
    ${abas}
    <div class="tn-topo"><div><h2>🏆 Torneio de ${esc(t.dia_nome).toLowerCase()} <small>${data}</small></h2>
      <p class="sub">Mata-mata com ${j.vagas} jogadores em ${j.fases.length} fases, partidas Online (não mexem nos seus pontos do ranqueado). Tudo acontece no mesmo dia, da tarde até a noite.</p></div>
      <div class="tn-premios"><b>Prêmio total 🪙 ${j.premio_total}</b><span>🥇 🪙 ${pr[1]}${j.item_campeao ? ` + verso ${esc(j.item_campeao)}` : ''}${j.avatar_campeao ? ` + avatar ${esc(j.avatar_campeao)}` : ''}</span><span>🥈 🪙 ${pr[2]}</span><span>🥉 🪙 ${pr[3]} (cada semifinalista)</span>
        <small class="tn-regra-premio">O prêmio é ${j.premio_pct}% das inscrições de jogadores de verdade (os rivais automáticos não pagam), com mínimo garantido de 🪙 ${j.garantia}. Quanto mais gente se inscreve, maior fica.</small></div></div>
    ${estado}
    ${S.usuario.admin && ['inscricoes', 'andamento'].includes(t.status) ? `<button class="discreto tn-admin" id="tn-adiantar">⏩ Admin: ${t.status === 'inscricoes' ? 'fechar inscrições agora' : 'encerrar esta fase agora'}</button>` : ''}
    ${t.status === 'inscricoes' ? '' : chave}
  </div>`;
  const recarregar = (r) => desenharTorneio(caixa, r);
  const bt = (id, fn) => { const b = caixa.querySelector(id); if (b) b.onclick = async () => { b.disabled = true; try { await fn(b); } catch (e) { aviso(e.message); b.disabled = false; } }; };
  caixa.querySelectorAll('.tn-aba').forEach((b) => { b.onclick = () => painelTorneio(caixa, b.dataset.dia); });
  bt('#tn-inscrever', async () => { recarregar(await api('torneio', 'inscrever', dq)); aviso('Inscrição feita! Boa sorte no torneio.', 'ok'); Som.tocar('premio'); });
  bt('#tn-sair', async () => recarregar(await api('torneio', 'sair', dq)));
  bt('#tn-adiantar', async () => recarregar(await api('torneio', 'adiantar', dq)));
  bt('#tn-jogar', async (b) => {
    const tentar = async () => {
      const r = await api('torneio', 'jogar', dq);
      if (r.partida) { location.hash = '#partida/' + r.partida; return; }
      const e = caixa.querySelector('#tn-espera');
      if (!e || !e.isConnected) return; // saiu da tela: para de esperar
      e.innerHTML = `⏳ Esperando <b>${esc(j.meu_jogo.rival)}</b> ficar pronto... Deixe esta tela aberta.`;
      setTimeout(() => tentar().catch((x) => aviso(x.message)), 3000);
    };
    await tentar();
  });
}
