<?php
// Estatísticas de balanceamento para o painel do administrador.
// No fim de cada partida grava 1 linha em stat_partidas (decks, vencedor) e 1 por rodada em stat_rodadas
// (carta x carta, atributo escolhido, quem venceu, golpes usados). O relatório junta tudo por carta, anime,
// atributo, raridade, Mestre, deck e golpe, com filtro de modo e período.
declare(strict_types=1);

const STAT_MODOS = ['ranqueado' => 'Ranqueado', 'casual' => 'Casual', 'batalha' => 'Batalha', 'historia' => 'História', 'chefe' => 'Chefe de evento',
    'sala' => 'Sala', 'treino' => 'Treino', 'tutorial' => 'Tutorial'];

function stat_modo(array $p): string
{
    $e = $p['estado'];
    if (!empty($e['tutorial'])) {
        return 'tutorial';
    }
    if (!empty($e['treino'])) {
        return 'treino';
    }
    if (!empty($e['historia']['crossover'])) {
        return 'chefe';
    }
    if (isset($e['historia'])) {
        return 'historia';
    }
    return match ($p['modo']) {
        'ia' => 'batalha',
        'online' => !empty($e['casual']) ? 'casual' : 'ranqueado',
        default => 'sala',
    };
}

/** Grava a partida que acabou (uma vez só: a chave é o id da partida). */
function stat_registrar(array $p): void
{
    $e = $p['estado'];
    $fim = $e['fim'] ?? null;
    if (!$fim || empty($e['decks'])) {
        return;
    }
    $modo = stat_modo($p);
    $h2 = $p['j2'] !== null && empty($e['bot']) ? 1 : 0;
    $agora = date('Y-m-d H:i:s');
    $ins = db()->prepare('INSERT IGNORE INTO stat_partidas (partida_id, criado, modo, nivel, vencedor, motivo, rodadas, humano1, humano2, deck1, deck2)
        VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?)');
    $ins->execute([$p['id'], $agora, $modo, $p['nivel_ia'] ?? null, (int)$fim['vencedor'], $fim['motivo'] ?? null, count($e['log'] ?? []),
        $h2, json_encode(array_values($e['decks']['1'] ?? [])), json_encode(array_values($e['decks']['2'] ?? []))]);
    if ($ins->rowCount() === 0 || empty($e['log'])) {
        return;
    }
    $r = db()->prepare('INSERT INTO stat_rodadas (partida_id, criado, modo, carta1, carta2, atributo, escolheu, vencedor, humano1, humano2, golpes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)');
    foreach ($e['log'] as $l) {
        $r->execute([$p['id'], $agora, $modo, $l['c'][0], $l['c'][1], $l['a'], (int)$l['e'], (int)$l['v'], $h2, $l['g'] ? json_encode($l['g']) : null]);
    }
}

/** Partidas que acabaram antes das estatísticas existirem: entram só com decks e resultado (sem rodadas). */
function stat_importar_antigas(): int
{
    $n = 0;
    $q = db()->query("SELECT p.* FROM partidas p LEFT JOIN stat_partidas s ON s.partida_id = p.id
        WHERE p.status = 'fim' AND s.partida_id IS NULL LIMIT 5000");
    $ins = db()->prepare('INSERT IGNORE INTO stat_partidas (partida_id, criado, modo, nivel, vencedor, motivo, rodadas, humano1, humano2, deck1, deck2, completa)
        VALUES (?, ?, ?, ?, ?, ?, 0, 1, ?, ?, ?, 0)');
    foreach ($q->fetchAll() as $p) {
        $p['estado'] = json_decode((string)$p['estado'], true) ?: [];
        $e = $p['estado'];
        if (empty($e['fim']) || empty($e['decks'])) {
            continue;
        }
        $ins->execute([$p['id'], $p['atualizado_em'], stat_modo($p), $p['nivel_ia'], (int)$e['fim']['vencedor'], $e['fim']['motivo'] ?? null,
            $p['j2'] !== null && empty($e['bot']) ? 1 : 0, json_encode(array_values($e['decks']['1'])), json_encode(array_values($e['decks']['2']))]);
        $n += $ins->rowCount();
    }
    return $n;
}

/** WHERE do filtro de modo e período (vale para stat_partidas e stat_rodadas). */
function stat_filtro(string $modo, int $dias): array
{
    $where = [];
    $args = [];
    if ($dias > 0) {
        $where[] = 'criado >= ?';
        $args[] = date('Y-m-d H:i:s', time() - $dias * 86400);
    }
    if ($modo === 'valendo') {
        $where[] = "modo NOT IN ('treino','tutorial')";
    } elseif (isset(STAT_MODOS[$modo])) {
        $where[] = 'modo = ?';
        $args[] = $modo;
    }
    return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $args];
}

function stat_somar(array &$tab, string $k, int $ganhou, int $emp, bool $comGolpe): void
{
    $tab[$k] ??= ['jogadas' => 0, 'vitorias' => 0, 'empates' => 0, 'sem_golpe' => 0, 'vit_sem_golpe' => 0];
    $tab[$k]['jogadas']++;
    $tab[$k]['vitorias'] += $ganhou;
    $tab[$k]['empates'] += $emp;
    if (!$comGolpe) {
        $tab[$k]['sem_golpe']++;
        $tab[$k]['vit_sem_golpe'] += $ganhou;
    }
}

/**
 * Relatório. $modo: 'valendo' (tudo menos Treino e Tutorial), 'todos' ou um de STAT_MODOS.
 * $dias: 0 = desde o começo. $todos: conta também o lado do computador (senão só jogadores de verdade).
 */
function stat_relatorio(string $modo, int $dias, bool $todos = false): array
{
    $cat = catalogo();
    [$w, $args] = stat_filtro($modo, $dias);
    $conta = fn(int $humano) => $todos || $humano === 1;
    $taxa = fn(int $v, int $n) => $n ? round(100 * $v / $n, 1) : null;

    // ---- rodadas: carta, anime, raridade, atributo, golpe ----
    $cartas = $animes = $rars = $atrs = $golpes = $efeitos = [];
    $nRod = 0;
    $st = db()->prepare("SELECT carta1, carta2, atributo, escolheu, vencedor, humano1, humano2, golpes FROM stat_rodadas$w ORDER BY id DESC LIMIT 300000");
    $st->execute($args);
    while ($r = $st->fetch()) {
        $nRod++;
        $v = (int)$r['vencedor'];
        $gs = $r['golpes'] ? json_decode($r['golpes'], true) : [];
        $comGolpe = [1 => false, 2 => false];
        foreach ($gs as $g) {
            $comGolpe[(int)$g[0]] = true;
        }
        foreach ([1, 2] as $s) {
            if (!$conta($s === 1 ? 1 : (int)$r['humano2'])) {
                continue;
            }
            $cid = $r['carta' . $s];
            $c = $cat[$cid] ?? null;
            $ganhou = (int)($v === $s);
            $emp = (int)($v === 0);
            stat_somar($cartas, $cid, $ganhou, $emp, $comGolpe[$s]);
            stat_somar($animes, $c['titulo'] ?? '?', $ganhou, $emp, $comGolpe[$s]);
            stat_somar($rars, $c['raridade'] ?? '?', $ganhou, $emp, $comGolpe[$s]);
            if ((int)$r['escolheu'] === $s) {
                $a = $r['atributo'];
                $atrs[$a] ??= ['escolhas' => 0, 'vitorias' => 0, 'empates' => 0];
                $atrs[$a]['escolhas']++;
                $atrs[$a]['vitorias'] += $ganhou;
                $atrs[$a]['empates'] += $emp;
            }
        }
        foreach ($gs as [$lado, $gc, $nome]) {
            $lado = (int)$lado;
            if (!$conta($lado === 1 ? 1 : (int)$r['humano2'])) {
                continue;
            }
            $k = $gc . '|' . $nome;
            $golpes[$k] ??= ['carta' => $gc, 'nome' => $nome, 'efeito' => $cat[$gc]['habilidade']['efeito'] ?? '?',
                'valor' => $cat[$gc]['habilidade']['valor'] ?? null, 'usos' => 0, 'vitorias' => 0];
            $golpes[$k]['usos']++;
            $golpes[$k]['vitorias'] += (int)($v === $lado);
            $ef = $golpes[$k]['efeito'];
            $efeitos[$ef] ??= ['usos' => 0, 'vitorias' => 0];
            $efeitos[$ef]['usos']++;
            $efeitos[$ef]['vitorias'] += (int)($v === $lado);
        }
    }
    $semGolpeGeral = $taxa(array_sum(array_column($cartas, 'vit_sem_golpe')), array_sum(array_column($cartas, 'sem_golpe')));

    // ---- partidas: presença em decks, Mestres, decks e "anime principal" do deck ----
    $nPart = 0;
    $presenca = $capitas = $decks = $arquetipos = [];
    $st = db()->prepare("SELECT vencedor, humano1, humano2, deck1, deck2 FROM stat_partidas$w ORDER BY partida_id DESC LIMIT 100000");
    $st->execute($args);
    while ($p = $st->fetch()) {
        $nPart++;
        foreach ([1, 2] as $s) {
            if (!$conta((int)$p['humano' . $s])) {
                continue;
            }
            $deck = json_decode((string)$p['deck' . $s], true) ?: [];
            if (!$deck) {
                continue;
            }
            $ganhou = (int)((int)$p['vencedor'] === $s);
            foreach (array_unique($deck) as $cid) {
                $presenca[$cid] ??= ['partidas' => 0, 'vitorias' => 0];
                $presenca[$cid]['partidas']++;
                $presenca[$cid]['vitorias'] += $ganhou;
                if (!empty($cat[$cid]['mestra'])) {
                    $capitas[$cid] ??= ['carta' => $cid, 'partidas' => 0, 'vitorias' => 0];
                    $capitas[$cid]['partidas']++;
                    $capitas[$cid]['vitorias'] += $ganhou;
                }
            }
            $ord = $deck;
            sort($ord);
            $k = md5(implode(',', $ord));
            $decks[$k] ??= ['cartas' => $ord, 'partidas' => 0, 'vitorias' => 0];
            $decks[$k]['partidas']++;
            $decks[$k]['vitorias'] += $ganhou;
            $porAnime = array_count_values(array_map(fn($c) => $cat[$c]['titulo'] ?? '?', $deck));
            arsort($porAnime);
            $principal = array_key_first($porAnime);
            $arquetipos[$principal] ??= ['anime' => $principal, 'partidas' => 0, 'vitorias' => 0, 'cartas_do_anime' => 0];
            $arquetipos[$principal]['partidas']++;
            $arquetipos[$principal]['vitorias'] += $ganhou;
            $arquetipos[$principal]['cartas_do_anime'] += $porAnime[$principal];
        }
    }

    // ---- saída ----
    $listaCartas = [];
    foreach (array_unique(array_merge(array_keys($cartas), array_keys($presenca))) as $cid) {
        $r = $cartas[$cid] ?? ['jogadas' => 0, 'vitorias' => 0, 'empates' => 0, 'sem_golpe' => 0, 'vit_sem_golpe' => 0];
        $pr = $presenca[$cid] ?? ['partidas' => 0, 'vitorias' => 0];
        $listaCartas[] = ['id' => $cid, 'jogadas' => $r['jogadas'], 'vit_rodada' => $taxa($r['vitorias'], $r['jogadas']),
            'partidas' => $pr['partidas'], 'vit_partida' => $taxa($pr['vitorias'], $pr['partidas'])];
    }
    $lista = function (array $t, string $chave, string $n, string $vit = 'vitorias') use ($taxa) {
        $o = [];
        foreach ($t as $k => $x) {
            $o[] = [$chave => $k, 'n' => $x[$n], 'taxa' => $taxa($x[$vit], $x[$n])] + (isset($x['empates']) ? ['empates' => $taxa($x['empates'], $x[$n])] : []);
        }
        usort($o, fn($a, $b) => $b['n'] <=> $a['n']);
        return $o;
    };
    $porAnime = [];
    foreach ($animes as $a => $x) {
        $arq = $arquetipos[$a] ?? null;
        $porAnime[] = ['anime' => $a, 'jogadas' => $x['jogadas'], 'vit_rodada' => $taxa($x['vitorias'], $x['jogadas']),
            'decks' => $arq['partidas'] ?? 0, 'vit_deck' => $arq ? $taxa($arq['vitorias'], $arq['partidas']) : null,
            'media_cartas' => $arq ? round($arq['cartas_do_anime'] / $arq['partidas'], 1) : null];
    }
    foreach ($arquetipos as $a => $arq) {
        if (!isset($animes[$a])) {
            $porAnime[] = ['anime' => $a, 'jogadas' => 0, 'vit_rodada' => null, 'decks' => $arq['partidas'],
                'vit_deck' => $taxa($arq['vitorias'], $arq['partidas']), 'media_cartas' => round($arq['cartas_do_anime'] / $arq['partidas'], 1)];
        }
    }
    usort($porAnime, fn($a, $b) => ($b['jogadas'] + $b['decks']) <=> ($a['jogadas'] + $a['decks']));
    $listaGolpes = [];
    foreach ($golpes as $g) {
        $base = $cartas[$g['carta']] ?? null;
        $semG = $base && $base['sem_golpe'] >= 3 ? $taxa($base['vit_sem_golpe'], $base['sem_golpe']) : $semGolpeGeral;
        $tx = $taxa($g['vitorias'], $g['usos']);
        $listaGolpes[] = $g + ['taxa' => $tx, 'sem_golpe' => $semG, 'ganho' => $tx !== null && $semG !== null ? round($tx - $semG, 1) : null];
    }
    usort($listaGolpes, fn($a, $b) => $b['usos'] <=> $a['usos']);
    $listaEfeitos = [];
    foreach ($efeitos as $ef => $x) {
        $listaEfeitos[] = ['efeito' => $ef, 'usos' => $x['usos'], 'taxa' => $taxa($x['vitorias'], $x['usos'])];
    }
    usort($listaEfeitos, fn($a, $b) => $b['usos'] <=> $a['usos']);
    $listaCapitas = array_map(fn($x) => $x + ['taxa' => $taxa($x['vitorias'], $x['partidas'])], array_values($capitas));
    usort($listaCapitas, fn($a, $b) => $b['partidas'] <=> $a['partidas']);
    $listaDecks = array_map(function ($x) use ($taxa, $cat) {
        $an = array_count_values(array_map(fn($c) => $cat[$c]['titulo'] ?? '?', $x['cartas']));
        arsort($an);
        $cap = array_values(array_filter($x['cartas'], fn($c) => !empty($cat[$c]['mestra'])));
        return ['cartas' => $x['cartas'], 'partidas' => $x['partidas'], 'taxa' => $taxa($x['vitorias'], $x['partidas']),
            'animes' => array_slice($an, 0, 3, true), 'capita' => $cap[0] ?? null];
    }, array_values($decks));
    usort($listaDecks, fn($a, $b) => $b['partidas'] <=> $a['partidas']);

    $porModo = db()->prepare("SELECT modo, COUNT(*) n, SUM(completa = 0) antigas FROM stat_partidas$w GROUP BY modo");
    $porModo->execute($args);
    return [
        'filtro' => ['modo' => $modo, 'dias' => $dias, 'todos' => $todos],
        'totais' => ['partidas' => $nPart, 'rodadas' => $nRod, 'por_modo' => $porModo->fetchAll(),
            'vit_sem_golpe' => $semGolpeGeral],
        'cartas' => $listaCartas,
        'animes' => $porAnime,
        'raridades' => $lista($rars, 'raridade', 'jogadas'),
        'atributos' => $lista($atrs, 'atributo', 'escolhas'),
        'capitas' => $listaCapitas,
        'decks' => array_slice($listaDecks, 0, 200),
        'golpes' => array_slice($listaGolpes, 0, 400),
        'efeitos' => $listaEfeitos,
    ];
}

/**
 * Cruzamento: detalhe de uma carta ou de um anime ($tipo 'carta' ou 'anime').
 * Atributos (quando o lado dela escolheu e quando o rival escolheu), com e sem golpe, rivais (cartas, raridades e animes),
 * e o que mais aparece junto no deck. Para anime: também as cartas dele, da melhor para a pior.
 */
function stat_detalhe(string $tipo, string $id, string $modo, int $dias, bool $todos = false): array
{
    $cat = catalogo();
    $alvo = $tipo === 'anime'
        ? fn(string $cid) => ($cat[$cid]['titulo'] ?? '') === $id
        : fn(string $cid) => $cid === $id;
    if ($tipo === 'carta' && !isset($cat[$id])) {
        falhar('Carta não encontrada.');
    }
    [$w, $args] = stat_filtro($modo, $dias);
    $taxa = fn(int $v, int $n) => $n ? round(100 * $v / $n, 1) : null;
    $somar = function (array &$t, string $k, int $ganhou, int $emp): void {
        $t[$k] ??= ['n' => 0, 'v' => 0, 'e' => 0];
        $t[$k]['n']++;
        $t[$k]['v'] += $ganhou;
        $t[$k]['e'] += $emp;
    };
    $geral = $ataque = $defesa = $golpe = $rivais = $rivRar = $rivAnime = $minhas = [];
    $st = db()->prepare("SELECT carta1, carta2, atributo, escolheu, vencedor, humano2, golpes FROM stat_rodadas$w ORDER BY id DESC LIMIT 300000");
    $st->execute($args);
    while ($r = $st->fetch()) {
        foreach ([1, 2] as $s) {
            $cid = $r['carta' . $s];
            if (!$alvo($cid) || (!$todos && $s === 2 && !(int)$r['humano2'])) {
                continue;
            }
            $o = 3 - $s;
            $rival = $r['carta' . $o];
            $v = (int)$r['vencedor'];
            $ganhou = (int)($v === $s);
            $emp = (int)($v === 0);
            $usou = false;
            foreach ($r['golpes'] ? json_decode($r['golpes'], true) : [] as $g) {
                $usou = $usou || (int)$g[0] === $s;
            }
            $somar($geral, 'total', $ganhou, $emp);
            if ((int)$r['escolheu'] === $s) {
                $somar($ataque, $r['atributo'], $ganhou, $emp);
            } else {
                $somar($defesa, $r['atributo'], $ganhou, $emp);
            }
            $somar($golpe, $usou ? 'com' : 'sem', $ganhou, $emp);
            $somar($rivais, $rival, $ganhou, $emp);
            $somar($rivRar, $cat[$rival]['raridade'] ?? '?', $ganhou, $emp);
            $somar($rivAnime, $cat[$rival]['titulo'] ?? '?', $ganhou, $emp);
            if ($tipo === 'anime') {
                $somar($minhas, $cid, $ganhou, $emp);
            }
        }
    }
    // deck: o que aparece junto
    $partidas = $vit = 0;
    $juntoC = $juntoA = [];
    $st = db()->prepare("SELECT vencedor, humano2, deck1, deck2 FROM stat_partidas$w ORDER BY partida_id DESC LIMIT 100000");
    $st->execute($args);
    while ($p = $st->fetch()) {
        foreach ([1, 2] as $s) {
            if (!$todos && $s === 2 && !(int)$p['humano2']) {
                continue;
            }
            $deck = array_values(array_unique(json_decode((string)$p['deck' . $s], true) ?: []));
            $meus = array_filter($deck, $alvo);
            if (!$meus) {
                continue;
            }
            $ganhou = (int)((int)$p['vencedor'] === $s);
            $partidas++;
            $vit += $ganhou;
            $animesVistos = [];
            foreach ($deck as $c) {
                if ($alvo($c)) {
                    continue;
                }
                $somar($juntoC, $c, $ganhou, 0);
                $a = $cat[$c]['titulo'] ?? '?';
                if ($a !== ($tipo === 'anime' ? $id : ($cat[$id]['titulo'] ?? '')) && !isset($animesVistos[$a])) {
                    $animesVistos[$a] = true;
                    $somar($juntoA, $a, $ganhou, 0);
                }
            }
        }
    }
    $lista = function (array $t, string $chave, int $max = 40) use ($taxa) {
        $o = [];
        foreach ($t as $k => $x) {
            $o[] = [$chave => (string)$k, 'n' => $x['n'], 'taxa' => $taxa($x['v'], $x['n']), 'empates' => $taxa($x['e'], $x['n'])];
        }
        usort($o, fn($a, $b) => $b['n'] <=> $a['n'] ?: ($b['taxa'] ?? 0) <=> ($a['taxa'] ?? 0));
        return array_slice($o, 0, $max);
    };
    $g = $geral['total'] ?? ['n' => 0, 'v' => 0, 'e' => 0];
    return [
        'tipo' => $tipo, 'id' => $id,
        'rodadas' => $g['n'], 'vit_rodada' => $taxa($g['v'], $g['n']), 'empates' => $taxa($g['e'], $g['n']),
        'partidas' => $partidas, 'vit_partida' => $taxa($vit, $partidas),
        'ataque' => $lista($ataque, 'atributo'), 'defesa' => $lista($defesa, 'atributo'),
        'golpe' => $lista($golpe, 'uso'),
        'rivais' => $lista($rivais, 'carta', 60), 'rival_raridade' => $lista($rivRar, 'raridade'), 'rival_anime' => $lista($rivAnime, 'anime', 70),
        'junto_cartas' => $lista($juntoC, 'carta', 20), 'junto_animes' => $lista($juntoA, 'anime', 15),
        'cartas' => $tipo === 'anime' ? $lista($minhas, 'carta', 200) : [],
    ];
}
