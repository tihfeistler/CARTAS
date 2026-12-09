<?php
// Modo história (PvE): cada anime tem uma sequência de fases contra personagens dele, cada vez mais fortes,
// terminando no chefe (a Capitã do anime). A 1ª vitória em cada fase paga moedas; vencer o chefe dá uma
// carta do anime que o jogador ainda não tem. Fases liberam em ordem.
declare(strict_types=1);

require_once __DIR__ . '/cartas.php';
require_once __DIR__ . '/destaque.php';

function hist_cfg(): array
{
    return (config('historia') ?? []) + ['fases' => [], 'carta_max' => 'epica', 'moedas_estrela' => 20, 'bau_anime' => 150];
}

/** Regra especial e falas do chefe de cada anime (data/historia.json). */
function hist_dados(?string $anime = null): array
{
    static $d = null;
    $d ??= json_decode((string)@file_get_contents(__DIR__ . '/../data/historia.json'), true) ?: [];
    return $anime === null ? $d : ($d[$anime] ?? ['regra' => null, 'intro' => '', 'derrota' => '']);
}

/** Fala do líder de uma fase antes da partida (o chefe tem fala própria; os outros, frases por fase). */
function hist_fala(string $anime, int $fase, bool $chefe, string $lider): string
{
    if ($chefe) {
        return hist_dados($anime)['intro'] ?: 'Então você chegou até aqui. Vamos ver do que é capaz.';
    }
    return [1 => 'Quer passar? Primeiro mostre que sabe jogar.', 2 => 'Não vou pegar leve desta vez.',
        3 => 'O chefe está logo ali. Para chegar nele, você precisa passar por mim.'][$fase] ?? 'Prepare-se!';
}

/** Estrelas da vitória: 1 = venceu; 2 = venceu 60%+ das rodadas decididas; 3 = venceu 75%+. */
function hist_estrelas(array $estado, int $lado = 1): int
{
    $eu = (int)($estado['stats'][(string)$lado]['rodadas'] ?? 0);
    $ele = (int)($estado['stats'][(string)(3 - $lado)]['rodadas'] ?? 0);
    $pct = $eu + $ele ? $eu / ($eu + $ele) : 0;
    return $pct >= 0.75 ? 3 : ($pct >= 0.6 ? 2 : 1);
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
    foreach (hist_animes() as $t => $a) {
        $feitas = $prog[$t] ?? 0;
        $fases = hist_fases($t);
        foreach ($fases as &$f) {
            $f['vencida'] = $f['fase'] <= $feitas;
            $f['liberada'] = $f['fase'] <= $feitas + 1;
            $f['estrelas'] = $est[$t][$f['fase']] ?? 0;
            $f['fala'] = hist_fala($t, $f['fase'], $f['chefe'], (string)$f['lider']);
        }
        unset($f);
        $faltam = count(hist_cartas_premio($t, $col));
        $dd = hist_dados($t);
        $lista[] = ['anime' => $t, 'emblema' => $a['emblema'], 'vencidas' => $feitas, 'total' => count($fases), 'fases' => $fases,
            'cartas' => count($a['cartas']) + ($a['capita'] ? 1 : 0), 'premio_faltam' => $faltam,
            'estrelas' => array_sum($est[$t] ?? []), 'estrelas_max' => 3 * count($fases), 'regra' => $dd['regra']];
    }
    $concl = count(array_filter($lista, fn($x) => $x['vencidas'] >= $x['total']));
    $c = hist_cfg();
    return ['animes' => $lista, 'concluidos' => $concl, 'carta_max' => $c['carta_max'], 'destaque' => dq_atual()['anime'],
        'moedas_estrela' => (int)$c['moedas_estrela'], 'bau_anime' => (int)$c['bau_anime'],
        'estrelas' => array_sum(array_column($lista, 'estrelas')), 'estrelas_max' => array_sum(array_column($lista, 'estrelas_max'))];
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
    $dd = hist_dados($anime);
    $r = ['deck' => hist_deck($anime, $fase), 'nivel' => $f['nivel'],
        'historia' => ['anime' => $anime, 'fase' => $fase, 'total' => count($fases), 'chefe' => $f['chefe'], 'lider' => $f['lider'],
            'nome' => ($f['chefe'] ? '👑 Chefe: ' : $f['nome'] . ': ') . $lider, 'regra' => $dd['regra'],
            'fala' => hist_fala($anime, $fase, $f['chefe'], (string)$f['lider']), 'fala_derrota' => $f['chefe'] ? $dd['derrota'] : '']];
    if (($dd['regra']['tipo'] ?? '') === 'energia') { // regra do anime: o inimigo começa com a energia cheia
        $en = regras_dados()['energia'] ?? [];
        $r['energia'] = ['1' => (int)($en['inicial'] ?? 1), '2' => (int)($en['maximo'] ?? 5)];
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
    $f = hist_fases($anime)[$fase - 1];
    $carta = null;
    if ($primeira && $f['chefe']) {
        $col = colecao($uid);
        $op = hist_cartas_premio($anime, $col) ?: hist_cartas_premio($anime, $col, false);
        if ($op) {
            $carta = $op[array_rand($op)];
            dar_carta($uid, $carta);
        }
    }
    if ($moedasEst + $bau > 0) {
        db()->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$moedasEst + $bau, $uid]);
    }
    return ['primeira' => $primeira, 'moedas' => $primeira ? $f['moedas'] : 0, 'carta' => $carta, 'estrelas' => $estrelas,
        'melhor' => max($antes, $estrelas), 'estrelas_novas' => $novas, 'moedas_estrelas' => $moedasEst, 'bau_anime' => $bau];
}
