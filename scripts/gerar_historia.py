#!/usr/bin/env python3
"""Junta o enredo do Modo História (data/fonte/historia.txt) ao data/historia.json.

Formato do historia.txt (linhas começando com ; são comentários):

    # Naruto Clássico                      <- anime (o mesmo nome do campo "titulo" das cartas)
    final: texto                            <- epílogo mostrado ao vencer o chefe
    == Título do capítulo | narração        <- capítulo (arco real do anime); começa no próximo duelo
    id-da-carta | fala antes | fala depois  <- um duelo: o rival, o que ele diz antes e o que diz quando perde
    + bloqueio velocidade | Nome            <- peculiaridade do duelo de cima (regra da partida)
    + deck elementos=agua minimo=8          <- peculiaridade do duelo de cima (regra do deck)
    chefe: orochimaru                       <- 12º combate; "-" = o chefe de sempre (versão mais forte da carta Mestre)
    chefe_fala: texto | texto               <- opcional: fala antes do chefe | fala quando o chefe perde
    + forte 10 | Nome                       <- peculiaridades depois do "chefe:" valem para o chefe

Regras da partida: bonus/bloqueio/invertido <atributo> [valor], forte/elemento/casa <valor>, energia, sem_capita,
sem_golpe, sem_efeito <bonus|espiar|trocar|foco|escudo>. Regra do deck: animes=, classes=, elementos=, raridade_max=,
minimo=, proibidas= (listas separadas por vírgula; nomes com espaço usam _ no lugar do espaço).
Cada anime precisa de exatamente 11 duelos. Regras do anime, intro e derrota do chefe continuam iguais (só mudam se
houver chefe_fala). O painel (aba História) edita tudo por cima deste arquivo.
"""
import json, sys
from pathlib import Path

RAIZ = Path(__file__).resolve().parent.parent
FONTE = RAIZ / 'data/fonte/historia.txt'
SAIDA = RAIZ / 'data/historia.json'
CARTAS = RAIZ / 'data/cartas.json'
DUELOS = 11


ATRS = ['forca', 'velocidade', 'poder', 'inteligencia', 'resistencia', 'espirito']
COM_ATR = ('bonus', 'bloqueio', 'invertido')
COM_VALOR = ('forte', 'elemento', 'casa')
SEM_ARGS = ('energia', 'sem_capita', 'sem_golpe')
EFEITOS = ('bonus', 'espiar', 'trocar', 'foco', 'escudo')


def peculiaridade(txt, erros, onde):
    corpo, _, nome = txt.partition('|')
    p = corpo.split()
    tipo = p[0] if p else ''
    if tipo == 'deck':
        ent = {}
        for kv in p[1:]:
            k, _, v = kv.partition('=')
            if k in ('animes', 'classes', 'elementos', 'proibidas'):
                ent[k] = [x.replace('_', ' ') if k in ('animes', 'classes') else x for x in v.split(',') if x]
            elif k == 'raridade_max':
                ent[k] = v
            elif k == 'minimo':
                ent[k] = int(v)
            else:
                erros.append(f'{onde}: filtro de deck desconhecido "{k}"')
        return 'entrada', ent
    r = {'tipo': tipo, 'atributo': None, 'valor': 0, 'nome': nome.strip()}
    if tipo in COM_ATR:
        r['atributo'] = p[1] if len(p) > 1 else ''
        r['valor'] = num(p[2]) if len(p) > 2 else 0
        if r['atributo'] not in ATRS:
            erros.append(f'{onde}: atributo "{r["atributo"]}" não existe')
    elif tipo in COM_VALOR:
        r['valor'] = num(p[1]) if len(p) > 1 else 1.5
    elif tipo == 'sem_efeito':
        r['efeito'] = p[1] if len(p) > 1 else ''
        if r['efeito'] not in EFEITOS:
            erros.append(f'{onde}: tipo de golpe "{r["efeito"]}" não existe')
    elif tipo not in SEM_ARGS:
        erros.append(f'{onde}: peculiaridade "{tipo}" não existe')
    if not r['nome']:
        erros.append(f'{onde}: peculiaridade sem nome')
    return 'regra', r


def num(t):
    """Valor em % (aceita quebrado, como 2.4). Regra do Tiago (18/12): nenhum bônus passa de 3%."""
    v = min(3.0, round(float(t.replace(',', '.')), 1))
    return int(v) if v == int(v) else v


def ler():
    animes, atual, erros = {}, None, []
    for n, linha in enumerate(FONTE.read_text(encoding='utf-8').splitlines(), 1):
        linha = linha.strip()
        if not linha or linha.startswith(';'):
            continue
        if linha.startswith('# '):
            atual = {'capitulos': [], 'fases': {}, 'n': 0, 'alvo': None}
            animes[linha[2:].strip()] = atual
            continue
        if atual is None:
            erros.append(f'linha {n}: texto antes do primeiro "# anime"')
            continue
        if linha.startswith('== '):
            tit, _, narr = linha[3:].partition('|')
            atual['capitulos'].append({'titulo': tit.strip(), 'narracao': narr.strip(), 'de': atual['n'] + 1})
        elif linha.startswith('chefe:'):
            v = linha[6:].strip()
            if v and v != '-':
                atual['chefe'] = v
            atual['alvo'] = DUELOS + 1
        elif linha.startswith('chefe_fala:'):
            a, _, d = linha[11:].partition('|')
            atual['intro'], atual['derrota'] = a.strip(), d.strip()
        elif linha.startswith('final:'):
            atual['final'] = linha[6:].strip()
        elif linha.startswith('+'):
            if not atual['alvo']:
                erros.append(f'linha {n}: peculiaridade antes de qualquer duelo')
                continue
            tipo, x = peculiaridade(linha[1:].strip(), erros, f'linha {n}')
            f = atual['fases'].setdefault(str(atual['alvo']), {})
            if tipo == 'entrada':
                f['entrada'] = x
            else:
                f.setdefault('regras', []).append(x)
        else:
            p = [x.strip() for x in linha.split('|')]
            if len(p) != 3 or not atual['capitulos']:
                erros.append(f'linha {n}: duelo precisa de "id | antes | depois" dentro de um capítulo')
                continue
            atual['n'] += 1
            atual['alvo'] = atual['n']
            atual['fases'].setdefault(str(atual['n']), {}).update({'lider': p[0], 'antes': p[1], 'depois': p[2]})
    return animes, erros


def main():
    cartas = json.loads(CARTAS.read_text(encoding='utf-8'))
    cartas = cartas['cartas'] if isinstance(cartas, dict) else cartas
    titulo = {c['id']: c['titulo'] for c in cartas}
    hist = json.loads(SAIDA.read_text(encoding='utf-8'))
    animes, erros = ler()
    for nome, a in animes.items():
        if nome not in hist:
            erros.append(f'{nome}: anime não existe no historia.json')
            continue
        if a['n'] != DUELOS:
            erros.append(f'{nome}: {a["n"]} duelos (precisa de {DUELOS})')
        ids = [f['lider'] for f in a['fases'].values() if 'lider' in f] + ([a['chefe']] if a.get('chefe') else [])
        ids += [i for f in a['fases'].values() for i in f.get('entrada', {}).get('proibidas', [])]
        for i in ids:
            if i not in titulo:
                erros.append(f'{nome}: carta "{i}" não existe')
        for c in a['capitulos']:
            if c['de'] > DUELOS:
                erros.append(f'{nome}: capítulo "{c["titulo"]}" sem duelos')
    if erros:
        print('\n'.join(erros))
        sys.exit(1)
    for nome, x in hist.items():  # anime que saiu do enredo volta ao caminho sorteado
        for k in ('capitulos', 'fases', 'chefe', 'final'):
            x.pop(k, None)
    for nome, a in animes.items():
        h = hist[nome]
        h['capitulos'] = a['capitulos']
        h['fases'] = a['fases']
        for k in ('chefe', 'final', 'intro', 'derrota'):
            if a.get(k):
                h[k] = a[k]
    SAIDA.write_text(json.dumps(hist, ensure_ascii=False, indent=1) + '\n', encoding='utf-8')
    print(f'{len(animes)} de {len(hist)} animes com enredo')


if __name__ == '__main__':
    main()
