// Passe de Iniciante: trilha grátis do nível 1 ao 10 com missões de primeiros passos, baú por etapa e formatura
// (moedas, avatar e uma carta Lendária à escolha entre 3). Enquanto está aberto, as partidas dão XP extra.
const RAR_INI = { rara: 'Rara', epica: 'Épica', lendaria: 'Lendária', mitica: 'Mítica' };

async function telaIniciante() {
  tela.innerHTML = '<p class="sub">Carregando...</p>';
  try { desenharIniciante((await api('extras', 'iniciante', { _get: {} })).iniciante); } catch (e) { tela.innerHTML = `<p class="vazio">${esc(e.message)}</p>`; }
}

// Leva o jogador ao lugar da missão (modo do Início, tela ou janela do login diário).
async function atalhoIniciante(alvo, botao) {
  if (alvo === 'tutorial') return comecarTutorial(botao);
  if (alvo === 'login') {
    try { janelaLogin(await api('extras', 'login_diario', { _get: {} })); } catch (e) { aviso(e.message); }
    return;
  }
  if (['ia', 'online', 'treino', 'sala'].includes(alvo)) { localStorage.setItem('modo_lobby', alvo); irPara('lobby'); return; }
  irPara(alvo);
}

function premioIniTxt(p) {
  const partes = [];
  if (p.moedas) partes.push(`🪙 ${p.moedas}`);
  if (p.carta) partes.push(`🃏 ${p.escolha ? `${RAR_INI[p.carta] || p.carta} à sua escolha (1 de 3)` : `carta ${RAR_INI[p.carta] || p.carta}`}`);
  if (p.avatar) partes.push('🎓 avatar exclusivo');
  return partes.join(' · ');
}

function desenharIniciante(t) {
  if (!t) {
    tela.innerHTML = `<section class="painel ini-fora"><h2>🎓 Passe de Iniciante</h2>
      <p class="sub">O Passe de Iniciante é para contas novas, até o nível 10. Sua conta já passou dessa fase: aproveite o <a class="bt-txt" href="#passe">Passe da temporada</a> e as <a class="bt-txt" href="#missoes">Missões</a>.</p></section>`;
    return;
  }
  const nv = t.nivel_info || {};
  const pctNivel = Math.min(100, Math.round(100 * Math.min(t.nivel, t.ate_nivel) / t.ate_nivel));
  const completas = t.etapas.filter((e) => e.completa).length;
  const missaoHTML = (m, e) => {
    const pct = Math.round(100 * m.progresso / m.meta);
    const bt = m.resgatada ? '<span class="ini-ok">✔</span>'
      : m.pronta ? `<button class="lb-bt-forte" data-missao="${esc(m.id)}">Resgatar</button>`
      : m.feita ? `<small class="sub">${e.trava === 'etapa' ? 'complete a etapa anterior' : `libera no nível ${e.etapa}`}</small>`
      : m.atalho && e.liberada ? `<button data-atalho="${esc(m.atalho)}">Ir</button>` : '';
    return `<li class="ini-missao ${m.resgatada ? 'feita' : m.pronta ? 'pronta' : ''}">
      <div class="ini-m-txt"><b>${esc(m.texto)}</b>
        <span class="ini-m-barra"><i style="width:${pct}%"></i></span>
        <small>${m.progresso}/${m.meta} · 🪙 ${m.moedas} · ⭐ ${m.xp} XP</small></div>${bt}</li>`;
  };
  const etapaHTML = (e) => {
    const estado = e.completa ? 'completa' : !e.liberada ? 'trancada' : e.etapa === t.etapa_atual ? 'atual' : '';
    const bau = e.bau_resgatado ? '<span class="ini-bau aberto">🎁 Aberto</span>'
      : e.bau_pronto ? `<button class="principal ini-bau-bt" data-etapa="${e.etapa}">🎁 Abrir o baú</button>`
      : `<span class="ini-bau">🎁 ${e.premio.escolha ? 'Formatura' : 'Baú'}</span>`;
    const escolha = e.opcoes && e.opcoes.length ? `<div class="ini-escolha"><p><b>Escolha a sua carta ${RAR_INI[e.premio.carta] || ''}:</b></p>
      <div class="grade">${e.opcoes.filter((id) => S.cartas[id]).map((id) => `<div class="ini-opcao">${cartaHTML(S.cartas[id], { atributos: S.atributos, pequena: true })}
        <button class="principal" data-escolher="${esc(id)}">Quero esta</button></div>`).join('')}</div></div>` : '';
    return `<article class="ini-etapa ${estado}" id="ini-e${e.etapa}">
      <header><span class="ini-e-ico">${e.liberada || e.completa ? esc(e.icone) : '🔒'}</span>
        <div><small>Etapa ${e.etapa} · nível ${e.etapa}</small><h3>${esc(e.nome)}</h3></div>${bau}</header>
      ${e.missoes.length ? `<ul class="ini-missoes">${e.missoes.map((m) => missaoHTML(m, e)).join('')}</ul>`
        : `<p class="sub ini-formatura">Chegue ao nível ${e.etapa} com todas as etapas anteriores completas.</p>`}
      <p class="ini-premio">Prêmio da etapa: <b>${premioIniTxt(e.premio)}</b></p>
      ${!e.liberada && !e.completa ? `<p class="sub ini-trava">🔒 ${e.trava === 'etapa' ? `Libera ao completar todas as missões da etapa ${e.etapa - 1}${t.nivel < e.etapa ? ` e chegar ao nível ${e.etapa}` : ''}` : `Libera no nível ${e.etapa}`}. O progresso das missões já conta!</p>` : ''}${escolha}
    </article>`;
  };
  tela.innerHTML = `<section class="ini-tela">
    <div class="painel ini-topo">
      <div class="ini-selo">🎓</div>
      <div class="ini-info">
        <h2>Passe de Iniciante ${t.formado ? '<span class="ps-tag">FORMADO</span>' : ''}</h2>
        <p class="sub">Grátis para contas novas. Faça as missões de primeiros passos, abra um baú por etapa e, no nível ${t.ate_nivel}, ganhe a formatura:
          uma carta Lendária à sua escolha e o avatar <b>${esc(t.avatar ? t.avatar.nome : 'Aprendiz Formado')}</b>.</p>
        <div class="ps-barra"><i style="width:${pctNivel}%"></i><span>Nível ${t.nivel} de ${t.ate_nivel}${nv.max || t.nivel >= t.ate_nivel ? '' : ` · ${nv.no_nivel}/${nv.precisa} XP para o próximo`}</span></div>
        <p class="ini-bonus">${t.bonus_xp ? `⭐ <b>+${t.bonus_xp}% de XP</b> em todas as partidas até o nível ${t.ate_nivel}.` : t.formado ? '✅ Você concluiu o Passe de Iniciante!' : `O bônus de XP acabou no nível ${t.ate_nivel}: falta só completar as etapas.`}
          · ${completas}/${t.etapas_total} etapas</p>
      </div>
      ${t.avatar ? `<div class="ini-avatar" title="Avatar da formatura">${avatarHTML(t.avatar, t.avatar.nome, 'av-lg')}<small>Avatar da formatura</small></div>` : ''}
    </div>
    <div class="ini-trilha">${t.etapas.map(etapaHTML).join('')}</div>
  </section>`;
  const atual = $('#ini-e' + t.etapa_atual);
  if (atual && t.etapa_atual > 1) atual.scrollIntoView({ block: 'center' });
  const fazer = async (b, acao, dados, msg) => {
    b.disabled = true;
    try {
      const r = await api('extras', acao, dados);
      if (r.usuario) atualizarPerfil(r.usuario);
      Som.tocar('premio');
      aviso(msg(r.premio), 'ok');
      desenharIniciante(r.iniciante);
      if (r.premio.carta && S.cartas[r.premio.carta]) mostrarCartaIni(r.premio.carta);
    } catch (e) { aviso(e.message); b.disabled = false; }
  };
  tela.querySelectorAll('[data-missao]').forEach((b) => (b.onclick = () => fazer(b, 'iniciante_missao', { id: b.dataset.missao },
    (p) => `+${p.moedas} moedas · +${p.xp} XP${p.nivel_subiu ? ' · subiu de nível!' : ''}`)));
  tela.querySelectorAll('[data-etapa]').forEach((b) => (b.onclick = () => fazer(b, 'iniciante_etapa', { etapa: +b.dataset.etapa },
    (p) => `Baú da etapa ${p.etapa}: +${p.moedas} moedas${p.avatar ? ' · avatar novo!' : ''}${p.opcoes ? ' · agora escolha a sua carta!' : ''}`)));
  tela.querySelectorAll('[data-escolher]').forEach((b) => (b.onclick = () => fazer(b, 'iniciante_escolher', { carta: b.dataset.escolher },
    (p) => `${nomeCarta(p.carta)} é sua! Parabéns pela formatura! 🎓`)));
  tela.querySelectorAll('[data-atalho]').forEach((b) => (b.onclick = () => atalhoIniciante(b.dataset.atalho, b)));
}

function mostrarCartaIni(id) {
  const div = document.createElement('div');
  div.id = 'ampliada';
  div.innerHTML = `<div class="amp-caixa presentes"><div class="amp-info"><h2>🎓 Prêmio do Passe de Iniciante</h2>
    <div class="grade">${cartaHTML(S.cartas[id], { atributos: S.atributos, pequena: true, nova: true })}</div>
    <button class="principal" id="amp-fechar">Legal!</button></div></div>`;
  document.body.appendChild(div);
  div.onclick = (e) => { if (e.target === div || e.target.id === 'amp-fechar') div.remove(); };
}

// Linha da faixa "Hoje" do Início.
function linhaIniciante(ini, linha) {
  if (!ini) return '';
  const txt = ini.prontos ? `${ini.prontos} prêmio(s) para resgatar!`
    : !ini.liberada ? `A etapa ${ini.etapa} libera no nível ${ini.etapa}` : ini.proxima ? `Próxima: ${esc(ini.proxima)}` : 'Abra o baú da etapa';
  return linha('🎓', `<b>Passe de Iniciante · etapa ${ini.etapa}/${ini.total}</b>`,
    `${txt}${ini.bonus_xp ? ` · <b>+${ini.bonus_xp}% XP</b> até o nível ${ini.ate_nivel}` : ''}<i class="lb-ps-barra"><span style="width:${Math.round(100 * ini.completas / ini.total)}%"></span></i>`,
    [[ini.prontos ? 'Resgatar' : 'Ver', 'ir:iniciante', !!ini.prontos]], ini.prontos ? 'pronta ini-linha' : 'ini-linha');
}
