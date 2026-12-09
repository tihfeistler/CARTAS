// Som do jogo, todo gerado no navegador (Web Audio): efeitos curtos e uma música calma para o lobby.
// Sem arquivos de áudio. Os botões 🔊 e 🎵 no topo ligam e desligam (fica salvo neste navegador).
const Som = (() => {
  let ctx = null, mestre = null, busMusica = null, busFx = null;
  const pref = (k, padrao) => (localStorage.getItem(k) ?? (padrao ? '1' : '0')) === '1';
  const st = { efeitos: pref('som_efeitos', true), musica: pref('som_musica', true), tocando: false, timer: null, proximo: 0, passo: 0 };

  function iniciar() {
    if (ctx) return ctx.state === 'suspended' ? ctx.resume() : null;
    const AC = window.AudioContext || window.webkitAudioContext;
    if (!AC) return;
    ctx = new AC();
    mestre = ctx.createGain(); mestre.gain.value = 0.9; mestre.connect(ctx.destination);
    busFx = ctx.createGain(); busFx.gain.value = 0.5; busFx.connect(mestre);
    busMusica = ctx.createGain(); busMusica.gain.value = 0; busMusica.connect(mestre);
  }

  // Uma nota: oscilador com envelope (ataque/queda) e filtro opcional.
  function nota(freq, ini, dur, { tipo = 'sine', vol = 0.3, ataque = 0.01, bus = busFx, filtro = 0, deslize = 0 } = {}) {
    const o = ctx.createOscillator(), g = ctx.createGain();
    o.type = tipo;
    o.frequency.setValueAtTime(freq, ini);
    if (deslize) o.frequency.exponentialRampToValueAtTime(Math.max(30, freq * deslize), ini + dur);
    g.gain.setValueAtTime(0.0001, ini);
    g.gain.exponentialRampToValueAtTime(vol, ini + ataque);
    g.gain.exponentialRampToValueAtTime(0.0001, ini + dur);
    let saida = g;
    if (filtro) { const f = ctx.createBiquadFilter(); f.type = 'lowpass'; f.frequency.value = filtro; g.connect(f); saida = f; }
    o.connect(g); saida.connect(bus);
    o.start(ini); o.stop(ini + dur + 0.05);
  }

  // Ruído filtrado (vento das cartas, impacto).
  function ruido(ini, dur, { vol = 0.2, de = 800, ate = 3000, tipo = 'bandpass', bus = busFx } = {}) {
    const n = Math.floor(ctx.sampleRate * dur);
    const buf = ctx.createBuffer(1, n, ctx.sampleRate);
    const d = buf.getChannelData(0);
    for (let i = 0; i < n; i++) d[i] = Math.random() * 2 - 1;
    const s = ctx.createBufferSource(), f = ctx.createBiquadFilter(), g = ctx.createGain();
    s.buffer = buf; f.type = tipo; f.Q.value = 1.2;
    f.frequency.setValueAtTime(de, ini); f.frequency.exponentialRampToValueAtTime(ate, ini + dur);
    g.gain.setValueAtTime(0.0001, ini); g.gain.exponentialRampToValueAtTime(vol, ini + dur * 0.3); g.gain.exponentialRampToValueAtTime(0.0001, ini + dur);
    s.connect(f); f.connect(g); g.connect(bus);
    s.start(ini); s.stop(ini + dur);
  }

  const N = (m) => 440 * Math.pow(2, (m - 69) / 12); // nota MIDI -> Hz

  const EFEITOS = {
    clique: (t) => nota(N(84), t, 0.05, { tipo: 'triangle', vol: 0.06 }),
    virar: (t) => ruido(t, 0.22, { vol: 0.18, de: 600, ate: 4000 }),
    folha: (t) => { ruido(t, 0.3, { vol: 0.1, de: 1200, ate: 5000, tipo: 'highpass' }); ruido(t + 0.12, 0.22, { vol: 0.08, de: 3500, ate: 900 }); },
    voar: (t) => ruido(t, 0.35, { vol: 0.12, de: 2500, ate: 500 }),
    vitoria: (t) => [72, 76, 79, 84].forEach((m, i) => nota(N(m), t + i * 0.07, 0.35, { tipo: 'triangle', vol: 0.22 })),
    derrota: (t) => [67, 63, 60].forEach((m, i) => nota(N(m), t + i * 0.12, 0.4, { tipo: 'sawtooth', vol: 0.08, filtro: 1400 })),
    empate: (t) => { nota(N(69), t, 0.25, { tipo: 'triangle', vol: 0.15 }); nota(N(69), t + 0.18, 0.25, { tipo: 'triangle', vol: 0.15 }); },
    golpe: (t) => {
      nota(N(48), t, 0.45, { tipo: 'sawtooth', vol: 0.18, filtro: 2200, deslize: 4 });
      ruido(t + 0.3, 0.4, { vol: 0.3, de: 3000, ate: 200, tipo: 'lowpass' });
      nota(N(36), t + 0.32, 0.5, { tipo: 'sine', vol: 0.4, deslize: 0.5 });
    },
    energia: (t) => { nota(N(88), t, 0.12, { tipo: 'sine', vol: 0.12 }); nota(N(93), t + 0.06, 0.18, { tipo: 'sine', vol: 0.1 }); },
    pop: (t) => nota(N(79), t, 0.12, { tipo: 'sine', vol: 0.15, deslize: 1.5 }),
    ding: (t) => { nota(N(88), t, 0.8, { tipo: 'sine', vol: 0.18 }); nota(N(95), t + 0.12, 0.9, { tipo: 'sine', vol: 0.12 }); },
    premio: (t) => [76, 79, 83, 88].forEach((m, i) => nota(N(m), t + i * 0.06, 0.5, { tipo: 'sine', vol: 0.15 })),
    fim_vitoria: (t) => {
      [[60, 64, 67], [65, 69, 72], [67, 71, 74], [72, 76, 79, 84]].forEach((ac, i) => ac.forEach((m) => nota(N(m), t + i * 0.22, i === 3 ? 1.4 : 0.3, { tipo: 'triangle', vol: 0.12 })));
      ruido(t + 0.66, 1.2, { vol: 0.05, de: 6000, ate: 9000, tipo: 'highpass' });
    },
    fim_derrota: (t) => [[64, 67, 71], [62, 65, 69], [57, 60, 64]].forEach((ac, i) => ac.forEach((m) => nota(N(m), t + i * 0.35, i === 2 ? 1.4 : 0.4, { tipo: 'sine', vol: 0.12 }))),
    // carta rara no pacote: brilho; épica: subida; lendária+: acorde grande com sinos
    rara: (t) => [84, 88, 91].forEach((m, i) => nota(N(m), t + i * 0.05, 0.6, { tipo: 'sine', vol: 0.12 })),
    epica: (t) => {
      ruido(t, 0.6, { vol: 0.12, de: 400, ate: 6000 });
      [72, 76, 79, 83, 86].forEach((m, i) => nota(N(m), t + 0.4 + i * 0.06, 0.8, { tipo: 'triangle', vol: 0.12 }));
    },
    lendaria: (t) => {
      nota(N(36), t, 1.2, { tipo: 'sawtooth', vol: 0.12, filtro: 900, deslize: 2 });
      ruido(t, 1.1, { vol: 0.15, de: 300, ate: 8000 });
      [60, 67, 72, 76, 79, 84].forEach((m) => nota(N(m), t + 1.1, 2.2, { tipo: 'triangle', vol: 0.09, ataque: 0.02 }));
      [96, 100, 103, 108].forEach((m, i) => nota(N(m), t + 1.15 + i * 0.09, 1.2, { tipo: 'sine', vol: 0.06 }));
    },
    suspense: (t) => { for (let i = 0; i < 6; i++) nota(N(43), t + i * 0.16, 0.14, { tipo: 'triangle', vol: 0.12 + i * 0.03, filtro: 800 }); },
  };

  function tocar(nome, atraso = 0) {
    if (!st.efeitos || !EFEITOS[nome]) return;
    iniciar();
    if (!ctx || ctx.state !== 'running') return;
    EFEITOS[nome](ctx.currentTime + 0.01 + atraso / 1000);
  }

  // ---------- Música do lobby: acordes suaves, arpejo e baixo, em loop com pequenas variações ----------
  const BPM = 84, COLCHEIA = 60 / BPM / 2;
  const ACORDES = [[57, 60, 64, 67], [53, 57, 60, 64], [48, 52, 55, 59], [55, 59, 62, 66]]; // Am7 Fmaj7 Cmaj7 G(add)
  function agendar() {
    while (st.proximo < ctx.currentTime + 0.3) {
      const p = st.passo, compasso = Math.floor(p / 8) % ACORDES.length, ac = ACORDES[compasso], t = st.proximo;
      if (p % 8 === 0) {
        ac.forEach((m) => nota(N(m), t, COLCHEIA * 8.5, { tipo: 'triangle', vol: 0.045, ataque: 0.6, bus: busMusica, filtro: 1200 }));
        nota(N(ac[0] - 12), t, COLCHEIA * 4, { tipo: 'sine', vol: 0.12, ataque: 0.05, bus: busMusica });
      }
      if (p % 8 === 4) nota(N(ac[0] - 12), t, COLCHEIA * 3, { tipo: 'sine', vol: 0.08, ataque: 0.05, bus: busMusica });
      if (Math.random() < 0.72) {
        const m = ac[[0, 2, 1, 3, 2, 1, 3, 2][p % 8]] + 12 + (Math.random() < 0.15 ? 12 : 0);
        nota(N(m), t, COLCHEIA * 1.8, { tipo: 'sine', vol: 0.05, bus: busMusica });
      }
      st.passo++;
      st.proximo += COLCHEIA;
    }
  }
  function musica(ligar) {
    if (!ligar || !st.musica) {
      if (ctx && st.tocando) busMusica.gain.setTargetAtTime(0, ctx.currentTime, 0.4);
      clearInterval(st.timer); st.timer = null; st.tocando = false;
      return;
    }
    iniciar();
    if (!ctx || ctx.state !== 'running' || st.tocando) return;
    st.tocando = true;
    st.proximo = ctx.currentTime + 0.1;
    busMusica.gain.cancelScheduledValues(ctx.currentTime);
    busMusica.gain.setTargetAtTime(0.55, ctx.currentTime, 1.5);
    st.timer = setInterval(agendar, 100);
  }

  // O navegador só deixa tocar depois de um clique: o primeiro clique destrava e começa a música (fora da partida).
  const destravar = () => {
    iniciar();
    if (ctx && ctx.state === 'suspended') ctx.resume().then(() => Som.atualizarMusica());
    else Som.atualizarMusica();
  };
  document.addEventListener('pointerdown', destravar, { capture: true });
  document.addEventListener('keydown', destravar, { capture: true });
  // tique leve em todo botão
  document.addEventListener('click', (e) => { if (e.target.closest('button:not(:disabled)')) tocar('clique'); }, true);

  return {
    tocar,
    get efeitos() { return st.efeitos; },
    get musica() { return st.musica; },
    alternar(tipo) {
      st[tipo] = !st[tipo];
      localStorage.setItem('som_' + tipo, st[tipo] ? '1' : '0');
      if (tipo === 'musica') Som.atualizarMusica();
      Som.botoes();
    },
    atualizarMusica() { musica(!document.body.classList.contains('em-partida') && !!S.usuario); },
    botoes() {
      const be = $('#som-fx'), bm = $('#som-musica');
      if (be) { be.textContent = st.efeitos ? '🔊' : '🔇'; be.title = st.efeitos ? 'Desligar efeitos sonoros' : 'Ligar efeitos sonoros'; be.classList.toggle('off', !st.efeitos); }
      if (bm) { bm.textContent = '🎵'; bm.title = st.musica ? 'Desligar música' : 'Ligar música'; bm.classList.toggle('off', !st.musica); }
    },
  };
})();

// Pacote: suspense e revelação especial para a melhor carta quando vem Épica ou melhor.
const ORDEM_RAR = ['comum', 'incomum', 'rara', 'epica', 'lendaria', 'mitica', 'divina'];
const NOME_RAR = { rara: 'RARA', epica: 'ÉPICA', lendaria: 'LENDÁRIA', mitica: 'MÍTICA', divina: 'DIVINA' };
function revelarPacote(ids, novas, depois) {
  const melhor = ids.reduce((m, id) => (ORDEM_RAR.indexOf(S.cartas[id]?.raridade) > ORDEM_RAR.indexOf(S.cartas[m]?.raridade) ? id : m), ids[0]);
  const c = S.cartas[melhor];
  const nivel = ORDEM_RAR.indexOf(c?.raridade);
  if (!c || nivel < 3 || semAnimacao()) return depois();
  const grande = nivel >= 4;
  const d = document.createElement('div');
  d.id = 'pacote-fx';
  d.className = 'r-' + c.raridade;
  d.innerHTML = `<div class="pfx-raios"></div><div class="pfx-palco"><div class="pfx-verso">${versoHTML()}</div>
    <div class="pfx-carta">${cartaHTML(c, { atributos: S.atributos, nova: novas[ids.indexOf(melhor)] })}</div></div>
    <div class="pfx-titulo">${NOME_RAR[c.raridade] || ''}!</div><small class="pfx-dica">clique para continuar</small>`;
  document.body.appendChild(d);
  Som.tocar('suspense');
  setTimeout(() => { d.classList.add('estoura'); Som.tocar(grande ? 'lendaria' : 'epica'); }, grande ? 1100 : 900);
  let fechou = false;
  const fechar = () => { if (fechou) return; fechou = true; d.classList.add('saindo'); setTimeout(() => { d.remove(); depois(); }, 300); };
  setTimeout(() => (d.onclick = fechar), 1400);
}

$('#som-fx').onclick = () => Som.alternar('efeitos');
$('#som-musica').onclick = () => Som.alternar('musica');
Som.botoes();
