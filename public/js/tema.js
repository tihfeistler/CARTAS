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
    const c = e.target.closest && e.target.closest('.carta');
    if (!c || c.classList.contains('verso') || c.closest('.partida, .partida-mini, .lb-cartas, .lobby-hero, #dke-lista, .pfx-palco')) return soltar();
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
