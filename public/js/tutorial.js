// Tutorial: antes da partida, uma explicação em páginas (Como jogar) e, durante a partida guiada, o balão do treinador.
// Ele explica cada passo, rodada a rodada, e destaca o que clicar. O Guia completo (rota #guia) fica em guia.js.

// Carta de exemplo para as explicações: uma Rara com golpe de bônus e elemento (a primeira que achar).
function tutCartaExemplo() {
  const l = S.catalogo.cartas;
  return l.find((c) => c.raridade === 'rara' && !c.mestra && c.elemento && c.habilidade && c.habilidade.efeito === 'bonus')
    || l.find((c) => !c.mestra && c.habilidade) || l[0];
}

// Tabela das vantagens de elemento: cada um vence um e perde para outro (ciclo).
function tutTabelaElementos(destaque) {
  const els = Object.values(DADOS.elementos || {});
  if (!els.length) return '';
  const perde = (e) => els.find((x) => x.vence === e.id);
  return `<table class="tut-tabela"><tr><th>Elemento</th><th>Vence (+${fmt(DADOS.bonus)}%)</th><th>Perde para</th></tr>
    ${els.map((e) => { const v = DADOS.elementos[e.vence] || {}; const pd = perde(e) || {};
      return `<tr class="${destaque && destaque.includes(e.id) ? 'tut-linha-on' : ''}"><td>${esc(e.icone)} <b>${esc(e.nome)}</b></td><td>${esc(v.icone || '')} ${esc(v.nome || '-')}</td><td>${esc(pd.icone || '')} ${esc(pd.nome || '-')}</td></tr>`; }).join('')}</table>
    <p class="sub">O bônus vale no atributo da rodada, para quem tem o elemento que vence. Elementos iguais ou sem relação: ninguém ganha nada.</p>`;
}

// Tabela da sinergia do deck: cartas do mesmo anime e do mesmo grupo.
function tutTabelaSinergia() {
  const k = S.catalogo;
  // cada degrau vale até o próximo: 3 a 5 cartas, 6 a 11, 12 (o deck todo)
  const lin = (tab) => Object.entries(tab || {}).map(([n, pct], i, arr) => {
    const ate = i < arr.length - 1 ? +arr[i + 1][0] - 1 : null;
    const faixa = ate === null ? (+n >= k.tamanho_deck ? `${n} cartas (o deck todo)` : `${n} ou mais cartas`) : `${ate > +n ? `${n} a ${ate}` : n} cartas`;
    return `<tr><td>${faixa}</td><td><b>+${pct}%</b></td></tr>`;
  }).join('');
  return `<div class="tut-tabelas"><table class="tut-tabela"><tr><th colspan="2">Mesmo anime no deck</th></tr>${lin(k.sinergia)}</table>
    <table class="tut-tabela"><tr><th colspan="2">Mesmo grupo (classe)</th></tr>${lin(k.sinergia_grupo)}</table></div>
    <p class="sub">O bônus vale em todos os atributos das cartas que fazem parte da sinergia. Anime e grupo somam, até no máximo <b>+${k.sinergia_teto || 5}%</b> por carta.
      Exemplo: 6 cartas de Naruto Shippuden, 3 delas da Akatsuki: todas as 6 ganham +${(k.sinergia || {})[6] ?? 2}%, e as 3 da Akatsuki ainda +${(k.sinergia_grupo || {})[3] ?? 1}%.</p>`;
}

// Formas de ganhar (e de perder) uma partida.
function tutFormasGanhar() {
  const k = S.catalogo;
  return `<ol class="tut-lista">
    <li><b>Ficar com todas as cartas</b> do rival: a partida acaba na hora.</li>
    <li><b>Acabaram as rodadas</b> (${k.max_rodadas || 40} numa partida normal): ganha quem tiver <b>mais cartas</b>. Número igual é empate.</li>
    <li><b>O rival desiste</b> (botão <b>🏳️ Desistir</b>, embaixo da mesa) ou <b>abandona</b>: no Online, quem deixa o tempo acabar 3 vezes perde a partida.</li></ol>`;
}

function tutPaginas() {
  const c = tutCartaExemplo();
  const el = DADOS.elementos[c.elemento];
  const h = c.habilidade || {};
  const en = S.catalogo.energia || {};
  const k = S.catalogo;
  return [
    { icone: '🎯', titulo: 'O objetivo e as rodadas', html: `<p>Cada jogador tem um <b>monte de ${k.tamanho_deck} cartas</b> (o deck). Em cada rodada os dois mostram a carta de cima e comparam <b>um atributo</b>.
      Quem tiver o valor maior <b>vence a rodada e leva as duas cartas</b>.</p>
      <p>Uma partida normal tem até <b>${k.max_rodadas || 40} rodadas</b>. Aqui no tutorial são ${5} cartas para cada um e até 8 rodadas.</p>
      <p><b>Formas de ganhar a partida:</b></p>${tutFormasGanhar()}` },
    { icone: '🃏', titulo: 'A carta', carta: c, html: `<ul class="tut-lista">
      <li><b>Código ${esc(c.codigo)}</b>: o número é o grupo de força e a letra a posição no grupo. As do <b>grupo A</b> (letra A) derrubam a carta Mestre.</li>
      <li><b>Raridade</b> (${RARIDADE_NOME[c.raridade]}): Comum, Incomum, Rara, Épica, Lendária, Mítica e Divina.</li>
      <li><b>6 atributos</b>: ${S.atributos.map((a) => esc(nomeAtr(c, a).nome)).join(', ')}. O 6º muda de nome por anime (Chakra, Ki, Haki...).</li>
      ${el ? `<li><b>Elemento ${esc(el.icone)} ${esc(el.nome)}</b> (ícone no canto): dá +${fmt(DADOS.bonus)}% contra ${esc((DADOS.elementos[el.vence] || {}).nome || '')}.</li>` : ''}
      ${h.nome ? `<li><b>Golpe ⚡${h.custo} ${esc(h.nome)}</b> (faixa de baixo): ${esc(h.descricao || '')}</li>` : ''}
      <li><b>Estrelas ★</b>: aparecem nas cartas fundidas com repetidas.</li></ul>
      <p class="sub">No jogo, clique em qualquer carta (ou no ⤢) para vê-la grande, com tudo explicado.</p>` },
    { icone: '⚔️', titulo: 'Vencer, perder e empatar uma rodada', html: `<p>Quem está na vez <b>escolhe o atributo</b> olhando só a própria carta: <b>a carta do rival fica escondida</b> até o resultado.</p>
      <table class="tut-tabela"><tr><th>Resultado</th><th>O que acontece</th></tr>
        <tr><td>✅ <b>Vitória</b></td><td>As duas cartas vão para o <b>fim do seu monte</b> e você escolhe o atributo da próxima rodada.</td></tr>
        <tr><td>❌ <b>Derrota</b></td><td>As duas cartas vão para o monte do rival, e <b>ele escolhe</b> a próxima. Perdeu ${k.energia_sequencia || 2} seguidas? Ganha <b>+1 ⚡ extra</b> a cada nova derrota seguida.</td></tr>
        <tr><td>🤝 <b>Empate</b></td><td>As cartas ficam <b>na mesa</b> e vão todas para quem vencer a rodada seguinte. Quem escolheu continua escolhendo.</td></tr></table>
      <p>A 1ª rodada é decidida no <b>par ou ímpar</b>.</p>` },
    { icone: '⚡', titulo: 'Energia e golpes', html: `<p>Cada personagem tem um <b>golpe próprio</b> (bônus no atributo, espiar a carta do rival, trocar de carta, escudo...). Ele custa <b>energia ⚡</b>.</p>
      <table class="tut-tabela"><tr><th>Energia</th><th>Como funciona</th></tr>
        <tr><td>Começo</td><td>${en.inicial ?? 1} ⚡</td></tr><tr><td>Sobe</td><td>+1 a cada ${k.energia_cada || 2} rodadas, para os dois</td></tr>
        <tr><td>Derrotas seguidas</td><td>+1 extra a partir da ${k.energia_sequencia || 2}ª (vencer zera)</td></tr><tr><td>Máximo</td><td>${en.maximo ?? 5} ⚡</td></tr></table>
      <p>Cada carta usa o próprio golpe <b>uma vez por partida</b>. Guarde energia para as cartas com o melhor golpe.</p>` },
    { icone: '👑', titulo: 'A carta Mestre', html: `<p>Cada anime tem <b>uma carta Mestre</b> (selo ★ MESTRE). Com ela na vez, aperte <b>👑 Mestre!</b>:</p>
      <table class="tut-tabela"><tr><th>Carta do rival</th><th>Resultado</th></tr>
        <tr><td>Carta comum (qualquer grupo menos A)</td><td>✅ Você vence na hora</td></tr>
        <tr><td>Carta do <b>grupo A</b> (código com A)</td><td>❌ Você perde na hora</td></tr>
        <tr><td>Outra carta Mestre</td><td>👀 A carta dele é revelada e você escolhe o atributo</td></tr></table>
      <p>No deck cabe só <b>1 Mestre</b> (e 1 Divina).</p>` },
    { icone: '🔥', titulo: 'Vantagem de elemento', html: tutTabelaElementos() },
    { icone: '🔗', titulo: 'Sinergia e estrelas', html: `${tutTabelaSinergia()}
      <p><b>Estrelas</b>: ${(k.fusao_2em2 || []).length ? '3 cartas iguais (2 nas Lendárias ou melhores)' : '3 cartas iguais'} viram 1 com estrela. Cada ★ dá +${fmt(k.bonus_estrela)}% em todos os atributos, até 5★.</p>` },
    { icone: '✅', titulo: 'Bora jogar!', html: `<p>Agora é uma <b>partida guiada</b> contra o <b>Treinador</b>, com 5 cartas para cada um. Em cada rodada você aprende uma coisa nova:
      atributo, golpe, carta Mestre, <b>o que acontece quando se perde</b>, a vez do rival, o placar e a sinergia.</p>
      <p>Em cada passo o Treinador explica aqui no meio da tela. Clique em <b>Compreendi</b> e faça o que estiver <span class="tut-alvo-ex">destacado em verde</span>.${S.tutorialFeito ? '' : ` Vencendo, você ganha <b>🪙 ${k.premio_tutorial || 200} moedas</b>.`}</p>
      <p class="sub">Depois, todas as regras ficam no <a class="bt-txt" href="#guia" data-fechar-tut>📘 Guia do jogo</a>.</p>` },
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
        <div class="tut-intro-topo"><span class="tut-intro-ico">${p.icone}</span><div><small>🎓 Treinador · Como jogar · ${i + 1} de ${pags.length}</small><h2>${p.titulo}</h2></div></div>
        <div class="tut-intro-corpo ${p.carta ? 'com-carta' : ''}">${p.carta ? `<div class="tut-intro-carta">${cartaHTML(p.carta, { atributos: S.atributos })}</div>` : ''}<div>${p.html}</div></div>
        <div class="tut-pontos">${pags.map((_, k) => `<i class="${k === i ? 'ativo' : k < i ? 'ok' : ''}" data-pag="${k}"></i>`).join('')}</div>
        <div class="linha tut-intro-bts">
          ${i > 0 ? '<button data-ant>← Voltar</button>' : '<button data-pular title="Ir direto para a partida guiada">Pular explicação</button>'}
          ${i < pags.length - 1 ? '<button class="principal" data-prox>Compreendi ✓</button>' : '<button class="principal" data-jogar>Compreendi ✓ Começar a partida</button>'}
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
  TUT_VISTAS = new Set();
  document.querySelectorAll('.tut-alvo').forEach((x) => x.classList.remove('tut-alvo'));
}

// momento: parimpar | vez | espera | revelar | fim
// O roteiro da partida guiada (cartas fixas, ver lib/tutorial.php): 1 atributo, 2 golpe, 3 Mestre, 4 derrota de propósito,
// 5 vez do Treinador, 6 placar e formas de ganhar, 7 sinergia. Cada passo ensina uma coisa diferente.
const TUT_PASSOS = 8;
function coachTutorial(p, g, momento) {
  if (!p.tutorial) return;
  document.querySelectorAll('.tut-alvo').forEach((x) => x.classList.remove('tut-alvo'));
  let c = $('#coach');
  if (!c) {
    c = document.createElement('div');
    c.id = 'coach';
    document.body.appendChild(c);
  }
  const alvo = (sel) => { const el = document.querySelector(sel); if (el) el.classList.add('tut-alvo'); };
  const rod = g.rodada || 1;
  const k = S.catalogo;
  const carta = g.carta || {};
  const nomeA = (id) => { const a = S.atributos.find((x) => x.id === id); return a ? esc(nomeAtr(carta, a).nome) : id; };
  let passo = 0;
  let titulo = '';
  let txt = '';
  let extra = '';
  let atraso = 0;
  if (momento === 'parimpar') {
    passo = 1;
    titulo = 'Par ou ímpar';
    txt = `<b>Bem-vindo ao Shonen Duel!</b> Antes de cada partida, um <b>par ou ímpar</b> decide quem escolhe o atributo da 1ª rodada.
      Escolha PAR ou ÍMPAR e depois quantos dedos mostrar (0 a 5). A soma dos dois números decide. Aqui no tutorial você sempre ganha 😉`;
  } else if (momento === 'revelar') {
    const u = g.ultima || {};
    const r = rod - 1; // a rodada que acabou
    atraso = 1700;     // deixa ver as cartas virando antes de explicar
    titulo = u.resultado === 'derrota' ? 'Você perdeu a rodada' : u.resultado === 'empate' ? 'Empate' : 'Você venceu a rodada';
    const placar = `Agora você tem <b>${g.minhas}</b> carta(s) e o Treinador tem <b>${g.dele}</b>.`;
    if (u.resultado === 'derrota' && r !== 4) {
      txt = `<b>${esc(u.dele.nome)}</b> tinha ${fmt(u.valor_dele)} em ${nomeA(u.atributo)} contra os seus ${fmt(u.valor_meu)}. As duas cartas foram para o Treinador e agora ele escolhe. ${placar}
        Não desista: enquanto você tiver cartas, dá para virar.`;
    } else if (u.resultado === 'derrota') {
      txt = `A carta do Treinador era bem mais forte: <b>${esc(u.dele.nome)}</b> tinha ${fmt(u.valor_dele)} contra os seus ${fmt(u.valor_meu)}.`;
      extra = `<table class="tut-tabela"><tr><th>Quando você perde</th></tr>
          <tr><td>❌ A sua carta e a dele vão para o <b>monte do rival</b>.</td></tr>
          <tr><td>🎯 Agora <b>ele escolhe</b> o atributo da próxima rodada. Você só vai poder escolher de novo quando vencer uma.</td></tr>
          <tr><td>⚡ Se perder ${k.energia_sequencia || 2} seguidas, você ganha <b>+1 de energia extra</b> a cada nova derrota, para virar o jogo com um golpe.</td></tr>
          <tr><td>🃏 Cartas não somem: a que você perdeu pode voltar se você vencer a rodada em que ela aparecer do lado dele.</td></tr></table>
        <p>${placar}</p>`;
    } else if (u.resultado === 'empate') {
      txt = `Os valores ficaram iguais. As duas cartas ficam <b>na mesa</b> e vão para quem vencer a próxima rodada. ${placar}`;
    } else if (r === 1) {
      txt = `Seu <b>${nomeA(u.atributo)}</b> (${fmt(u.valor_meu)}) ganhou do dele (${fmt(u.valor_dele)}). As duas cartas foram para o <b>fim do seu monte</b> e você continua escolhendo. ${placar}`;
    } else if (r === 2) {
      txt = `O golpe <b>somou o bônus</b> no valor: ${fmt(u.valor_meu)} contra ${fmt(u.valor_dele)}. Esse golpe já foi usado: esta carta só usa de novo na próxima partida. ${placar}`;
    } else if (r === 3) {
      txt = `A carta Mestre venceu <b>sem comparar números</b>. Do lado do rival, só uma carta do grupo A teria derrubado ela. ${placar}`;
    } else if (u.escolheu !== 'eu') {
      txt = `O Treinador escolheu <b>${nomeA(u.atributo)}</b>, o melhor da carta dele, mas a sua era maior nesse atributo: ${fmt(u.valor_meu)} contra ${fmt(u.valor_dele)}.
        Por isso quem escolhe não ganha sempre. Agora a vez voltou para você. ${placar}`;
    } else {
      txt = `${fmt(u.valor_meu)} contra ${fmt(u.valor_dele)}. ${placar}${g.dele === 1 ? ' Falta só uma carta para ficar com todas!' : ''}`;
    }
  } else if (momento === 'fim') {
    const pr = (g.fim && g.fim.premio) || {};
    titulo = 'Fim do tutorial';
    const como = { cartas: 'Você ficou com <b>todas as cartas</b> do Treinador', rodadas: 'Acabaram as rodadas e você tinha <b>mais cartas</b>' }[g.fim && g.fim.motivo] || 'A partida acabou';
    if (g.fim && g.fim.resultado === 'vitoria') {
      txt = `<b>🎓 Tutorial concluído!</b> ${como}. ${pr.tutorial ? `Você ganhou <b>${pr.tutorial} moedas</b>. ` : ''}Lembrando as formas de ganhar:`;
      extra = `${tutFormasGanhar()}<p><b>Próximos passos:</b> abra pacotes na Loja, monte seu deck (use a sinergia!), jogue a Batalha no fácil ou o Modo História, e faça as missões do dia.</p>
        <div class="linha"><button class="principal" data-ir="loja">🛒 Loja</button><button data-ir="deck">🃏 Meu deck</button><button data-ir="historia">📖 História</button><button data-ir="guia">📘 Guia completo</button><button data-ir="lobby">Início</button></div>`;
    } else {
      txt = `<b>Fim do tutorial.</b> ${como}. Quer tentar de novo? Os passos são sempre os mesmos. Todas as regras também estão no Guia do jogo.`;
      extra = '<div class="linha"><button class="principal" data-ir="lobby">Início</button><button data-ir="guia">📘 Guia do jogo</button></div>';
    }
  } else if (momento === 'espera') {
    passo = 6;
    titulo = 'A vez do Treinador';
    const el = DADOS.elementos[carta.elemento];
    txt = `Como você perdeu a última rodada, <b>agora quem escolhe é o Treinador</b>. Ele olha só a carta dele e escolhe o atributo mais forte dela. Você não precisa fazer nada: espere o resultado.`;
    extra = `<p>Enquanto isso, veja os <b>elementos</b>. A sua carta${el ? ` é de <b>${esc(el.icone)} ${esc(el.nome)}</b>` : ''}: se o elemento dela vencer o da carta dele, ela ganha +${fmt(DADOS.bonus)}% no atributo.</p>${tutTabelaElementos(el ? [el.id] : [])}`;
  } else if (rod === 1) {
    const melhor = S.atributos.reduce((b, a) => (b && carta.valores[b.id] >= carta.valores[a.id] ? b : a), null);
    passo = 2;
    titulo = 'Escolha o atributo';
    txt = `Esta é a sua carta. Ela tem <b>6 atributos</b>, e a do rival está virada. Na sua vez você escolhe um: <b>o maior valor vence</b>.
      Como você não sabe a carta dele, o normal é escolher o seu atributo mais alto. Aqui é <b>${nomeA(melhor.id)} (${carta.valores[melhor.id]})</b>.`;
    alvo(`#minha-carta [data-atributo="${melhor.id}"]`);
  } else if (rod === 2) {
    const h = g.habilidade;
    passo = 3;
    titulo = 'O golpe';
    if (S.partida && S.partida.armada) {
      txt = `<b>Golpe ativado!</b> O ${esc(h.nome)} soma <b>+${fmt(h.valor)}%</b> no atributo que você escolher agora. Escolha um atributo para ver o bônus entrar no valor.`;
      alvo('#minha-carta .carta');
    } else if (h && h.pode) {
      txt = `Embaixo da carta fica o <b>golpe</b> do personagem: <b>${esc(h.nome)}</b>. Ele custa ${h.custo} ⚡ e só pode ser usado <b>uma vez por partida</b> por esta carta.
        Aqui você começou com a energia cheia. Clique no golpe e depois num atributo.`;
      alvo('#usar-hab');
    } else {
      txt = 'Escolha um atributo da sua carta.';
    }
  } else if (rod === 3 && carta.mestra) {
    passo = 4;
    titulo = 'A carta Mestre';
    txt = `Esta é uma carta <b>Mestre</b> ★. Em vez de escolher um atributo, aperte <b>👑 Mestre!</b>:`;
    extra = `<table class="tut-tabela"><tr><th>Se a carta do rival for...</th><th>Resultado</th></tr>
      <tr><td>Comum (sem A no código)</td><td>✅ vence na hora</td></tr><tr><td>do grupo A</td><td>❌ perde na hora</td></tr>
      <tr><td>outra Mestre</td><td>👀 a dele aparece e você escolhe o atributo</td></tr></table><p class="sub">Cada anime tem só uma Mestre, e no deck cabe só 1.</p>`;
    alvo($('#b-trunfo') ? '#b-trunfo' : '#minha-carta .carta');
  } else if (rod === 4) {
    passo = 5;
    titulo = 'Atenção: rodada diferente';
    txt = `Desta vez a sua carta é <b>fraca</b> e o Treinador separou uma carta <b>muito forte</b> (você não consegue ver, mas ele avisou 😅).
      Não existe atributo que ganhe aqui: escolha <b>qualquer um</b> e veja <b>o que acontece quando você perde</b> uma rodada.`;
    alvo('#minha-carta .carta');
  } else if (rod === 6) {
    passo = 7;
    titulo = 'O placar e como ganhar';
    txt = `Olhe o <b>placar</b> lá em cima: as cartas de cada um, as rodadas vencidas e a <b>energia ⚡</b> (sobe +1 a cada ${k.energia_cada || 2} rodadas). A barra colorida mostra quem está na frente.
      Esta é a rodada ${rod} de no máximo 8. Formas de ganhar:`;
    const melhor = S.atributos.reduce((b, a) => (b && carta.valores[b.id] >= carta.valores[a.id] ? b : a), null);
    extra = `${tutFormasGanhar()}<p>O monte gira: a sua <b>${esc(carta.nome)}</b> voltou, e do outro lado vem a carta forte que te venceu na rodada 4.
      Para recuperá-la, use o ponto mais forte da sua: <b>${nomeA(melhor.id)} (${carta.valores[melhor.id]})</b>.</p>`;
    alvo('.placar');
    alvo(`#minha-carta [data-atributo="${melhor.id}"]`);
  } else {
    passo = 8;
    titulo = 'Montando o deck';
    txt = `Fora da partida, o seu <b>deck de ${k.tamanho_deck} cartas</b> ganha bônus de <b>sinergia</b> quando junta personagens do mesmo anime ou do mesmo grupo:`;
    const melhor = S.atributos.reduce((b, a) => (b && carta.valores[b.id] >= carta.valores[a.id] ? b : a), null);
    extra = `${tutTabelaSinergia()}<p>Agora é com você: o Treinador tem só mais uma carta. Escolha o atributo que achar melhor (dica: ${nomeA(melhor.id)} é o maior). Vencendo, você fica com <b>todas as cartas</b> e ganha a partida.</p>`;
    alvo('#minha-carta .carta');
  }
  const html = `<div class="coach-topo" data-coach-min title="Clique para minimizar ou abrir"><span>🎓 Treinador${titulo ? ` · ${titulo}` : ''}</span>
      ${passo ? `<small>Passo ${passo} de ${TUT_PASSOS}</small>` : ''}<i class="coach-min">▾</i></div>
    ${passo ? `<div class="coach-barra"><i style="width:${Math.round(100 * passo / TUT_PASSOS)}%"></i></div>` : ''}
    <div class="coach-corpo"><p>${txt}</p>${extra}</div>`;
  c.innerHTML = html;
  if (momento === 'fim') c.classList.remove('minimo');
  tutExplicar(html, momento === 'espera' ? 'espera' : [momento, rod, titulo, passo, txt].join('|'), atraso);
  // Depois da derrota da rodada 4 a vez é do Treinador: a explicação dele (com os elementos) entra logo na fila,
  // mesmo que ele jogue rápido demais para a tela "espera" aparecer.
  if (momento === 'revelar' && rod - 1 === 4 && (g.ultima || {}).resultado === 'derrota') coachTutorial(p, g, 'espera');
}

// Cada explicação nova aparece primeiro no MEIO da tela, com o resto do jogo bloqueado, e só segue no botão
// "Compreendi". Depois o jogador faz a ação destacada em verde.
// Se chegarem várias seguidas (ex.: resultado da rodada e a vez seguinte), elas entram numa fila.
let TUT_FILA = [];
let TUT_VISTAS = new Set();
function tutExplicar(html, chave, atraso) {
  if (TUT_VISTAS.has(chave)) return;
  TUT_VISTAS.add(chave);
  TUT_FILA.push({ html, chave });
  if ($('#coach-modal')) return;
  if (atraso) {
    // um véu transparente segura os cliques enquanto as cartas viram; depois a caixa aparece
    const m = tutModal();
    m.classList.add('aguarde');
    setTimeout(tutProxima, atraso);
  } else tutProxima();
}
function tutModal() {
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
  return m;
}
function tutProxima() {
  const item = TUT_FILA.shift();
  if (!item) {
    $('#coach-modal')?.remove();
    return;
  }
  const m = tutModal();
  m.classList.remove('aguarde');
  m.innerHTML = `<div class="coach-caixa">${item.html.replace('data-coach-min', '')}
    <div class="coach-ok"><button class="principal" data-compreendi>Compreendi ✓</button></div></div>`;
  m.querySelector('.coach-min')?.remove();
  m.querySelector('[data-compreendi]').focus();
}
