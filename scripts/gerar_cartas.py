#!/usr/bin/env python3
"""Gera data/cartas.json a partir de data/fonte/personagens.txt.

Atributos saem da força (1-10) + perfil + um ruído fixo por carta (sempre o mesmo resultado).
Raridade sai da força. Grupos A..H saem do ranking de poder (A = mais fortes).
Mantém do cartas.json atual: atributos, elementos, efeitos, energia, pacotes e as descrições já escritas.
"""
import hashlib, json, re, sys, unicodedata
from pathlib import Path

RAIZ = Path(__file__).resolve().parent.parent
FONTE = RAIZ / 'data/fonte/personagens.txt'
SAIDA = RAIZ / 'data/cartas.json'
ATRS = ['forca', 'velocidade', 'poder', 'inteligencia', 'resistencia', 'espirito']
NOVO_ATR = {'id': 'espirito', 'nome': 'Aura', 'unidade': '', 'maior_vence': True}
# 6º atributo = a energia de cada universo. Por baixo é o mesmo atributo: Chakra 62 enfrenta Ki 87.
NOMES_ATR = {'poder': 'Técnica', 'espirito': 'Aura'}
SEXTO_PADRAO = ('Aura', 'AUR')
SEXTO = {
    'Dragon Ball': ('Ki', 'KI'), 'Naruto Shippuden': ('Chakra', 'CHK'), 'Naruto Clássico': ('Chakra', 'CHK'), 'Boruto': ('Chakra', 'CHK'),
    'One Piece Dressrosa': ('Haki', 'HAK'), 'One Piece Marineford': ('Haki', 'HAK'), 'One Piece Wano': ('Haki', 'HAK'), 'One Piece Whole Cake': ('Haki', 'HAK'), 'Bleach': ('Reiatsu', 'REI'),
    'Jujutsu Kaisen': ('Energia Amaldiçoada', 'AMA'), 'My Hero Academia': ('Individualidade', 'IND'),
    'Attack on Titan': ('Poder Titã', 'TIT'), 'Demon Slayer': ('Respiração', 'RSP'), 'Fullmetal Alchemist': ('Alquimia', 'ALQ'),
    'Hunter x Hunter': ('Nen', 'NEN'), 'Saint Seiya': ('Cosmo', 'COS'), 'Fairy Tail': ('Magia', 'MAG'),
    'Yu-Gi-Oh!': ('Ka', 'KA'), 'Pokémon': ('Aura', 'AUR'), 'Sailor Moon': ('Cristal', 'CRI'), 'Evangelion': ('Sincronia', 'SIN'),
    'Inuyasha': ('Youki', 'YOU'), 'Chainsaw Man': ('Pacto', 'PAC'), "JoJo's Bizarre Adventure": ('Stand', 'STD'),
    'Black Clover': ('Mana', 'MAN'), 'Kuroko no Basket': ('Zona', 'ZON'), 'Yu Yu Hakusho': ('Reiki', 'RKI'),
    'Code Geass': ('Geass', 'GEA'), 'Tokyo Ghoul': ('Kagune', 'KAG'), 'Mob Psycho 100': ('Psíquico', 'PSI'),
    'Frieren': ('Mana', 'MAN'), 'Solo Leveling': ('Mana', 'MAN'), 'Dr. Stone': ('Ciência', 'CIE'), 'Fire Force': ('Chamas', 'CHM'),
    'Gintama': ('Bushido', 'BSH'), 'Re:Zero': ('Mana', 'MAN'), 'KonoSuba': ('Mana', 'MAN'), 'Overlord': ('Mana', 'MAN'),
    'Tensura': ('Magicule', 'MGC'), 'Dandadan': ('Oculto', 'OCU'), 'Blue Lock': ('Ego', 'EGO'), 'Gurren Lagann': ('Espiral', 'ESP'),
    'Kaiju No. 8': ('Força Kaiju', 'KAI'), 'Magi': ('Magoi', 'MGO'), 'Rurouni Kenshin': ('Ki', 'KI'), 'Hokuto no Ken': ('Touki', 'TOU'),
    'Mushoku Tensei': ('Mana', 'MAN'), 'Seven Deadly Sins': ('Magia', 'MAG'), 'Akame ga Kill': ('Teigu', 'TEI'),
    'Soul Eater': ('Alma', 'ALM'), 'Noragami': ('Shinki', 'SHI'), 'Made in Abyss': ('Abismo', 'ABI'), 'Mashle': ('Magia', 'MAG'),
    'Hellsing': ('Sangue', 'SAN'), 'Digimon': ('Digievolução', 'DIG'), 'Sword Art Online': ('Sistema', 'SIS'),
    # desenhos animados (10/12)
    'Avatar: A Lenda de Aang': ('Dobra', 'DOB'), 'Ben 10': ('Omnitrix', 'OMN'), 'Steven Universo': ('Gema', 'GEM'),
    'Jovens Titãs': ('Heroísmo', 'HER'), 'Hora de Aventura': ('Aventura', 'AVE'), 'Gravity Falls': ('Mistério', 'MIS'),
    'He-Man': ('Grayskull', 'GRA'), 'ThunderCats': ('Thundera', 'THU'), 'Danny Phantom': ('Ectoplasma', 'ECT'),
    'Kim Possible': ('Missão', 'MSS'), 'Tartarugas Ninja': ('Ninjutsu', 'NIN'), 'As Meninas Superpoderosas': ('Elemento X', 'ELX'),
    'Os Padrinhos Mágicos': ('Magia', 'MAG'), 'Bob Esponja': ('Alegria', 'ALE'), 'Os Simpsons': ('Sorte', 'SOR'),
    'Scooby-Doo': ('Coragem', 'COR'), 'Apenas um Show': ('Zoeira', 'ZOE'), 'O Laboratório de Dexter': ('Ciência', 'CIE'),
    'Phineas e Ferb': ('Invenção', 'INV'), 'Looney Tunes': ('Loucura', 'LOU'),
}
ELEM = {'f': 'fogo', 'v': 'vento', 't': 'terra', 'r': 'raio', 'a': 'agua'}
PERFIL = {  # ajuste por atributo: força, velocidade, poder, inteligência, resistência, espírito
    'L': (9, 2, 0, -10, 6, 5), 'V': (-2, 13, -2, 0, -5, -2), 'M': (-5, 0, 13, 2, -4, 4),
    'E': (-10, 0, -2, 0, -4, 3), 'T': (5, -7, 0, -6, 13, 2), 'B': (1, 1, 1, 1, 1, 1),
}
FRASE = {'L': 'Lutador de linha de frente', 'V': 'Rápido e difícil de acertar', 'M': 'Especialista em técnicas',
         'E': 'Estrategista que vence pela cabeça', 'T': 'Aguenta qualquer pancada', 'B': 'Equilibrado em tudo'}
CUSTO_EFEITO = {'espiar': 1, 'trocar': 1, 'foco': 2, 'escudo': 2}
GRUPOS = 'ABCDEFGH'
# Raridades acima de Lendária: só as formas máximas, poucas cartas (Divina = a mais rara de todas).
DIVINA = {'saitama', 'goku-instinto-superior', 'seiya-de-pegaso-armadura-divina', 'monkey-d-luffy-gear-5',
          'naruto-uzumaki-seis-caminhos', 'sung-jinwoo-monarca-das-sombras'}
MITICA = {'bills', 'whis', 'jiren', 'madara-uchiha-seis-caminhos', 'sukuna-forma-verdadeira', 'gojo-satoru-expansao-de-dominio',
          'ichigo-kurosaki-mugetsu', 'eren-yeager-tita-fundador', 'vegeta-ego-superior', 'sasuke-uchiha-rinnegan',
          'rimuru-tempest-lorde-demonio', 'meruem', 'acnologia', 'ikki-de-fenix-armadura-divina', 'alucard', 'gohan-gohan-fera'}
PACOTES = [  # chances em %; garantia = pelo menos 1 carta dessa raridade ou melhor
    {'id': 'basico', 'nome': 'Pacote Básico', 'descricao': '4 cartas. Bom para completar a coleção.', 'preco': 100, 'qtd_cartas': 4,
     'chances': {'comum': 66, 'incomum': 25, 'rara': 7, 'epica': 1.7, 'lendaria': 0.25, 'mitica': 0.04, 'divina': 0.01}, 'garantia': None},
    {'id': 'avancado', 'nome': 'Pacote Avançado', 'descricao': '5 cartas com pelo menos 1 rara.', 'preco': 300, 'qtd_cartas': 5,
     'chances': {'comum': 40, 'incomum': 36, 'rara': 18, 'epica': 5, 'lendaria': 0.85, 'mitica': 0.13, 'divina': 0.02}, 'garantia': 'rara'},
    {'id': 'supremo', 'nome': 'Pacote Supremo', 'descricao': '5 cartas com pelo menos 1 épica.', 'preco': 1000, 'qtd_cartas': 5,
     'chances': {'incomum': 35, 'rara': 42, 'epica': 19, 'lendaria': 3.5, 'mitica': 0.45, 'divina': 0.05}, 'garantia': 'epica'},
    {'id': 'lendario', 'nome': 'Pacote Lendário', 'descricao': '5 cartas com pelo menos 1 lendária. A melhor chance de Mítica e Divina.', 'preco': 3000, 'qtd_cartas': 5,
     'chances': {'rara': 45, 'epica': 40, 'lendaria': 13, 'mitica': 1.8, 'divina': 0.2}, 'garantia': 'lendaria'},
]
RARIDADES = ['comum', 'incomum', 'rara', 'epica', 'lendaria', 'mitica', 'divina']


def slug(t):
    t = unicodedata.normalize('NFKD', t).encode('ascii', 'ignore').decode().lower()
    return re.sub(r'[^a-z0-9]+', '-', t).strip('-')


def ruido(chave, amp):
    h = int(hashlib.md5(chave.encode()).hexdigest()[:8], 16)
    return (h % (2 * amp + 1)) - amp


def raridade(f):
    return 'comum' if f <= 3 else 'incomum' if f <= 5 else 'rara' if f <= 7 else 'epica' if f <= 9 else 'lendaria'


def golpe(txt, forca, versao=False):
    partes = [p.strip() for p in txt.split(':')]
    # "Relâmpago: Primeira Forma:30:2" -> nome pode ter ":"; números e efeitos ficam no fim
    extra = []
    while len(partes) > 1 and (partes[-1].isdigit() or partes[-1] in CUSTO_EFEITO):
        extra.insert(0, partes.pop())
    nome = ':'.join(partes).replace(' :', ':')
    if extra and extra[0] in CUSTO_EFEITO:
        return {'nome': nome, 'efeito': extra[0], 'custo': CUSTO_EFEITO[extra[0]]}
    padrao = 5 * round((8 + 3.5 * forca) / 5)
    valor = int(extra[0]) if extra else padrao
    if versao:  # forma mais forte nunca tem golpe mais fraco que o padrão da força dela
        valor = max(valor, padrao)
    custo = int(extra[1]) if len(extra) > 1 else max(1, min(5, round(valor / 12)))
    # golpes regulados (08/12, usuário achou 40% muito): valor da fonte / 6, de 3% a 10% (custo de energia continua o mesmo)
    valor = max(3, min(10, round(valor / 6)))
    return {'nome': nome, 'efeito': 'bonus', 'valor': valor, 'custo': custo}


# Orçamento por força (12/12, pedido do Tiago): cartas da mesma força somam os mesmos pontos.
# A carta pode ter UM atributo forte (aquilo em que o personagem é bom de verdade, como a cabeça do estrategista),
# mas paga por ele com os outros mais baixos. Assim uma Comum ainda surpreende no ponto forte dela,
# sem ser melhor que uma Rara em quase tudo. A raridade não muda.
ORCAMENTO_EXTRA = 12   # pontos acima de 6 x base (a soma do perfil Lutador, o mais alto sem ponto forte)
PICO_ACIMA = 22        # o ponto forte fica no máximo isso acima da base da força


def valores(cid, forca, perfil):
    base = 16 + 7.8 * forca
    v = {}
    for i, a in enumerate(ATRS):
        x = base + PERFIL[perfil][i] + ruido(cid + a, 6)
        v[a] = x
    if perfil == 'E':  # estrategistas: cabeça não depende de quanto batem (mas cabe no orçamento)
        v['inteligencia'] = min(74 + 2.4 * forca, base + PICO_ACIMA) + ruido(cid + 'int', 4)
    v = {a: max(5, min(99, x)) for a, x in v.items()}
    # passou do orçamento: tira o excesso dos outros atributos (o ponto forte fica), sem descer de 5
    pico = max(v, key=v.get)
    excesso = sum(v.values()) - (6 * base + ORCAMENTO_EXTRA)
    outros = [a for a in ATRS if a != pico]
    while excesso > 0.01 and outros:
        parte = excesso / len(outros)
        for a in list(outros):
            tira = min(parte, v[a] - 5)
            v[a] -= tira
            excesso -= tira
            if v[a] <= 5:
                outros.remove(a)
    return {a: int(max(5, min(99, round(x)))) for a, x in v.items()}


def ler():
    animes, cartas, anime = {}, [], None
    for n, linha in enumerate(FONTE.read_text(encoding='utf-8').splitlines(), 1):
        linha = linha.strip()
        if not linha or (linha.startswith('#') and not linha.startswith('## ')):
            continue
        c = [p.strip() for p in linha.split('|')]
        if linha.startswith('## '):
            nome = c[0][3:].strip()
            if nome not in animes:
                if len(c) < 6:
                    sys.exit(f'linha {n}: anime novo precisa de emblema, cores, wiki e chave')
                animes[nome] = {'nome': nome, 'emblema': c[1], 'cor1': c[2], 'cor2': c[3], 'wiki': c[4],
                                'chave': [k.strip() for k in c[5].split(';') if k.strip()]}
            anime = animes[nome]
            continue
        if anime is None or len(c) < 8:
            sys.exit(f'linha {n}: carta fora de anime ou com colunas faltando: {linha}')
        cartas.append({'linha': n, 'anime': anime, 'nome': c[0], 'forca': int(c[1]), 'perfil': c[2], 'golpe': c[3],
                       'elemento': c[4], 'versao': c[5], 'base': c[6], 'busca': c[7],
                       'mestra': len(c) > 8 and c[8].upper() == 'MESTRA',
                       'capita': len(c) > 8 and c[8].upper() == 'CAPITA'})
    return animes, cartas


def main():
    antigo = json.loads(SAIDA.read_text(encoding='utf-8'))
    desc_antiga = {k['id']: k['descricao'] for k in antigo['cartas']}
    animes, fonte = ler()
    ids, saida = {}, []
    for f in fonte:
        if f['base'] and f['base'] in ids:  # versão de uma carta já listada
            cid = f['base'] + '-' + slug(f['versao'])
            pers = f['base']
        else:
            cid = f['base'] or slug(f['nome'])
            pers = cid
        if cid in ids:
            sys.exit(f"linha {f['linha']}: id repetido {cid}")
        ids[cid] = True
        an = f['anime']
        el = ELEM.get(f['elemento']) or list(ELEM.values())[int(hashlib.md5(cid.encode()).hexdigest(), 16) % 5]
        desc = (desc_antiga.get(cid) or f"{FRASE[f['perfil']]} de {an['nome']}.").replace('poder especial', 'técnicas')
        if f['versao'] and cid != pers:
            desc = f"{f['nome']} na fase {f['versao']}. {FRASE[f['perfil']]}."
        k = {'id': cid, 'codigo': '', 'grupo': '', 'nome': f['nome'], 'versao': f['versao'] or None,
             'personagem': pers, 'titulo': an['nome'],
             'raridade': 'divina' if cid in DIVINA else 'mitica' if cid in MITICA else raridade(f['forca']), 'mestra': f['mestra'],
             'descricao': desc, 'visual': {'cor1': an['cor1'], 'cor2': an['cor2'], 'emblema': an['emblema'],
                        'sexto': SEXTO.get(an['nome'], SEXTO_PADRAO)[0], 'sexto_curto': SEXTO.get(an['nome'], SEXTO_PADRAO)[1]},
             'valores': valores(cid, f['forca'], f['perfil']), 'elemento': el,
             'habilidade': golpe(f['golpe'], f['forca'], cid != pers), 'busca': f['busca'] or f['nome'],
             'wiki': an['wiki'] or None, 'forca_base': f['forca']}
        if f['mestra']:
            k['valores'] = {a: 99 for a in ATRS} | {'inteligencia': 35}
        k['_fixa'] = f['mestra']  # Saitama: Capitã com atributos 99, vai para o grupo B
        saida.append(k)


    falta = [k['id'] for k in antigo['cartas'] if k['id'] not in ids]
    if falta:
        sys.exit('cartas antigas sumiram: ' + ', '.join(falta))

    # grupos por poder (média dos atributos + força declarada), A = mais fortes; Saitama vai para o B
    # (só os 5 atributos originais, para os grupos/códigos não mudarem com o 6º atributo)
    poder = lambda k: sum(k['valores'][a] for a in ATRS[:5]) / 5 + k['forca_base'] * 3
    velhas = {k['id']: k for k in antigo['cartas']}
    if not velhas:  # primeira geração: grupos por posição no ranking de poder
        ordem = sorted([k for k in saida if not k['_fixa']], key=lambda k: (-poder(k), k['id']))
        por_grupo = -(-len(saida) // 8)
        grupos = {g: [] for g in GRUPOS}
        for i, k in enumerate(ordem):
            grupos[GRUPOS[min(7, i // por_grupo)]].append(k)
        for k in saida:
            if k['_fixa']:
                grupos['B'].insert(0, k)
        for g, lista in grupos.items():
            for i, k in enumerate(lista, 1):
                k['grupo'], k['codigo'] = g, f'{i}{g}'
    else:
        # (09/12) cartas que já existiam mantêm grupo, código e Capitã: coleções e decks dos jogadores não mudam.
        # Carta nova entra no grupo pelo poder (piso de cada grupo = a carta antiga mais fraca dele) e ganha o próximo código.
        piso = {}
        for k in saida:
            if k['id'] in velhas and not k['_fixa']:
                g = velhas[k['id']]['grupo']
                piso[g] = min(piso.get(g, 1e9), poder(k))
        prox = {g: 1 + max([int(v['codigo'][:-1]) for v in velhas.values() if v['grupo'] == g] or [0]) for g in GRUPOS}
        for k in sorted(saida, key=lambda k: (-poder(k), k['id'])):
            if k['id'] in velhas:
                k['grupo'], k['codigo'] = velhas[k['id']]['grupo'], velhas[k['id']]['codigo']
                continue
            g = next((g for g in GRUPOS if g in piso and poder(k) >= piso[g]), GRUPOS[-1])
            k['grupo'], k['codigo'] = g, f'{prox[g]}{g}'
            prox[g] += 1
    # Carta Capitã: uma por anime. Se o anime tem uma linha marcada MESTRA, é ela (Saitama);
    # se o anime já tinha Capitã, continua a mesma; senão, a carta mais forte do anime que não é do grupo A.
    # (09/12) CAPITA na 9ª coluna escolhe a Capitã da parte sem mudar os atributos (não pode ser do grupo A).
    capitas = {k['titulo']: k for k in saida if k['mestra']}
    for k, f in zip(saida, fonte):
        if f['capita']:
            assert k['titulo'] not in capitas, f"duas Capitãs em {k['titulo']}"
            assert k['grupo'] != 'A', f"Capitã {k['id']} é do grupo A"
            capitas[k['titulo']] = k
            k['mestra'] = True
    for k in saida:
        if k['titulo'] in capitas and capitas[k['titulo']] is not k:
            k['mestra'] = False
    for k in saida:
        if k['titulo'] not in capitas and velhas.get(k['id'], {}).get('mestra'):
            capitas[k['titulo']] = k
            k['mestra'] = True
    for k in sorted(saida, key=lambda k: (-sum(k['valores'][a] for a in ATRS[:5]), k['id'])):
        if k['titulo'] not in capitas and k['grupo'] != 'A':
            capitas[k['titulo']] = k
            k['mestra'] = True
    assert len(capitas) == len(animes), 'anime sem Capitã'
    for k in saida:
        del k['forca_base'], k['_fixa']

    novo = {x: antigo[x] for x in ['tema', 'aviso', 'atributos', 'elementos', 'bonus_elemento', 'efeitos', 'energia']}
    if not any(a['id'] == NOVO_ATR['id'] for a in novo['atributos']):
        novo['atributos'].append(NOVO_ATR)
    for a in novo['atributos']:
        a['nome'] = NOMES_ATR.get(a['id'], a['nome'])
    novo['animes'] = [{'nome': a['nome'], 'wiki': a['wiki'], 'chave': a['chave'], 'emblema': a['emblema'],
                       'sexto': SEXTO.get(a['nome'], SEXTO_PADRAO)[0]} for a in animes.values()]
    sem = sorted(a for a in animes if a not in SEXTO)
    print('animes com o 6º atributo padrão (Aura):', ', '.join(sem))
    novo['cartas'] = saida
    novo['pacotes'] = PACOTES
    SAIDA.write_text(json.dumps(novo, ensure_ascii=False, indent=1) + '\n', encoding='utf-8')
    base = sum(1 for k in saida if k['id'] == k['personagem'])
    print(f'{len(saida)} cartas ({base} personagens + {len(saida) - base} versões) de {len(animes)} animes')
    falta = (DIVINA | MITICA) - {k['id'] for k in saida}
    if falta:
        sys.exit('ids de Mítica/Divina não existem: ' + ', '.join(sorted(falta)))
    for r in RARIDADES:
        print(' ', r, sum(1 for k in saida if k['raridade'] == r))


if __name__ == '__main__':
    main()
