// Desenho das cartas (arte gerada, sem imagens externas).
// Elementos e habilidades vêm do servidor (catálogo) e são guardados aqui.
const DADOS = { elementos: {}, habilidades: {} };
const fmt = (n) => (Math.round(n * 10) / 10).toLocaleString('pt-BR');
const RARIDADE_NOME = { comum: 'Comum', incomum: 'Incomum', rara: 'Rara', epica: 'Épica', lendaria: 'Lendária' };

function esc(s) {
  return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function iniciais(nome) {
  const p = nome.replace(/[^\p{L}\p{N} ]/gu, '').split(/\s+/).filter(Boolean);
  return (p.length > 1 ? p[0][0] + p[p.length - 1][0] : (p[0] || '?').slice(0, 2)).toUpperCase();
}

/**
 * HTML de uma carta.
 * opcoes: { atributos, clicavel, destaque (id do atributo), efetivo (valor com bônus), resultado ('vitoria'|'derrota'|'empate'),
 *           qtd, pequena, nova, selo (texto no canto) }
 */
function cartaHTML(c, o = {}) {
  const v = c.visual || { cor1: '#334155', cor2: '#64748b', emblema: '★' };
  const linhas = (o.atributos || []).map((a) => {
    const cls = ['attr'];
    if (o.destaque === a.id) cls.push('destaque', o.resultado || '');
    const tag = o.clicavel ? 'button' : 'div';
    return `<${tag} class="${cls.join(' ')}" data-atributo="${a.id}">
      <span>${esc(a.nome)}</span><b>${o.destaque === a.id && o.efetivo != null && o.efetivo != c.valores[a.id]
        ? `<s>${esc(c.valores[a.id])}</s> ${fmt(o.efetivo)}` : esc(c.valores[a.id])}${esc(a.unidade)}</b></${tag}>`;
  }).join('');
  const el = DADOS.elementos[c.elemento];
  const hab = DADOS.habilidades[c.habilidade];
  return `<div class="carta r-${c.raridade}${o.pequena ? ' pequena' : ''}${o.clicavel ? ' escolhendo' : ''}" data-id="${esc(c.id)}">
    <div class="c-topo"><span class="c-codigo">${esc(c.codigo)}</span><span class="c-rar">${RARIDADE_NOME[c.raridade]}</span></div>
    <div class="c-arte" style="--c1:${esc(v.cor1)};--c2:${esc(v.cor2)}">
      <span class="c-iniciais">${esc(iniciais(c.nome))}</span>
      ${c.imagem ? `<img class="c-img" src="${esc(c.imagem)}" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">` : ''}
      <span class="c-emblema">${esc(v.emblema)}</span>
      ${el ? `<span class="c-elemento el-${esc(el.id)}" title="${esc(el.nome)}: +${DADOS.bonus || 10}% contra ${esc((DADOS.elementos[el.vence] || {}).nome)}">${esc(el.icone)}</span>` : ''}
      ${o.selo ? `<span class="c-selo">${esc(o.selo)}</span>` : ''}
      ${c.mestra ? '<span class="c-mestra" title="Vence qualquer carta, menos as do grupo A">MESTRA</span>' : ''}
      ${o.qtd > 1 ? `<span class="c-qtd">x${o.qtd}</span>` : ''}
      ${o.nova ? '<span class="c-nova">NOVA!</span>' : ''}
    </div>
    <div class="c-nome">${esc(c.nome)}</div>
    <div class="c-titulo">${esc(c.titulo)}</div>
    ${linhas ? `<div class="c-attrs">${linhas}</div>` : ''}
    ${hab && !o.semHab ? `<div class="c-hab${o.habUsada ? ' usada' : ''}" title="${esc(hab.descricao)}"><b>⚡${hab.custo} ${esc(hab.nome)}</b> <span>${esc(hab.descricao)}</span></div>` : ''}
  </div>`;
}

function versoHTML(texto = '') {
  return `<div class="carta verso"><div class="verso-logo">DUELO<br>DE<br>CARTAS</div>${texto ? `<div class="verso-txt">${esc(texto)}</div>` : ''}</div>`;
}
