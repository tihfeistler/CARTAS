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
        <a class="alb-link" href="#colecao">← Coleção</a></div>
    </div>
    <div class="album-corpo">
      <aside class="album-estante">${estanteHTML(lista)}</aside>
      <div class="album-livro">${aberto ? livroHTML(aberto) : capaHTML(lista)}</div>
    </div></section>`;
  tela.querySelectorAll('[data-alb-tipo]').forEach((b) => (b.onclick = () => { ALB.tipo = b.dataset.albTipo; ALB.aberto = null; ALB.folha = 0; desenharAlbum(); }));
  tela.querySelectorAll('[data-alb]').forEach((b) => (b.onclick = () => { ALB.aberto = b.dataset.alb; ALB.folha = 0; desenharAlbum(); }));
  tela.querySelectorAll('[data-folha]').forEach((b) => (b.onclick = () => { ALB.folha = +b.dataset.folha; desenharAlbum(); }));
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
    <p class="alb-capa-dica">Escolha um álbum na lista para abrir</p>
  </div>`;
}

function estanteHTML(lista) {
  if (!lista.length) return `<p class="vazio">Nenhum álbum aqui ainda.${ALB.tipo === 'arco' ? ' Os arcos aparecem quando as cartas têm arco marcado no painel.' : ''}</p>`;
  const item = (a) => `<button class="alb-item ${a.anime === ALB.aberto ? 'sel' : ''} ${a.resgatado ? 'feito' : a.completo ? 'completo' : ''}" data-alb="${esc(a.anime)}" title="${esc(a.nome)}: ${a.tenho} de ${a.total}">
      <span class="alb-emb">${esc(a.emblema || '📖')}</span><span class="alb-nome">${esc(a.nome)}</span>
      <small>${a.completo ? (a.resgatado ? '✓' : '🎁') : `${a.tenho}/${a.total}`}</small>
      <i class="alb-mini" style="--p:${(100 * a.tenho / a.total).toFixed(0)}%"></i></button>`;
  if (ALB.tipo !== 'anime') return [...lista].sort((x, y) => x.nome.localeCompare(y.nome)).map(item).join('');
  // animes: juntos por série (Naruto: Clássico, Shippuden, Boruto...)
  const series = {};
  lista.forEach((a) => (series[a.serie || a.nome] ||= []).push(a));
  return Object.keys(series).sort((x, y) => x.localeCompare(y)).map((s) => series[s].length > 1
    ? `<div class="alb-serie"><small>${esc(s)}</small>${series[s].sort((x, y) => x.nome.localeCompare(y.nome)).map(item).join('')}</div>`
    : item(series[s][0])).join('');
}

function livroHTML(a) {
  const folhas = Math.ceil(a.cartas.length / ALB_POR_FOLHA);
  const porVez = window.innerWidth > 900 ? 2 : 1; // duas folhas abertas no PC
  const ini = Math.min(ALB.folha, Math.max(0, folhas - porVez));
  const folhaHTML = (f) => {
    const ids = a.cartas.slice(f * ALB_POR_FOLHA, (f + 1) * ALB_POR_FOLHA);
    const cheia = ids.every((id) => ALB.col[id]);
    return `<div class="alb-folha ${cheia ? 'cheia' : ''}"><div class="alb-folha-topo"><span>${esc(a.nome)}</span><span>Folha ${f + 1}${cheia ? ' ✓' : ''}</span></div>
      <div class="alb-espacos">${ids.map((id, i) => {
        const c = S.cartas[id];
        const n = f * ALB_POR_FOLHA + i + 1;
        if (!c) return '';
        return ALB.col[id]
          ? `<div class="alb-espaco colada" data-carta="${esc(id)}" title="${esc(c.nome)}">${cartaHTML(c, { pequena: true, semHab: true, estrelas: ALB.est[id] })}<i class="alb-num">${n}</i></div>`
          : `<div class="alb-espaco vazio r-${c.raridade}" data-carta="${esc(id)}" title="Falta: ${esc(c.nome)}"><i class="alb-num">${n}</i>
              <span class="alb-sil">${esc(c.visual?.emblema || '?')}</span><b>${esc(c.nome)}</b><small>${esc(c.versao || '')}</small><small class="alb-rar">${RARIDADE_NOME[c.raridade]}</small></div>`;
      }).join('')}</div></div>`;
  };
  const abertas = [];
  for (let f = ini; f < Math.min(folhas, ini + porVez); f++) abertas.push(folhaHTML(f));
  return `<div class="alb-capa"><h3>${esc(a.emblema || '📖')} ${esc(a.nome)}</h3>
      <span>${a.tenho} de ${a.total} cartas coladas${a.tipo !== 'anime' ? ` · ${a.animes.map(esc).join(', ')}` : ''}</span>
      ${a.resgatado ? '<span class="ok">✓ Prêmio resgatado</span>'
        : a.completo ? `<button class="principal" id="alb-resgatar">🎁 Resgatar ${a.premio} moedas</button>`
        : `<span class="sub">Complete para ganhar 🪙 ${a.premio}</span>`}</div>
    <div class="alb-paginas">${abertas.join('')}</div>
    <div class="alb-nav"><button data-folha="${Math.max(0, ini - porVez)}" ${ini === 0 ? 'disabled' : ''}>‹ Folhas anteriores</button>
      <span>${folhas > 1 ? `Folha${porVez > 1 && ini + 1 < folhas ? `s ${ini + 1}–${Math.min(folhas, ini + porVez)}` : ` ${ini + 1}`} de ${folhas}` : 'Folha única'}</span>
      <button data-folha="${ini + porVez}" ${ini + porVez >= folhas ? 'disabled' : ''}>Próximas folhas ›</button></div>`;
}
