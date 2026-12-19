<?php
// Estatísticas de balanceamento para o painel do administrador.
// No fim de cada partida grava 1 linha em stat_partidas (decks, vencedor) e 1 por rodada em stat_rodadas
// (carta x carta, atributo escolhido, quem venceu, golpes usados). O relatório junta tudo por carta, anime,
// atributo, raridade, Mestre, deck e golpe, com filtro de modo e período.
declare(strict_types=1);

const STAT_MODOS = ['ranqueado' => 'Ranqueado', 'casual' => 'Casual', 'batalha' => 'Batalha', 'historia' => 'História', 'chefe' => 'Chefe de evento',
    'sala' => 'Sala', 'treino' => 'Treino', 'tutorial' => 'Tutorial', 'simulacao' => 'Simulação (computador x computador)'];
const STAT_FORA_VALENDO = ['treino', 'tutorial', 'simulacao']; // não entram em "Tudo que vale"

function stat_modo(array $p): string
{
    $e = $p['estado'];
    if (!empty($e['simulacao'])) {
        return 'simulacao';
    }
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
    // simulação: os dois lados são o computador, e os dois contam como "jogador" para o relatório
    $h2 = $modo === 'simulacao' || ($p['j2'] !== null && empty($e['bot'])) ? 1 : 0;
    $agora = date('Y-m-d H:i:s');
    $ins = db()->prepare('INSERT IGNORE INTO stat_partidas (partida_id, criado, modo, nivel, vencedor, motivo, rodadas, humano1, humano2, deck1, deck2, comecou)
        VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?)');
    $ins->execute([$p['id'], $agora, $modo, $p['nivel_ia'] ?? null, (int)$fim['vencedor'], $fim['motivo'] ?? null, count($e['log'] ?? []),
        $h2, json_encode(array_values($e['decks']['1'] ?? [])), json_encode(array_values($e['decks']['2'] ?? [])),
        isset($e['log'][0]['e']) ? (int)$e['log'][0]['e'] : null]);
    if ($ins->rowCount() === 0 || empty($e['log'])) {
        return;
    }
    $r = db()->prepare('INSERT INTO stat_rodadas (partida_id, criado, modo, carta1, carta2, atributo, escolheu, vencedor, humano1, humano2, golpes, motivo, bonus)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?)');
    foreach ($e['log'] as $l) {
        $r->execute([$p['id'], $agora, $modo, $l['c'][0], $l['c'][1], $l['a'], (int)$l['e'], (int)$l['v'], $h2, $l['g'] ? json_encode($l['g']) : null,
            ($l['m'] ?? 'atributo') === 'atributo' ? null : $l['m'], !empty($l['bd']) ? json_encode($l['bd']) : null]);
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
        $where[] = "modo NOT IN ('" . implode("','", STAT_FORA_VALENDO) . "')";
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
            if ((int)$r['escolheu'] === $s && $r['atributo'] !== '') { // '' = a carta Mestre decidiu, sem atributo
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
            if ($r['atributo'] === '') { // a carta Mestre decidiu: não conta para atributo nenhum
            } elseif ((int)$r['escolheu'] === $s) {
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

/** Intervalo de confiança de 95% (Wilson) para v vitórias em n jogos, em %. */
function stat_wilson(int $v, int $n): array
{
    if ($n <= 0) {
        return [0.0, 100.0];
    }
    $z = 1.96;
    $p = $v / $n;
    $den = 1 + $z * $z / $n;
    $meio = ($p + $z * $z / (2 * $n)) / $den;
    $raio = $z * sqrt($p * (1 - $p) / $n + $z * $z / (4 * $n * $n)) / $den;
    return [round(100 * max(0, $meio - $raio), 1), round(100 * min(1, $meio + $raio), 1)];
}

/**
 * Alertas de equilíbrio: o que está forte ou fraco demais, com sugestão pequena de ajuste.
 * - Carta e anime: vitória na rodada comparada com a média da mesma raridade (esperado), com margem e confiança.
 * - Golpe: em quantas vezes que foi usado ele mudou o resultado da rodada.
 * - Bônus (sinergia, estrelas, elemento, golpe, regra da História): presença e quantas rodadas decidiram.
 * - Mestre: rodadas decididas pela carta Mestre; decks com e sem Mestre; cada Mestre contra a média das Mestres.
 * - Atributos: vitória de quem escolhe cada atributo contra a média; quem começa a partida.
 */
function stat_alertas(string $modo, int $dias, bool $todos = false): array
{
    $cfg = (config('balanceamento') ?? []) + ['margem' => 8, 'min_rodadas' => 30, 'passo_max' => 3, 'decide_max' => [], 'mestre_max' => 15, 'comeca_max' => 58];
    $margem = (float)$cfg['margem'];
    $minR = (int)$cfg['min_rodadas'];
    $cat = catalogo();
    [$w, $args] = stat_filtro($modo, $dias);
    $conta = fn(int $humano) => $todos || $humano === 1;
    $taxa = fn(int $v, int $n) => $n ? round(100 * $v / $n, 1) : null;

    $rar = $cartas = $animes = $golpes = $atrs = $bonus = [];
    $nRod = $mestreDecide = 0;
    $st = db()->prepare("SELECT carta1, carta2, atributo, escolheu, vencedor, humano2, golpes, motivo, bonus FROM stat_rodadas$w ORDER BY id DESC LIMIT 400000");
    $st->execute($args);
    while ($r = $st->fetch()) {
        $nRod++;
        $v = (int)$r['vencedor'];
        if (in_array($r['motivo'], ['mestra', 'grupo_a'], true)) {
            $mestreDecide++;
        }
        $x = $r['bonus'] ? json_decode($r['bonus'], true) : null;
        foreach ($x['p'] ?? [] as $k) {
            $bonus[$k] ??= ['presente' => 0, 'decidiu' => 0];
            $bonus[$k]['presente']++;
            $bonus[$k]['decidiu'] += in_array($k, $x['d'] ?? [], true) ? 1 : 0;
        }
        foreach ([1, 2] as $s) {
            if (!$conta($s === 1 ? 1 : (int)$r['humano2'])) {
                continue;
            }
            $cid = $r['carta' . $s];
            $c = $cat[$cid] ?? null;
            if (!$c) {
                continue;
            }
            $g = (int)($v === $s);
            // a carta Mestre vence quase tudo por regra: é comparada com as outras Mestres, não com a raridade
            $rr = $c['mestra'] ? 'mestre' : $c['raridade'];
            $rar[$rr] ??= ['n' => 0, 'v' => 0];
            $rar[$rr]['n']++;
            $rar[$rr]['v'] += $g;
            $cartas[$cid] ??= ['n' => 0, 'v' => 0, 'ata' => []];
            $cartas[$cid]['n']++;
            $cartas[$cid]['v'] += $g;
            $animes[$c['titulo']] ??= ['n' => 0, 'v' => 0, 'rar' => []];
            $animes[$c['titulo']]['n']++;
            $animes[$c['titulo']]['v'] += $g;
            $animes[$c['titulo']]['rar'][$rr] = ($animes[$c['titulo']]['rar'][$rr] ?? 0) + 1;
            if ((int)$r['escolheu'] === $s && $r['atributo'] !== '') { // '' = a carta Mestre decidiu
                $a = $r['atributo'];
                $cartas[$cid]['ata'][$a] ??= ['n' => 0, 'v' => 0];
                $cartas[$cid]['ata'][$a]['n']++;
                $cartas[$cid]['ata'][$a]['v'] += $g;
                $atrs[$a] ??= ['n' => 0, 'v' => 0];
                $atrs[$a]['n']++;
                $atrs[$a]['v'] += $g;
            }
        }
        foreach ($r['golpes'] ? json_decode($r['golpes'], true) : [] as [$lado, $gc, $nome]) {
            $lado = (int)$lado;
            if (!$conta($lado === 1 ? 1 : (int)$r['humano2']) || !isset($cat[$gc])) {
                continue;
            }
            $golpes[$gc] ??= ['nome' => $nome, 'usos' => 0, 'v' => 0, 'decidiu' => 0];
            $golpes[$gc]['usos']++;
            $golpes[$gc]['v'] += (int)($v === $lado);
            // o golpe mudou o resultado (só golpes que mexem na comparação: bônus e foco)
            $golpes[$gc]['decidiu'] += (int)($v === $lado && in_array('golpe', $x['d'] ?? [], true));
        }
    }

    // partidas: Mestre no deck e quem começa
    $comMestre = ['com' => ['n' => 0, 'v' => 0], 'sem' => ['n' => 0, 'v' => 0]];
    $mestres = [];
    $comeca = ['n' => 0, 'v' => 0];
    $nPart = 0;
    $st = db()->prepare("SELECT vencedor, humano2, deck1, deck2, comecou FROM stat_partidas$w ORDER BY partida_id DESC LIMIT 100000");
    $st->execute($args);
    while ($p = $st->fetch()) {
        $nPart++;
        $venc = (int)$p['vencedor'];
        if ($p['comecou'] !== null && $venc !== 0) {
            $comeca['n']++;
            $comeca['v'] += (int)($venc === (int)$p['comecou']);
        }
        foreach ([1, 2] as $s) {
            if (!$conta($s === 1 ? 1 : (int)$p['humano2'])) {
                continue;
            }
            $deck = json_decode((string)$p['deck' . $s], true) ?: [];
            if (!$deck) {
                continue;
            }
            $g = (int)($venc === $s);
            $m = array_values(array_filter($deck, fn($c) => !empty($cat[$c]['mestra'])));
            $k = $m ? 'com' : 'sem';
            $comMestre[$k]['n']++;
            $comMestre[$k]['v'] += $g;
            foreach ($m as $mc) {
                $mestres[$mc] ??= ['n' => 0, 'v' => 0];
                $mestres[$mc]['n']++;
                $mestres[$mc]['v'] += $g;
            }
        }
    }

    $base = [];
    foreach ($rar as $k => $x) {
        $base[$k] = $taxa($x['v'], $x['n']);
    }
    $alertas = [];
    $julga = function (int $v, int $n, float $esperado) use ($margem): ?string {
        [$lo, $hi] = stat_wilson($v, $n);
        if ($lo > $esperado + $margem) {
            return 'forte';
        }
        if ($hi < $esperado - $margem) {
            return 'fraco';
        }
        return null;
    };
    $passo = fn(float $dif) => max(1, min((int)$cfg['passo_max'], (int)round(abs($dif) / 4)));
    $nomeA = array_column(atributos(), 'nome', 'id');
    $nomeR = ['mestre' => 'Mestre', 'comum' => 'Comum', 'incomum' => 'Incomum', 'rara' => 'Rara', 'epica' => 'Épica', 'lendaria' => 'Lendária', 'mitica' => 'Mítica', 'divina' => 'Divina'];

    // ---- cartas ----
    foreach ($cartas as $cid => $x) {
        $mestre = !empty($cat[$cid]['mestra']);
        $esp = $base[$mestre ? 'mestre' : $cat[$cid]['raridade']] ?? null;
        if ($x['n'] < $minR || $esp === null) {
            continue;
        }
        $nivel = $julga($x['v'], $x['n'], $esp);
        if (!$nivel) {
            continue;
        }
        $tx = $taxa($x['v'], $x['n']);
        $pts = $passo($tx - $esp);
        // mexe nos 2 atributos que a carta mais escolhe (forte: tira; fraca: dá)
        $ata = $x['ata'];
        uasort($ata, fn($a, $b) => $b['n'] <=> $a['n']);
        $alvo = array_slice(array_keys($ata), 0, 2);
        if (!$alvo) {
            $vals = $cat[$cid]['valores'];
            arsort($vals);
            $alvo = array_slice(array_keys($vals), 0, 2);
        }
        $aj = [];
        foreach ($alvo as $a) {
            $atual = (int)$cat[$cid]['valores'][$a];
            $aj[$a] = max(1, min(99, $atual + ($nivel === 'forte' ? -$pts : $pts)));
        }
        $alertas[] = ['tipo' => 'carta', 'id' => $cid, 'nivel' => $nivel, 'n' => $x['n'], 'taxa' => $tx, 'esperado' => $esp,
            'faixa' => stat_wilson($x['v'], $x['n']), 'peso' => abs($tx - $esp) * sqrt($x['n']), 'ajuste' => $aj,
            'texto' => sprintf('Vence %s%% das rodadas; o normal para %s é %s%%.', $tx,
                $mestre ? 'uma carta Mestre' : 'uma ' . ($nomeR[$cat[$cid]['raridade']] ?? $cat[$cid]['raridade']), $esp),
            'sugestao' => ($nivel === 'forte' ? "Tirar $pts" : "Dar $pts") . ' ponto' . ($pts > 1 ? 's' : '') . ' em ' . implode(' e ', array_map(fn($a) => $nomeA[$a] ?? $a, $alvo)) . '.'];
    }

    // ---- animes (esperado = média das raridades das cartas jogadas) ----
    foreach ($animes as $an => $x) {
        if ($x['n'] < $minR * 3) {
            continue;
        }
        $esp = 0.0;
        foreach ($x['rar'] as $rr => $q) {
            $esp += $q * ($base[$rr] ?? 50);
        }
        $esp = round($esp / $x['n'], 1);
        if ($nivel = $julga($x['v'], $x['n'], $esp)) {
            $tx = $taxa($x['v'], $x['n']);
            $alertas[] = ['tipo' => 'anime', 'id' => $an, 'nivel' => $nivel, 'n' => $x['n'], 'taxa' => $tx, 'esperado' => $esp,
                'faixa' => stat_wilson($x['v'], $x['n']), 'peso' => abs($tx - $esp) * sqrt($x['n']) / 2,
                'texto' => "As cartas do anime vencem $tx% das rodadas; pelas raridades delas o normal seria $esp%.",
                'sugestao' => 'Abra o anime e veja quais cartas puxam o número (as cartas fora do normal aparecem nesta lista).'];
        }
    }

    // ---- golpes ----
    $limG = (float)($cfg['decide_max']['golpe'] ?? 35);
    foreach ($golpes as $gc => $x) {
        $h = $cat[$gc]['habilidade'] ?? null;
        if (!$h || $x['usos'] < max(10, (int)($minR / 2))) {
            continue;
        }
        $ef = $h['efeito'] ?? '';
        if (in_array($ef, ['bonus', 'foco'], true)) {
            $dec = $taxa($x['decidiu'], $x['usos']);
            [$lo] = stat_wilson($x['decidiu'], $x['usos']);
            if ($lo > $limG) {
                $sug = $ef === 'bonus' && (int)($h['valor'] ?? 0) > 1
                    ? 'Baixar a força de ' . (int)$h['valor'] . '% para ' . ((int)$h['valor'] - 1) . '%.'
                    : 'Subir o custo de ' . (int)($h['custo'] ?? 1) . ' para ' . min((int)(regras_dados()['energia']['maximo'] ?? 5), (int)($h['custo'] ?? 1) + 1) . ' de energia.';
                $alertas[] = ['tipo' => 'golpe', 'id' => $gc, 'nome' => $x['nome'], 'nivel' => 'forte', 'n' => $x['usos'], 'taxa' => $dec, 'esperado' => $limG,
                    'faixa' => stat_wilson($x['decidiu'], $x['usos']), 'peso' => ($dec - $limG) * sqrt($x['usos']),
                    'ajuste' => $ef === 'bonus' && (float)($h['valor'] ?? 0) > 0.3 ? ['golpe_valor' => round((float)$h['valor'] - 0.3, 1)] : ['golpe_custo' => min(5, (int)($h['custo'] ?? 1) + 1)],
                    'texto' => "O golpe {$x['nome']} mudou o resultado em $dec% das vezes em que foi usado (limite $limG%).", 'sugestao' => $sug];
            }
        } else {
            // espiar e trocar: quem usa é quem escolhe o atributo, então compara com quem escolhe sem golpe.
            // Espiar: a mesma carta escolhendo. Trocar: a rodada é jogada pela carta seguinte, então a média de quem escolhe.
            // Escudo só vale quando perde: não entra.
            if ($ef === 'escudo' || !in_array($ef, ['espiar', 'trocar'], true)) {
                continue;
            }
            $tx = $taxa($x['v'], $x['usos']);
            $ataN = array_sum(array_column($cartas[$gc]['ata'] ?? [], 'n'));
            $ataV = array_sum(array_column($cartas[$gc]['ata'] ?? [], 'v'));
            $todasN = array_sum(array_column($atrs, 'n'));
            $daCarta = $ef === 'espiar' ? ($ataN >= 10 ? $taxa($ataV, $ataN) : null)
                : ($todasN ? $taxa(array_sum(array_column($atrs, 'v')), $todasN) : null);
            [$lo] = stat_wilson($x['v'], $x['usos']);
            $lim = $daCarta === null ? null : min(95.0, $daCarta + 2 * $margem);
            $custo = (int)($h['custo'] ?? 1);
            $maxE = (int)(regras_dados()['energia']['maximo'] ?? 5);
            if ($lim !== null && $lo > $lim && $custo < $maxE) {
                $alertas[] = ['tipo' => 'golpe', 'id' => $gc, 'nome' => $x['nome'], 'nivel' => 'forte', 'n' => $x['usos'], 'taxa' => $tx, 'esperado' => $daCarta,
                    'faixa' => stat_wilson($x['v'], $x['usos']), 'peso' => ($tx - $lim) * sqrt($x['usos']),
                    'ajuste' => ['golpe_custo' => $custo + 1],
                    'texto' => "Quem usa {$x['nome']} vence $tx% dessas rodadas; sem o golpe, " . ($ef === 'espiar' ? 'a carta escolhendo' : 'quem escolhe') . " vence $daCarta%.",
                    'sugestao' => "Subir o custo de $custo para " . ($custo + 1) . ' de energia.'];
            }
        }
    }

    // ---- bônus que decidem rodadas ----
    $listaBonus = [];
    foreach ($bonus as $k => $x) {
        $dec = $taxa($x['decidiu'], $x['presente']);
        $lim = (float)($cfg['decide_max'][$k] ?? 100);
        $listaBonus[] = ['bonus' => $k, 'presente' => $x['presente'], 'pct_presente' => $taxa($x['presente'], $nRod), 'decidiu' => $x['decidiu'],
            'pct_decidiu' => $dec, 'pct_todas' => $taxa($x['decidiu'], $nRod), 'limite' => $lim];
        [$lo] = stat_wilson($x['decidiu'], $x['presente']);
        if ($x['presente'] >= $minR && $lo > $lim) {
            $alertas[] = ['tipo' => 'bonus', 'id' => $k, 'nivel' => 'forte', 'n' => $x['presente'], 'taxa' => $dec, 'esperado' => $lim,
                'faixa' => stat_wilson($x['decidiu'], $x['presente']), 'peso' => ($dec - $lim) * sqrt($x['presente']) * 2,
                'texto' => "Quando o bônus de " . (['sinergia' => 'sinergia', 'estrelas' => 'estrelas', 'elemento' => 'elemento', 'golpe' => 'golpe', 'regra' => 'regra da História'][$k] ?? $k) . " está na rodada, ele muda o resultado em $dec% das vezes (limite $lim%).",
                'sugestao' => match ($k) {
                    'sinergia' => 'Baixar um degrau da sinergia (config sinergia / sinergia_grupo) ou o teto (sinergia_teto).',
                    'estrelas' => 'Baixar o bônus por estrela (config bonus_estrela).',
                    'elemento' => 'Baixar a vantagem de elemento (bonus_elemento no cartas.json).',
                    'golpe' => 'Baixar o teto dos golpes (config golpe_max) ou os golpes mais fortes desta lista.',
                    default => 'Revisar as regras da História dos animes com mais alertas.',
                }];
        }
    }
    usort($listaBonus, fn($a, $b) => $b['presente'] <=> $a['presente']);

    // ---- Mestre ----
    $pctMestre = $taxa($mestreDecide, $nRod);
    if ($nRod >= $minR * 10 && $pctMestre > (float)$cfg['mestre_max']) {
        $alertas[] = ['tipo' => 'mestre_geral', 'id' => 'mestre', 'nivel' => 'forte', 'n' => $nRod, 'taxa' => $pctMestre, 'esperado' => (float)$cfg['mestre_max'],
            'faixa' => stat_wilson($mestreDecide, $nRod), 'peso' => ($pctMestre - (float)$cfg['mestre_max']) * 10,
            'texto' => "A carta Mestre decidiu $pctMestre% de todas as rodadas (limite {$cfg['mestre_max']}%).",
            'sugestao' => 'Mais cartas do grupo A nos decks comuns, ou a Mestre só vencer na hora quando o jogador declarar 👑 Mestre!.'];
    }
    $txMestres = $taxa(array_sum(array_column($mestres, 'v')), array_sum(array_column($mestres, 'n')));
    $listaMestres = [];
    foreach ($mestres as $mc => $x) {
        $tx = $taxa($x['v'], $x['n']);
        $listaMestres[] = ['carta' => $mc, 'n' => $x['n'], 'taxa' => $tx, 'faixa' => stat_wilson($x['v'], $x['n'])];
        // (sem alerta aqui: a vitória do deck depende muito do anime dela; a carta Mestre é julgada rodada a rodada contra as outras Mestres)
    }
    usort($listaMestres, fn($a, $b) => $b['n'] <=> $a['n']);

    // ---- atributos e quem começa ----
    $txEscolha = $taxa(array_sum(array_column($atrs, 'v')), array_sum(array_column($atrs, 'n')));
    $listaAtr = [];
    foreach ($atrs as $a => $x) {
        $tx = $taxa($x['v'], $x['n']);
        $listaAtr[] = ['atributo' => $a, 'n' => $x['n'], 'taxa' => $tx, 'media' => $txEscolha];
        if ($x['n'] >= $minR * 3 && $txEscolha !== null && ($nivel = $julga($x['v'], $x['n'], $txEscolha))) {
            $alertas[] = ['tipo' => 'atributo', 'id' => $a, 'nivel' => $nivel, 'n' => $x['n'], 'taxa' => $tx, 'esperado' => $txEscolha,
                'faixa' => stat_wilson($x['v'], $x['n']), 'peso' => abs($tx - $txEscolha) * sqrt($x['n']) / 3,
                'texto' => "Quem escolhe " . ($nomeA[$a] ?? $a) . " vence $tx% das rodadas; a média dos atributos é $txEscolha%.",
                'sugestao' => $nivel === 'forte' ? "Os valores de " . ($nomeA[$a] ?? $a) . " estão espalhados demais (as cartas fortes ficam muito acima das outras)." : "Pouca diferença entre as cartas em " . ($nomeA[$a] ?? $a) . ": quase não vale escolher."];
        }
    }
    $txComeca = $taxa($comeca['v'], $comeca['n']);
    if ($comeca['n'] >= $minR && $txComeca !== null) {
        [$lo] = stat_wilson($comeca['v'], $comeca['n']);
        if ($lo > (float)$cfg['comeca_max']) {
            $alertas[] = ['tipo' => 'comeca', 'id' => 'comeca', 'nivel' => 'forte', 'n' => $comeca['n'], 'taxa' => $txComeca, 'esperado' => (float)$cfg['comeca_max'],
                'faixa' => stat_wilson($comeca['v'], $comeca['n']), 'peso' => ($txComeca - (float)$cfg['comeca_max']) * 5,
                'texto' => "Quem ganha o par ou ímpar vence $txComeca% das partidas.", 'sugestao' => 'Dar 1 de energia a mais para quem não começa.'];
        }
    }
    usort($alertas, fn($a, $b) => $b['peso'] <=> $a['peso']);
    return [
        'config' => ['margem' => $margem, 'min_rodadas' => $minR, 'passo_max' => (int)$cfg['passo_max'], 'decide_max' => $cfg['decide_max'],
            'mestre_max' => $cfg['mestre_max'], 'comeca_max' => $cfg['comeca_max']],
        'totais' => ['partidas' => $nPart, 'rodadas' => $nRod],
        'raridades' => $base,
        'alertas' => array_slice($alertas, 0, 150),
        'bonus' => $listaBonus,
        'mestre' => ['pct_rodadas' => $pctMestre, 'decidiu' => $mestreDecide, 'com' => $comMestre['com'] + ['taxa' => $taxa($comMestre['com']['v'], $comMestre['com']['n'])],
            'sem' => $comMestre['sem'] + ['taxa' => $taxa($comMestre['sem']['v'], $comMestre['sem']['n'])], 'media' => $txMestres, 'lista' => array_slice($listaMestres, 0, 100)],
        'atributos' => $listaAtr,
        'comeca' => ['n' => $comeca['n'], 'taxa' => $txComeca],
    ];
}
