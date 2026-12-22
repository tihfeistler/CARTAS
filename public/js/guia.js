// Guia do jogo (rota #guia ou #guia/<seção>): todas as regras explicadas com os números de agora (vêm do catálogo).
function guiaSecoes() {
  const k = S.catalogo;
  const rec = k.recompensas || {};
  const en = k.energia || {};
  const venda = k.venda_repetida || {};
  const els = Object.values(DADOS.elementos || {});
  const ordemRar = ['comum', 'incomum', 'rara', 'epica', 'lendaria', 'mitica', 'divina'];
  const sin = sinergiaTexto(k.sinergia);
  const sinG = sinergiaTexto(k.sinergia_grupo);
  return [
    ['basico', '🎯', 'Objetivo e rodada', `
      <p>Os dois jogadores têm um monte de <b>${k.tamanho_deck} cartas</b> (o seu deck). Em cada rodada, cada um mostra a carta de cima.</p>
      <ol><li>Quem está na vez escolhe <b>um dos 6 atributos</b> da própria carta (sem ver a do rival).</li>
        <li>Comparam o atributo, já com os bônus. O <b>maior vence</b> e leva as duas cartas para o fim do monte.</li>
        <li>Quem venceu escolhe o atributo da próxima rodada. Empate: as cartas ficam na mesa e vão para quem vencer a seguinte.</li></ol>
      <p>A partida acaba quando alguém fica com <b>todas as cartas</b> ou depois de <b>${k.max_rodadas || 40} rodadas</b> (vence quem tiver mais cartas). Quem começa sai no <b>par ou ímpar</b>.</p>
      <p>No Online você tem ${k.seg_por_jogada || 25} s para jogar; se o tempo acabar, o jogo escolhe por você.</p>`],
    ['carta', '🃏', 'A carta', `
      <ul><li><b>Código</b> (ex.: 3B): o número é o grupo de força e a letra a posição. O <b>grupo A</b> é o único que derruba a carta Mestre.</li>
        <li><b>Raridade</b>: ${ordemRar.map((r) => RARIDADE_NOME[r]).join(' → ')}. A Divina é a mais rara.</li>
        <li><b>Atributos</b>: ${S.atributos.map((a) => esc(a.nome)).join(', ')}. O 6º muda de nome conforme o anime (Chakra, Ki, Haki, Cosmo...).</li>
        <li><b>Versões</b>: o mesmo personagem pode ter várias cartas (ex.: forma normal e transformada), cada uma com raridade própria.</li>
        <li><b>Grupos</b> (🔗): organizações do anime, como Akatsuki ou Hashira. Contam para a sinergia e para os álbuns de grupo.</li></ul>
      <p>Clique em qualquer carta (ou no ⤢) para vê-la grande, com golpe, elemento e versões.</p>`],
    ['energia', '⚡', 'Energia e golpes', `
      <p>Cada carta tem um <b>golpe próprio</b>, com nome do personagem. Tipos de efeito:</p>
      <ul><li><b>Bônus</b>: +% no atributo escolhido (de 0,9% a ${fmt(k.golpe_max || 3)}%).</li><li><b>Espiar</b>: mostra a carta do rival antes de escolher.</li>
        <li><b>Trocar</b>: manda a carta para o fim do monte e puxa a próxima.</li><li><b>Foco</b>: ignora o elemento e o poder de Mestre do rival.</li>
        <li><b>Escudo</b>: se perder, a carta volta para o seu monte.</li></ul>
      <p>O golpe custa <b>energia</b>. Ela começa em ${en.inicial ?? 1}, sobe +1 a cada ${k.energia_cada || 2} rodadas para os dois e vai até ${en.maximo ?? 5}.
        Quem perde ${k.energia_sequencia || 2} rodadas seguidas ganha +1 extra a cada nova derrota seguida (vencer zera). Cada carta usa o próprio golpe <b>uma vez por partida</b>.</p>`],
    ['mestre', '👑', 'Carta Mestre', `
      <p>Cada anime tem <b>uma carta Mestre</b> (selo ★ MESTRE). Ela vence qualquer carta, <b>menos as do grupo A</b>.</p>
      <p>Na sua vez com a Mestre, aperte <b>👑 Mestre!</b>: contra carta comum vence na hora; contra grupo A perde na hora; contra outra Mestre, a carta do rival é revelada e você escolhe o atributo.</p>
      <p>No deck: no máximo <b>1 Mestre</b> e <b>${k.deck_max_divinas || 1} Divina</b>${k.deck_pontos_max ? `, e até <b>${k.deck_pontos_max} pontos</b>: cada carta custa pela raridade (${Object.entries(k.deck_custo || {}).map(([r, v]) => `${RARIDADE_NOME[r]} ${v}`).join(', ')}). Quem põe uma Divina abre mão de força no resto do deck`: ''}. Na primeira entrada, o jogo sorteia 3 cartas Mestre e você escolhe uma de presente.</p>`],
    ['bonus', '🔥', 'Elementos, sinergia e estrelas', `
      <p><b>Elementos</b>: +${fmt(DADOS.bonus)}% quando o seu vence o do rival. ${els.length ? els.map((e) => `${esc(e.icone)} ${esc(e.nome)} vence ${esc((DADOS.elementos[e.vence] || {}).nome || '?')}`).join(' · ') : ''}</p>
      <p><b>Sinergia de anime</b> (cartas do mesmo anime no deck): ${sin}. <b>Grupos</b>: ${sinG}. A soma por carta não passa de ${k.sinergia_teto || 5}%.</p>
      <p><b>Estrelas</b>: cada ★ dá +${fmt(k.bonus_estrela)}% em todos os atributos, até 5★. Veja como ganhar em Repetidas.</p>
      <p class="sub">Arenas e versos de carta são só visuais: não mudam nada no jogo.</p>`],
    ['repetidas', '♻️', 'Repetidas e fusão', `
      <p>Você sempre fica com 1 de cada carta. Cada cópia a mais pode virar:</p>
      <ul><li><b>⭐ Estrela (fusão)</b>: ${(k.fusao_2em2 || []).length ? '3 cartas iguais (2 nas Lendárias, Míticas e Divinas)' : '3 cartas iguais'} viram 1 de 1★; 3 de 1★ viram 1 de 2★, e assim até 5★.</li>
        <li><b>🪙 Moedas</b>: o jogo compra na hora. ${ordemRar.map((r) => `${RARIDADE_NOME[r]} ${venda[r] ?? '?'}`).join(' · ')}.</li>
        <li><b>🏪 Anúncio no Mercado</b>: outro jogador compra pelo preço que você pedir (o jogo fica com uma taxa).</li>
        <li><b>🔁 Troca</b>: você oferece a cópia (e moedas, se quiser) por uma repetida de outro jogador.</li></ul>
      <p>Tudo isso fica em <a class="bt-txt" href="#repetidas">Coleção › ♻️ Repetidas</a>, com "Fundir tudo que der" e venda em lote por raridade.</p>`],
    ['modos', '🗺️', 'Modos de jogo', `
      <ul><li><b>🎓 Tutorial</b>: partida guiada (pode repetir quando quiser).</li>
        <li><b>⚔️ Online ranqueado</b>: contra outro jogador, vale pontos e divisão (Bronze → Grão-Mestre). Vitória 🪙 ${(rec.online || [])[0] ?? '?'}, derrota ${(rec.online || [])[1] ?? '?'}.</li>
        <li><b>🎮 Online casual</b>: sem pontos, só moedas e XP.</li>
        <li><b>🤖 Batalha</b>: contra o computador, fácil (🪙 ${(rec.ia_facil || [])[0] ?? '?'}), normal (🪙 ${(rec.ia_normal || [])[0] ?? '?'}) ou difícil (🪙 ${(rec.ia_dificil || [])[0] ?? '?'}).</li>
        <li><b>🏋️ Treino</b>: seu deck contra o deck de um anime, sem nada em jogo.</li>
        <li><b>📖 História</b>: 12 fases por anime, regras especiais e um chefe que dá a carta dele.</li>
        <li><b>🤝 Sala</b>: código para jogar com um amigo, sem prêmio (não conta moedas, pontos, XP, missões nem conquistas).</li>
        <li><b>🏟️ Torneios</b>: sábado e domingo, chave de 16, prêmio das inscrições.</li></ul>`],
    ['premios', '🪙', 'Moedas e prêmios', `
      <ul><li><b>Partidas</b>: moedas e XP (sobe de nível, até o 40).</li>
        <li><b>🎓 Passe de Iniciante</b> (contas novas, até o nível 10): 10 etapas com missões de primeiros passos, um baú por etapa e +50% de XP nas partidas. Cada etapa só libera depois de completar todas as missões da anterior (e chegar ao nível dela). Na formatura, no nível 10, você escolhe 1 carta Lendária entre 3 e ganha o avatar Aprendiz Formado.</li>
        <li><b>📆 Login diário</b>: um prêmio por dia, sequência de 7 dias com carta no 7º. Semanas seguidas e marcos de dias dão prêmios maiores.</li>
        <li><b>🎯 Missões</b>: do dia, da semana e por nível.</li>
        <li><b>🏅 Conquistas</b>: no Perfil, com medalhas de bronze a diamante e moedas em cada nível.</li>
        <li><b>📖 Álbuns</b>: complete um álbum (anime, grupo ou arco) e resgate o prêmio.</li>
        <li><b>🎟️ Passe da temporada</b>, eventos e o anime da semana.</li></ul>
      <p>As moedas compram pacotes, arenas, versos, avatares e espaços de deck na Loja.</p>`],
    ['social', '🤝', 'Mercado, trocas e amigos', `
      <p><b>Mercado</b>: compre cartas que outros anunciaram ou anuncie as suas repetidas (preço dentro de uma faixa por raridade).</p>
      <p><b>Trocas</b>: escolha o jogador, a sua repetida e a repetida dele. Use "🔎 Procurar quem tem" para achar quem tem a carta que falta no seu álbum.</p>
      <p><b>Amigos</b>: veja quem está online, convide para a Sala e mande frases rápidas na partida.</p>`],
  ];
}

function telaGuia(secao) {
  const secs = guiaSecoes();
  tela.innerHTML = `<section class="guia">
    <div class="cabecalho"><h2>📘 Guia do jogo <small>todas as regras, com os números de agora</small></h2>
      <div class="filtros guia-indice">${secs.map(([id, ic, tit]) => `<button data-guia="${id}">${ic} ${esc(tit)}</button>`).join('')}</div>
      <p class="sub">Prefere aprender jogando? <button class="link" id="guia-tut">🎓 Jogar o tutorial de novo</button></p></div>
    <div class="guia-corpo">${secs.map(([id, ic, tit, html]) => `<div class="painel guia-sec" id="guia-${id}"><h3>${ic} ${esc(tit)}</h3>${html}</div>`).join('')}</div>
  </section>`;
  tela.querySelectorAll('[data-guia]').forEach((b) => (b.onclick = () => $('#guia-' + b.dataset.guia).scrollIntoView({ behavior: 'smooth', block: 'start' })));
  $('#guia-tut').onclick = (e) => comecarTutorial(e.target);
  if (secao && $('#guia-' + secao)) setTimeout(() => $('#guia-' + secao).scrollIntoView({ block: 'start' }), 50);
}
