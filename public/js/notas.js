// Notas da atualização: o admin planeja ajustes de cartas com data, escreve as notas e avisa os jogadores antes.
// Jogador: tela #notas, aviso no Início (uma vez por atualização) e linha na faixa "Hoje".
// Admin: aba "📅 Atualizações" nas Estatísticas e "Colocar na atualização" no painel de ajuste da carta.
const quandoAtu = (unix) => new Date(unix * 1000).toLocaleString('pt-BR', { weekday: 'short', day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
const ATU_STATUS = { rascunho: '✏️ Rascunho (só você vê)', agendada: '📢 Avisada aos jogadores', aplicada: '✅ Aplicada', cancelada: '✖ Cancelada' };

function atuNomeCampo(k, c) {
  if (k === 'golpe_valor') return `Golpe${c && c.habilidade ? ` "${c.habilidade.nome}"` : ''}: força`;
  if (k === 'golpe_custo') return `Golpe${c && c.habilidade ? ` "${c.habilidade.nome}"` : ''}: custo`;
  if (k === 'espirito' && c && c.visual && c.visual.sexto) return c.visual.sexto;
  return nomeAtributo(k);
}
// mais forte (verde) ou mais fraca (vermelho): custo maior deixa a carta mais fraca
const atuSobe = (i) => (i.depois > i.antes) !== (i.campo === 'golpe_custo');
const atuFmt = (k, v) => (k === 'golpe_valor' ? `${(+v).toLocaleString('pt-BR')}%` : k === 'golpe_custo' ? `${v} ⚡` : String(v));

// Mudanças agrupadas por carta. remover = admin pode tirar cada mudança.
function atuMudancasHTML(itens, remover = false) {
  if (!itens.length) return '<p class="sub">Nenhuma mudança de carta ainda.</p>';
  const porCarta = {};
  itens.forEach((i) => (porCarta[i.carta] = porCarta[i.carta] || []).push(i));
  return `<div class="atu-cartas">${Object.entries(porCarta).map(([id, lista]) => {
    const c = S.cartas[id];
    const forte = lista.filter(atuSobe).length, fraca = lista.length - forte;
    const tag = forte && !fraca ? '<span class="atu-tag sobe">▲ mais forte</span>' : fraca && !forte ? '<span class="atu-tag desce">▼ mais fraca</span>' : '<span class="atu-tag">⇅ mudou</span>';
    return `<div class="atu-carta">${miniCarta(c)}<div class="atu-carta-info">
      <b>${esc(c ? c.nome : id)}</b>${c && c.versao ? ` <small>${esc(c.versao)}</small>` : ''} ${tag}<br><small class="sub">${c ? esc(c.titulo) : ''}</small>
      <ul>${lista.map((i) => `<li><span>${esc(atuNomeCampo(i.campo, c))}</span> ${atuFmt(i.campo, i.antes)} → <b class="${atuSobe(i) ? 'aj-sobe' : 'aj-desce'}">${atuFmt(i.campo, i.depois)} ${atuSobe(i) ? '▲' : '▼'}</b>
        ${i.motivo && remover ? `<small class="sub"> · ${esc(i.motivo)}</small>` : ''}${remover ? ` <button class="discreto atu-tirar" data-atu-tirar="${i.id}" title="Tirar esta mudança">✕</button>` : ''}</li>`).join('')}</ul>
    </div></div>`;
  }).join('')}</div>`;
}
const atuNotasHTML = (t) => (t ? `<div class="atu-notas">${esc(t).replace(/\n/g, '<br>')}</div>` : '');

// ---------- Jogador ----------
async function telaNotas() {
  tela.innerHTML = '<p class="sub">Carregando...</p>';
  let j;
  try { j = await api('extras', 'atualizacoes', { _get: {} }); } catch (e) { aviso(e.message); return; }
  const bloco = (a, futura) => `<div class="painel atu ${futura ? 'futura' : ''}">
    <div class="atu-topo"><h2>${futura ? '📢' : '📝'} ${esc(a.titulo)}</h2>
      <span class="atu-quando">${futura ? `Entra em vigor <b>${quandoAtu(a.vigor)}</b><small>faltam ${tempoRestante(a.segundos) || 'menos de 1h'}</small>` : `Em vigor desde ${quandoAtu(a.vigor)}`}</span></div>
    ${atuNotasHTML(a.notas)}
    <h4>Cartas que mudam (${new Set(a.itens.map((i) => i.carta)).size})</h4>${atuMudancasHTML(a.itens)}</div>`;
  tela.innerHTML = `<section><div class="cabecalho"><h2>Notas da atualização</h2></div>
    <p class="sub">Aqui ficam os ajustes de equilíbrio das cartas. As mudanças são avisadas antes de entrar em vigor, para você se preparar e mexer no deck.</p>
    ${j.proximas.length ? `<h3>Próximas mudanças</h3>${j.proximas.map((a) => bloco(a, true)).join('')}` : ''}
    ${j.aplicadas.length ? `<h3>Já em vigor</h3>${j.aplicadas.map((a) => bloco(a, false)).join('')}` : ''}
    ${!j.proximas.length && !j.aplicadas.length ? '<p class="sub">Nenhuma atualização ainda.</p>' : ''}</section>`;
}

// Aviso no Início: uma vez por atualização (quando é avisada e quando entra em vigor).
function avisoAtualizacao(a) {
  if (!a || document.querySelector('#ampliada')) return;
  const chave = `atu_vista_${a.id}_${a.status}`;
  if (localStorage.getItem(chave)) return;
  localStorage.setItem(chave, '1');
  if (a.status === 'aplicada') recarregarCatalogo().catch(() => {}); // cartas com os valores novos
  janelaLobby(`<h2>${a.status === 'agendada' ? '📢 Vem aí uma atualização!' : '📝 Atualização em vigor!'}</h2>
    <p class="lb-ev-valor">${esc(a.titulo)}</p>
    <p>${a.status === 'agendada' ? `A partir de <b>${quandoAtu(a.vigor)}</b>, ${a.cartas} carta${a.cartas > 1 ? 's mudam' : ' muda'} de valores. Veja o que muda e prepare o seu deck.`
      : `${a.cartas} carta${a.cartas > 1 ? 's mudaram' : ' mudou'} de valores. Veja as notas para saber o que mudou.`}</p>
    <div class="lb-janela-bts"><button class="principal" data-ir="notas" data-fechar>Ver as notas</button><button data-fechar>Depois</button></div>`);
}

// ---------- Admin: aba de atualizações ----------
const atuDataLocal = (unix) => { const d = new Date(unix * 1000); d.setMinutes(d.getMinutes() - d.getTimezoneOffset()); return d.toISOString().slice(0, 16); };
const atuLerData = (v) => Math.floor(new Date(v).getTime() / 1000);

async function estAtualizacoesAba(c, abrir = null) {
  c.innerHTML = '<p class="sub">Carregando as atualizações…</p>';
  let j;
  try { j = await api('admin', 'atualizacoes', { _get: {} }); } catch (e) { c.innerHTML = `<p class="sub">${esc(e.message)}</p>`; return; }
  desenharAtuAdmin(c, j.atualizacoes, abrir);
}
function desenharAtuAdmin(c, lista, abrir = null) {
  const amanha = new Date(); amanha.setDate(amanha.getDate() + 3); amanha.setHours(12, 0, 0, 0);
  const form = (a) => `<div class="atu-form">
      <label>Título <input data-f="titulo" maxlength="80" value="${esc(a ? a.titulo : '')}" placeholder="Ex.: Equilíbrio de dezembro" ${a && a.status === 'aplicada' ? 'disabled' : ''}></label>
      <label>Entra em vigor <input data-f="vigor" type="datetime-local" value="${atuDataLocal(a ? a.vigor : amanha.getTime() / 1000)}" ${a && a.status === 'aplicada' ? 'disabled' : ''}></label>
      <label class="atu-form-notas">Notas para os jogadores <textarea data-f="notas" rows="5" maxlength="5000" placeholder="Explique o que muda e por quê. Ex.: O Goku vencia 70% das rodadas com Força, então a Força dele caiu de 95 para 90.">${esc(a ? a.notas : '')}</textarea></label></div>`;
  const ler = (el) => ({ titulo: el.querySelector('[data-f=titulo]').value, notas: el.querySelector('[data-f=notas]').value, vigor: atuLerData(el.querySelector('[data-f=vigor]').value) });
  const aberta = (a) => a.status === 'rascunho' || a.status === 'agendada';
  const card = (a) => `<details class="painel atu-adm ${a.status}" data-atu="${a.id}" ${abrir === a.id || (abrir === null && aberta(a)) ? 'open' : ''}>
      <summary><b>${esc(a.titulo)}</b> <span class="atu-st">${ATU_STATUS[a.status]}</span>
        <small class="sub">${a.status === 'aplicada' ? 'aplicada' : 'vale'} ${quandoAtu(a.vigor)} · ${new Set(a.itens.map((i) => i.carta)).size} carta(s)</small></summary>
      ${a.status === 'cancelada' ? atuMudancasHTML(a.itens) : `${form(a)}
      <div class="aj-acoes"><button data-atu-salvar>💾 Salvar texto e data</button>
        ${a.status === 'rascunho' ? '<button class="principal" data-atu-st="agendada">📢 Publicar aviso aos jogadores</button>' : ''}
        ${a.status === 'agendada' ? '<button data-atu-st="rascunho">Esconder dos jogadores (rascunho)</button>' : ''}
        ${aberta(a) ? '<button data-atu-aplicar>⚡ Aplicar agora</button><button class="discreto" data-atu-st="cancelada">Cancelar atualização</button>' : ''}
        <a href="#notas" class="discreto">Ver como o jogador vê ↗</a></div>
      <h4>Mudanças</h4>${atuMudancasHTML(a.itens, aberta(a))}
      ${aberta(a) ? '<p class="sub">Para colocar mudanças: clique numa carta nas outras abas, mude os números e escolha esta atualização em "Quando vale".</p>' : ''}`}
    </details>`;
  c.innerHTML = `<p class="sub est-dica">📅 Planeje os ajustes com data: crie a atualização, coloque as mudanças das cartas, escreva as notas e publique o aviso.
      Os jogadores veem as notas e quanto falta, e na data as mudanças entram sozinhas (e aparecem na aba 📝 Ajustes, onde dá para desfazer).</p>
    <details class="painel atu-nova" ${lista.some(aberta) ? '' : 'open'}><summary><b>+ Nova atualização</b></summary>${form(null)}
      <div class="aj-acoes"><button class="principal" id="atu-criar">Criar (começa como rascunho)</button></div></details>
    ${lista.map(card).join('') || ''}`;
  const acao = async (fn) => { try { const r = await fn(); if (r && r.atualizacoes) desenharAtuAdmin(c, r.atualizacoes, r.abrir ?? null); } catch (e) { aviso(e.message); } };
  c.querySelector('#atu-criar').onclick = () => acao(async () => {
    const r = await api('admin', 'atu_criar', ler(c.querySelector('.atu-nova')));
    aviso('Atualização criada. Agora coloque as mudanças das cartas.', 'ok');
    return { ...r, abrir: r.id };
  });
  c.querySelectorAll('[data-atu]').forEach((el) => {
    const id = +el.dataset.atu;
    const b = (sel, fn) => el.querySelectorAll(sel).forEach((x) => (x.onclick = () => acao(() => fn(x))));
    b('[data-atu-salvar]', async () => { const r = await api('admin', 'atu_editar', { id, ...ler(el) }); aviso('Salvo.', 'ok'); return { ...r, abrir: id }; });
    b('[data-atu-st]', async (x) => {
      const st = x.dataset.atuSt;
      if (st === 'cancelada' && !confirm('Cancelar esta atualização? As mudanças planejadas não vão valer.')) return null;
      if (st === 'agendada') await api('admin', 'atu_editar', { id, ...ler(el) }); // salva o texto antes de publicar
      const r = await api('admin', 'atu_status', { id, status: st });
      aviso(st === 'agendada' ? 'Aviso publicado: os jogadores já veem as notas.' : st === 'cancelada' ? 'Atualização cancelada.' : 'Voltou para rascunho.', 'ok');
      return { ...r, abrir: id };
    });
    b('[data-atu-aplicar]', async () => {
      if (!confirm('Aplicar as mudanças agora, sem esperar a data?')) return null;
      const r = await api('admin', 'atu_aplicar', { id });
      await recarregarCatalogo().catch(() => {}); // as cartas com os valores novos
      aviso(`Atualização aplicada (${r.mudou} mudança${r.mudou === 1 ? '' : 's'}).`, 'ok');
      return { ...r, abrir: id };
    });
    b('[data-atu-tirar]', async (x) => ({ ...(await api('admin', 'atu_tirar', { item: +x.dataset.atuTirar })), abrir: id }));
  });
}
