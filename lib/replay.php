<?php
// Replay: rever uma partida que acabou, rodada a rodada, a partir do registro que a partida guarda
// (estado.log: cartas, atributo, quem escolheu, quem venceu, golpes e, desde o replay, valores com bônus,
// motivo, bônus, extras, escudo e montes depois de cada rodada).
// Quem pode ver: os dois jogadores da partida, o administrador e qualquer um nas partidas ranqueadas
// do topo (jogador Grão-Mestre ou entre os primeiros do ranking da temporada).
declare(strict_types=1);

require_once __DIR__ . '/ranqueado.php';
require_once __DIR__ . '/visual.php';

function rp_cfg(): array
{
    return (config('replay') ?? []) + ['top' => 10, 'dias' => 14, 'lista' => 20];
}

/** Pontos mínimos da divisão mais alta (Grão-Mestre). */
function rp_min_topo(): int
{
    $d = rq_divisoes();
    return $d ? (int)end($d)['min'] : PHP_INT_MAX;
}

/** Ids dos primeiros do ranking da temporada (config replay.top). */
function rp_ids_topo(): array
{
    $n = max(0, (int)rp_cfg()['top']);
    if (!$n) {
        return [];
    }
    return array_map('intval', db()->query("SELECT id FROM usuarios WHERE jogos_temporada > 0 ORDER BY pontos DESC, vitorias DESC LIMIT $n")->fetchAll(PDO::FETCH_COLUMN));
}

/** Partida ranqueada (online, não casual, contra pessoa ou rival automático) que terminou de verdade. */
function rp_eh_ranqueada(array $p): bool
{
    $e = $p['estado'] ?? [];
    return $p['modo'] === 'online' && empty($e['casual']) && empty($e['semanal']) && $p['status'] === 'fim'
        && !empty($e['log']) && ($e['fim']['motivo'] ?? '') !== 'cancelada';
}

/** Um jogador do topo está nesta partida? (Grão-Mestre agora ou entre os primeiros do ranking) */
function rp_tem_topo(array $p): bool
{
    $min = rp_min_topo();
    $topo = rp_ids_topo();
    foreach ([$p['j1'], $p['j2']] as $j) {
        if ($j === null) {
            continue;
        }
        if (in_array((int)$j, $topo, true) || usuario((int)$j)['pontos'] >= $min) {
            return true;
        }
    }
    return false;
}

/** Nome e avatar de um lado da partida. */
function rp_lado(array $p, int $l): array
{
    $uid = $l === 1 ? (int)$p['j1'] : ($p['j2'] === null ? null : (int)$p['j2']);
    $e = $p['estado'];
    if ($uid !== null) {
        $u = usuario($uid);
        return ['nome' => $u['nome'], 'avatar' => visual_avatar($uid), 'pontos' => $u['pontos'], 'divisao' => rq_divisao($u['pontos'])['rotulo'],
            'verso' => visual_verso($uid), 'pessoa' => true];
    }
    require_once __DIR__ . '/partida.php';
    $niveis = ['facil' => 'fácil', 'normal' => 'normal', 'dificil' => 'difícil'];
    $nome = 'Computador (' . ($niveis[$p['nivel_ia']] ?? 'normal') . ')';
    if (!empty($e['bot'])) {
        $nome = $e['bot']['nome'];
    } elseif (!empty($e['tutorial'])) {
        $nome = '🎓 Treinador';
    } elseif (!empty($e['treino'])) {
        $nome = '🏋️ Deck de ' . $e['treino']['anime'];
    } elseif (isset($e['historia'])) {
        $nome = $e['historia']['nome'];
    }
    $pontos = !empty($e['bot']) ? (int)$e['bot']['pontos'] : null;
    return ['nome' => $nome, 'avatar' => partida_avatar_rival($p, null), 'pontos' => $pontos,
        'divisao' => $pontos !== null ? rq_divisao($pontos)['rotulo'] : null,
        'verso' => !empty($e['bot']) ? (visual_itens('verso')[$e['bot']['verso'] ?? ''] ?? visual_verso(null)) : visual_verso(null), 'pessoa' => false];
}

/** Nome do modo para o título do replay. */
function rp_modo(array $p): string
{
    $e = $p['estado'];
    if (!empty($e['tutorial'])) {
        return '🎓 Tutorial';
    }
    if (isset($e['historia'])) {
        return '📖 ' . $e['historia']['anime'] . ' · fase ' . $e['historia']['fase'];
    }
    if (!empty($e['treino'])) {
        return '🏋️ Treino · ' . $e['treino']['anime'];
    }
    if (!empty($e['semanal'])) {
        return '🏆 Campeonato · ' . $e['semanal']['nome'];
    }
    if (!empty($e['casual'])) {
        return '🎮 Online casual';
    }
    return ['ia' => '🤖 Batalha', 'online' => '⚔️ Ranqueado', 'sala' => '🤝 Sala'][$p['modo']] ?? $p['modo'];
}

/**
 * O replay completo de uma partida, visto por $uid. Quem jogou fica sempre à esquerda;
 * nas partidas do topo (quem assiste não jogou), o jogador 1 fica à esquerda.
 */
function rp_replay(int $pid, int $uid): array
{
    require_once __DIR__ . '/partida.php';
    $p = partida_carregar($pid);
    $e = $p['estado'] ?? [];
    if ($p['status'] !== 'fim' || empty($e['fim'])) {
        falhar('O replay fica disponível quando a partida termina.', 409);
    }
    $meu = (int)$p['j1'] === $uid ? 1 : ($p['j2'] !== null && (int)$p['j2'] === $uid ? 2 : 0);
    if (!$meu && !usuario($uid)['admin'] && !(rp_eh_ranqueada($p) && rp_tem_topo($p))) {
        falhar('Você só pode ver o replay das suas partidas e das partidas ranqueadas do topo.', 403);
    }
    if (empty($e['log'])) {
        falhar('Esta partida não tem rodadas registradas para o replay.', 404);
    }
    $esq = $meu ?: 1;
    $dir = 3 - $esq;
    $troca = $esq === 2;
    $par = fn(array $a) => $troca ? [$a[1], $a[0]] : [$a[0], $a[1]];
    $porLado = fn($obj) => $troca ? ['1' => $obj['2'] ?? null, '2' => $obj['1'] ?? null] : ['1' => $obj['1'] ?? null, '2' => $obj['2'] ?? null];
    $vira = fn(int $v) => $v === 0 ? 0 : ($troca ? 3 - $v : $v);
    $decks = $e['decks'] ?? ['1' => [], '2' => []];
    $n = [count($decks[(string)$esq] ?? []), count($decks[(string)$dir] ?? [])];
    $placar = [0, 0];
    $pend = 0; // cartas na mesa (empates), só para as partidas antigas
    $rodadas = [];
    foreach ($e['log'] as $i => $l) {
        $v = $vira((int)$l['v']);
        if ($v) {
            $placar[$v - 1]++;
        }
        if (isset($l['n'])) {
            [$a, $b] = $par([(int)$l['n'][0], (int)$l['n'][1]]);
            $mesa = (int)$l['n'][2];
        } else { // partidas de antes do replay: conta os montes pelas regras (empate deixa as cartas na mesa)
            $n[0]--;
            $n[1]--;
            $pend += 2;
            if ($v) {
                $n[$v - 1] += $pend;
                $pend = 0;
            }
            [$a, $b] = $n;
            $mesa = $pend;
        }
        $n = [$a, $b];
        $golpes = array_map(fn($g) => ['lado' => $vira((int)$g[0]), 'carta' => (string)$g[1], 'nome' => (string)$g[2]], $l['g'] ?? []);
        $bonus = $porLado($l['b'] ?? []);
        $extras = $porLado($l['ex'] ?? []);
        $rodadas[] = [
            'n' => $i + 1,
            'cartas' => $par($l['c']),
            'atributo' => ($l['a'] ?? '') === '' ? null : $l['a'], // null: a carta Mestre decidiu, sem atributo
            'escolheu' => $vira((int)$l['e']),
            'vencedor' => $v,
            'valores' => isset($l['x']) ? $par($l['x']) : null,
            'motivo' => $l['m'] ?? null,
            'bonus' => [$bonus['1'] ?: [], $bonus['2'] ?: []],
            'extras' => [(object)($extras['1'] ?: []), (object)($extras['2'] ?: [])],
            'escudo' => !empty($l['s']),
            'golpes' => $golpes,
            'montes' => [$a, $b],
            'mesa' => $mesa,
            'placar' => $placar,
        ];
    }
    $est = $porLado($e['estrelas'] ?? []);
    $fim = $e['fim'];
    return [
        'id' => (int)$p['id'],
        'modo' => rp_modo($p),
        'quando' => $p['atualizado_em'],
        'meu' => $meu > 0,
        'jogadores' => [rp_lado($p, $esq), rp_lado($p, $dir)],
        'decks' => [array_values($decks[(string)$esq] ?? []), array_values($decks[(string)$dir] ?? [])],
        'estrelas' => [(object)($est['1'] ?: []), (object)($est['2'] ?: [])],
        'arena' => visual_arena_partida($p['j1'] === null ? null : (int)$p['j1'], (int)$p['id'], 1),
        'historia' => $e['historia'] ?? null,
        'fim' => ['vencedor' => $vira((int)$fim['vencedor']), 'motivo' => $fim['motivo'] ?? ''],
        'completo' => isset($e['log'][0]['x']),
        'rodadas' => $rodadas,
    ];
}

/** Partidas ranqueadas recentes do topo (Grão-Mestre ou primeiros do ranking) para assistir. */
function rp_lista_topo(): array
{
    $cfg = rp_cfg();
    $min = rp_min_topo();
    $topo = rp_ids_topo() ?: [0];
    $desde = date('Y-m-d H:i:s', time() - 86400 * max(1, (int)$cfg['dias']));
    $in = implode(',', $topo);
    $lim = max(1, (int)$cfg['lista']);
    $st = db()->prepare("SELECT p.id, p.j1, p.j2, p.vencedor, p.atualizado_em, p.estado
        FROM partidas p JOIN usuarios a ON a.id = p.j1 LEFT JOIN usuarios b ON b.id = p.j2
        WHERE p.modo = 'online' AND p.status = 'fim' AND p.atualizado_em >= ?
          AND JSON_EXTRACT(p.estado, '$.casual') IS NULL AND JSON_EXTRACT(p.estado, '$.semanal') IS NULL
          AND (a.pontos >= ? OR b.pontos >= ? OR p.j1 IN ($in) OR p.j2 IN ($in))
        ORDER BY p.id DESC LIMIT $lim");
    $st->execute([$desde, $min, $min]);
    $r = [];
    foreach ($st as $p) {
        $p['estado'] = json_decode((string)$p['estado'], true) ?: [];
        $p['modo'] = 'online';
        $p['status'] = 'fim';
        $p['nivel_ia'] = null;
        if (!rp_eh_ranqueada($p)) {
            continue;
        }
        $e = $p['estado'];
        $j = [rp_lado($p, 1), rp_lado($p, 2)];
        $r[] = ['id' => (int)$p['id'], 'quando' => $p['atualizado_em'],
            'jogadores' => array_map(fn($x) => ['nome' => $x['nome'], 'avatar' => $x['avatar'], 'divisao' => $x['divisao'], 'pontos' => $x['pontos']], $j),
            'vencedor' => (int)$p['vencedor'], 'motivo' => $e['fim']['motivo'] ?? '', 'rodadas' => count($e['log']),
            'placar' => [(int)($e['stats']['1']['rodadas'] ?? 0), (int)($e['stats']['2']['rodadas'] ?? 0)]];
    }
    return ['partidas' => $r, 'min_topo' => $min, 'top' => (int)$cfg['top'], 'dias' => (int)$cfg['dias']];
}
