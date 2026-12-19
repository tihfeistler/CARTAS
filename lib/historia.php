<?php
// Modo história (PvE): cada anime tem 12 combates em ordem: 11 duelos contra personagens dele (sorteados para cada
// jogador quando o anime tem mais cartas), do mais fraco ao mais forte, e o chefe (a carta Mestre, na versão mais forte que
// existir). Cada anime tem 2 regras próprias (data/historia.json). A 1ª vitória em cada fase paga moedas; vencer o
// chefe dá a carta básica dele. Fases liberam em ordem.
// Enredo (data/fonte/historia.txt -> scripts/gerar_historia.py -> "capitulos" no historia.json): o anime vira capítulos
// na ordem dos arcos reais, com o rival certo em cada duelo e falas antes e depois; anime sem enredo usa rivais sorteados.
declare(strict_types=1);

require_once __DIR__ . '/cartas.php';
require_once __DIR__ . '/destaque.php';

/** Tipos de golpe (efeito) que uma peculiaridade "sem_efeito" pode proibir. */
const HIST_EFEITOS = ['bonus' => 'Bônus', 'espiar' => 'Espiar', 'trocar' => 'Trocar', 'foco' => 'Foco', 'escudo' => 'Escudo'];

function hist_cfg(): array
{
    return (config('historia') ?? []) + ['fases' => [], 'moedas_estrela' => 10, 'bau_anime' => 200];
}

/** Regras especiais (com o texto explicando) e falas do chefe de cada anime (data/historia.json). */
function hist_dados(?string $anime = null, bool $recarregar = false): array
{
    static $d = null;
    if ($d === null || $recarregar) {
        $d = json_decode((string)@file_get_contents(__DIR__ . '/../data/historia.json'), true) ?: [];
        // ajustes feitos no painel (aba História) por cima do data/historia.json
        try {
            foreach (db()->query('SELECT anime, dados FROM historia_ajustes')->fetchAll() as $a) {
                if (isset($d[$a['anime']])) {
                    $d[$a['anime']] = array_merge($d[$a['anime']], json_decode((string)$a['dados'], true) ?: []);
                }
            }
        } catch (PDOException $e) {
            // instalação antiga, sem a tabela: vale o arquivo
        }
        foreach ($d as $t => &$x) {
            $x['regras'] = array_map(fn($r) => $r + ['texto' => hist_regra_texto($r, $t)], $x['regras'] ?? (isset($x['regra']) ? [$x['regra']] : []));
        }
        unset($x);
    }
    if ($anime === null) {
        return $d;
    }
    if (isset($d[$anime])) {
        return $d[$anime];
    }
    require_once __DIR__ . '/animes.php'; // anime renomeado no painel (parte): usa os dados do nome original
    $x = $d[an_original($anime)] ?? ['regras' => [], 'intro' => '', 'derrota' => ''];
    $x['regras'] = array_map(fn($r) => ['texto' => hist_regra_texto($r, $anime)] + $r, $x['regras']);
    return $x;
}

/**
 * Enredo do anime: capítulos (arcos reais) e os 11 duelos (rival, fala antes, fala ao perder, capítulo) e o epílogo.
 * null = anime sem enredo (rivais sorteados). Carta do enredo que não existe mais deixa aquele duelo com o rival sorteado.
 * Formato no historia.json: "capitulos": [{titulo, narracao, de}], "fases": {"1": {lider, antes, depois, regras, entrada}, ...}.
 */
function hist_enredo(string $anime): ?array
{
    $d = hist_dados($anime);
    $total = count(hist_cfg()['fases']);
    $fases = (array)($d['fases'] ?? []);
    $caps = [];
    foreach (array_values((array)($d['capitulos'] ?? [])) as $c) {
        $caps[] = ['titulo' => (string)($c['titulo'] ?? ''), 'narracao' => (string)($c['narracao'] ?? ''), 'de' => max(1, min($total, (int)($c['de'] ?? 1)))];
    }
    usort($caps, fn($x, $y) => $x['de'] <=> $y['de']);
    $temLider = false;
    for ($i = 1; $i < $total; $i++) {
        $temLider = $temLider || !empty($fases[$i]['lider']);
    }
    if (!$caps && !$temLider) {
        return null;
    }
    if ($caps) {
        $caps[0]['de'] = 1; // o 1º capítulo sempre começa no duelo 1
    }
    $cat = catalogo();
    $duelos = [];
    for ($i = 1; $i <= $total; $i++) {
        $x = (array)($fases[$i] ?? []);
        $cap = null;
        foreach ($caps as $k => $c) {
            $cap = $c['de'] <= $i ? $k : $cap;
        }
        $duelos[] = ['lider' => !empty($x['lider']) && isset($cat[$x['lider']]) ? (string)$x['lider'] : null,
            'antes' => (string)($x['antes'] ?? ''), 'depois' => (string)($x['depois'] ?? ''), 'capitulo' => $cap];
    }
    $chefe = !empty($d['chefe']) && isset($cat[$d['chefe']]) ? (string)$d['chefe'] : null;
    return ['duelos' => $duelos, 'capitulos' => $caps, 'chefe' => $chefe, 'final' => (string)($d['final'] ?? '')];
}

/** Regra de entrada vazia (que deck vale numa fase): os filtros da regra de entrada dos chefes de evento + cartas proibidas. */
function hist_entrada_vazia(): array
{
    return ['animes' => [], 'classes' => [], 'raridade_max' => '', 'elementos' => [], 'minimo' => 0, 'proibidas' => []];
}

/**
 * Peculiaridades de uma fase (1 a 12), além das 2 regras do anime: regras da partida (mesmos tipos das regras do anime,
 * mais "sem_efeito" = um tipo de golpe proibido) e regra do deck (entrada: só tais elementos/animes/classes, raridade
 * máxima, cartas proibidas). Criadas, editadas e excluídas no painel (aba História).
 */
function hist_peculiaridades(string $anime, int $fase): array
{
    $x = (array)(hist_dados($anime)['fases'][$fase] ?? []);
    $regras = [];
    foreach ((array)($x['regras'] ?? []) as $r) {
        if (is_array($r) && !empty($r['tipo'])) {
            $r += ['atributo' => null, 'valor' => 0, 'nome' => ''];
            $regras[] = $r + ['texto' => hist_regra_texto($r, $anime), 'fase' => true];
        }
    }
    $ent = (array)($x['entrada'] ?? []) + hist_entrada_vazia();
    foreach (['animes', 'classes', 'elementos', 'proibidas'] as $k) {
        $ent[$k] = array_values(array_filter(array_map('strval', (array)$ent[$k])));
    }
    $ent['raridade_max'] = (string)$ent['raridade_max'];
    $ent['minimo'] = (int)$ent['minimo'];
    return ['regras' => $regras, 'entrada' => $ent, 'entrada_texto' => hist_entrada_texto($ent)];
}

function hist_entrada_texto(array $ent): string
{
    require_once __DIR__ . '/crossover.php';
    $t = cx_entrada_texto($ent);
    if ($ent['proibidas']) {
        $cat = catalogo();
        $nomes = array_map(fn($id) => isset($cat[$id]) ? $cat[$id]['nome'] . ($cat[$id]['versao'] ? ' (' . $cat[$id]['versao'] . ')' : '') : $id, $ent['proibidas']);
        $t = trim($t . ' Cartas proibidas: ' . implode(', ', $nomes) . '.');
    }
    return $t;
}

/** Erro se o deck não vale para a fase (null = pode jogar). */
function hist_entrada_erro(array $deck, array $ent): ?string
{
    require_once __DIR__ . '/crossover.php';
    $cat = catalogo();
    $proib = array_values(array_intersect($ent['proibidas'], $deck));
    if ($proib) {
        return 'Carta proibida nesta fase: ' . implode(', ', array_map(fn($id) => $cat[$id]['nome'] ?? $id, $proib)) . '. Tire do deck ou use outro deck.';
    }
    return cx_entrada_erro($deck, $ent);
}

/** Nome do atributo no anime (o 6º muda de nome: Ki, Chakra, Haki...). */
function hist_nome_atributo(string $id, string $anime): string
{
    if ($id === 'espirito') {
        foreach (catalogo() as $c) {
            if ($c['titulo'] === $anime && !empty($c['visual']['sexto'])) {
                return $c['visual']['sexto'];
            }
        }
    }
    foreach (atributos() as $a) {
        if ($a['id'] === $id) {
            return $a['nome'];
        }
    }
    return $id;
}

function hist_regra_texto(array $r, string $anime): string
{
    $a = $r['atributo'] ? hist_nome_atributo($r['atributo'], $anime) : '';
    $v = regras_pct_txt(regras_pct($r['valor'] ?? 0));
    return match ($r['tipo']) {
        'bonus' => "O inimigo tem +$v% em $a.",
        'bloqueio' => "$a não pode ser escolhido (para os dois lados).",
        'energia' => 'O inimigo começa com a energia cheia (golpe pronto).',
        'invertido' => "Em $a, vence o MENOR valor.",
        'casa' => 'Suas cartas de ' . (($r['anime'] ?? '') ?: $anime) . " ganham +$v%.",
        'forte' => "O chefe tem +$v% em todos os atributos.",
        'elemento' => "A vantagem de elemento vale +$v% (o normal é +" . regras_pct_txt(regras_dados()['bonus_elemento'] ?? 1.5) . '%).',
        'sem_capita' => 'A carta Mestre não tem poder: vale só pelos atributos (dos dois lados).',
        'sem_golpe' => 'Ninguém pode usar golpes.',
        'sem_efeito' => 'Golpes de ' . (HIST_EFEITOS[$r['efeito'] ?? ''] ?? '?') . ' não podem ser usados (para os dois lados).',
        default => '',
    };
}

/** Fala do líder de uma fase antes da partida (o chefe tem fala própria; os outros, frases por fase). */
function hist_fala(string $anime, int $fase, bool $chefe, string $lider): string
{
    if ($chefe) {
        return hist_dados($anime)['intro'] ?: 'Então você chegou até aqui. Vamos ver do que é capaz.';
    }
    $e = hist_enredo($anime)['duelos'][$fase - 1] ?? null;
    if ($e && $e['antes'] !== '' && $e['lider'] === $lider) {
        return $e['antes'];
    }
    $f = [1 => 'Quer passar? Primeiro mostre que sabe jogar.', 2 => 'Não vou pegar leve só porque você é novo por aqui.',
        3 => 'Já ouvi falar de você. Vamos ver se é verdade.', 4 => 'Daqui para a frente o caminho fica mais difícil.',
        5 => 'Conheço cada truque deste lugar. Você não.', 6 => 'Metade do caminho... e a metade mais fácil já passou.',
        7 => 'Meus amigos caíram, mas comigo vai ser diferente.', 8 => 'Escolha bem seus atributos. Aqui as regras são nossas.',
        9 => 'Você está chegando perto demais do chefe.', 10 => 'Sou um dos mais fortes deste mundo. Prepare-se.',
        11 => 'O chefe está logo ali. Para chegar nele, você precisa passar por mim.'];
    return $f[$fase] ?? 'Prepare-se!';
}

/** Estrelas da vitória: 1 = venceu; 2 = venceu 60%+ das rodadas decididas; 3 = venceu 75%+. */
function hist_estrelas(array $estado, int $lado = 1): int
{
    $eu = (int)($estado['stats'][(string)$lado]['rodadas'] ?? 0);
    $ele = (int)($estado['stats'][(string)(3 - $lado)]['rodadas'] ?? 0);
    $pct = $eu + $ele ? $eu / ($eu + $ele) : 0;
    return $pct >= 0.75 ? 3 : ($pct >= 0.6 ? 2 : 1);
}

/**
 * Cartas de cada anime (sem a carta Mestre), da mais fraca para a mais forte; a carta Mestre (carta básica do chefe) e o chefe
 * (a versão mais forte do mesmo personagem da carta Mestre, ou ela mesma).
 */
function hist_animes(bool $recarregar = false): array
{
    static $r = null;
    if ($r !== null && !$recarregar) {
        return $r;
    }
    $r = [];
    $cat = catalogo();
    foreach (catalogo_sorteio() as $c) { // exclusivas de evento não entram no caminho da História
        $t = $c['titulo'];
        $r[$t] ??= ['anime' => $t, 'emblema' => $c['visual']['emblema'] ?? '', 'cartas' => [], 'capita' => null, 'chefe' => null, 'premio' => null];
        if ($c['mestra']) {
            $r[$t]['capita'] = $c['id'];
        } else {
            $r[$t]['cartas'][] = $c;
        }
    }
    foreach ($r as &$a) {
        usort($a['cartas'], fn($x, $y) => poder_carta($x) <=> poder_carta($y));
        $a['chefe'] = $a['capita'];
        $pers = null;
        if ($a['capita']) {
            $pers = $cat[$a['capita']]['personagem'] ?? $a['capita'];
            $melhor = poder_carta($cat[$a['capita']]) - 2; // sem o bônus de Mestre do poder_carta
            foreach ($a['cartas'] as $c) { // a versão do chefe mais forte que a carta Mestre, se existir
                if (($c['personagem'] ?? '') === $pers && poder_carta($c) > $melhor) {
                    $a['chefe'] = $c['id'];
                    $melhor = poder_carta($c);
                }
            }
        }
        // carta básica do chefe: a carta do personagem sem versão (o id dela é o do personagem)
        $a['premio'] = $a['capita'] && isset($cat[$pers]) && $cat[$pers]['titulo'] === $a['anime'] ? $pers : $a['capita'];
        $a['cartas'] = array_map(fn($c) => $c['id'], $a['cartas']);
        $a['chefe'] ??= $a['cartas'][count($a['cartas']) - 1] ?? null;
        $a['chefe_padrao'] = $a['chefe'];
        $ch = hist_dados($a['anime'])['chefe'] ?? null; // o enredo pode pôr outro chefe (o vilão do último arco)
        if ($ch && isset($cat[$ch])) {
            $a['chefe'] = $ch;
        }
    }
    unset($a);
    // parte nova ainda incompleta (sem Mestre ou sem cartas para um deck) fica fora da História até completar
    $r = array_filter($r, fn($a) => $a['capita'] && count($a['cartas']) + 1 >= (int)config('tamanho_deck'));
    ksort($r, SORT_NATURAL | SORT_FLAG_CASE);
    return $r;
}

/** Os 11 rivais dos duelos de um jogador: sorteados (sempre os mesmos para ele) e em ordem de força. */
function hist_rivais(string $anime, int $uid): array
{
    $a = hist_animes()[$anime];
    $pool = array_values(array_filter($a['cartas'], fn($id) => $id !== $a['chefe']));
    $total = count(hist_cfg()['fases']) - 1;
    if (count($pool) > $total) {
        $ordem = array_flip($pool); // posição = força
        $cat = catalogo();
        usort($pool, fn($x, $y) => crc32("$uid|$anime|$x") <=> crc32("$uid|$anime|$y"));
        // primeiro um de cada personagem (sorteado), depois as outras versões, se ainda faltar gente
        $vistos = [];
        $um = $outras = [];
        foreach ($pool as $id) {
            $pers = $cat[$id]['personagem'] ?? $id;
            if (isset($vistos[$pers])) {
                $outras[] = $id;
            } else {
                $vistos[$pers] = true;
                $um[] = $id;
            }
        }
        $pool = array_slice(array_merge($um, $outras), 0, $total);
        usort($pool, fn($x, $y) => $ordem[$x] <=> $ordem[$y]);
    }
    while ($pool && count($pool) < $total) { // anime com poucas cartas: os mais fortes repetem no fim
        $pool[] = $pool[count($pool) - 1];
    }
    foreach (hist_enredo($anime)['duelos'] ?? [] as $i => $e) { // enredo: o rival certo de cada duelo, na ordem da história
        if ($i < $total && $e['lider']) {
            $pool[$i] = $e['lider'];
        }
    }
    return $pool;
}

/** As fases de um anime para um jogador: quem é o líder de cada uma, nível e prêmio. */
function hist_fases(string $anime, int $uid = 0): array
{
    $a = hist_animes()[$anime] ?? null;
    if (!$a) {
        falhar('Anime não encontrado.');
    }
    $fases = hist_cfg()['fases'];
    $total = count($fases);
    $rivais = hist_rivais($anime, $uid);
    $en = hist_enredo($anime);
    $r = [];
    foreach ($fases as $i => $f) {
        $chefe = $i === $total - 1;
        $e = $chefe ? null : ($en['duelos'][$i] ?? null);
        $r[] = ['fase' => $i + 1, 'nome' => $f['nome'], 'nivel' => $f['nivel'], 'moedas' => (int)$f['moedas'],
            'chefe' => $chefe, 'lider' => $chefe ? $a['chefe'] : ($rivais[$i] ?? null),
            'capitulo' => $en && $en['capitulos'] ? ($chefe ? count($en['capitulos']) - 1 : $e['capitulo']) : null,
            'depois' => $chefe ? (string)(hist_dados($anime)['derrota'] ?? '') : ($e && $e['lider'] === ($rivais[$i] ?? null) ? $e['depois'] : '')]
            + hist_peculiaridades($anime, $i + 1);
    }
    return $r;
}

/** Fases vencidas de cada anime: anime => maior fase vencida. */
function hist_progresso(int $uid): array
{
    $st = db()->prepare('SELECT anime, MAX(fase) f FROM historia_progresso WHERE usuario_id = ? GROUP BY anime');
    $st->execute([$uid]);
    $r = [];
    foreach ($st as $l) {
        $r[$l['anime']] = (int)$l['f'];
    }
    return $r;
}

/** Estrelas de cada fase: anime => [fase => estrelas]. */
function hist_estrelas_jogador(int $uid): array
{
    $st = db()->prepare('SELECT anime, fase, estrelas FROM historia_progresso WHERE usuario_id = ?');
    $st->execute([$uid]);
    $r = [];
    foreach ($st as $l) {
        $r[$l['anime']][(int)$l['fase']] = (int)$l['estrelas'];
    }
    return $r;
}

/** Tela do modo história: todos os animes com as fases e o progresso. */
function hist_tela(int $uid): array
{
    $prog = hist_progresso($uid);
    $est = hist_estrelas_jogador($uid);
    $col = colecao($uid);
    $lista = [];
    $nFases = count(hist_cfg()['fases']);
    require_once __DIR__ . '/decks.php';
    $decks = array_values(array_filter(dk_lista($uid), fn($d) => $d['valido']));
    foreach (hist_animes() as $t => $a) {
        $feitas = min($nFases, $prog[$t] ?? 0);
        $fases = hist_fases($t, $uid);
        foreach ($fases as &$f) {
            if ($f['entrada_texto'] !== '') { // fase com regra de deck: quais decks do jogador valem
                $f['decks_erro'] = [];
                foreach ($decks as $d) {
                    $f['decks_erro'][$d['slot']] = hist_entrada_erro($d['cartas'], $f['entrada']);
                }
            }
            unset($f['entrada']);
            $f['vencida'] = $f['fase'] <= $feitas;
            $f['liberada'] = $f['fase'] <= $feitas + 1;
            $f['estrelas'] = $est[$t][$f['fase']] ?? 0;
            $f['fala'] = hist_fala($t, $f['fase'], $f['chefe'], (string)$f['lider']);
        }
        unset($f);
        $dd = hist_dados($t);
        $lista[] = ['anime' => $t, 'emblema' => $a['emblema'], 'vencidas' => $feitas, 'total' => count($fases), 'fases' => $fases,
            'cartas' => count($a['cartas']) + ($a['capita'] ? 1 : 0), 'premio' => $a['premio'], 'premio_tem' => !empty($col[$a['premio']]),
            'estrelas' => array_sum(array_intersect_key($est[$t] ?? [], array_flip(range(1, $nFases)))), 'estrelas_max' => 3 * count($fases),
            'regras' => $dd['regras'], 'capitulos' => ($en = hist_enredo($t)) ? $en['capitulos'] : [], 'final' => $en['final'] ?? ''];
    }
    $concl = count(array_filter($lista, fn($x) => $x['vencidas'] >= $x['total']));
    $c = hist_cfg();
    return ['animes' => $lista, 'concluidos' => $concl, 'destaque' => dq_atual()['anime'],
        'decks' => array_map(fn($d) => ['slot' => $d['slot'], 'nome' => $d['nome'], 'forca' => $d['forca'], 'ativo' => $d['ativo']], $decks),
        'moedas_estrela' => (int)$c['moedas_estrela'], 'bau_anime' => (int)$c['bau_anime'],
        'estrelas' => array_sum(array_column($lista, 'estrelas')), 'estrelas_max' => array_sum(array_column($lista, 'estrelas_max'))];
}

/** Deck do inimigo: o líder da fase, cartas do anime até a força dele e o resto completado por nível. */
function hist_deck(string $anime, int $fase, int $uid = 0): array
{
    $a = hist_animes()[$anime];
    $f = hist_fases($anime, $uid)[$fase - 1];
    $tam = (int)config('tamanho_deck');
    $deck = $f['lider'] ? [$f['lider']] : [];
    if ($f['chefe']) {
        if ($a['capita'] && !in_array($a['capita'], $deck, true)) {
            $deck[] = $a['capita'];
        }
        $doAnime = array_reverse($a['cartas']); // chefe: as mais fortes do anime
    } else {
        // até a força do líder, e no mínimo proporcional à fase (no enredo um rival fraco pode vir tarde na história)
        $pos = array_search($f['lider'], $a['cartas'], true);
        $prop = (int)round(($fase - 1) / max(1, count(hist_cfg()['fases']) - 2) * (count($a['cartas']) - 1));
        $doAnime = array_reverse(array_slice($a['cartas'], 0, max($pos === false ? 0 : $pos, $prop) + 1));
    }
    foreach ($doAnime as $id) {
        if (count($deck) >= min($tam, 8)) { // até 8 do anime; o resto vem de outros animes
            break;
        }
        if (!in_array($id, $deck, true)) {
            $deck[] = $id;
        }
    }
    // completa com cartas de outros animes na faixa de força do nível (como no modo contra o computador)
    $todas = array_values(array_filter(catalogo_sorteio(), fn($c) => !$c['mestra'] && $c['titulo'] !== $anime));
    usort($todas, fn($x, $y) => poder_carta($x) <=> poder_carta($y));
    $n = count($todas);
    $faixa = match ($f['nivel']) {
        'facil' => array_slice($todas, 0, intdiv($n, 2)),
        'dificil' => array_slice($todas, -intdiv($n, 2)),
        default => array_slice($todas, intdiv($n, 4), intdiv($n, 2)),
    };
    shuffle($faixa);
    foreach ($faixa as $c) {
        if (count($deck) >= $tam) {
            break;
        }
        $deck[] = $c['id'];
    }
    shuffle($deck);
    return $deck;
}

/** Confere se a fase está liberada e devolve os dados para criar a partida. */
function hist_preparar(int $uid, string $anime, int $fase, array $deckJogador = []): array
{
    $fases = hist_fases($anime, $uid);
    if ($fase < 1 || $fase > count($fases)) {
        falhar('Fase inválida.');
    }
    $feitas = hist_progresso($uid)[$anime] ?? 0;
    if ($fase > $feitas + 1) {
        falhar('Vença a fase anterior primeiro.');
    }
    $f = $fases[$fase - 1];
    if ($deckJogador && ($erro = hist_entrada_erro($deckJogador, $f['entrada']))) {
        falhar("Regra de deck desta fase: $erro");
    }
    $lider = catalogo()[$f['lider']]['nome'] ?? '?';
    $dd = hist_dados($anime);
    $dd['regras'] = array_merge($dd['regras'], $f['regras']); // as 2 regras do anime + as peculiaridades da fase
    $r = ['deck' => hist_deck($anime, $fase, $uid), 'nivel' => $f['nivel'],
        'historia' => ['anime' => $anime, 'fase' => $fase, 'total' => count($fases), 'chefe' => $f['chefe'], 'lider' => $f['lider'],
            'nome' => ($f['chefe'] ? '👑 Chefe: ' : $f['nome'] . ': ') . $lider, 'regras' => $dd['regras'],
            'fala' => hist_fala($anime, $fase, $f['chefe'], (string)$f['lider']), 'fala_derrota' => $f['depois'] ?? ($f['chefe'] ? $dd['derrota'] : '')]];
    if (($en = hist_enredo($anime)) && $f['capitulo'] !== null) {
        $r['historia']['capitulo'] = $en['capitulos'][$f['capitulo']]['titulo'] ?? '';
        if ($f['chefe']) {
            $r['historia']['final'] = $en['final'];
        }
    }
    foreach ($dd['regras'] as $rg) {
        if ($rg['tipo'] === 'energia') { // regra do anime: o inimigo começa com a energia cheia
            $en = regras_dados()['energia'] ?? [];
            $r['energia'] = ['1' => (int)($en['inicial'] ?? 1), '2' => (int)($en['maximo'] ?? 5)];
        }
    }
    return $r;
}

/**
 * Vitória numa fase. 1ª vez: moedas da fase (e, no chefe, uma carta do anime). Estrelas (1 a 3) guardam o melhor
 * resultado; cada estrela nova além da 1ª paga 'moedas_estrela', e fechar todas as estrelas do anime abre o baú do anime.
 */
function hist_vitoria(int $uid, array $h, int $estrelas = 1): array
{
    $estrelas = max(1, min(3, $estrelas));
    $anime = $h['anime'];
    $fase = (int)$h['fase'];
    $st = db()->prepare('SELECT estrelas FROM historia_progresso WHERE usuario_id = ? AND anime = ? AND fase = ? FOR UPDATE');
    $st->execute([$uid, $anime, $fase]);
    $antes = $st->fetchColumn();
    $primeira = $antes === false;
    $antes = $primeira ? 0 : (int)$antes;
    $totalAntes = array_sum(hist_estrelas_jogador($uid)[$anime] ?? []);
    if ($primeira) {
        db()->prepare('INSERT INTO historia_progresso (usuario_id, anime, fase, estrelas) VALUES (?, ?, ?, ?)')->execute([$uid, $anime, $fase, $estrelas]);
    } elseif ($estrelas > $antes) {
        db()->prepare('UPDATE historia_progresso SET estrelas = ? WHERE usuario_id = ? AND anime = ? AND fase = ?')->execute([$estrelas, $uid, $anime, $fase]);
    }
    $c = hist_cfg();
    $novas = max(0, $estrelas - $antes);
    $pagas = max(0, $estrelas - max(1, $antes)); // a 1ª estrela já vem com o prêmio da fase
    $moedasEst = $pagas * (int)$c['moedas_estrela'];
    $max = 3 * count($c['fases']);
    $bau = $totalAntes < $max && $totalAntes + $novas >= $max ? (int)$c['bau_anime'] : 0;
    $f = hist_fases($anime, $uid)[$fase - 1];
    $carta = null;
    $avatar = null;
    if ($primeira && $f['chefe']) { // venceu o caminho todo: a carta básica do chefe (a carta Mestre do anime)
        $carta = hist_animes()[$anime]['premio'] ?? $f['lider'];
        if ($carta) {
            dar_carta($uid, $carta);
        }
        require_once __DIR__ . '/visual.php'; // e o avatar temático do anime
        if (($idAv = visual_avatar_do_anime($anime)) && visual_dar($uid, 'avatar', $idAv)) {
            $avatar = ['tipo' => 'item'] + visual_itens('avatar')[$idAv];
        }
    }
    if ($moedasEst + $bau > 0) {
        db()->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$moedasEst + $bau, $uid]);
    }
    return ['primeira' => $primeira, 'moedas' => $primeira ? $f['moedas'] : 0, 'carta' => $carta, 'avatar' => $avatar, 'estrelas' => $estrelas,
        'melhor' => max($antes, $estrelas), 'estrelas_novas' => $novas, 'moedas_estrelas' => $moedasEst, 'bau_anime' => $bau];
}
