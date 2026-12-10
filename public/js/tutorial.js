// Tutorial: antes da partida, uma explicação em páginas (Como jogar) e, durante a partida guiada, o balão do treinador.
// Ele explica cada passo, rodada a rodada, e destaca o que clicar. O Guia completo (rota #guia) fica em guia.js.
const TUT_PASSOS = 6; // par ou ímpar + 5 rodadas (vencendo tudo, a partida acaba na 5ª; perdendo, as dicas 6-8 aparecem)

// Carta de exemplo para as explicações: uma Rara com golpe de bônus e elemento (a primeira que achar).
function tutCartaExemplo() {
  const l = S.catalogo.cartas;
  return l.find((c) => c.raridade === 'rara' && !c.mestra && c.elemento && c.habilidade && c.habilidade.efeito === 'bonus')
    || l.find((c) => !c.mestra && c.habilidade) || l[0];
}

function tutPaginas() {
  const c = tutCartaExemplo();
  const el = DADOS.elementos[c.elemento];
  const h = c.habilidade || {};
  const en = S.catalogo.energia || {};
  const deck = S.catalogo.tamanho_deck;
  return [
    { icone: '🎯', titulo: 'O objetivo', html: `<p>Cada jogador tem um <b>monte de ${deck} cartas</b>. Em cada rodada, os dois mostram a carta de cima e comparam <b>um atributo</b>.</p>
      <p>Quem tiver o valor maior <b>vence a rodada e leva as duas cartas</b> para o fim do próprio monte.</p>
      <p>Ganha a partida quem ficar com <b>todas as cartas</b> ou, depois de ${S.catalogo.max_rodadas || 30} rodadas, quem tiver <b>mais cartas</b>.</p>` },
    { icone: '🃏', titulo: 'A carta', carta: c, html: `<ul class="tut-lista">
      <li><b>Código ${esc(c.codigo)}</b>: o número é o grupo de força e a letra a posição no grupo. As do <b>grupo A</b> são especiais contra a carta Mestre.</li>
      <li><b>Raridade</b> (${RARIDADE_NOME[c.raridade]}): de Comum a Divina. Quanto mais rara, mais forte costuma ser.</li>
      <li><b>6 atributos</b>: ${S.atributos.map((a) => esc(nomeAtr(c, a).nome)).join(', ')}. O 6º muda de nome por anime (Chakra, Ki, Haki...).</li>
      ${el ? `<li><b>Elemento ${esc(el.icone)} ${esc(el.nome)}</b>: +${DADOS.bonus}% contra ${esc((DADOS.elementos[el.vence] || {}).nome || '')}.</li>` : ''}
      ${h.nome ? `<li><b>Golpe ⚡${h.custo} ${esc(h.nome)}</b>: ${esc(h.descricao || '')}</li>` : ''}
      <li><b>Estrelas ★</b>: cartas fundidas com repetidas ficam mais fortes.</li></ul>
      <p class="sub">Em qualquer lugar do jogo, clique numa carta (ou no ⤢) para vê-la grande, com tudo explicado.</p>` },
    { icone: '⚔️', titulo: 'A rodada', html: `<p>Quem está na vez <b>escolhe o atributo</b>. Escolha o mais alto da sua carta: você não vê a carta do rival.</p>
      <p>Quem <b>vence</b> a rodada escolhe o atributo da próxima. A 1ª rodada é decidida no <b>par ou ímpar</b>.</p>
      <p>Deu <b>empate</b>? As cartas ficam na mesa e vão para quem vencer a rodada seguinte.</p>` },
    { icone: '⚡', titulo: 'Energia e golpes', html: `<p>Cada personagem tem um <b>golpe próprio</b> (bônus no atributo, espiar a carta do rival, trocar de carta, escudo...). Ele custa <b>energia ⚡</b>.</p>
      <p>A energia começa em ${en.inicial ?? 1}, sobe +1 a cada ${S.catalogo.energia_cada || 2} rodadas para os dois e vai até ${en.maximo ?? 5}.
        Quem perde ${S.catalogo.energia_sequencia || 2} rodadas seguidas ganha +1 extra a cada derrota seguida.</p>
      <p>Cada carta usa o próprio golpe <b>uma vez por partida</b>. Guarde energia para as cartas que têm o melhor golpe.</p>` },
    { icone: '👑', titulo: 'A carta Mestre', html: `<p>Cada anime tem <b>uma carta Mestre</b> (selo ★ MESTRE). Ela <b>vence qualquer carta</b>, menos as do <b>grupo A</b> (código terminado em A).</p>
      <p>Com a Mestre na vez, aperte <b>👑 Mestre!</b>: contra uma carta comum, vence na hora. Contra uma do grupo A, perde. Mestre contra Mestre: a carta do rival é revelada e você escolhe o atributo.</p>
      <p>No deck cabe só <b>1 Mestre</b> (e 1 Divina).</p>` },
    { icone: '🔥', titulo: 'Bônus do deck', html: `<ul class="tut-lista">
      <li><b>Sinergia de anime</b>: 3, 4 ou 5+ cartas do mesmo anime no deck dão ${Object.values(S.catalogo.sinergia || {}).map((p) => '+' + p + '%').join(', ')} nos atributos delas.</li>
      <li><b>Grupos</b> (Akatsuki, Hashira, Bando do Chapéu de Palha...): 2 ou 3+ do mesmo grupo somam mais um pouco. O total por carta não passa de ${S.catalogo.sinergia_teto || 6}%.</li>
      <li><b>Estrelas</b>: ${(S.catalogo.fusao_2em2 || []).length ? '3 cartas iguais (2 nas Lendárias ou melhores)' : '3 cartas iguais'} viram 1 com estrela. Cada ★ dá +${S.catalogo.bonus_estrela}% em todos os atributos, até 5★.</li></ul>` },
    { icone: '✅', titulo: 'Bora jogar!', html: `<p>Agora é uma <b>partida guiada</b> de 8 rodadas contra o <b>Treinador</b>, com 5 cartas para cada um.</p>
      <p>O balão verde no canto da tela explica cada passo e <span class="tut-alvo-ex">destaca</span> onde clicar.${S.tutorialFeito ? '' : ` Vencendo, você ganha <b>🪙 ${S.catalogo.premio_tutorial || 200} moedas</b>.`}</p>
      <p class="sub">Depois, todas as regras ficam no <a href="#guia" data-fechar-tut>📘 Guia do jogo</a>.</p>` },
  ];
}

// Explicação em páginas antes da partida. Resolve true para jogar, false se fechou.
function tutIntro() {
  return new Promise((ok) => {
    const pags = tutPaginas();
    let i = 0;
    fecharAmpliada();
    const div = document.createElement('div');
    div.id = 'ampliada';
    document.body.appendChild(div);
    const fechar = (v) => { div.remove(); document.removeEventListener('keydown', tecla); ok(v); };
    const tecla = (e) => {
      if (e.key === 'ArrowRight' && i < pags.length - 1) { i++; desenhar(); }
      if (e.key === 'ArrowLeft' && i > 0) { i--; desenhar(); }
    };
    document.addEventListener('keydown', tecla);
    const desenhar = () => {
      const p = pags[i];
      div.innerHTML = `<div class="amp-caixa tut-intro"><button class="lb-fechar" data-x title="Fechar">✕</button>
        <div class="tut-intro-topo"><span class="tut-intro-ico">${p.icone}</span><div><small>Como jogar · ${i + 1} de ${pags.length}</small><h2>${p.titulo}</h2></div></div>
        <div class="tut-intro-corpo ${p.carta ? 'com-carta' : ''}">${p.carta ? `<div class="tut-intro-carta">${cartaHTML(p.carta, { atributos: S.atributos })}</div>` : ''}<div>${p.html}</div></div>
        <div class="tut-pontos">${pags.map((_, k) => `<i class="${k === i ? 'ativo' : k < i ? 'ok' : ''}" data-pag="${k}"></i>`).join('')}</div>
        <div class="linha tut-intro-bts">
          ${i > 0 ? '<button data-ant>← Voltar</button>' : '<button data-pular title="Ir direto para a partida guiada">Pular explicação</button>'}
          ${i < pags.length - 1 ? '<button class="principal" data-prox>Próximo →</button>' : '<button class="principal" data-jogar>▶ Começar a partida guiada</button>'}
        </div></div>`;
    };
    div.onclick = (e) => {
      if (e.target === div || e.target.closest('[data-x]')) return fechar(false);
      if (e.target.closest('[data-fechar-tut]')) return fechar(false);
      if (e.target.closest('[data-prox]')) { i++; desenhar(); }
      else if (e.target.closest('[data-ant]')) { i--; desenhar(); }
      else if (e.target.closest('[data-pag]')) { i = +e.target.closest('[data-pag]').dataset.pag; desenhar(); }
      else if (e.target.closest('[data-jogar]') || e.target.closest('[data-pular]')) fechar(true);
    };
    desenhar();
  });
}

async function comecarTutorial(botao) {
  if (botao) botao.disabled = true;
  try {
    if (!(await tutIntro())) { if (botao) botao.disabled = false; return; }
    const j = await api('partida', 'nova_tutorial', {});
    location.hash = '#partida/' + j.partida.id;
  } catch (e) { aviso(e.message); if (botao) botao.disabled = false; }
}

function fecharCoach() {
  $('#coach')?.remove();
  $('#coach-modal')?.remove();
  TUT_FILA = [];
  TUT_ULTIMA = '';
  document.querySelectorAll('.tut-alvo').forEach((x) => x.classList.remove('tut-alvo'));
}

// Dica de cada rodada a partir da 4ª (aparece na sua vez e enquanto o treinador escolhe).
function tutDicaRodada(rod, g) {
  const c = g.carta || {};
  const el = DADOS.elementos[c.elemento];
  const ganha = el && DADOS.elementos[el.vence];
  return {
    4: ['O placar', `Lá em cima fica o <b>placar</b>: quantas cartas cada um tem, as rodadas vencidas e a sua <b>energia ⚡</b>.
      A energia sobe sozinha a cada ${S.catalogo.energia_cada || 2} rodadas, e quem perde ${S.catalogo.energia_sequencia || 2} seguidas ganha +1 extra. A barra colorida mostra quem está na frente.`, '.lado.eu'],
    5: ['Elementos', el ? `Sua carta é de <b>${esc(el.icone)} ${esc(el.nome)}</b>: contra uma carta de ${esc(ganha ? ganha.icone + ' ' + ganha.nome : '')} ela ganha <b>+${DADOS.bonus}%</b> no atributo.
      Os elementos formam um ciclo: cada um vence um e perde para outro. O ícone fica na carta.` : `Cada carta tem um <b>elemento</b>. Ele dá +${DADOS.bonus}% quando o seu vence o do rival. Os elementos formam um ciclo.`, '#minha-carta .carta'],
    6: ['Repetidas e estrelas', `Fora da partida, as <b>cartas repetidas</b> valem muito: dá para <b>fundir</b> (${(S.catalogo.fusao_2em2 || []).length ? '3 iguais, ou 2 nas Lendárias+' : '3 iguais'} = 1★, +${S.catalogo.bonus_estrela}% por estrela),
      <b>vender</b> ao jogo, <b>anunciar</b> no Mercado ou <b>trocar</b> com outro jogador. Tudo isso fica em Coleção › ♻️ Repetidas.`],
    7: ['Montando o deck', `No seu deck de ${S.catalogo.tamanho_deck} cartas, juntar <b>3 ou mais do mesmo anime</b> dá sinergia (até +${Math.max(...Object.values(S.catalogo.sinergia || { 0: 4 }))}%), e personagens do mesmo <b>grupo</b> (Akatsuki, Hashira...) somam mais.
      Só cabe 1 carta Mestre e 1 Divina. Na tela Meu deck, o botão "Montar o mais forte" ajuda.`],
    8: ['Última rodada!', `Numa partida normal são ${S.catalogo.tamanho_deck} cartas e até ${S.catalogo.max_rodadas || 30} rodadas: ganha quem ficar com todas, ou com mais cartas no fim.
      Partidas valem moedas, XP, missões do dia e conquistas.`],
  }[rod] || null;
}

// momento: parimpar | vez | espera | revelar | fim
function coachTutorial(p, g, momento) {
  if (!p.tutorial) return;
  document.querySelectorAll('.tut-alvo').forEach((x) => x.classList.remove('tut-alvo'));
  let c = $('#coach');
  if (!c) {
    c = document.createElement('div');
    c.id = 'coach';
    document.body.appendChild(c);
    c.addEventListener('click', (e) => { if (e.target.closest('[data-coach-min]')) c.classList.toggle('minimo'); });
  }
  const alvo = (sel) => { const el = document.querySelector(sel); if (el) el.classList.add('tut-alvo'); };
  const rod = g.rodada || 1;
  let passo = 0;
  let titulo = '';
  let txt = '';
  let extra = '';
  if (momento === 'parimpar') {
    passo = 1;
    titulo = 'Par ou ímpar';
    txt = `<b>Bem-vindo ao Duelo de Cartas!</b> Antes de cada partida, um <b>par ou ímpar</b> decide quem começa.
      Escolha PAR ou ÍMPAR e depois quantos dedos mostrar (0 a 5). Somando os dois números, quem acertar escolhe o atributo da 1ª rodada. Aqui no tutorial você sempre ganha 😉`;
  } else if (momento === 'revelar') {
    const u = g.ultima || {};
    titulo = 'Resultado da rodada';
    const porque = { mestra: 'A carta Mestre ganhou sem nem comparar os números.', grupo_a: 'Carta do grupo A derruba a carta Mestre!' }[u.motivo]
      || 'Comparando o atributo escolhido (com os bônus de golpe, elemento e sinergia), o maior venceu.';
    txt = u.resultado === 'vitoria'
      ? `<b>Você venceu a rodada!</b> ${porque} As duas cartas vão para o fim do seu monte, e você escolhe o próximo atributo.`
      : u.resultado === 'derrota' ? `<b>Você perdeu esta.</b> ${porque} As duas cartas foram para o rival, e agora ele escolhe o atributo. Faz parte: perder seguidas dá energia extra!`
        : '<b>Empate!</b> As cartas ficam na mesa (no meio) e vão para quem vencer a próxima rodada.';
  } else if (momento === 'fim') {
    const pr = (g.fim && g.fim.premio) || {};
    titulo = 'Fim do tutorial';
    if (g.fim && g.fim.resultado === 'vitoria') {
      txt = `<b>🎓 Tutorial concluído!</b> ${pr.tutorial ? `Você ganhou <b>${pr.tutorial} moedas</b>. ` : ''}Agora você já sabe o principal. Próximos passos:`;
      extra = `<ol class="coach-passos">
        <li><b>Abra pacotes</b> na Loja para ganhar cartas novas.</li>
        <li><b>Monte seu deck</b> (Meu deck › "Montar o mais forte").</li>
        <li>Jogue a <b>Batalha</b> no fácil ou o <b>Modo História</b> para treinar e ganhar moedas.</li>
        <li>Faça as <b>missões do dia</b> e pegue o <b>prêmio de login</b> todo dia.</li></ol>
        <p class="coach-dica">💡 <b>Deck:</b> 3+ cartas do mesmo anime dão sinergia, e só cabe 1 Mestre. <b>Repetidas:</b> funda para ganhar estrelas, venda, anuncie ou troque em Coleção › ♻️ Repetidas.</p>
        <div class="linha"><button class="principal" data-ir="loja">🛒 Loja</button><button data-ir="deck">🃏 Meu deck</button><button data-ir="historia">📖 História</button><button data-ir="guia">📘 Guia completo</button><button data-ir="lobby">Início</button></div>`;
    } else {
      txt = '<b>Fim do tutorial.</b> Quer tentar de novo? Os passos são sempre os mesmos. Todas as regras também estão no Guia do jogo.';
      extra = '<div class="linha"><button class="principal" data-ir="lobby">Início</button><button data-ir="guia">📘 Guia do jogo</button></div>';
    }
  } else if (rod === 1 && momento === 'vez') {
    const c0 = g.carta;
    const melhor = S.atributos.reduce((b, a) => (b && c0.valores[b.id] >= c0.valores[a.id] ? b : a), null);
    passo = 2;
    titulo = 'Escolha o atributo';
    txt = `Esta é a sua carta. Ela tem <b>6 atributos</b>, e você não vê a carta do rival. Na sua vez, escolha um: o <b>maior valor vence</b> a rodada.
      A dica é sempre escolher o mais alto. Clique em <b>${esc(nomeAtr(c0, melhor).nome)} (${c0.valores[melhor.id]})</b>.`;
    alvo(`#minha-carta [data-atributo="${melhor.id}"]`);
  } else if (rod === 2 && momento === 'vez') {
    const h = g.habilidade;
    passo = 3;
    titulo = 'O golpe';
    if (S.partida && S.partida.armada) {
      txt = `<b>Golpe ativado!</b> O ${esc(h.nome)} soma +${h.valor}% no atributo que você escolher agora. Clique no atributo mais alto.`;
    } else if (h && h.pode) {
      txt = `Cada personagem tem um <b>golpe</b> próprio, no quadro embaixo da carta. Ele custa energia ⚡ e cada carta só usa o seu <b>uma vez por partida</b>.
        Aqui você começou com a energia cheia. Clique em <b>${esc(h.nome)}</b> e depois num atributo.`;
      alvo('#usar-hab');
    } else {
      txt = 'Escolha o atributo mais alto da sua carta.';
    }
  } else if (rod === 3 && momento === 'vez' && g.carta.mestra) {
    passo = 4;
    titulo = 'A carta Mestre';
    txt = `Esta é uma carta <b>Mestre</b> ★: ela vence qualquer carta, menos as do <b>grupo A</b> (código terminado em A). Cada anime tem só uma, e no deck cabe só 1.
      Aperte <b>👑 Mestre!</b> para vencer na hora. ${$('#b-trunfo') ? '' : 'Ou escolha qualquer atributo.'}`;
    alvo($('#b-trunfo') ? '#b-trunfo' : '#minha-carta .carta');
  } else {
    passo = Math.min(TUT_PASSOS, rod + 1);
    const d = tutDicaRodada(rod, g);
    titulo = d ? d[0] : (momento === 'espera' ? 'Vez do treinador' : 'Sua vez');
    const antes = momento === 'espera' ? 'O treinador venceu a última rodada, então <b>ele escolhe o atributo</b> agora. Espere a sua vez.<br>'
      : 'Sua vez: escolha um atributo da sua carta (o mais alto costuma ganhar).<br>';
    txt = antes + (d ? d[1] : 'Agora é com você: vença as rodadas que faltam!');
    if (d && d[2]) alvo(d[2]);
  }
  const html = `<div class="coach-topo" data-coach-min title="Clique para minimizar ou abrir"><span>🎓 Treinador${titulo ? ` · ${titulo}` : ''}</span>
      ${passo ? `<small>Passo ${passo} de ${TUT_PASSOS}</small>` : ''}<i class="coach-min">▾</i></div>
    ${passo ? `<div class="coach-barra"><i style="width:${Math.round(100 * passo / TUT_PASSOS)}%"></i></div>` : ''}
    <div class="coach-corpo"><p>${txt}</p>${extra}</div>`;
  c.innerHTML = html;
  if (momento === 'fim') c.classList.remove('minimo');
  tutExplicar(html, [momento, rod, titulo, passo, txt].join('|'));
}

// Cada explicação nova aparece primeiro no MEIO da tela, com o resto do jogo bloqueado, e só segue no botão
// "Compreendi". Depois ela fica pequena no canto (para reler) e o jogador faz a ação destacada.
// Se chegarem várias seguidas (ex.: resultado da rodada e a vez seguinte), elas entram numa fila.
let TUT_FILA = [];
let TUT_ULTIMA = '';
function tutExplicar(html, chave) {
  if (chave === TUT_ULTIMA || TUT_FILA.some((x) => x.chave === chave)) return;
  TUT_ULTIMA = chave;
  TUT_FILA.push({ html, chave });
  if (!$('#coach-modal')) tutProxima();
}
function tutProxima() {
  const item = TUT_FILA.shift();
  const canto = $('#coach');
  if (!item) {
    $('#coach-modal')?.remove();
    if (canto) canto.hidden = false;
    return;
  }
  if (canto) canto.hidden = true;
  let m = $('#coach-modal');
  if (!m) {
    m = document.createElement('div');
    m.id = 'coach-modal';
    document.body.appendChild(m);
    // o fundo escuro segura todos os cliques: só a caixa do treinador funciona
    m.addEventListener('click', (e) => {
      if (e.target.closest('[data-compreendi]')) { e.stopPropagation(); tutProxima(); return; }
      if (!e.target.closest('[data-ir]')) e.stopPropagation();
    });
  }
  m.innerHTML = `<div class="coach-caixa">${item.html.replace('data-coach-min', '')}
    <div class="coach-ok"><button class="principal" data-compreendi>Compreendi ✓</button></div></div>`;
  m.querySelector('.coach-min')?.remove();
  m.querySelector('[data-compreendi]').focus();
}
