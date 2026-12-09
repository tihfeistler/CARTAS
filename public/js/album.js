// ---------- Álbum de figurinhas ----------
// Um álbum por anime (parte), por grupo (Akatsuki, Kage...) e por arco. Cada álbum tem folhas de 9 espaços:
// a carta que você tem aparece colada; a que falta fica como espaço vazio com o número e o nome.
// Completar o álbum dá moedas (resgate no fim do álbum).

const ALB = { tipo: 'anime', aberto: null, folha: 0, dados: null };
const ALB_POR_FOLHA = 9;
const ALB_TIPOS = { anime: ['🎌', 'Animes'], grupo: ['🔗', 'Grupos'], arco: ['📜', 'Arcos'] };

async function telaAlbum(arg) {
  tela.innerHTML = '<section><p class="vazio">Abrindo o álbum...</p></section>';
  const [j, c] = await Promise.all([api('colecao', 'albuns', { _get: {} }), api('colecao', 'minha', { _get: {} })]);
  ALB.dados = j.albuns;
  ALB.col = c.colecao;
  ALB.est = c.estrelas || {};
  if (arg) {
    const a = j.albuns.find((x) => x.anime === decodeURIComponent(arg));
    if (a) { ALB.tipo = a.tipo; ALB.aberto = a.anime; }
  }
  desenharAlbum();
}

function desenharAlbum() {
  const todos = ALB.dados;
  const lista = todos.filter((a) => a.tipo === ALB.tipo);
  const aberto = ALB.aberto && todos.find((a) => a.anime === ALB.aberto && a.tipo === ALB.tipo);
  const completos = todos.filter((a) => a.completo).length;
  const prontos = todos.filter((a) => a.completo && !a.resgatado).length;
  tela.innerHTML = `<section class="album-tela">
    <div class="cabecalho"><h2>📖 Álbum de cartas <small>${completos} de ${todos.length} álbuns completos</small></h2>
      <p class="sub">Cole as cartas da sua coleção nas folhas. Cada anime, grupo (Akatsuki, Kage, Bando do Chapéu de Palha...) e arco tem o seu álbum.
      Completar dá moedas: ${S.catalogo.premio_album_por_carta || 60} por carta nos animes e ${S.catalogo.premio_album_grupo_por_carta || 20} nos grupos e arcos.
      ${prontos ? `<b class="ok">${prontos} álbum(ns) completo(s) esperando o prêmio!</b>` : ''}</p>
      <div class="alb-abas">${Object.entries(ALB_TIPOS).map(([t, [ic, nome]]) => `<button data-alb-tipo="${t}" class="discreto ${ALB.tipo === t ? 'ativa' : ''}">${ic} ${nome} <small>${todos.filter((a) => a.tipo === t).length}</small></button>`).join('')}
        <select id="alb-escolha" title="Escolha o álbum">${escolhaHTML(lista)}</select>
        <a class="alb-link" href="#colecao">← Coleção</a></div>
    </div>
    <div class="album-livro">${aberto ? livroHTML(aberto) : capaHTML(lista)}</div></section>`;
  tela.querySelectorAll('[data-alb-tipo]').forEach((b) => (b.onclick = () => { ALB.tipo = b.dataset.albTipo; ALB.aberto = null; ALB.folha = 0; desenharAlbum(); }));
  $('#alb-escolha').onchange = (ev) => { ALB.aberto = ev.target.value || null; ALB.folha = 0; desenharAlbum(); };
  tela.querySelectorAll('[data-alb]').forEach((b) => (b.onclick = () => { ALB.aberto = b.dataset.alb; ALB.folha = 0; desenharAlbum(); }));
  tela.querySelectorAll('[data-folha]').forEach((b) => (b.onclick = (ev) => { ev.stopPropagation(); clicarSeta(b); }));
  const r = $('#alb-resgatar');
  if (r) r.onclick = async () => {
    r.disabled = true;
    try {
      const x = await api('colecao', 'resgatar_album', { anime: aberto.anime });
      aviso(`Álbum completo! +${x.moedas} moedas.`, 'ok');
      if (typeof Som !== 'undefined') Som.tocar('premio');
      if (x.usuario) { S.usuario = x.usuario; $('#p-moedas').textContent = x.usuario.moedas; }
      aberto.resgatado = true;
      desenharAlbum();
    } catch (e) { aviso(e.message); r.disabled = false; }
  };
  const livro = tela.querySelector('.album-livro');
  if (livro) livro.onclick = (ev) => {
    const s = ev.target.closest('[data-carta]');
    if (s && S.cartas[s.dataset.carta]) {
      const id = s.dataset.carta;
      ampliarCarta(S.cartas[id], S.atributos, ALB.col[id] ? evoluirHTML(id, ALB.col[id], ALB.est[id] || 1) : '<p class="sub">Você ainda não tem esta carta. Ela sai nos pacotes da Loja e no Mercado.</p>');
    }
  };
}

// Capa do álbum (nada aberto): título, progresso do tipo escolhido, algumas cartas suas e o álbum mais perto de completar.
function capaHTML(lista) {
  const coladas = lista.reduce((s, a) => s + a.tenho, 0);
  const total = lista.reduce((s, a) => s + a.total, 0);
  const completos = lista.filter((a) => a.completo).length;
  const ordem = ['divina', 'mitica', 'lendaria', 'epica', 'rara', 'incomum', 'comum'];
  const minhas = Object.keys(ALB.col).map((id) => S.cartas[id]).filter(Boolean)
    .sort((x, y) => ordem.indexOf(x.raridade) - ordem.indexOf(y.raridade) || (y.imagem ? 1 : 0) - (x.imagem ? 1 : 0)).slice(0, 5);
  const perto = lista.filter((a) => !a.completo && a.tenho > 0).sort((x, y) => (y.tenho / y.total) - (x.tenho / x.total))[0];
  const pronto = lista.find((a) => a.completo && !a.resgatado);
  const [ic, nome] = ALB_TIPOS[ALB.tipo];
  return `<div class="alb-capa-livro">
    <div class="alb-capa-canto c1"></div><div class="alb-capa-canto c2"></div><div class="alb-capa-canto c3"></div><div class="alb-capa-canto c4"></div>
    <div class="alb-capa-selo">✦ COLEÇÃO OFICIAL ✦</div>
    <h2>Álbum de Cartas</h2>
    <p class="alb-capa-sub">${ic} ${nome}</p>
    <div class="alb-capa-leque">${minhas.map((c, i) => `<div class="alb-leque-carta" style="--i:${i - (minhas.length - 1) / 2}">${cartaHTML(c, { pequena: true, semHab: true })}</div>`).join('') || '<span class="alb-capa-vazio">📖</span>'}</div>
    <div class="alb-capa-prog"><span><b>${coladas}</b> de ${total} cartas coladas · <b>${completos}</b> de ${lista.length} álbuns completos</span>
      <span class="barra"><span style="width:${total ? (100 * coladas / total).toFixed(1) : 0}%"></span></span></div>
    <div class="alb-capa-acoes">
      ${pronto ? `<button class="principal" data-alb="${esc(pronto.anime)}">🎁 ${esc(pronto.nome)}: prêmio esperando</button>` : ''}
      ${perto ? `<button data-alb="${esc(perto.anime)}">📖 Continuar: ${esc(perto.nome)} (${perto.tenho}/${perto.total})</button>` : ''}
    </div>
    <p class="alb-capa-dica">Escolha um álbum no seletor acima para abrir</p>
  </div>`;
}

// Escolha do álbum: um select no topo (a página fica toda para o álbum). Animes juntos por série.
// Ordem dos álbuns do tipo escolhido (a mesma do seletor): animes por série, os outros por nome.
function ordemAlbuns(lista) {
  const nome = (x, y) => x.nome.localeCompare(y.nome);
  if (ALB.tipo !== 'anime') return [...lista].sort(nome);
  return [...lista].sort((x, y) => (x.serie || x.nome).localeCompare(y.serie || y.nome) || nome(x, y));
}

function escolhaHTML(lista) {
  if (!lista.length) return `<option value="">${ALB.tipo === 'arco' ? 'Nenhum arco ainda (marque o arco das cartas no painel)' : 'Nenhum álbum aqui ainda'}</option>`;
  const opt = (a) => `<option value="${esc(a.anime)}" ${a.anime === ALB.aberto ? 'selected' : ''}>${esc(a.emblema || '📖')} ${esc(a.nome)} · ${a.completo ? (a.resgatado ? '✓ completo' : '🎁 prêmio esperando') : `${a.tenho}/${a.total}`}</option>`;
  const capa = `<option value="" ${ALB.aberto ? '' : 'selected'}>📖 Capa · escolha um álbum (${lista.length})</option>`;
  if (ALB.tipo !== 'anime') return capa + [...lista].sort((x, y) => x.nome.localeCompare(y.nome)).map(opt).join('');
  const series = {};
  lista.forEach((a) => (series[a.serie || a.nome] ||= []).push(a));
  return capa + Object.keys(series).sort((x, y) => x.localeCompare(y)).map((k) => series[k].length > 1
    ? `<optgroup label="${esc(k)}">${series[k].sort((x, y) => x.nome.localeCompare(y.nome)).map(opt).join('')}</optgroup>`
    : opt(series[k][0])).join('');
}

// Fundo temático das folhas: imagem do álbum (img/albuns), senão a arena do anime, senão cores e emblema do anime.
function fundoHTML(f) {
  if (!f) return '';
  if (f.imagem || f.arena?.imagem) return `<div class="alb-fundo-img" style="background-image:url('${esc(f.imagem || f.arena.imagem)}')"></div>`;
  if (f.arena) return `<div class="alb-fundo-img partida-mini" data-arena="${esc(f.arena.id)}"></div>`;
  const svg = `<svg xmlns='http://www.w3.org/2000/svg' width='120' height='120'><text x='30' y='45' font-size='34' text-anchor='middle' opacity='.22'>${f.emblema || '📖'}</text><text x='90' y='105' font-size='34' text-anchor='middle' opacity='.22'>${f.emblema || '📖'}</text></svg>`;
  return `<div class="alb-fundo-img provisorio" style="background:url(&quot;data:image/svg+xml,${encodeURIComponent(svg)}&quot;), radial-gradient(circle at 30% 20%, ${esc(f.cor2)}cc, transparent 60%), linear-gradient(135deg, ${esc(f.cor1)}, ${esc(f.cor2)} 120%)"></div>`;
}

// Folhas do livro. No álbum de um anime: primeiro todas as cartas, depois uma seção por grupo do anime
// (Hashiras, Luas Superiores...). Cada seção começa numa folha nova e divide as cartas por igual entre as folhas.
function folhasDoAlbum(a) {
  const num = Object.fromEntries(a.cartas.map((id, i) => [id, i + 1]));
  const secoes = [{ titulo: a.nome, ids: a.cartas }];
  if (a.tipo === 'anime') {
    const grupos = {};
    a.cartas.forEach((id) => (S.cartas[id]?.tags || []).forEach((t) => (grupos[t] ||= []).push(id)));
    Object.keys(grupos).sort((x, y) => x.localeCompare(y)).forEach((t) => {
      if (grupos[t].length >= 2 && grupos[t].length < a.cartas.length) secoes.push({ titulo: t, ids: grupos[t], grupo: true });
    });
  }
  const folhas = [];
  secoes.forEach((sec, si) => {
    const n = Math.ceil(sec.ids.length / ALB_POR_FOLHA);
    const por = Math.ceil(sec.ids.length / n);
    for (let f = 0; f < n; f++) folhas.push({ titulo: sec.titulo, grupo: sec.grupo, secao: si, parte: n > 1 ? `${f + 1}/${n}` : '', ids: sec.ids.slice(f * por, (f + 1) * por), num });
  });
  return folhas;
}

// Espaços espalhados pela folha conforme a quantidade (grade de 12 colunas; a última linha fica centralizada).
function espacosClasse(n) {
  return n <= 2 ? `poucos n${n}` : n === 3 || n === 4 ? `meio n${n}` : `n${n}`;
}
function espacoEstilo(n, i) {
  if (n === 1) return 'grid-column:1 / -1';
  const larg = n <= 4 ? 6 : 4; // colunas (de 12) por carta: 2 por linha até 4 cartas, senão 3
  const porLinha = 12 / larg;
  const resto = n % porLinha;
  const ultimaLinha = resto && i >= n - resto;
  if (!ultimaLinha || i !== n - resto) return '';
  return `grid-column-start:${1 + (12 - resto * larg) / 2}`;
}

function livroHTML(a) {
  const lista = folhasDoAlbum(a);
  const folhas = lista.length;
  const porVez = window.innerWidth > 900 ? 2 : 1; // duas folhas abertas no PC
  // o par aberto sempre começa num múltiplo de porVez: nunca repete uma folha já mostrada
  const ini = Math.floor(Math.min(ALB.folha, folhas - 1) / porVez) * porVez;
  ALB.folha = ini;
  const folhaHTML = (f) => {
    const fo = lista[f];
    const ids = fo.ids;
    const cheia = ids.every((id) => ALB.col[id]);
    return `<div class="alb-folha ${cheia ? 'cheia' : ''} ${fo.grupo ? 'secao-grupo' : ''}"><div class="alb-folha-topo"><span>${fo.grupo ? '🔗 ' : ''}${esc(fo.titulo)}${fo.parte ? ` <small>${fo.parte}</small>` : ''}</span><span>Folha ${f + 1}${cheia ? ' ✓' : ''}</span></div>
      <div class="alb-espacos ${espacosClasse(ids.length)}">${ids.map((id, i) => {
        const c = S.cartas[id];
        const n = fo.num[id];
        const st = espacoEstilo(ids.length, i);
        if (!c) return '';
        return ALB.col[id]
          ? `<div class="alb-espaco colada" style="${st}" data-carta="${esc(id)}" title="${esc(c.nome)}">${cartaHTML(c, { pequena: true, semHab: true, estrelas: ALB.est[id] })}<i class="alb-num">${n}</i></div>`
          : `<div class="alb-espaco vazio r-${c.raridade}" style="${st}" data-carta="${esc(id)}" title="Falta: ${esc(c.nome)}"><i class="alb-num">${n}</i>
              <span class="alb-sil">${esc(c.visual?.emblema || '?')}</span><b>${esc(c.nome)}</b><small>${esc(c.versao || '')}</small><small class="alb-rar">${RARIDADE_NOME[c.raridade]}</small></div>`;
      }).join('')}</div></div>`;
  };
  // atalhos para as seções (só quando o álbum tem grupos)
  const inicios = [];
  lista.forEach((fo, i) => { if (!inicios.some((x) => x.secao === fo.secao)) inicios.push({ secao: fo.secao, titulo: fo.titulo, folha: i, grupo: fo.grupo }); });
  const atual = lista[ini]?.secao;
  const atalhos = `<div class="alb-secoes">${inicios.map((x) => `<button class="discreto ${x.secao === atual || lista[Math.min(folhas - 1, ini + porVez - 1)]?.secao === x.secao ? 'ativa' : ''}" data-folha="${x.folha}">${x.grupo ? '🔗 ' + esc(x.titulo) : '📖 Todas as cartas'}</button>`).join('')}</div>`; // sempre, para todos os livros terem a mesma altura
  const abertas = [];
  for (let f = ini; f < ini + porVez; f++) abertas.push(f < folhas ? folhaHTML(f) : '<div class="alb-folha em-branco"><div class="alb-folha-topo"><span>&nbsp;</span><span></span></div><div class="alb-fim">✦ fim do álbum ✦</div></div>');
  return `<div class="alb-capa"><h3>${esc(a.emblema || '📖')} ${esc(a.nome)}</h3>
      <span>${a.tenho} de ${a.total} cartas coladas${a.tipo !== 'anime' ? ` · ${a.animes.map(esc).join(', ')}` : ''}</span>
      ${a.resgatado ? '<span class="ok">✓ Prêmio resgatado</span>'
        : a.completo ? `<button class="principal" id="alb-resgatar">🎁 Resgatar ${a.premio} moedas</button>`
        : `<span class="sub">Complete para ganhar 🪙 ${a.premio}</span>`}</div>
    ${atalhos}
    <div class="alb-paginas ${a.fundo?.imagem ? 'com-imagem' : ''}" style="--por-vez:${porVez}">${fundoHTML(a.fundo)}${abertas.join('')}
      ${ini > 0 ? `<button class="alb-ponta ant" data-folha="${Math.max(0, ini - porVez)}" title="Folha anterior (←)"><span>‹</span></button>`
        : vizinho(a, -1) ? `<button class="alb-ponta ant outro" data-folha="9999" data-alb-ir="${esc(vizinho(a, -1).anime)}" title="Álbum anterior: ${esc(vizinho(a, -1).nome)} (←)"><span>‹</span><small>${esc(vizinho(a, -1).nome)}</small></button>` : ''}
      ${ini + porVez < folhas ? `<button class="alb-ponta prox" data-folha="${ini + porVez}" title="Próxima folha (→)"><span>›</span></button>`
        : vizinho(a, 1) ? `<button class="alb-ponta prox outro" data-folha="0" data-alb-ir="${esc(vizinho(a, 1).anime)}" title="Próximo álbum: ${esc(vizinho(a, 1).nome)} (→)"><span>›</span><small>${esc(vizinho(a, 1).nome)}</small></button>` : ''}</div>
    <div class="alb-nav"><button data-folha="${Math.max(0, ini - porVez)}" ${ini === 0 ? 'disabled' : ''}>‹ Folhas anteriores</button>
      <span>${folhas > 1 ? `Folha${porVez > 1 && ini + 1 < folhas ? `s ${ini + 1}–${Math.min(folhas, ini + porVez)}` : ` ${ini + 1}`} de ${folhas}` : 'Folha única'}</span>
      <button data-folha="${ini + porVez}" ${ini + porVez >= folhas ? 'disabled' : ''}>Próximas folhas ›</button></div>`;
}

// Álbum vizinho na ordem do seletor (do fim de um anime vai para o próximo).
function vizinho(a, passo) {
  const l = ordemAlbuns(ALB.dados.filter((x) => x.tipo === ALB.tipo));
  return l[l.findIndex((x) => x.anime === a.anime) + passo] || null;
}
function clicarSeta(b) {
  if (b.dataset.albIr) virarFolha(+b.dataset.folha, b.dataset.albIr, b.classList.contains('prox'));
  else virarFolha(+b.dataset.folha);
}

// ---------- Virar a folha: animação de página (a folha gira no meio do livro) + som ----------
let ALB_VIRANDO = false;
function virarFolha(nova, outroAlbum = null, paraFrente = null) {
  const pv = window.innerWidth > 900 ? 2 : 1;
  if (!outroAlbum) nova = Math.floor(nova / pv) * pv;
  if (ALB_VIRANDO || (nova === ALB.folha && !outroAlbum)) return;
  const pag = tela.querySelector('.alb-paginas');
  const velhas = pag ? [...pag.querySelectorAll('.alb-folha')] : [];
  const frente = paraFrente ?? nova > ALB.folha; // para a frente: a folha da direita vira para a esquerda
  const parado = !pag || !velhas.length || matchMedia('(prefers-reduced-motion: reduce)').matches;
  const caixas = velhas.map((f) => ({ html: f.outerHTML, l: f.offsetLeft, t: f.offsetTop, w: f.offsetWidth, h: f.offsetHeight }));
  const fundo = pag?.querySelector('.alb-fundo-img')?.outerHTML || '';
  ALB.folha = nova;
  if (outroAlbum) ALB.aberto = outroAlbum;
  if (typeof Som !== 'undefined') Som.tocar('folha');
  desenharAlbum();
  if (parado) return;
  const p2 = tela.querySelector('.alb-paginas');
  const novas = [...p2.querySelectorAll('.alb-folha')];
  if (!novas.length) return;
  // cada face leva o fundo do álbum recortado na posição certa, para não ficar transparente
  const fundoNovo = p2.querySelector('.alb-fundo-img')?.outerHTML || '';
  const face = (html, cx, cls, f = fundo) => `<div class="alb-face ${cls}"><div class="alb-face-fundo" style="left:${-cx.l}px;top:${-cx.t}px;width:${p2.offsetWidth}px;height:${p2.offsetHeight}px">${f}</div>${html}</div>`;
  const doisLados = caixas.length > 1 && novas.length > 1;
  const sai = frente ? caixas[caixas.length - 1] : caixas[0]; // folha que vira
  const fica = doisLados ? (frente ? caixas[0] : caixas[caixas.length - 1]) : null; // a outra folha antiga, coberta pela que vira
  const chega = doisLados ? (frente ? novas[0] : novas[novas.length - 1]) : null; // verso da folha que vira
  const camada = document.createElement('div');
  camada.className = 'alb-virando';
  const pos = (c) => `left:${c.l}px;top:${c.t}px;width:${c.w}px;height:${c.h}px`;
  const verso = chega ? { html: chega.outerHTML, l: chega.offsetLeft, t: chega.offsetTop } : sai;
  camada.innerHTML = (fica ? `<div class="alb-fica" style="${pos(fica)}">${face(fica.html, fica, '')}</div>` : '')
    + `<div class="alb-folha-virando ${frente ? 'frente' : 'tras'} ${doisLados ? '' : 'sozinha'}" style="${pos(sai)}">
        ${face(sai.html, sai, 'f-frente')}${chega ? face(verso.html, verso, 'f-verso', fundoNovo) : ''}</div>`;
  p2.appendChild(camada);
  ALB_VIRANDO = true;
  const fim = () => { camada.remove(); ALB_VIRANDO = false; };
  const folha = camada.querySelector('.alb-folha-virando');
  folha.addEventListener('animationend', (ev) => ev.target === folha && fim());
  setTimeout(() => camada.isConnected && fim(), 900);
}

// setas do teclado viram a folha quando um álbum está aberto
document.addEventListener('keydown', (ev) => {
  if (!location.hash.startsWith('#album') || !tela.querySelector('.alb-paginas')) return;
  if (ev.target.closest('input, select, textarea') || document.querySelector('#ampliada')) return;
  const sel = { ArrowRight: '.alb-ponta.prox', ArrowLeft: '.alb-ponta.ant' }[ev.key];
  const b = sel && tela.querySelector(sel);
  if (b) { ev.preventDefault(); clicarSeta(b); }
});
