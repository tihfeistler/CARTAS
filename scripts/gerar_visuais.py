#!/usr/bin/env python3
"""Gera public/css/visuais.css: desenho (SVG embutido) de cada verso de carta e de cada arena.

Usado quando não há imagem em img/versos/<id>.* ou img/arenas/<id>.*. Rode depois de mudar um desenho:
    python3 scripts/gerar_visuais.py
"""
import math
from pathlib import Path

RAIZ = Path(__file__).resolve().parent.parent
SAIDA = RAIZ / 'public/css/visuais.css'
JP = "font-family='Yu Gothic,Meiryo,MS Gothic,Noto Sans CJK JP,sans-serif' font-weight='900'"


def uri(svg):
    svg = ' '.join(svg.split()).replace('"', "'")
    for a, b in [('%', '%25'), ('#', '%23'), ('<', '%3C'), ('>', '%3E'), ('\n', ' ')]:
        svg = svg.replace(a, b)
    return f'url("data:image/svg+xml,{svg}")'


def carta(corpo, defs=''):
    return f"<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 140' preserveAspectRatio='xMidYMid slice'><defs>{defs}</defs>{corpo}</svg>"


def tela(corpo, defs=''):
    return f"<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 1600 900' preserveAspectRatio='xMidYMax slice'><defs>{defs}</defs>{corpo}</svg>"


def estrela(cx, cy, r, cor='#c1121f'):
    pts = []
    for i in range(10):
        a = -math.pi / 2 + i * math.pi / 5
        rr = r if i % 2 == 0 else r * 0.45
        pts.append(f'{cx + rr * math.cos(a):.1f},{cy + rr * math.sin(a):.1f}')
    return f"<polygon points='{' '.join(pts)}' fill='{cor}'/>"


def nuvem(cx, cy, s):
    bolas = [(-10, 0, 7), (-3, -5, 8), (6, -4, 7), (12, 1, 6), (3, 3, 8), (-8, 5, 6)]
    branco = ''.join(f"<circle cx='{cx + x * s:.1f}' cy='{cy + y * s:.1f}' r='{(r + 1.8) * s:.1f}' fill='#fff'/>" for x, y, r in bolas)
    verm = ''.join(f"<circle cx='{cx + x * s:.1f}' cy='{cy + y * s:.1f}' r='{r * s:.1f}' fill='#d0101a'/>" for x, y, r in bolas)
    return branco + verm


def tomoe(cx, cy, ang):
    return (f"<g transform='translate({cx:.1f},{cy:.1f}) rotate({ang})'><circle r='4.2' fill='#111'/>"
            "<path d='M-4,0 Q-5,-9 5,-12 Q-1,-6 4,0 Z' fill='#111'/></g>")


VERSOS = {}
# Akatsuki: preto com nuvens vermelhas de borda branca
VERSOS['akatsuki'] = ('#d0101a', carta("<rect width='100' height='140' fill='#0b0b0d'/>" + nuvem(28, 28, 1.05) + nuvem(68, 72, 1.5) + nuvem(32, 116, 1.0)))
# Kame: laranja do kimono, faixas azuis e o kanji da tartaruga
VERSOS['kame'] = ('#1e3a8a', carta(
    "<rect width='100' height='140' fill='#f47a1f'/><rect width='100' height='140' fill='url(#kd)'/>"
    "<rect y='0' width='100' height='16' fill='#1e3a8a'/><rect y='124' width='100' height='16' fill='#1e3a8a'/>"
    "<circle cx='50' cy='70' r='27' fill='#fff' stroke='#111' stroke-width='2'/>"
    f"<text x='50' y='83' text-anchor='middle' font-size='36' {JP} fill='#111'>亀</text>",
    "<linearGradient id='kd' x1='0' x2='1'><stop offset='0' stop-color='#000' stop-opacity='.15'/><stop offset='.5' stop-color='#fff' stop-opacity='.08'/><stop offset='1' stop-color='#000' stop-opacity='.15'/></linearGradient>"))
# Pokébola
VERSOS['pokebola'] = ('#e3350d', carta(
    "<rect width='100' height='140' fill='url(#pb)'/>"
    + ''.join(f"<circle cx='{x}' cy='{y}' r='9' fill='none' stroke='#fff' stroke-opacity='.08' stroke-width='2'/>" for x, y in [(12, 14), (88, 30), (15, 120), (85, 126), (50, 8)])
    + "<path d='M18,70 A32,32 0 0 1 82,70 Z' fill='#e3350d'/><path d='M18,70 A32,32 0 0 0 82,70 Z' fill='#f5f5f5'/>"
    "<rect x='18' y='66.5' width='64' height='7' fill='#111'/><circle cx='50' cy='70' r='32' fill='none' stroke='#111' stroke-width='3'/>"
    "<circle cx='50' cy='70' r='9' fill='#f5f5f5' stroke='#111' stroke-width='3.5'/><circle cx='50' cy='70' r='4' fill='none' stroke='#bbb' stroke-width='1'/>"
    "<path d='M30,52 A24,24 0 0 1 44,42' stroke='#fff' stroke-opacity='.5' stroke-width='3' fill='none' stroke-linecap='round'/>",
    "<radialGradient id='pb'><stop offset='0' stop-color='#334155'/><stop offset='1' stop-color='#0f172a'/></radialGradient>"))
# Chapéu de Palha: Jolly Roger
VERSOS['chapeu-de-palha'] = ('#f5c542', carta(
    "<rect width='100' height='140' fill='#111'/>"
    "<g transform='rotate(35 50 84)'><rect x='16' y='80' width='68' height='8' rx='4' fill='#f3f3f3'/><circle cx='16' cy='81' r='4' fill='#f3f3f3'/><circle cx='16' cy='87' r='4' fill='#f3f3f3'/><circle cx='84' cy='81' r='4' fill='#f3f3f3'/><circle cx='84' cy='87' r='4' fill='#f3f3f3'/></g>"
    "<g transform='rotate(-35 50 84)'><rect x='16' y='80' width='68' height='8' rx='4' fill='#f3f3f3'/><circle cx='16' cy='81' r='4' fill='#f3f3f3'/><circle cx='16' cy='87' r='4' fill='#f3f3f3'/><circle cx='84' cy='81' r='4' fill='#f3f3f3'/><circle cx='84' cy='87' r='4' fill='#f3f3f3'/></g>"
    "<circle cx='50' cy='68' r='20' fill='#f3f3f3'/><rect x='39' y='78' width='22' height='12' rx='4' fill='#f3f3f3'/>"
    "<ellipse cx='42.5' cy='70' rx='5' ry='5.5' fill='#111'/><ellipse cx='57.5' cy='70' rx='5' ry='5.5' fill='#111'/><path d='M50,75 l-2.5,4 h5 z' fill='#111'/>"
    "<path d='M44,84 v5 M48,84 v5 M52,84 v5 M56,84 v5' stroke='#111' stroke-width='1.2'/>"
    "<path d='M30,55 Q31,34 50,33 Q69,34 70,55 Z' fill='#f5c542' stroke='#a77d16' stroke-width='1'/>"
    "<path d='M30.5,49 Q50,46 69.5,49 L70,55 Q50,52 30,55 Z' fill='#d1121b'/>"
    "<ellipse cx='50' cy='55' rx='31' ry='5.5' fill='#f5c542' stroke='#a77d16' stroke-width='1'/>"))
# Sharingan
VERSOS['sharingan'] = ('#c10d0d', carta(
    "<rect width='100' height='140' fill='url(#sg)'/><circle cx='50' cy='70' r='31' fill='#c10d0d' stroke='#111' stroke-width='3'/>"
    "<circle cx='50' cy='70' r='18' fill='none' stroke='#4a0505' stroke-width='1.6'/><circle cx='50' cy='70' r='6.5' fill='#111'/>"
    + ''.join(tomoe(50 + 18 * math.cos(math.radians(a)), 70 + 18 * math.sin(math.radians(a)), a + 90) for a in (-90, 30, 150))
    + "<circle cx='40' cy='58' r='4' fill='#fff' fill-opacity='.35'/>",
    "<radialGradient id='sg'><stop offset='0' stop-color='#3b0000'/><stop offset='1' stop-color='#050505'/></radialGradient>"))


def esfera(cx, cy, r, n):
    s = f"<circle cx='{cx}' cy='{cy}' r='{r}' fill='url(#ed)' stroke='#9a3412' stroke-width='.8'/>"
    pos = {1: [(0, 0)], 4: [(-.3, -.3), (.3, -.3), (-.3, .3), (.3, .3)]}[n]
    for dx, dy in pos:
        s += estrela(cx + dx * r, cy + dy * r, r * (0.45 if n == 1 else 0.28))
    return s + f"<circle cx='{cx - r * .35:.1f}' cy='{cy - r * .4:.1f}' r='{r * .22:.1f}' fill='#fff' fill-opacity='.6'/>"


VERSOS['esferas'] = ('#f59e0b', carta(
    "<rect width='100' height='140' fill='url(#eg)'/>"
    + ''.join(esfera(round(50 + 34 * math.cos(math.radians(a)), 1), round(70 + 40 * math.sin(math.radians(a)), 1), 9, 1) for a in range(-90, 270, 60))
    + esfera(50, 70, 17, 4),
    "<radialGradient id='eg'><stop offset='0' stop-color='#7c2d12'/><stop offset='.6' stop-color='#1c1917'/><stop offset='1' stop-color='#0c0a09'/></radialGradient>"
    "<radialGradient id='ed' cx='.4' cy='.35'><stop offset='0' stop-color='#ffd27a'/><stop offset='.6' stop-color='#ff9a1f'/><stop offset='1' stop-color='#e05a00'/></radialGradient>"))
# Tropa de Exploração: asas da liberdade (branca e azul) sobre o escudo
VERSOS['tropa'] = ('#e8e2d0', carta(
    "<rect width='100' height='140' fill='#24462d'/><rect width='100' height='140' fill='url(#tp)'/>"
    "<path d='M24,36 H76 V86 Q76,108 50,120 Q24,108 24,86 Z' fill='#e8e2d0' stroke='#3a2a14' stroke-width='2.5'/>"
    "<path d='M53,108 C40,98 30,82 30,48 L35,60 L37,47 L41,62 L43,50 L46,66 L48,56 L52,74 Z' fill='#fff' stroke='#1f2937' stroke-width='1.4'/>"
    "<path d='M47,108 C60,98 70,82 70,48 L65,60 L63,47 L59,62 L57,50 L54,66 L52,56 L48,74 Z' fill='#1d4ed8' stroke='#1f2937' stroke-width='1.4'/>",
    "<pattern id='tp' width='4' height='4' patternUnits='userSpaceOnUse'><path d='M0,4 L4,0' stroke='#000' stroke-opacity='.18' stroke-width='1'/></pattern>"))
# Haori do Tanjiro: xadrez verde e preto com o brinco hanafuda
VERSOS['haori'] = ('#10b981', carta(
    "<rect width='100' height='140' fill='url(#hx)'/>"
    "<rect x='38' y='48' width='24' height='40' rx='2' fill='#fafaf9' stroke='#57534e' stroke-width='1.5'/>"
    "<circle cx='50' cy='62' r='8' fill='#dc2626'/><path d='M40,78 L60,78 M42,82 L58,82 M50,72 L50,86' stroke='#dc2626' stroke-width='1.5'/>",
    "<pattern id='hx' width='20' height='20' patternUnits='userSpaceOnUse'><rect width='20' height='20' fill='#0f766e'/><rect width='10' height='10' fill='#111'/><rect x='10' y='10' width='10' height='10' fill='#111'/></pattern>"))
# Bandana da Vila da Folha
VERSOS['bandana'] = ('#9ca3af', carta(
    "<rect width='100' height='140' fill='#1e3a8a'/><rect width='100' height='140' fill='url(#bt)'/>"
    "<rect x='12' y='48' width='76' height='44' rx='5' fill='url(#bm)' stroke='#4b5563' stroke-width='1.5'/>"
    + ''.join(f"<circle cx='{x}' cy='{y}' r='1.8' fill='#6b7280'/>" for x, y in [(17, 53), (83, 53), (17, 87), (83, 87)])
    + "<path d='M48,72 a2.5,2.5 0 1,1 5,0 a6,6 0 1,1 -11,-1 a10.5,10.5 0 1,1 20,4 L68,60' stroke='#374151' stroke-width='2.6' fill='none' stroke-linecap='round'/>"
    "<path d='M41,76 L33,86' stroke='#374151' stroke-width='2.6' stroke-linecap='round'/>",
    "<pattern id='bt' width='6' height='6' patternUnits='userSpaceOnUse'><path d='M0,3 H6' stroke='#fff' stroke-opacity='.06'/></pattern>"
    "<linearGradient id='bm' x1='0' y1='0' x2='0' y2='1'><stop offset='0' stop-color='#f3f4f6'/><stop offset='.5' stop-color='#c7ccd4'/><stop offset='1' stop-color='#8b929c'/></linearGradient>"))
# Death Note
VERSOS['death-note'] = ('#e5e5e5', carta(
    "<rect width='100' height='140' fill='#0b0b0b'/><rect x='6' y='6' width='88' height='128' fill='none' stroke='#444' stroke-width='.8'/>"
    "<text x='50' y='66' text-anchor='middle' font-family='Old English Text MT,UnifrakturMaguntia,Georgia,serif' font-size='17' fill='#eee'>Death</text>"
    "<text x='50' y='86' text-anchor='middle' font-family='Old English Text MT,UnifrakturMaguntia,Georgia,serif' font-size='17' fill='#eee'>Note</text>"))
# Shinigami (Bleach)
VERSOS['shinigami'] = ('#f5f5f5', carta(
    "<rect width='100' height='140' fill='#0a0a0a'/><rect x='46' y='14' width='8' height='112' fill='#f5f5f5' fill-opacity='.06'/>"
    f"<text x='50' y='64' text-anchor='middle' font-size='34' {JP} fill='#f5f5f5'>死</text>"
    f"<text x='50' y='104' text-anchor='middle' font-size='34' {JP} fill='#f5f5f5'>神</text>"
    "<path d='M20,124 L80,16' stroke='#b91c1c' stroke-width='1.2'/>"))
# Computador
VERSOS['ia'] = ('#22d3ee', carta(
    "<rect width='100' height='140' fill='#06121f'/><rect width='100' height='140' fill='url(#ic)'/>"
    "<path d='M10,20 H35 V40 H50 M90,30 H70 V55 M10,110 H30 V95 H45 M90,120 H62 V100' stroke='#22d3ee' stroke-opacity='.5' stroke-width='1.2' fill='none'/>"
    "<circle cx='50' cy='70' r='20' fill='#0b2533' stroke='#22d3ee' stroke-width='2'/><circle cx='50' cy='70' r='9' fill='#22d3ee'/><circle cx='50' cy='70' r='4' fill='#e0fbff'/>",
    "<pattern id='ic' width='10' height='10' patternUnits='userSpaceOnUse'><path d='M10,0 H0 V10' stroke='#22d3ee' stroke-opacity='.08' fill='none'/></pattern>"))

# ------------------------------------------------------------------ ARENAS
ARENAS = {}


def ceu(id_, *cores):
    stops = ''.join(f"<stop offset='{i / (len(cores) - 1):.2f}' stop-color='{c}'/>" for i, c in enumerate(cores))
    return f"<linearGradient id='{id_}' x1='0' y1='0' x2='0' y2='1'>{stops}</linearGradient>"


def janelas(x, y, w, h, cor='#fde68a', op=.7, passo=22):
    s = ''
    for yy in range(y + 10, y + h - 10, passo):
        for xx in range(x + 8, x + w - 14, 18):
            if (xx * 7 + yy * 3) % 5 < 3:
                s += f"<rect x='{xx}' y='{yy}' width='8' height='10' fill='{cor}' fill-opacity='{op}'/>"
    return s


# Torneio de Artes Marciais (Dragon Ball)
pisos = ''.join(f"<path d='M{560 + i * 48},520 L{300 + i * 100},900' stroke='#9c8f74' stroke-width='3'/>" for i in range(11))
pisos += ''.join(f"<path d='M{560 - (y - 520) * 260 / 380:.0f},{y} H{1040 + (y - 520) * 260 / 380:.0f}' stroke='#9c8f74' stroke-width='3'/>" for y in (560, 610, 670, 745, 830))
ARENAS['budokai'] = tela(
    "<rect width='1600' height='900' fill='url(#c)'/>"
    "<path d='M0,470 Q200,380 420,450 Q620,360 820,440 Q1050,350 1260,430 Q1420,380 1600,440 V600 H0 Z' fill='#7aa77a'/>"
    + ''.join(f"<circle cx='{x}' cy='{480 + (x % 3) * 8}' r='{38 + x % 20}' fill='#3f7d3f'/>" for x in range(0, 1650, 70))
    + "<g fill='#b91c1c'><path d='M90,330 L360,330 L330,290 L120,290 Z'/><path d='M110,250 L340,250 L310,215 L140,215 Z'/></g>"
    "<rect x='130' y='330' width='190' height='190' fill='#f5e6c8'/><rect x='150' y='250' width='150' height='40' fill='#f5e6c8'/>"
    "<rect x='205' y='420' width='40' height='100' fill='#7c2d12'/>"
    "<g fill='#b91c1c'><path d='M1240,330 L1510,330 L1480,290 L1270,290 Z'/><path d='M1260,250 L1490,250 L1460,215 L1290,215 Z'/></g>"
    "<rect x='1280' y='330' width='190' height='190' fill='#f5e6c8'/><rect x='1300' y='250' width='150' height='40' fill='#f5e6c8'/>"
    "<rect x='0' y='500' width='1600' height='400' fill='#6b8f5e'/>"
    "<path d='M560,520 L1040,520 L1300,900 L300,900 Z' fill='#e7dcc2'/>" + pisos +
    "<path d='M300,900 L560,520 L540,520 L270,900 Z M1300,900 L1040,520 L1060,520 L1330,900 Z' fill='#a8987a'/>",
    ceu('c', '#60b6f0', '#bfe6fb', '#e6f6ff'))
# Vila da Folha
rostos = ''
for i, x in enumerate((420, 640, 860, 1080)):
    rostos += (f"<ellipse cx='{x}' cy='300' rx='78' ry='95' fill='#b98a52'/><path d='M{x - 40},285 h25 M{x + 15},285 h25' stroke='#5b3a1a' stroke-width='7' stroke-linecap='round'/>"
               f"<path d='M{x},300 l-8,30 h16' fill='none' stroke='#7a5229' stroke-width='5'/><path d='M{x - 22},350 q22,10 44,0' stroke='#5b3a1a' stroke-width='5' fill='none'/>")
casas = ''
for i, x in enumerate(range(-40, 1640, 110)):
    h = 90 + (i * 37) % 70
    cor = ['#b45309', '#15803d', '#b91c1c', '#0e7490'][i % 4]
    casas += f"<rect x='{x}' y='{900 - 260 - h}' width='100' height='{h + 260}' fill='#e7d3b0'/><rect x='{x - 6}' y='{900 - 270 - h}' width='112' height='16' fill='{cor}'/>"
    casas += janelas(x, 900 - 250 - h, 100, h + 80, '#fef3c7', .6, 30)
ARENAS['konoha'] = tela(
    "<rect width='1600' height='900' fill='url(#c)'/><circle cx='1350' cy='190' r='70' fill='#fde68a' fill-opacity='.8'/>"
    "<path d='M240,470 L280,210 Q300,150 380,160 L1180,150 Q1260,160 1280,230 L1330,470 Z' fill='#a47544'/>" + rostos + casas +
    "<circle cx='800' cy='560' r='110' fill='#c2410c'/><rect x='690' y='560' width='220' height='340' fill='#c2410c'/>"
    "<circle cx='800' cy='560' r='45' fill='#fff7ed'/>"
    f"<text x='800' y='582' text-anchor='middle' font-size='58' {JP} fill='#b91c1c'>火</text>",
    ceu('c', '#f59e0b', '#fb923c', '#fdba74'))
# Shibuya (Jujutsu Kaisen)
predios = ''
for i, x in enumerate(range(-20, 1640, 140)):
    h = 260 + (i * 53) % 260
    predios += f"<rect x='{x}' y='{640 - h}' width='120' height='{h}' fill='#1f2937'/>" + janelas(x, 640 - h, 120, h, '#fbbf24', .75)
faixas = ''.join(f"<path d='M{300 + i * 90},900 L{620 + i * 40},650 L{650 + i * 40},650 L{345 + i * 90},900 Z' fill='#e5e7eb' fill-opacity='.35'/>" for i in range(10))
ARENAS['shibuya'] = tela(
    "<rect width='1600' height='900' fill='url(#c)'/>" + predios +
    "<rect x='640' y='200' width='150' height='440' fill='#cbd5e1'/><rect x='640' y='200' width='150' height='440' fill='url(#t)'/>"
    "<rect x='648' y='225' width='134' height='60' fill='#111'/><text x='715' y='270' text-anchor='middle' font-family='Arial Black,Arial,sans-serif' font-weight='900' font-size='50' fill='#f43f5e'>109</text>"
    "<rect x='0' y='640' width='1600' height='260' fill='#1f2937'/>" + faixas +
    "<rect width='1600' height='900' fill='url(#v)'/>",
    ceu('c', '#0b1030', '#312e81', '#7c3aed') +
    "<linearGradient id='t' x1='0' x2='1'><stop offset='0' stop-color='#000' stop-opacity='.4'/><stop offset='.5' stop-color='#fff' stop-opacity='.2'/><stop offset='1' stop-color='#000' stop-opacity='.5'/></linearGradient>"
    "<radialGradient id='v' cx='.5' cy='-.2' r='.9'><stop offset='.7' stop-color='#000' stop-opacity='0'/><stop offset='.9' stop-color='#000' stop-opacity='.45'/><stop offset='1' stop-color='#000' stop-opacity='.7'/></radialGradient>")
# Vale do Fim
def estatua(x, braco):
    return (f"<g fill='#6b7280' stroke='#4b5563' stroke-width='4'><rect x='{x - 70}' y='230' width='140' height='300' rx='20'/>"
            f"<circle cx='{x}' cy='190' r='48'/><rect x='{x - 60}' y='530' width='50' height='120'/><rect x='{x + 10}' y='530' width='50' height='120'/>"
            f"<path d='M{x - 70},260 L{x + braco},200 L{x + braco + 20},220 L{x - 50},300 Z'/></g>")
ARENAS['vale-do-fim'] = tela(
    "<rect width='1600' height='900' fill='url(#c)'/>"
    "<path d='M0,640 L0,300 L250,260 L560,650 Z' fill='#57534e'/><path d='M1600,640 L1600,300 L1350,260 L1040,650 Z' fill='#57534e'/>"
    + estatua(400, 160) + estatua(1200, -160) +
    "<rect x='620' y='320' width='360' height='420' fill='#bfdbfe'/>"
    + ''.join(f"<rect x='{630 + i * 30}' y='320' width='8' height='420' fill='#fff' fill-opacity='.7'/>" for i in range(12))
    + "<path d='M0,900 V700 Q400,660 800,720 Q1200,660 1600,700 V900 Z' fill='#1e40af'/>"
    "<path d='M500,740 Q800,700 1100,740' stroke='#fff' stroke-opacity='.6' stroke-width='10' fill='none'/>",
    ceu('c', '#475569', '#94a3b8', '#cbd5e1'))
# Santuário: as Doze Casas
casas12 = ''
pts = [(300 + (i % 2) * 1000 * (1 if i % 2 else 0), 0) for i in range(12)]
caminho = []
for i in range(12):
    y = 820 - i * 52
    x = 520 if i % 2 == 0 else 1080
    x = x + (i // 2) * (40 if i % 2 == 0 else -40)
    caminho.append((x, y))
    casas12 += (f"<g transform='translate({x},{y})'><rect x='-55' y='-30' width='110' height='30' fill='#f1f5f9'/>"
                f"<path d='M-62,-30 L0,-55 L62,-30 Z' fill='#e2e8f0'/>"
                + ''.join(f"<rect x='{-48 + j * 22}' y='-28' width='6' height='26' fill='#94a3b8'/>" for j in range(5)) + "</g>")
linha = ' '.join(f'{x},{y}' for x, y in caminho)
ARENAS['santuario'] = tela(
    "<rect width='1600' height='900' fill='url(#c)'/>"
    "<path d='M180,900 L800,150 L1420,900 Z' fill='#a8a29e'/><path d='M800,150 L1420,900 L1100,900 Z' fill='#78716c'/>"
    f"<polyline points='{linha}' fill='none' stroke='#e7e5e4' stroke-width='10'/>" + casas12 +
    "<g fill='#fcd34d'><rect x='770' y='60' width='60' height='110' rx='20'/><circle cx='800' cy='45' r='22'/><path d='M830,80 L880,40 L888,48 L840,100 Z'/><rect x='860' y='20' width='8' height='150'/></g>",
    ceu('c', '#1e3a8a', '#f97316', '#fed7aa'))
# Namekusei
arv = ''
for i, x in enumerate((120, 260, 1320, 1470, 1180)):
    h = 260 + (i * 40) % 120
    arv += f"<rect x='{x - 6}' y='{700 - h}' width='12' height='{h}' fill='#3f6212'/><circle cx='{x}' cy='{700 - h}' r='46' fill='#65a30d'/><circle cx='{x - 12}' cy='{700 - h - 12}' r='14' fill='#a3e635' fill-opacity='.6'/>"
ARENAS['namek'] = tela(
    "<rect width='1600' height='900' fill='url(#c)'/><circle cx='300' cy='150' r='40' fill='#fff' fill-opacity='.6'/><circle cx='1200' cy='120' r='30' fill='#fff' fill-opacity='.5'/>"
    "<rect y='560' width='1600' height='340' fill='#0f766e'/><path d='M500,560 Q520,420 600,400 Q640,380 660,560 Z' fill='#134e4a'/><path d='M1000,560 Q1030,450 1080,440 Q1120,460 1130,560 Z' fill='#134e4a'/>"
    + arv +
    "<path d='M0,900 V700 Q400,660 800,700 Q1200,740 1600,690 V900 Z' fill='#2dd4bf'/>"
    "<ellipse cx='420' cy='700' rx='110' ry='80' fill='#f0fdfa'/><rect x='310' y='700' width='220' height='40' fill='#f0fdfa'/><circle cx='390' cy='690' r='14' fill='#134e4a'/><circle cx='450' cy='690' r='14' fill='#134e4a'/>"
    "<ellipse cx='1250' cy='730' rx='80' ry='60' fill='#f0fdfa'/><rect x='1170' y='730' width='160' height='30' fill='#f0fdfa'/><circle cx='1250' cy='722' r='12' fill='#134e4a'/>",
    ceu('c', '#4ade80', '#86efac', '#bbf7d0'))
# Seireitei (Bleach)
muros = ''.join(f"<rect x='{x}' y='{560 + (i % 3) * 40}' width='150' height='340' fill='#f5f5f4'/><path d='M{x - 10},{560 + (i % 3) * 40} h170 l-15,-26 h-140 z' fill='#a16207'/>" for i, x in enumerate(range(-40, 1640, 180)))
ARENAS['seireitei'] = tela(
    "<rect width='1600' height='900' fill='url(#c)'/>"
    "<path d='M1150,560 L1250,300 Q1300,260 1350,300 L1480,560 Z' fill='#78716c'/>"
    "<rect x='700' y='120' width='120' height='460' fill='#fafaf9'/><rect x='690' y='100' width='140' height='40' fill='#292524'/>"
    "<path d='M820,120 L860,100 L860,580 L820,580 Z' fill='#d6d3d1'/>" + muros +
    "<rect y='840' width='1600' height='60' fill='#e7e5e4'/>",
    ceu('c', '#38bdf8', '#7dd3fc', '#e0f2fe'))
# Las Noches (Hueco Mundo)
ARENAS['las-noches'] = tela(
    "<rect width='1600' height='900' fill='url(#c)'/>"
    "<circle cx='1250' cy='180' r='80' fill='#f8fafc'/><circle cx='1285' cy='160' r='78' fill='#05050a'/>"
    "<path d='M300,620 A500,330 0 0 1 1300,620 Z' fill='#e5e7eb'/><path d='M800,290 A500,330 0 0 1 1300,620 H1100 A320,300 0 0 0 800,290 Z' fill='#cbd5e1'/>"
    + ''.join(f"<rect x='{x}' y='{300 - (i % 2) * 60}' width='30' height='{330 + (i % 2) * 60}' fill='#f3f4f6'/><path d='M{x - 6},{300 - (i % 2) * 60} h42 l-21,-40 z' fill='#f3f4f6'/>" for i, x in enumerate((180, 330, 1240, 1390)))
    + "<path d='M0,900 V650 Q300,600 600,660 Q900,720 1200,640 Q1400,600 1600,650 V900 Z' fill='#d6d3d1'/>"
    "<path d='M0,900 V760 Q400,700 800,770 Q1200,830 1600,750 V900 Z' fill='#f5f5f4'/>"
    "<g stroke='#e7e5e4' stroke-width='6' fill='none'><path d='M180,760 q10,-60 -20,-110 M180,720 q30,-20 40,-50'/><path d='M1420,770 q-10,-70 20,-120 M1420,730 q-30,-20 -40,-50'/></g>",
    ceu('c', '#000', '#05050a', '#1e1b2e'))
# Marineford
ARENAS['marineford'] = tela(
    "<rect width='1600' height='900' fill='url(#c)'/>"
    "<rect x='640' y='170' width='320' height='420' fill='#f8fafc'/><path d='M620,170 L800,80 L980,170 Z' fill='#1e3a8a'/>"
    "<rect x='560' y='380' width='480' height='210' fill='#e2e8f0'/><path d='M540,380 L800,320 L1060,380 Z' fill='#1e3a8a'/>"
    f"<text x='800' y='290' text-anchor='middle' font-size='90' {JP} fill='#1e3a8a'>正義</text>"
    "<rect x='300' y='520' width='1000' height='70' fill='#cbd5e1'/>"
    "<rect y='590' width='1600' height='310' fill='#1d4ed8'/><rect y='590' width='1600' height='310' fill='url(#m)'/>"
    "<g fill='#3f2a14'><path d='M60,780 H420 L380,840 H110 Z'/><path d='M1180,800 H1560 L1510,860 H1220 Z'/></g>"
    "<g fill='#f8fafc'><path d='M240,780 V600 Q330,650 240,720 Z'/><path d='M1370,800 V610 Q1470,670 1370,740 Z'/></g>"
    "<rect x='236' y='580' width='8' height='200' fill='#3f2a14'/><rect x='1366' y='590' width='8' height='210' fill='#3f2a14'/>",
    ceu('c', '#38bdf8', '#93c5fd', '#dbeafe') +
    "<pattern id='m' width='120' height='30' patternUnits='userSpaceOnUse'><path d='M0,20 Q30,8 60,20 T120,20' stroke='#fff' stroke-opacity='.25' stroke-width='3' fill='none'/></pattern>")
# Muralha (Attack on Titan) com o Titã Colossal
pedras = ''.join(f"<path d='M0,{y} H1600' stroke='#57534e' stroke-width='3'/>" for y in range(420, 700, 40))
ARENAS['muralha'] = tela(
    "<rect width='1600' height='900' fill='url(#c)'/>"
    "<ellipse cx='560' cy='300' rx='240' ry='120' fill='#fff' fill-opacity='.35'/><ellipse cx='1060' cy='300' rx='240' ry='120' fill='#fff' fill-opacity='.35'/>"
    "<g transform='translate(800,0)'>"
    "<path d='M-210,420 Q-230,170 -120,110 Q0,60 120,110 Q230,170 210,420 Z' fill='#b4372f'/>"
    "<path d='M-150,170 Q-80,130 -20,160 M150,170 Q80,130 20,160 M-170,300 Q-120,330 -60,300 M170,300 Q120,330 60,300' stroke='#7f1d1d' stroke-width='10' fill='none'/>"
    "<ellipse cx='-75' cy='230' rx='38' ry='26' fill='#1c0a07'/><ellipse cx='75' cy='230' rx='38' ry='26' fill='#1c0a07'/>"
    "<circle cx='-70' cy='230' r='9' fill='#fde68a'/><circle cx='70' cy='230' r='9' fill='#fde68a'/>"
    "<rect x='-110' y='330' width='220' height='70' fill='#f5e8d0'/>"
    + ''.join(f"<path d='M{-110 + i * 22},330 V400' stroke='#7f1d1d' stroke-width='4'/>" for i in range(11)) +
    "</g><rect x='0' y='400' width='1600' height='300' fill='#a8a29e'/>" + pedras +
    "<rect x='0' y='400' width='1600' height='18' fill='#78716c'/>"
    + ''.join(f"<rect x='{x}' y='{720 - (i % 3) * 20}' width='120' height='200' fill='#e7d3b0'/><path d='M{x - 10},{720 - (i % 3) * 20} L{x + 60},{660 - (i % 3) * 20} L{x + 130},{720 - (i % 3) * 20} Z' fill='#9a3412'/>" for i, x in enumerate(range(-30, 1640, 150))),
    ceu('c', '#f97316', '#fdba74', '#fef3c7'))

ARENA_PRECO = None  # preços ficam em config.php


def main():
    css = ['/* Gerado por scripts/gerar_visuais.py: não edite à mão. */']
    for id_, (cor, svg) in VERSOS.items():
        css.append(f':is(.verso, .pilha-cartas).v-{id_} {{ --vc: {cor}; --vb: {uri(svg)} center / cover no-repeat; }}')
    for id_, svg in ARENAS.items():
        css.append(f':is(.partida, .partida-mini)[data-arena="{id_}"] {{ background: {uri(svg)} center bottom / cover no-repeat, #111; }}')
    SAIDA.write_text('\n'.join(css) + '\n', encoding='utf-8')
    print(f'{len(VERSOS)} versos e {len(ARENAS)} arenas em {SAIDA.relative_to(RAIZ)} ({SAIDA.stat().st_size // 1024} KB)')


if __name__ == '__main__':
    main()
