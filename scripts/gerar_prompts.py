#!/usr/bin/env python3
"""Gera data/prompts.json: um prompt de imagem por carta, para colar no Gemini (Nano Banana).

Lê data/cartas.json (cartas), data/fonte/personagens.txt (perfil de cada carta) e
data/fonte/prompts.txt (cenários por anime e por série/arco, descrição de cada carta, cartas a pular).
Enquadramento e pose são sorteados de forma fixa por carta; cenário, hora/clima, paleta e composição do fundo giram
dentro de cada anime, para cartas vizinhas não repetirem (mesmo resultado
sempre), para as imagens variarem entre si. Rode de novo depois de mudar qualquer um desses arquivos.
"""
import hashlib, json, sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import gerar_cartas as gc  # noqa: E402

RAIZ = gc.RAIZ
FONTE = RAIZ / 'data/fonte/prompts.txt'
SAIDA = RAIZ / 'data/prompts.json'

ENQUADRAMENTO = [
    'tight close-up of the face and shoulders, eyes looking straight at the viewer',
    'bust shot, head turned three-quarters toward the viewer',
    'waist-up shot, slightly low camera angle',
    'three-quarter body shot from a low heroic angle',
    'full-body shot in dynamic perspective, character filling the frame',
    'waist-up shot seen slightly from the side, looking back over the shoulder',
    'dramatic Dutch angle (tilted camera), upper body',
    'knee-up shot, camera slightly above, looking up at the viewer',
]
POSE = {
    'L': ['in a fighting stance with fists raised', 'throwing a powerful punch toward the viewer',
          'leaping forward into an attack', 'cracking their knuckles with a fierce grin',
          'standing firm after a fight, clothes slightly torn, breathing hard'],
    'V': ['dashing forward with motion blur and speed lines', 'mid-air in a fast acrobatic jump',
          'crouched low, ready to spring', 'turning sharply with hair and clothes whipping in the wind',
          'appearing in a blur, leaving an afterimage'],
    'M': ['channeling a glowing energy attack in their hands', 'floating in the air surrounded by power',
          'arm extended, unleashing a beam of energy', 'eyes glowing as power swirls around them',
          'calm and focused, power building up around their body'],
    'E': ['with a calm, confident smirk, chin resting on one hand', 'adjusting their clothes with a knowing look',
          'pointing toward the viewer as if they already won', 'arms crossed, studying the viewer thoughtfully',
          'half of the face in shadow, a cunning expression'],
    'T': ['standing tall with arms crossed, towering over the viewer', 'bracing to take a hit, unshaken',
          'planting their feet with an unbreakable stance', 'raising a guard, scratched but unbeaten',
          'looming large with a heavy, imposing presence'],
    'B': ['in a confident pose with a determined look', 'running forward with determination',
          'smiling with a relaxed and friendly expression', 'ready for battle, weapon or fists at the ready',
          'looking toward the horizon with resolve'],
}
POSE_CRIATURA = ['in a cute, lively pose', 'in a fierce battle-ready pose', 'mid-jump full of energy',
                 'peeking toward the viewer curiously', 'unleashing its signature attack', 'standing proudly']
# Hora do dia / clima com a luz combinando (o fundo muda bastante com isso)
TEMPO = [
    'at dawn, pale pink sky and soft low sunlight', 'at bright midday under a clear blue sky with white clouds',
    'in late afternoon golden-hour light with long shadows', 'at sunset with a fiery orange and magenta sky',
    'at night under a starry sky and a big moon', 'in light rain with wet reflective surfaces and grey clouds',
    'in thick morning fog with sunbeams cutting through', 'under a dark stormy sky with lightning in the distance',
    'at twilight blue hour with the first lights turning on', 'on a windy overcast day with fast moving clouds',
    'at night lit by fires and glowing lights', 'on a hot hazy day with shimmering air',
]
PALETA = [
    'warm orange and gold tones', 'cool blue and teal tones', 'vivid green and yellow tones', 'purple and pink tones',
    'red and black dramatic tones', 'soft pastel tones', 'bold complementary colors (blue against orange)',
    'earthy brown and olive tones', 'icy white and pale blue tones', 'deep crimson and violet tones',
    'bright saturated rainbow-like colors', 'muted desaturated tones with one strong accent color',
]
COMPOSICAO = [
    'a wide view of the place stretching far behind the character',
    'the place seen from a high vantage point, landscape far below',
    'strong perspective lines of the place leading toward the character',
    'the character framed by foreground elements of the place (rocks, branches, pillars or debris)',
    'a big recognizable landmark of the place right behind the character',
    'the place seen from a low angle, towering above the character',
]
ELEMENTO = {
    'fogo': 'with embers and warm sparks drifting in the air', 'vento': 'with strong wind swirling leaves and dust',
    'terra': 'with cracked ground and floating rock debris', 'raio': 'with crackling electric sparks in the air',
    'agua': 'with drops of rain and splashing water',
}
# Desenhos ocidentais (10/12): o prompt pede estilo de desenho animado, não de anime.
DESENHOS = {'Avatar: A Lenda de Aang', 'Ben 10', 'Steven Universo', 'Jovens Titãs', 'Hora de Aventura', 'Gravity Falls',
            'He-Man', 'ThunderCats', 'Danny Phantom', 'Kim Possible', 'Tartarugas Ninja', 'As Meninas Superpoderosas',
            'Os Padrinhos Mágicos', 'Bob Esponja', 'Os Simpsons', 'Scooby-Doo', 'Apenas um Show', 'O Laboratório de Dexter',
            'Phineas e Ferb', 'Looney Tunes'}
RARIDADE = {
    'comum': '', 'incomum': '',
    'rara': 'A subtle glowing aura around the character.',
    'epica': 'A strong, vivid aura and dramatic energy effects.',
    'lendaria': 'An overwhelming, epic aura with glowing particles; a legendary, awe-inspiring moment.',
}


def escolher(lista, cid, sal):
    return lista[int(hashlib.md5((cid + sal).encode()).hexdigest()[:8], 16) % len(lista)]


def ler_fonte():
    animes, series, cartas, criaturas, pular = {}, {}, {}, set(), set()
    for n, linha in enumerate(FONTE.read_text(encoding='utf-8').splitlines(), 1):
        linha = linha.strip()
        if not linha or (linha.startswith('#') and not linha.startswith('## ')):
            continue
        p = [x.strip() for x in linha.split('|')]
        if linha.startswith('## '):
            animes[p[0][3:].strip()] = {'ingles': p[1], 'cenarios': [c.strip() for c in p[2].split(';') if c.strip()]}
        elif linha.startswith('%'):
            series[(p[0][1:].strip(), p[1])] = [c.strip() for c in p[2].split(';') if c.strip()]
        elif linha.startswith('@'):
            cid = p[0][1:].strip()
            if cid in cartas:
                sys.exit(f'linha {n}: carta repetida: {cid}')
            if len(p) < 3 or not p[1] or not p[2]:
                sys.exit(f'linha {n}: precisa de "@ id | série | descrição": {linha}')
            cartas[cid] = {'serie': p[1], 'desc': p[2].rstrip('.')}
            if len(p) > 3 and p[3] == 'criatura':
                criaturas.add(cid)
        elif linha.startswith('- '):
            pular.add(linha[2:].strip())
        else:
            sys.exit(f'linha {n}: não entendi: {linha}')
    return animes, series, cartas, criaturas, pular


def perfis():
    """id da carta -> perfil (L, V, M, E, T, B), com a mesma regra de id do gerar_cartas.py."""
    _, fonte = gc.ler()
    ids, r = set(), {}
    for f in fonte:
        cid = f['base'] + '-' + gc.slug(f['versao']) if f['base'] and f['base'] in ids else (f['base'] or gc.slug(f['nome']))
        ids.add(cid)
        r[cid] = f['perfil']
    return r


def main():
    dados = json.loads(gc.SAIDA.read_text(encoding='utf-8'))
    cartas = {c['id']: c for c in dados['cartas']}
    animes, series, dicas, criaturas, pular = ler_fonte()
    perfil = perfis()
    erros = [f'descrição para carta que não existe: {i}' for i in dicas if i not in cartas]
    erros += [f'pular carta que não existe: {i}' for i in pular if i not in cartas]
    erros += [f'carta sem linha @ (descrição): {i}' for i in cartas if i not in dicas and i not in pular]
    erros += [f'anime sem título/cenários em prompts.txt: {t}' for t in {c['titulo'] for c in cartas.values()} if t not in animes]
    if erros:
        sys.exit('\n'.join(erros))

    posicao, conta = {}, {}
    for c in dados['cartas']:  # ordem da carta dentro do seu anime
        posicao[c['id']] = conta.get(c['titulo'], 0)
        conta[c['titulo']] = posicao[c['id']] + 1
    saida = []
    for c in dados['cartas']:
        cid = c['id']
        if cid in pular:
            continue
        an = animes[c['titulo']]
        d = dicas[cid]
        serie = d['serie']
        criatura = cid in criaturas
        tipo = 'animated cartoon series' if c['titulo'] in DESENHOS else 'anime'
        pose = escolher(POSE_CRIATURA if criatura else POSE[perfil.get(cid, 'B')], cid, 'pose')
        hab = c.get('habilidade') or {}
        if hab.get('efeito') == 'bonus' and escolher([0, 0, 1], cid, 'golpe'):
            pose = f'using their signature technique from the {tipo if tipo == "anime" else "show"}, with its effects visible'
        enquadra = escolher(ENQUADRAMENTO if not criatura else ENQUADRAMENTO[:6], cid, 'enq')
        # cenário, hora, cores e composição giram dentro do mesmo anime (passos diferentes): cartas vizinhas
        # nunca repetem a mesma combinação
        k = posicao[cid]
        h = int(hashlib.md5(c['titulo'].encode()).hexdigest()[:6], 16)
        lista = series.get((c['titulo'], serie)) or an['cenarios']
        cenario = lista[(k + h) % len(lista)]
        tempo = TEMPO[(k * 5 + h) % len(TEMPO)]
        paleta = PALETA[(k * 7 + h // 7) % len(PALETA)]
        compo = COMPOSICAO[(k * 5 + h // 13) % len(COMPOSICAO)]
        partes = [
            f"{'Cartoon' if tipo != 'anime' else 'Anime'} illustration from \"{serie}\": {d['desc']}.",
            (f"Draw exactly this creature in this exact form, in the colorful official art style of the {serie} {tipo}:"
             " clean line art, cel shading, accurate body shape, proportions, markings and colors. Do not turn it into"
             " a human and do not mix in other forms." if criatura else
             f"Draw exactly this character at this age and in this exact form and outfit, in the colorful official art"
             f" style of the {serie} {tipo}: clean line art, cel shading, accurate body shape, markings, hair, eye, skin"
             " and outfit colors. Do not mix in looks from other arcs, forms or ages."),
            f"Pose: {pose}.",
            f"Framing: {enquadra}.",
            f"Background (important, detailed and clearly visible, not plain, not just an aura or a blur): {cenario},"
            f" {tempo}, {ELEMENTO.get(c['elemento'], 'with atmospheric effects')}. Show {compo}.",
            f"Color palette of the background and lighting: {paleta} (keep the character's own colors accurate).",
            RARIDADE.get(c['raridade'], ''),
            "Vertical portrait image, aspect ratio 4:5 (680x800 pixels). The face must be fully visible in the upper"
            " third of the image, with nothing cut off at the top of the head.",
            "No text, no letters, no logo, no watermark, no signature, no card frame or border.",
        ]
        saida.append({'id': cid, 'nome': c['nome'], 'versao': c['versao'] if cid != c['personagem'] else None,
                      'titulo': c['titulo'], 'serie': serie, 'raridade': c['raridade'], 'arquivo': cid + '.png',
                      'prompt': ' '.join(p for p in partes if p)})
    SAIDA.write_text(json.dumps({'pulados': sorted(pular), 'prompts': saida}, ensure_ascii=False, indent=1) + '\n',
                     encoding='utf-8')
    print(f'{len(saida)} prompts gravados em {SAIDA.relative_to(RAIZ)} ({len(pular)} cartas puladas)')


if __name__ == '__main__':
    main()
