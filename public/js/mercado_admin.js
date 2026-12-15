// Painel do admin, aba Mercado: resumo, anúncios abertos (cancelar), últimas vendas com sinais de suspeita e trocas.
// API: admin.php mercado / mercado_cancelar / troca_cancelar (lib/mercado_admin.php).

const MADM = { q: '' };

async function admMercado() {
  const j = await api('admin', 'mercado', { _get: { q: MADM.q } });
  const r = j.resumo;
  const jogLink = (id, nome) => (nome ? `<a class="pf-link" href="#admin/jogadores" data-ma-jog="${id}">${esc(nome)}</a>` : '—');
  const STT = { pendente: '⏳ pendente', aceita: '✅ aceita', recusada: '❌ recusada', cancelada: '↩️ cancelada' };
  $('#adm').innerHTML = `<div class="est-totais">${r.abertos} anúncio(s) aberto(s) · últimos 7 dias: <b>${r.vendas_7d}</b> venda(s), ${r.moedas_7d} moedas
      (taxa de ${j.config.taxa}% = ${r.taxa_7d} moedas saíram do jogo) · ${r.trocas_7d} troca(s) feita(s) · ${r.trocas_pendentes} esperando resposta</div>
    <p class="sub">Regras: taxa ${j.config.taxa}%, até ${j.config.max_anuncios} anúncios e ${j.config.max_trocas} trocas por jogador, preço até ${j.config.preco_max_vezes}× o valor de venda da raridade.
      Para mudar, use a aba Configurações.</p>
    <form class="painel linha" id="ma-busca"><input name="q" value="${esc(MADM.q)}" placeholder="Buscar carta ou jogador" style="flex:1"><button class="principal">Buscar</button></form>
    <h3>Anúncios abertos</h3>
    <table class="ranking adm-tab"><tr><th>Carta</th><th>Preço</th><th>Faixa</th><th>Vendedor</th><th>Desde</th><th></th></tr>
      ${j.abertos.map((a) => `<tr><td>${esc(a.nome)}</td><td><b>${a.preco}</b></td><td><small>${a.faixa.min}–${a.faixa.max}</small></td><td>${jogLink(a.vid, a.vendedor)}</td><td>${dataBR(a.desde)}</td>
        <td><button data-ma-cancelar="${a.id}">Cancelar</button></td></tr>`).join('') || '<tr><td colspan="6" class="sub">Nenhum.</td></tr>'}</table>
    <h3>Últimas vendas</h3>
    <table class="ranking adm-tab"><tr><th>Quando</th><th>Carta</th><th>Preço</th><th>Vendedor</th><th>Comprador</th><th>Atenção</th></tr>
      ${j.vendas.map((v) => `<tr class="${v.alertas.length ? 'ma-alerta' : ''}"><td>${dataBR(v.quando)}</td><td>${esc(v.nome)}</td><td>${v.preco} <small>(${v.faixa.min}–${v.faixa.max})</small></td>
        <td>${jogLink(v.vid, v.vendedor)}</td><td>${jogLink(v.cid, v.comprador)}</td><td>${v.alertas.map((x) => `<small class="tag erro">${esc(x)}</small>`).join(' ')}</td></tr>`).join('')
        || '<tr><td colspan="6" class="sub">Nenhuma venda ainda.</td></tr>'}</table>
    <p class="sub">"Preço no teto", "rara barata" e "mesma dupla" podem ser alguém passando moedas ou cartas de uma conta para outra. Abra a ficha do jogador para ver as contas da mesma conexão.</p>
    <h3>Trocas</h3>
    <table class="ranking adm-tab"><tr><th>Quando</th><th>De</th><th>Dá</th><th>Para</th><th>Quer</th><th>Situação</th><th></th></tr>
      ${j.trocas.map((t) => `<tr><td>${dataBR(t.criado_em)}</td><td>${esc(t.de)}</td><td>${esc(t.nome_dou)}${t.moedas ? ` + ${t.moedas} moedas` : ''}</td><td>${esc(t.para)}</td><td>${esc(t.nome_quero)}</td>
        <td>${STT[t.status] || esc(t.status)}</td><td>${t.status === 'pendente' ? `<button data-ma-troca="${t.id}">Cancelar</button>` : ''}</td></tr>`).join('') || '<tr><td colspan="7" class="sub">Nenhuma.</td></tr>'}</table>`;
  const f = $('#ma-busca');
  f.onsubmit = (e) => { e.preventDefault(); MADM.q = f.q.value.trim(); admMercado(); };
  $('#adm').querySelectorAll('[data-ma-jog]').forEach((a) => (a.onclick = () => { JOG.ficha = +a.dataset.maJog; }));
  const cancelar = (sel, acao, txt) => $('#adm').querySelectorAll(`[${sel}]`).forEach((b) => (b.onclick = async () => {
    if (!certeza(b, 'Cancelar mesmo?')) return;
    const motivo = prompt(txt) ?? '';
    try { await api('admin', acao, { id: +b.getAttribute(sel), motivo }); aviso('Cancelado. O jogador recebeu um aviso.', 'ok'); admMercado(); } catch (e) { aviso(e.message); }
  }));
  cancelar('data-ma-cancelar', 'mercado_cancelar', 'Motivo (o vendedor vê no aviso). Pode deixar em branco:');
  cancelar('data-ma-troca', 'troca_cancelar', 'Motivo (os dois veem no aviso). Pode deixar em branco:');
}
