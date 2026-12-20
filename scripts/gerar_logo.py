# Gera a logo do DeckVerso (public/img/logo.svg, logo-emblema.svg, icone*.svg) com o texto em curvas (fonte Bangers).
# Uso: pip install fonttools brotli; python3 scripts/gerar_logo.py public/fonts/bangers.woff2 public/img
# PNGs dos ícones: node scripts/svg_para_png.js public/img/icone.svg public/img/icone-512.png 512 512 "#12091f"
import sys
from fontTools.ttLib import TTFont
from fontTools.pens.svgPathPen import SVGPathPen
from fontTools.pens.transformPen import TransformPen
f = TTFont(sys.argv[1]); gs = f.getGlyphSet(); cmap = f.getBestCmap(); upm = f['head'].unitsPerEm
def texto(s, x, y, size, track=0):
    sc = size/upm; pen = SVGPathPen(gs); cx = x
    for ch in s:
        g = cmap[ord(ch)]
        tp = TransformPen(pen, (sc,0,0,-sc,cx,y)); gs[g].draw(tp)
        cx += gs[g].width*sc + track
    return pen.getCommands(), cx
out = sys.argv[2]
# emblema: 3 cartas em leque + anel de órbita (deck + universo) + raio
def carta(cx, cy, rot, c1, c2, gid):
    return f'''<g transform="rotate({rot} {cx} {cy})"><rect x="{cx-58}" y="{cy-80}" width="116" height="160" rx="14" fill="url(#{gid})" stroke="#0b0614" stroke-width="8"/>
<rect x="{cx-46}" y="{cy-68}" width="92" height="136" rx="8" fill="none" stroke="#ffffff55" stroke-width="3"/></g>'''
def emblema(tx, ty, s):
    return f'''<g transform="translate({tx} {ty}) scale({s})">
<ellipse cx="128" cy="140" rx="118" ry="38" fill="none" stroke="#0b0614" stroke-width="16" transform="rotate(-18 128 140)"/>
<ellipse cx="128" cy="140" rx="118" ry="38" fill="none" stroke="url(#gOrb)" stroke-width="8" transform="rotate(-18 128 140)"/>
{carta(86,128,-16,'','','gLar')}
{carta(170,128,16,'','','gRox')}
{carta(128,118,0,'','','gRosa')}
<path d="M140 62 L98 132 L126 132 L112 182 L160 104 L132 104 Z" fill="#fff6c9" stroke="#0b0614" stroke-width="7" stroke-linejoin="round"/>
<path d="M15.8 176.5 A118 38 -18 0 0 240.2 103.5" fill="none" stroke="#0b0614" stroke-width="16" stroke-linecap="round"/>
<path d="M15.8 176.5 A118 38 -18 0 0 240.2 103.5" fill="none" stroke="url(#gOrb)" stroke-width="8" stroke-linecap="round"/>
<g fill="#fff6c9" stroke="#0b0614" stroke-width="3"><path d="M228 30 l6 14 14 6 -14 6 -6 14 -6 -14 -14 -6 14 -6z"/><path d="M28 50 l4 9 9 4 -9 4 -4 9 -4 -9 -9 -4 9 -4z"/></g>
</g>'''
defs = '''<defs>
<linearGradient id="gLar" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffc35a"/><stop offset="1" stop-color="#e8780f"/></linearGradient>
<linearGradient id="gRosa" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ff5fa8"/><stop offset="1" stop-color="#c81d6b"/></linearGradient>
<linearGradient id="gRox" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#9b7bff"/><stop offset="1" stop-color="#5a2fd0"/></linearGradient>
<linearGradient id="gOrb" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#7fe7ff"/><stop offset=".5" stop-color="#fff6c9"/><stop offset="1" stop-color="#ffd24a"/></linearGradient>
<linearGradient id="gDeck" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff6c9"/><stop offset=".45" stop-color="#ffd24a"/><stop offset="1" stop-color="#ff7a2f"/></linearGradient>
<linearGradient id="gVerso" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffc0dc"/><stop offset=".45" stop-color="#ff5fa8"/><stop offset="1" stop-color="#b0175c"/></linearGradient>
<clipPath id="frente"><rect x="0" y="150" width="260" height="120"/></clipPath>
<radialGradient id="gFundo" cx=".5" cy=".42" r=".7"><stop offset="0" stop-color="#3a1d5c"/><stop offset="1" stop-color="#12091f"/></radialGradient>
</defs>'''
# logo completa (horizontal): emblema + DECKVERSO
d1, x1 = texto('DECK', 0, 0, 120, 3)
d2, x2 = texto('VERSO', x1+6, 0, 120, 3)
W = 270 + x2 + 30; H = 270
palavra = f'''<g transform="translate(262 186) skewX(-8)">
<g fill="none" stroke="#0b0614" stroke-width="18" stroke-linejoin="round" transform="translate(6 7)"><path d="{d1}"/><path d="{d2}"/></g>
<g stroke="#0b0614" stroke-width="12" stroke-linejoin="round"><path d="{d1}" fill="url(#gDeck)"/><path d="{d2}" fill="url(#gVerso)"/></g>
<g fill="url(#gDeck)"><path d="{d1}"/></g><g fill="url(#gVerso)"><path d="{d2}"/></g>
</g>'''
open(out+'/logo.svg','w').write(f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W:.0f} {H}" role="img" aria-label="DeckVerso">\n<title>DeckVerso</title>{defs}{emblema(6,0,1)}{palavra}</svg>\n')
open(out+'/logo-emblema.svg','w').write(f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 260 260" role="img" aria-label="DeckVerso">\n<title>DeckVerso</title>{defs}{emblema(2,0,1)}</svg>\n')
# ícone do app (fundo escuro, cantos retos: o sistema arredonda)
open(out+'/icone.svg','w').write(f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">{defs}<rect width="512" height="512" fill="url(#gFundo)"/>{emblema(46,56,1.62)}</svg>\n')
open(out+'/icone-mascara.svg','w').write(f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">{defs}<rect width="512" height="512" fill="url(#gFundo)"/>{emblema(106,110,1.17)}</svg>\n')
print(W)
