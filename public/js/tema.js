// Tema visual: inclinação 3D e reflexo das cartas ao passar o mouse (só no PC, só aparência).
// Não vale na partida nem no lobby (lá as cartas já têm animações próprias).
(() => {
  const pode = window.matchMedia('(hover: hover) and (pointer: fine) and (min-width: 701px)');
  const calmo = window.matchMedia('(prefers-reduced-motion: reduce)');
  let atual = null;
  const soltar = () => {
    if (!atual) return;
    atual.classList.remove('inclina');
    atual.style.removeProperty('--rx'); atual.style.removeProperty('--ry');
    atual.style.removeProperty('--brilho-x'); atual.style.removeProperty('--brilho-y');
    atual = null;
  };
  document.addEventListener('pointermove', (e) => {
    if (!pode.matches || calmo.matches) return soltar();
    // na montagem do deck a carta tem frente e verso (.dk-faces): inclina o conjunto, para valer também virada
    const f = e.target.closest && e.target.closest('.dk-faces');
    const c = f || (e.target.closest && e.target.closest('.carta'));
    if (!c || (!f && c.classList.contains('verso')) || c.closest('.partida, .partida-mini, .lb-cartas, .lobby-hero, #dke-lista, .pfx-palco')) return soltar();
    if (c !== atual) { soltar(); atual = c; c.classList.add('inclina'); }
    const r = c.getBoundingClientRect();
    const x = (e.clientX - r.left) / r.width, y = (e.clientY - r.top) / r.height;
    c.style.setProperty('--ry', ((x - .5) * 14).toFixed(2) + 'deg');
    c.style.setProperty('--rx', ((.5 - y) * 14).toFixed(2) + 'deg');
    c.style.setProperty('--brilho-x', (x * 100).toFixed(1) + '%');
    c.style.setProperty('--brilho-y', (y * 100).toFixed(1) + '%');
  }, { passive: true });
  document.addEventListener('pointerleave', soltar);
  window.addEventListener('hashchange', soltar);
})();

// ---------- Animações de tela (só aparência) ----------
(() => {
  const calmo = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const tela = document.getElementById('tela');
  if (!tela) return;

  // Troca de tela: quando a tela NOVA chega (depois de carregar os dados), um pano escuro cobre a área e sai
  // varrendo da esquerda para a direita, com a faixa diagonal (estilo corte de mangá) na borda: a tela nova
  // vai aparecendo conforme a faixa passa.
  let rotaAntes = null;
  let trocou = 0; // quando o endereço mudou (a varredura só roda se a tela nova chegar logo depois)
  let mesmaTela = 0; // trocou só de aba dentro da mesma tela (ex.: Coleção ↔ Repetidas): sem efeito nenhum
  // abas que têm endereço próprio mas são a mesma tela
  const rota = () => { const r = (location.hash.slice(1) || 'lobby').split('/')[0]; return r === 'repetidas' ? 'colecao' : r; };
  window.addEventListener('hashchange', () => {
    const r = rota();
    if (r === rotaAntes) { trocou = 0; mesmaTela = Date.now(); return; }
    if (calmo() || r === 'partida' || rotaAntes === 'partida' || rotaAntes === null) { rotaAntes = r; trocou = 0; return; }
    rotaAntes = r;
    trocou = Date.now();
  });
  rotaAntes = rota();
  const varrer = () => {
    document.querySelectorAll('.tema-cortina').forEach((x) => x.remove());
    const r = tela.getBoundingClientRect();
    const pad = parseFloat(getComputedStyle(tela).paddingLeft) || 0; // no PC a coluna do menu fica no padding: não cobre o menu
    const w = document.createElement('div');
    w.className = 'tema-cortina';
    w.style.left = Math.max(0, r.left + pad - 12) + 'px';
    w.style.top = Math.max(0, r.top - 8) + 'px';
    w.innerHTML = '<div class="tc-pano"><i></i><i></i><i></i></div>';
    document.body.appendChild(w);
    setTimeout(() => w.remove(), 900);
  };

  const entrar = () => {
    if (calmo()) return;
    const sec = tela.firstElementChild;
    if (!sec || sec.classList.contains('partida')) return;
    if (mesmaTela && Date.now() - mesmaTela < 4000) { mesmaTela = 0; return; }
    const comVarrida = trocou && Date.now() - trocou < 4000;
    trocou = 0;
    if (comVarrida) varrer();
    else { sec.classList.remove('tema-entra'); void sec.offsetWidth; sec.classList.add('tema-entra'); }
    // cartas da grade entram uma a uma (só as primeiras, para não pesar)
    sec.querySelectorAll('.grade > .carta, .grade > * > .carta, .grade > * > .dk-faces, .pacotes > .pacote, .lb-modos > .lb-modo').forEach((c, i) => {
      if (i < 24) { c.style.setProperty('--i', i); c.classList.add('tema-surge'); }
    });
  };
  new MutationObserver((ms) => { if (ms.some((m) => [...m.addedNodes].some((n) => n.nodeType === 1 && n.parentNode === tela))) entrar(); })
    .observe(tela, { childList: true });

  // Moedas mudaram: a ficha dá um pulo.
  const moedas = document.getElementById('p-moedas');
  if (moedas) {
    let antes = moedas.textContent;
    new MutationObserver(() => {
      if (moedas.textContent === antes) return;
      const sobe = parseInt(moedas.textContent.replace(/\D/g, ''), 10) > parseInt(antes.replace(/\D/g, ''), 10);
      antes = moedas.textContent;
      const ficha = moedas.closest('.moedas');
      if (!ficha || calmo()) return;
      ficha.classList.remove('pulo', 'desce'); void ficha.offsetWidth; ficha.classList.add(sobe ? 'pulo' : 'desce');
    }).observe(moedas, { childList: true, characterData: true, subtree: true });
  }

  // Fim da partida: tela cheia com VITÓRIA!/DERROTA antes do resumo (clique para pular).
  const vistos = new WeakSet();
  new MutationObserver(() => {
    const res = document.querySelector('#msg .res.grande');
    if (!res || vistos.has(res) || calmo()) return;
    vistos.add(res);
    const tipo = ['vitoria', 'derrota', 'empate'].find((t) => res.classList.contains(t)) || 'empate';
    const nivel = document.querySelector('#msg .nivel-subiu');
    const fx = document.createElement('div');
    fx.className = `tema-fim ${tipo}`;
    fx.innerHTML = `<div class="tf-raios"></div><div class="tf-texto">${{ vitoria: 'VITÓRIA!', derrota: 'DERROTA', empate: 'EMPATE' }[tipo]}</div>`
      + (nivel ? `<div class="tf-nivel">⬆ SUBIU DE NÍVEL!</div>` : '')
      + (tipo === 'vitoria' ? `<div class="tf-confete">${Array.from({ length: 28 }, (_, i) => `<i style="--x:${(i * 37) % 100};--d:${(i * 53) % 10};--c:${i % 5}"></i>`).join('')}</div>` : '')
      + '<small>clique para continuar</small>';
    document.body.appendChild(fx);
    const fechar = () => { fx.classList.add('sai'); setTimeout(() => fx.remove(), 400); };
    fx.addEventListener('click', fechar);
    setTimeout(fechar, nivel ? 3400 : 2600);
  }).observe(tela, { childList: true, subtree: true });
})();

// Menu de jogo do PC: coluna de botões grandes à esquerda (o CSS só vale acima de 700px).
document.body.classList.add('menu-lateral');

// Campeonato semanal no PC: sai da coluna do Início e vira uma "mensagem do sistema" no cabeçalho (pedido do Tiago, 17/12).
// No celular continua o cartão de antes. Só muda onde aparece; os dados são os mesmos de semanal.js.
(() => {
  if (typeof csVitrineLobby !== 'function') return;
  const original = csVitrineLobby;
  const pc = window.matchMedia('(min-width: 701px)');
  csVitrineLobby = function (v) { // eslint-disable-line no-global-assign
    if (!pc.matches) { tirarDoTopo(); return original(v); }
    const caixa = document.getElementById('lb-semanal');
    if (caixa) caixa.innerHTML = '';
    if (!v) return tirarDoTopo();
    let msg = document.getElementById('tema-sistema');
    if (!msg) {
      msg = document.createElement('div');
      msg.id = 'tema-sistema';
      const perfil = document.querySelector('#topo .perfil');
      if (!perfil) return original(v);
      perfil.before(msg);
    }
    const dica = v.status === 'pontos' && !(v.janela && v.janela.agora) ? ` · jogue o Online entre ${v.hora_ini}h e ${v.hora_fim}h` : '';
    msg.innerHTML = `<span class="ts-tag">SISTEMA</span><span class="ts-txt">🏆 <b>Campeonato semanal</b> · ${csStatus(v)}${dica}</span>
      <button class="ts-bt" data-ir="${v.participa ? 'semanal' : 'campeonatos'}">${v.participa ? 'Entrar' : 'Ver'}</button>`;
    msg.querySelector('.ts-bt').onclick = (e) => { e.stopPropagation(); irPara(e.currentTarget.dataset.ir); };
  };
  function tirarDoTopo() { const m = document.getElementById('tema-sistema'); if (m) m.remove(); }
})();
