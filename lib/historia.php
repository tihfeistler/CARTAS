<?php
// Modo história (PvE): cada anime tem uma sequência de fases contra personagens dele, cada vez mais fortes,
// terminando no chefe (a Capitã do anime). A 1ª vitória em cada fase paga moedas; vencer o chefe dá uma
// carta do anime que o jogador ainda não tem. Fases liberam em ordem.
declare(strict_types=1);

require_once __DIR__ . '/cartas.php';
require_once __DIR__ . '/destaque.php';

function hist_cfg(): array
{
    return config('historia') ?? ['fases' => [], 'carta_max' => 'epica'];
}

/** Cartas de cada anime (sem a Capitã), da mais fraca para a mais forte, e a Capitã à parte. */
function hist_animes(): array
{
    static $r = null;
    if ($r !== null) {
        return $r;
    }
    $r = [];
    foreach (catalogo() as $c) {
        $t = $c['titulo'];
        $r[$t] ??= ['anime' => $t, 'emblema' => $c['visual']['emblema'] ?? '', 'cartas' => [], 'capita' => null];
        if ($c['mestra']) {
            $r[$t]['capita'] = $c['id'];
        } else {
            $r[$t]['cartas'][] = $c;
        }
    }
    foreach ($r as &$a) {
        usort($a['cartas'], fn($x, $y) => poder_carta($x) <=> poder_carta($y));
        $a['cartas'] = array_map(fn($c) => $c['id'], $a['cartas']);
    }
    unset($a);
    ksort($r, SORT_NATURAL | SORT_FLAG_CASE);
    return $r;
}

/** As fases de um anime: quem é o inimigo de cada uma (o "rosto" da fase), nível e prêmio. */
function hist_fases(string $anime): array
{
    $a = hist_animes()[$anime] ?? null;
    if (!$a) {
        falhar('Anime não encontrado.');
    }
    $fases = hist_cfg()['fases'];
    $total = count($fases);
    $l = $a['cartas'];
    $n = count($l);
    $r = [];
    foreach ($fases as $i => $f) {
        $chefe = $i === $total - 1;
        if ($chefe) {
            $lider = $a['capita'] ?? ($l[$n - 1] ?? null);
        } else {
            // capangas e rivais vão subindo pela lista do anime (sem repetir o chefe)
            $lider = $l[min(max(0, $n - 2), (int)floor(($i + 1) * max(1, $n - 1) / $total))] ?? $l[0] ?? null;
        }
        $r[] = ['fase' => $i + 1, 'nome' => $f['nome'], 'nivel' => $f['nivel'], 'moedas' => (int)$f['moedas'],
            'chefe' => $chefe, 'lider' => $lider];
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

/** Tela do modo história: todos os animes com as fases e o progresso. */
function hist_tela(int $uid): array
{
    $prog = hist_progresso($uid);
    $col = colecao($uid);
    $lista = [];
    foreach (hist_animes() as $t => $a) {
        $feitas = $prog[$t] ?? 0;
        $fases = hist_fases($t);
        foreach ($fases as &$f) {
            $f['vencida'] = $f['fase'] <= $feitas;
            $f['liberada'] = $f['fase'] <= $feitas + 1;
        }
        unset($f);
        $faltam = count(hist_cartas_premio($t, $col));
        $lista[] = ['anime' => $t, 'emblema' => $a['emblema'], 'vencidas' => $feitas, 'total' => count($fases), 'fases' => $fases,
            'cartas' => count($a['cartas']) + ($a['capita'] ? 1 : 0), 'premio_faltam' => $faltam];
    }
    $concl = count(array_filter($lista, fn($x) => $x['vencidas'] >= $x['total']));
    return ['animes' => $lista, 'concluidos' => $concl, 'carta_max' => hist_cfg()['carta_max'], 'destaque' => dq_atual()['anime']];
}

/** Cartas que o chefe pode dar: do anime, até a raridade máxima, que o jogador ainda não tem. */
function hist_cartas_premio(string $anime, array $col, bool $soFaltam = true): array
{
    $ordem = ['comum', 'incomum', 'rara', 'epica', 'lendaria', 'mitica', 'divina'];
    $max = array_search(hist_cfg()['carta_max'] ?? 'epica', $ordem, true);
    $r = [];
    foreach (catalogo() as $c) {
        if ($c['titulo'] === $anime && !$c['mestra'] && array_search($c['raridade'], $ordem, true) <= $max && (!$soFaltam || empty($col[$c['id']]))) {
            $r[] = $c['id'];
        }
    }
    return $r;
}

/** Deck do inimigo: o líder da fase, as cartas do anime até a força dele e o resto completado por nível. */
function hist_deck(string $anime, int $fase): array
{
    $a = hist_animes()[$anime];
    $f = hist_fases($anime)[$fase - 1];
    $tam = (int)config('tamanho_deck');
    $deck = $f['lider'] ? [$f['lider']] : [];
    if ($f['chefe']) {
        $doAnime = array_reverse($a['cartas']); // chefe: as mais fortes do anime
    } else {
        $pos = array_search($f['lider'], $a['cartas'], true);
        $doAnime = array_reverse(array_slice($a['cartas'], 0, $pos === false ? 1 : $pos + 1));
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
    $todas = array_values(array_filter(catalogo(), fn($c) => !$c['mestra'] && $c['titulo'] !== $anime));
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
function hist_preparar(int $uid, string $anime, int $fase): array
{
    $fases = hist_fases($anime);
    if ($fase < 1 || $fase > count($fases)) {
        falhar('Fase inválida.');
    }
    $feitas = hist_progresso($uid)[$anime] ?? 0;
    if ($fase > $feitas + 1) {
        falhar('Vença a fase anterior primeiro.');
    }
    $f = $fases[$fase - 1];
    $lider = catalogo()[$f['lider']]['nome'] ?? '?';
    return ['deck' => hist_deck($anime, $fase), 'nivel' => $f['nivel'],
        'historia' => ['anime' => $anime, 'fase' => $fase, 'total' => count($fases), 'chefe' => $f['chefe'], 'lider' => $f['lider'],
            'nome' => ($f['chefe'] ? '👑 Chefe: ' : $f['nome'] . ': ') . $lider]];
}

/** Vitória numa fase: na 1ª vez paga as moedas da fase e, no chefe, uma carta do anime. */
function hist_vitoria(int $uid, array $h): array
{
    $st = db()->prepare('INSERT IGNORE INTO historia_progresso (usuario_id, anime, fase) VALUES (?, ?, ?)');
    $st->execute([$uid, $h['anime'], (int)$h['fase']]);
    if ($st->rowCount() === 0) {
        return ['primeira' => false, 'moedas' => 0, 'carta' => null];
    }
    $f = hist_fases($h['anime'])[(int)$h['fase'] - 1];
    $carta = null;
    if ($f['chefe']) {
        $col = colecao($uid);
        $op = hist_cartas_premio($h['anime'], $col) ?: hist_cartas_premio($h['anime'], $col, false);
        if ($op) {
            $carta = $op[array_rand($op)];
            dar_carta($uid, $carta);
        }
    }
    return ['primeira' => true, 'moedas' => $f['moedas'], 'carta' => $carta];
}
