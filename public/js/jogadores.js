// Painel do admin, aba Jogadores: busca com páginas, ficha do jogador e ações (bloquear, código de senha, admin).
// API: admin.php jogadores / jogador / bloquear / desbloquear / codigo_senha / definir_admin (lib/jogadores_admin.php).

const JOG = { q: '', ordem: 'nome', filtro: '', pagina: 1, ficha: null };

async function admJogadores() {
  const j = await api('admin', 'jogadores', { _get: { q: JOG.q, ordem: JOG.ordem, filtro: JOG.filtro, pagina: JOG.pagina } });
  JOG.pagina = j.pagina;
  const visto = (v) => (v ? dataBR(v) : '—');
  $('#adm').innerHTML = `<div id="jog-ficha"></div>
    <form class="painel linha" id="jog-busca">
      <input name="q" value="${esc(JOG.q)}" placeholder="Buscar por nome ou e-mail" style="flex:1">
      <select name="filtro">${Object.entries({ '': 'Todos', bloqueados: '⛔ Bloqueados', admins: '🛡️ Admins' }).map(([k, n]) => `<option value="${k}" ${k === JOG.filtro ? 'selected' : ''}>${n}</option>`).join('')}</select>
      <select name="ordem">${Object.entries({ nome: 'Nome (A-Z)', recentes: 'Contas mais novas', visto: 'Jogou por último', moedas: 'Mais moedas', pontos: 'Mais pontos' }).map(([k, n]) => `<option value="${k}" ${k === JOG.ordem ? 'selected' : ''}>${n}</option>`).join('')}</select>
      <button class="principal">Buscar</button></form>
    <p class="sub">${j.total} jogador(es)${JOG.q ? ` com "${esc(JOG.q)}"` : ''}. Clique no nome para abrir a ficha.</p>
    <table class="ranking adm-tab"><tr><th>Jogador</th><th>E-mail</th><th>Moedas</th><th>Cartas</th><th>Pontos</th><th>V/D</th><th>Último acesso</th><th>Desde</th></tr>
    ${j.jogadores.map((u) => `<tr><td><a href="#" data-jog="${u.id}"><b>${esc(u.nome)}</b></a>${u.admin ? ' <small class="tag">admin</small>' : ''}${u.bloqueado ? ' <small class="tag erro">bloqueado</small>' : ''}</td>
      <td>${esc(u.email)}</td><td>${u.moedas}</td><td>${u.cartas}</td><td>${u.pontos}</td><td>${u.vitorias}/${u.derrotas}</td><td>${visto(u.visto_em)}</td><td>${dataBR(u.criado_em)}</td></tr>`).join('')
      || '<tr><td colspan="8" class="sub">Ninguém encontrado.</td></tr>'}</table>
    ${j.paginas > 1 ? `<div class="linha jog-pags"><button data-pag="${j.pagina - 1}" ${j.pagina <= 1 ? 'disabled' : ''}>← Anterior</button>
      <span>Página ${j.pagina} de ${j.paginas}</span><button data-pag="${j.pagina + 1}" ${j.pagina >= j.paginas ? 'disabled' : ''}>Próxima →</button></div>` : ''}`;
  const f = $('#jog-busca');
  f.onsubmit = (e) => { e.preventDefault(); Object.assign(JOG, { q: f.q.value.trim(), filtro: f.filtro.value, ordem: f.ordem.value, pagina: 1 }); admJogadores(); };
  f.filtro.onchange = f.ordem.onchange = () => f.requestSubmit();
  $('#adm').querySelectorAll('[data-pag]').forEach((b) => (b.onclick = () => { JOG.pagina = +b.dataset.pag; admJogadores(); }));
  $('#adm').querySelectorAll('[data-jog]').forEach((a) => (a.onclick = (e) => { e.preventDefault(); fichaJogador(+a.dataset.jog); }));
  if (JOG.ficha) fichaJogador(JOG.ficha, false);
}

async function fichaJogador(id, rolar = true) {
  JOG.ficha = id;
  const box = $('#jog-ficha');
  if (!box) return;
  let j;
  try { j = await api('admin', 'jogador', { _get: { id } }); } catch (e) { aviso(e.message); JOG.ficha = null; box.innerHTML = ''; return; }
  const u = j.jogador;
  const eu = S.usuario.id === u.id;
  const resN = { vitoria: '✅ Vitória', derrota: '❌ Derrota', empate: '➖ Empate' };
  const quando = (t) => new Date(t * 1000).toLocaleString('pt-BR');
  box.innerHTML = `<div class="painel jog-ficha">
    <div class="linha" style="justify-content:space-between"><h3>${esc(u.nome)} ${u.admin ? '<small class="tag">admin</small>' : ''} ${u.bloqueado ? '<small class="tag erro">bloqueado</small>' : ''}</h3>
      <button type="button" id="jog-fechar">✕ Fechar ficha</button></div>
    <p class="sub">${esc(u.email)} · conta criada em ${dataBR(u.criado_em)} · último acesso ${u.visto_em ? dataBR(u.visto_em) : '—'}</p>
    <div class="est-totais">Nível <b>${u.nivel}</b> · <b>${u.moedas}</b> moedas · <b>${u.pontos}</b> pontos · ${u.vitorias}V / ${u.derrotas}D / ${u.empates}E ·
      <b>${u.cartas}</b> cartas (${u.distintas} diferentes: ${Object.entries(j.por_raridade).map(([r, n]) => `${n} ${RARIDADE_NOME[r] || r}`).join(', ') || 'nenhuma'})</div>
    ${u.bloqueado ? `<p class="aviso-bloqueio">⛔ Bloqueado ${u.permanente ? 'sem data para acabar' : 'até ' + dataBR(u.bloqueado_ate)}. Motivo: ${esc(u.bloqueio_motivo || '')}</p>` : ''}

    <h4>Ações</h4>
    <div class="linha jog-acoes">
      ${u.bloqueado ? '<button id="jog-desbloq" class="principal">Desbloquear</button>'
        : eu || u.admin ? '<small class="sub">Contas de admin não podem ser bloqueadas.</small>'
        : `<select id="jog-dias">${[[1, '1 dia'], [3, '3 dias'], [7, '7 dias'], [30, '30 dias'], [0, 'Para sempre']].map(([d, n]) => `<option value="${d}">${n}</option>`).join('')}</select>
          <input id="jog-motivo" maxlength="255" placeholder="Motivo (o jogador vê ao tentar entrar)" style="flex:1"><button id="jog-bloq">⛔ Bloquear</button>`}
    </div>
    <div class="linha jog-acoes">
      <button id="jog-cod">🔑 Gerar código para trocar a senha</button>
      ${eu ? '' : `<button id="jog-adm">${u.admin ? 'Tirar admin' : 'Tornar admin'}</button>`}
      <a class="adm-link" href="#admin/enviar">🎁 Enviar cartas ou moedas</a>
      <a class="adm-link" href="#perfil/${encodeURIComponent(u.nome)}">Perfil público ↗</a>
    </div>
    <div id="jog-cod-res">${j.codigo_expira ? `<small class="sub">Já existe um código válido até ${dataBR(j.codigo_expira)} (gerar outro troca o anterior).</small>` : ''}</div>

    <div class="jog-colunas">
      <div><h4>Cartas mais raras</h4>${j.raras.map((c) => `<div><small>${RARIDADE_NOME[S.cartas[c.id]?.raridade] || ''}</small> ${esc(nomeCarta(c.id))}${c.qtd > 1 ? ` ×${c.qtd}` : ''}</div>`).join('') || '<small class="sub">nenhuma</small>'}</div>
      <div><h4>Contas na mesma conexão (30 dias)</h4>${j.mesma_conexao.map((o) => `<div><a href="#" data-jog-f="${o.id}">${esc(o.nome)}</a>${o.bloqueado ? ' <small class="tag erro">bloqueado</small>' : ''}</div>`).join('') || '<small class="sub">nenhuma</small>'}
        <small class="sub">Pode ser a mesma casa ou a mesma rede (escola, trabalho). Elas não negociam nem se enfrentam no Online.</small></div>
    </div>

    <h4>Últimas partidas</h4>
    <table class="ranking adm-tab"><tr><th>Quando</th><th>Modo</th><th>Contra</th><th>Resultado</th><th></th></tr>
      ${j.partidas.map((p) => `<tr><td>${dataBR(p.quando)}</td><td>${esc(p.modo)}</td><td>${esc(p.oponente)}</td><td>${resN[p.resultado] || p.resultado}${p.motivo === 'desistencia' ? ' (desistiu)' : p.motivo === 'abandono' ? ' (abandono)' : ''}</td>
        <td><a href="#replay/${p.id}">▶ Replay</a></td></tr>`).join('') || '<tr><td colspan="5" class="sub">Nenhuma partida.</td></tr>'}</table>

    <h4>Compras com dinheiro</h4>
    ${j.compras.length ? `<table class="ranking adm-tab"><tr><th>Quando</th><th>Produto</th><th>Valor</th><th>Situação</th></tr>
      ${j.compras.map((c) => `<tr><td>${quando(c.criado)}</td><td>${String(c.produto).startsWith('moedas-') ? '🪙 Moedas' : '👑 Passe premium'}</td><td>R$ ${Number(c.valor).toFixed(2).replace('.', ',')}</td>
        <td>${typeof COMPRA_STATUS !== 'undefined' ? COMPRA_STATUS[c.status] || esc(c.status) : esc(c.status)}${c.obs ? `<br><small>${esc(c.obs)}</small>` : ''}</td></tr>`).join('')}</table>` : '<p class="sub">Nenhuma.</p>'}

    <h4>Mercado (anúncios abertos)</h4>
    ${j.anuncios.length ? j.anuncios.map((a) => `<div>${esc(nomeCarta(a.carta_id))} por <b>${a.preco}</b> moedas <small class="sub">desde ${dataBR(a.criado_em)}</small></div>`).join('') : '<p class="sub">Nenhum.</p>'}

    <h4>Tentativas barradas (proteção contra trapaça)</h4>
    ${j.suspeitas.length ? j.suspeitas.map((s) => `<div><small>${quando(s.criado)}</small> ${esc(s.tipo)}${s.outra ? ` com <b>${esc(s.outra)}</b>` : ''} <small class="sub">${esc(s.obs)}</small></div>`).join('') : '<p class="sub">Nenhuma.</p>'}

    <h4>Presentes recebidos</h4>
    ${j.presentes.length ? j.presentes.map((p) => `<div><small>${dataBR(p.criado_em)}</small> ${esc(p.mensagem)}${p.moedas ? ` · ${p.moedas} moedas` : ''}${p.carta_id ? ` · ${esc(nomeCarta(p.carta_id))}${p.quantidade > 1 ? ' ×' + p.quantidade : ''}` : ''}</div>`).join('') : '<p class="sub">Nenhum.</p>'}
  </div>`;
  if (rolar) box.scrollIntoView({ behavior: 'smooth' });
  $('#jog-fechar').onclick = () => { JOG.ficha = null; box.innerHTML = ''; };
  box.querySelectorAll('[data-jog-f]').forEach((a) => (a.onclick = (e) => { e.preventDefault(); fichaJogador(+a.dataset.jogF); }));
  const acao = async (nome, dados, msg) => {
    try { await api('admin', nome, { id: u.id, ...dados }); aviso(msg, 'ok'); admJogadores(); } catch (e) { aviso(e.message); }
  };
  const bq = $('#jog-bloq');
  if (bq) bq.onclick = () => {
    if (!$('#jog-motivo').value.trim()) { aviso('Escreva o motivo do bloqueio.'); return; }
    if (!certeza(bq, '⛔ Confirmar bloqueio?')) return;
    acao('bloquear', { dias: +$('#jog-dias').value, motivo: $('#jog-motivo').value }, `${u.nome} foi bloqueado.`);
  };
  const db = $('#jog-desbloq');
  if (db) db.onclick = () => acao('desbloquear', {}, `${u.nome} foi desbloqueado.`);
  const ad = $('#jog-adm');
  if (ad) ad.onclick = () => { if (certeza(ad)) acao('definir_admin', { admin: !u.admin }, u.admin ? 'Admin retirado.' : `${u.nome} agora é admin.`); };
  $('#jog-cod').onclick = async () => {
    try {
      const r = await api('admin', 'codigo_senha', { id: u.id });
      $('#jog-cod-res').innerHTML = `<div class="painel jog-codigo">Código para <b>${esc(u.nome)}</b>: <b class="jog-cod">${esc(r.codigo)}</b><br>
        <small>Passe para o jogador (WhatsApp, por exemplo). Na tela de entrar, ele clica em <b>Esqueci a senha</b>, digita o nome ou e-mail, este código e a senha nova.
        Vale por 24 horas e uma vez só. Este código não aparece de novo: anote agora.</small></div>`;
    } catch (e) { aviso(e.message); }
  };
}
