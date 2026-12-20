// Converte um SVG em PNG com o Chromium do Playwright: node svg_para_png.js entrada.svg saida.png largura altura [cor-de-fundo]
const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ deviceScaleFactor: 1 });
  const fs = require('fs'); const [,, svg, png, w, h, bg] = process.argv;
  await p.setViewportSize({ width: +w, height: +h });
  await p.setContent(`<html><body style="margin:0;background:${bg||'transparent'}"><img src="data:image/svg+xml;base64,${fs.readFileSync(svg).toString('base64')}" style="width:${w}px;height:${h}px;display:block"></body></html>`);
  await p.screenshot({ path: png, omitBackground: !bg }); await b.close();
})();
