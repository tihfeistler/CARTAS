// Desenho das cartas (arte gerada, sem imagens externas).
// Elementos e habilidades vêm do servidor (catálogo) e são guardados aqui.
const DADOS = { elementos: {}, efeitos: {} };
const fmt = (n) => (Math.round(n * 10) / 10).toLocaleString('pt-BR');
const RARIDADE_NOME = { comum: 'Comum', incomum: 'Incomum', rara: 'Rara', epica: 'Épica', lendaria: 'Lendária', mitica: 'Mítica', divina: 'Divina' };

function esc(s) {
  return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function iniciais(nome) {
  const p = nome.replace(/[^\p{L}\p{N} ]/gu, '').split(/\s+/).filter(Boolean);
  return (p.length > 1 ? p[0][0] + p[p.length - 1][0] : (p[0] || '?').slice(0, 2)).toUpperCase();
}

/**
 * Avatar (a bolinha do perfil). av = {tipo:'inicial'} | {tipo:'carta', carta} | {tipo:'item', imagem, icone, cor1, cor2, nome}.
 * Sem imagem, o item é desenhado com o ícone e as cores (degradê); a carta usa a arte dela recortada em círculo.
 * cls: tamanho (av-sm, av-md, av-lg) ou av-fill (ocupa a caixa onde está).
 */
function avatarHTML(av, nome = '', cls = '') {
  av = av || { tipo: 'inicial' };
  const tit = nome ? ` title="${esc(nome)}"` : '';
  if (av.tipo === 'carta') {
    const c = (typeof S !== 'undefined' && S.cartas && S.cartas[av.carta]) || null;
    if (c) {
      const v = c.visual || {};
      return c.imagem
        ? `<span class="avatar av-carta ${cls}"${tit} style="background-image:url('${esc(c.mini || c.imagem)}')"></span>`
        : `<span class="avatar av-carta ${cls}"${tit} style="background:linear-gradient(160deg,${esc(corOkAv(v.cor1, '#333'))},${esc(corOkAv(v.cor2, '#555'))})"><i class="av-ico">${esc(v.emblema || '★')}</i></span>`;
    }
  }
  if (av.tipo === 'item' || av.tipo === 'avatar') {
    if (av.imagem) return `<span class="avatar av-item ${cls}"${tit} style="background-image:url('${esc(av.imagem)}')"></span>`;
    const c1 = corOkAv(av.cor1, '#7c3aed'), c2 = corOkAv(av.cor2, '#0f172a');
    return `<span class="avatar av-item ${cls}"${tit} style="background:radial-gradient(circle at 50% 38%, ${c1} 0%, color-mix(in srgb, ${c1} 45%, ${c2}) 48%, ${c2} 100%)"><i class="av-ico">${esc(av.icone || '★')}</i></span>`;
  }
  return `<span class="avatar av-inicial ${cls}"${tit}><b>${esc(iniciais(nome || '?'))}</b></span>`;
}
const corOkAv = (c, pad) => (/^#[0-9a-f]{6}$/i.test(c || '') ? c : pad);

/**
 * HTML de uma carta.
 * opcoes: { atributos, clicavel, destaque (id do atributo), efetivo (valor com bônus), resultado ('vitoria'|'derrota'|'empate'),
 *           qtd, pequena, nova, selo (texto no canto), estrelas (1 a 5) }
 */
const CURTO = { forca: 'FOR', velocidade: 'VEL', poder: 'TEC', inteligencia: 'INT', resistencia: 'RES', espirito: 'AUR' };

// Nome do atributo nesta carta: o 6º (espirito) é a energia do anime (Chakra, Ki, Haki...).
function nomeAtr(c, a) {
  const v = (c && c.visual) || {};
  if (a.id === 'espirito' && v.sexto) {
    return { nome: v.sexto, curto: v.sexto_curto || v.sexto.slice(0, 3).toUpperCase(),
      dica: `${v.sexto}: a energia de ${c.titulo || 'este anime'}. Enfrenta a energia de qualquer anime (Chakra × Ki, Haki × Cosmo...).` };
  }
  const dica = a.id === 'espirito' ? 'Aura: a energia do personagem. Enfrenta a energia de qualquer anime.' : a.nome;
  return { nome: a.nome, curto: CURTO[a.id] || a.nome.slice(0, 3).toUpperCase(), dica };
}

// Imagem leve (miniatura) nas cartas pequenas e em qualquer carta no celular; a carta grande usa a imagem inteira.
const CELULAR = window.matchMedia('(max-width: 700px)');
function imagemLeve(c, o = {}) {
  if (!c.mini || o.grande) return c.imagem;
  return o.pequena || CELULAR.matches ? c.mini : c.imagem;
}

function cartaHTML(c, o = {}) {
  const v = c.visual || { cor1: '#334155', cor2: '#64748b', emblema: '★' };
  const linhas = (o.atributos || []).map((a) => {
    const cls = ['attr'];
    if (o.destaque === a.id) cls.push('destaque', o.resultado || '');
    const tag = o.clicavel ? 'button' : 'div';
    const n = nomeAtr(c, a);
    if (a.id === 'espirito') cls.push('energia');
    return `<${tag} class="${cls.join(' ')}" data-atributo="${a.id}" title="${esc(n.dica)}">
      <span class="n-longo">${esc(n.nome)}</span><span class="n-curto">${esc(n.curto)}</span><b>${o.destaque === a.id && o.efetivo != null && o.efetivo != c.valores[a.id]
        ? `<s>${esc(c.valores[a.id])}</s> ${fmt(o.efetivo)}` : esc(c.valores[a.id])}${esc(a.unidade)}</b></${tag}>`;
  }).join('');
  const el = DADOS.elementos[c.elemento];
  const hab = c.habilidade;
  const cls = ['carta', 'r-' + c.raridade];
  if (o.pequena) cls.push('pequena');
  if (o.grande) cls.push('grande');
  if (o.clicavel) cls.push('escolhendo');
  return `<div class="${cls.join(' ')}" data-id="${esc(c.id)}">
    <div class="c-arte" style="--c1:${esc(v.cor1)};--c2:${esc(v.cor2)}">
      <span class="c-iniciais">${esc(iniciais(c.nome))}</span>
      ${c.imagem ? `<img class="c-img" src="${esc(imagemLeve(c, o))}" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer" onerror="${c.mini ? `if(this.src.indexOf('${esc(c.imagem)}')<0){this.src='${esc(c.imagem)}'}else{this.remove()}` : 'this.remove()'}">` : ''}
      <div class="c-topo"><span class="c-codigo">${esc(c.codigo)}</span><span class="c-rar">${RARIDADE_NOME[c.raridade]}</span></div>
      ${o.selo ? `<span class="c-selo">${esc(o.selo)}</span>` : ''}
      ${c.mestra ? '<span class="c-mestra" title="Mestre: vence qualquer carta, menos as do grupo A">★ MESTRE</span>' : ''}
      ${o.qtd > 1 ? `<span class="c-qtd">x${o.qtd}</span>` : ''}
      ${o.estrelas > 1 ? `<span class="c-estrelas" title="${o.estrelas - 1} estrela(s) de fusão: +${fmt((o.estrelas - 1) * (DADOS.bonus_estrela || 0.6))}% em todos os atributos">${'★'.repeat(o.estrelas - 1)}</span>` : ''}
      ${o.nova ? '<span class="c-nova">NOVA!</span>' : ''}
      ${o.grande ? '' : `<button class="c-zoom" data-ampliar="${esc(c.id)}" title="Ver carta grande">⤢</button>`}
      <div class="c-rodape">
        <div><div class="c-nome">${esc(c.nome)}</div>${c.versao ? `<div class="c-versao">${esc(c.versao)}</div>` : ''}<div class="c-titulo">${esc(v.emblema)} ${esc(c.titulo)}</div></div>
        ${el ? `<span class="c-elemento el-${esc(el.id)}" title="${esc(el.nome)}: +${fmt(DADOS.bonus || 1.5)}% contra ${esc((DADOS.elementos[el.vence] || {}).nome)}">${esc(el.icone)}</span>` : ''}
      </div>
    </div>
    ${linhas ? `<div class="c-attrs">${linhas}</div>` : ''}
    ${hab && !o.semHab ? `<div class="c-hab${o.habUsada ? ' usada' : ''}" title="${esc(o.habUsada ? 'Golpe já usado nesta partida: cada carta usa o golpe só 1 vez por partida.' : hab.descricao + ' Uma vez por partida.')}">${o.habUsada ? '<em class="hab-usado">USADO</em>' : ''}<b>⚡${hab.custo} ${esc(hab.nome)}</b> <span>${esc(hab.descricao)}</span></div>` : ''}
  </div>`;
}

// Outras versões do mesmo personagem (ex.: Goku, Goku Super Saiyajin 2...).
function versoesHTML(c) {
  const todas = (typeof S !== 'undefined' && S.catalogo ? S.catalogo.cartas : []).filter((x) => x.personagem === c.personagem && x.id !== c.id)
    .sort((a, b) => Object.values(a.valores).reduce((s, v) => s + v, 0) - Object.values(b.valores).reduce((s, v) => s + v, 0));
  if (!todas.length) return '';
  return `<p class="amp-versoes"><b>Outras versões:</b> ${todas.map((x) => `<button class="link" data-ampliar="${esc(x.id)}">${esc(x.versao || 'Normal')} (${esc(x.codigo)}, ${RARIDADE_NOME[x.raridade]})</button>`).join(' ')}</p>`;
}

// Carta grande na tela, com tudo explicado. Fecha com clique fora ou Esc.
function ampliarCarta(c, atributos, extra = '') {
  fecharAmpliada();
  const el = DADOS.elementos[c.elemento];
  const hab = c.habilidade;
  const perde = el && Object.values(DADOS.elementos).find((x) => x.vence === el.id);
  const div = document.createElement('div');
  div.id = 'ampliada';
  div.innerHTML = `<div class="amp-caixa">
    ${cartaHTML(c, { atributos, grande: true })}
    <div class="amp-info">
      <h2>${esc(c.nome)}${c.versao ? ` <small>${esc(c.versao)}</small>` : ''}</h2>
      <p class="sub">${esc(c.titulo)} · carta ${esc(c.codigo)} · ${RARIDADE_NOME[c.raridade]}</p>
      ${(c.tags || []).length ? `<p class="grupos-carta">🔗 ${c.tags.map((t) => `<span class="tag grupo-tag">${esc(t)}</span>`).join(' ')}</p>` : ''}
      <p>${esc(c.descricao)}</p>
      ${c.mestra ? '<p><b>MESTRE:</b> vence qualquer carta, menos as do grupo A (código terminado em A). Só cabe 1 por deck e cada anime tem só uma.</p>' : ''}
      ${el ? `<p><b>${esc(el.icone)} ${esc(el.nome)}</b>: +${fmt(DADOS.bonus || 1.5)}% contra ${esc((DADOS.elementos[el.vence] || {}).nome)}${perde ? `; perde para ${esc(perde.nome)}` : ''}.</p>` : ''}
      ${hab ? `<p><b>⚡${hab.custo} ${esc(hab.nome)}</b>: ${esc(hab.descricao)} Custa ${hab.custo} de energia; uma vez por partida, na sua vez.</p>` : ''}
      ${versoesHTML(c)}
      ${extra}
      <button class="principal" id="amp-fechar">Fechar</button>
    </div>
  </div>`;
  document.body.appendChild(div);
  div.addEventListener('click', (e) => { if (e.target === div || e.target.id === 'amp-fechar') fecharAmpliada(); });
}

function fecharAmpliada() {
  const a = document.getElementById('ampliada');
  if (a) a.remove();
}
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') fecharAmpliada(); });

// Item visual (arena ou verso) sem imagem e sem desenho pronto: desenho de reserva com as cores e o ícone do painel.
const semDesenho = (v) => !!(v && !v.imagem && v.desenho === false);
const corOk = (c, pad) => (/^#[0-9a-f]{6}$/i.test(c || '') ? c : pad);
function fundoReserva(v, tipo) {
  const c1 = corOk(v.cor1, '#7c3aed'), c2 = corOk(v.cor2, '#0f172a');
  return tipo === 'arena'
    ? `radial-gradient(ellipse at 50% 115%, ${c1} 0%, transparent 60%), linear-gradient(180deg, ${c2}, ${c1})`
    : `radial-gradient(circle at 50% 50%, ${c1} 0 22%, transparent 23%), repeating-linear-gradient(45deg, ${c2} 0 10px, color-mix(in srgb, ${c2} 70%, ${c1}) 10px 20px)`;
}

// Costas da carta. verso = {id, imagem, desenho, cor1, cor2, icone} (item visual do jogador); sem verso, o Kame.
function versoHTML(texto = '', verso = null) {
  const id = verso && verso.id ? verso.id : 'kame';
  let estilo = '', extra = '';
  if (verso && verso.imagem) estilo = `background-image:url('${esc(verso.imagem)}')`;
  else if (semDesenho(verso)) { estilo = `--vb:${fundoReserva(verso, 'verso')};--vc:${corOk(verso.cor1, '#7c3aed')}`; extra = `<span class="verso-emoji">${esc(verso.icone || '')}</span>`; }
  return `<div class="carta verso v-${esc(id)}${verso && verso.imagem ? ' com-img' : ''}"${estilo ? ` style="${estilo}"` : ''}>${extra}${texto ? `<div class="verso-txt">${esc(texto)}</div>` : ''}</div>`;
}
