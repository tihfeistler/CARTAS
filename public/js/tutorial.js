// Tutorial: balão do treinador durante a partida guiada. Explica cada passo e destaca o que clicar.
async function comecarTutorial(botao) {
  if (botao) botao.disabled = true;
  try {
    const j = await api('partida', 'nova_tutorial', {});
    location.hash = '#partida/' + j.partida.id;
  } catch (e) { aviso(e.message); if (botao) botao.disabled = false; }
}

function fecharCoach() {
  $('#coach')?.remove();
  document.querySelectorAll('.tut-alvo').forEach((x) => x.classList.remove('tut-alvo'));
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
  }
  const alvo = (sel) => { const el = document.querySelector(sel); if (el) el.classList.add('tut-alvo'); };
  const rod = g.rodada || 1;
  let passo = '';
  let txt = '';
  if (momento === 'parimpar') {
    passo = 'Passo 1 de 5';
    txt = `<b>Bem-vindo ao Duelo de Cartas!</b> Antes de cada partida, um <b>par ou ímpar</b> decide quem começa.
      Escolha PAR ou ÍMPAR e depois quantos dedos mostrar. Quem ganhar escolhe o atributo da 1ª rodada.`;
  } else if (momento === 'revelar') {
    const u = g.ultima || {};
    txt = u.resultado === 'vitoria'
      ? `<b>Você venceu a rodada!</b> ${u.motivo === 'mestra' ? 'A carta Mestre ganhou sem nem comparar os números. ' : 'Seu valor foi maior. '}As duas cartas vão para o fim do seu monte. Quem vence escolhe o próximo atributo.`
      : u.resultado === 'derrota' ? '<b>Você perdeu esta.</b> As duas cartas foram para o rival, e agora ele escolhe o atributo. Sem problema, faz parte!'
        : '<b>Empate!</b> As cartas ficam na mesa e vão para quem vencer a próxima rodada.';
  } else if (momento === 'espera') {
    txt = 'O treinador está escolhendo um atributo. Espere a sua vez.';
  } else if (momento === 'fim') {
    const pr = (g.fim && g.fim.premio) || {};
    txt = g.fim && g.fim.resultado === 'vitoria'
      ? `<b>🎓 Tutorial concluído!</b> ${pr.tutorial ? `Você ganhou <b>${pr.tutorial} moedas</b> de prêmio. ` : ''}Numa partida normal são ${S.catalogo.tamanho_deck} cartas e até ${S.catalogo.max_rodadas || 30} rodadas: ganha quem ficar com todas, ou com mais cartas no fim.
        Monte seu deck, abra pacotes na Loja e experimente o Modo História!`
      : '<b>Fim do tutorial.</b> Quer tentar de novo? Os passos são sempre os mesmos.';
  } else if (rod === 1) {
    const c0 = g.carta;
    const melhor = S.atributos.reduce((b, a) => (b && c0.valores[b.id] >= c0.valores[a.id] ? b : a), null);
    passo = 'Passo 2 de 5';
    txt = `Esta é a sua carta. Cada carta tem 6 atributos. Na sua vez, você escolhe um: o maior valor vence a rodada.
      Clique no mais alto: <b>${esc(nomeAtr(c0, melhor).nome)} (${c0.valores[melhor.id]})</b>.`;
    alvo(`#minha-carta [data-atributo="${melhor.id}"]`);
  } else if (rod === 2) {
    const h = g.habilidade;
    passo = 'Passo 3 de 5';
    if (S.partida && S.partida.armada) {
      txt = `<b>Golpe ativado!</b> O ${esc(h.nome)} soma +${h.valor}% no atributo que você escolher agora. Clique num atributo.`;
    } else if (h && h.pode) {
      txt = `Cada personagem tem um <b>golpe</b> próprio. Ele custa energia ⚡ e cada carta só usa o seu uma vez por partida.
        Aqui você começou com a energia cheia. Clique em <b>${esc(h.nome)}</b> e depois num atributo.`;
      alvo('#usar-hab');
    } else {
      txt = 'Escolha um atributo da sua carta.';
    }
  } else if (rod === 3 && g.carta.mestra) {
    passo = 'Passo 4 de 5';
    txt = `Esta é uma carta <b>Mestre</b> ★: ela vence qualquer carta, menos as do <b>grupo A</b> (código terminado em A). Duas cartas Mestre comparam o atributo.
      No deck você pode ter só 1. Escolha qualquer atributo.`;
    alvo('#minha-carta .carta');
  } else {
    passo = 'Passo 5 de 5';
    txt = `Mais umas dicas: <b>elementos</b> dão +${DADOS.bonus}% quando o seu vence o do rival, e cartas do <b>mesmo anime</b> no deck ganham sinergia.
      A energia sobe sozinha durante a partida. Agora é com você: vença as rodadas que faltam!`;
  }
  c.innerHTML = `<div class="coach-topo"><span>🎓 Treinador</span>${passo ? `<small>${passo}</small>` : ''}</div><p>${txt}</p>
    ${momento === 'fim' ? '<div class="linha"><button class="principal" data-ir="deck">Montar meu deck</button><button data-ir="historia">Modo História</button><button data-ir="lobby">Início</button></div>' : ''}`;
}
