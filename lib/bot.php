<?php
// Adversário automático do Online: se a fila não acha ninguém em 30 s e o jogador está no Ouro ou abaixo,
// ele enfrenta um "jogador" controlado pelo computador, com nome comum, pontos parecidos e um deck da mesma
// força do dele. Para o jogador é uma partida Online normal (tempo por jogada, ranqueado, prêmios).
declare(strict_types=1);

require_once __DIR__ . '/cartas.php';

function bot_cfg(): array
{
    return (config('fila') ?? []) + ['faixa_inicial' => 100, 'faixa_ate' => 400, 'seg_parecido' => 15, 'seg_abrir' => 30,
        'bot_ate_pontos' => 2200, 'bot_variacao_pontos' => 60];
}

/** Faixa de pontos aceita na fila: até 15 s só nível parecido; de 15 a 30 s vai abrindo; depois segue abrindo devagar. */
function fila_faixa(int $espera): int
{
    $c = bot_cfg();
    $ini = (int)$c['faixa_inicial'];
    $ate = (int)$c['faixa_ate'];
    $s1 = (int)$c['seg_parecido'];
    $s2 = (int)$c['seg_abrir'];
    if ($espera <= $s1) {
        return $ini;
    }
    if ($espera <= $s2) {
        return $ini + (int)round(($ate - $ini) * ($espera - $s1) / max(1, $s2 - $s1));
    }
    return $ate + 10 * ($espera - $s2);
}

/** Pode cair contra o computador? (só depois de 30 s; no ranqueado, só até o Ouro; no casual, qualquer um). */
function bot_pode(int $pontos, int $espera, bool $casual = false): bool
{
    $c = bot_cfg();
    return $espera > (int)$c['seg_abrir'] && ($casual || $pontos < (int)$c['bot_ate_pontos']);
}

/** Nome com cara de jogador, que não é de nenhuma conta. */
function bot_nome(): string
{
    $a = ['Kai', 'Ren', 'Yuki', 'Leo', 'Rafa', 'Gabi', 'Theo', 'Nico', 'Duda', 'Lucas', 'Bia', 'Joao', 'Pedro', 'Mari', 'Enzo', 'Hiro',
        'Akira', 'Sora', 'Kenji', 'Lari', 'Davi', 'Caio', 'Manu', 'Vini', 'Gui', 'Tati', 'Igor', 'Luna', 'Rin', 'Taka'];
    $b = ['', '_', '.', ''];
    $c = ['Sensei', 'Otaku', 'Shinobi', 'Hokage', 'Saiyajin', 'Kun', 'Chan', 'Sama', 'Ninja', 'Senpai', 'Kage', 'Ronin', 'Dragon', 'Zero',
        'Ace', 'Titan', 'Fox', 'Wolf', 'BR', 'Gamer', '', '', ''];
    for ($i = 0; $i < 20; $i++) {
        $n = $a[array_rand($a)] . $b[array_rand($b)] . $c[array_rand($c)];
        if (random_int(0, 1)) {
            $n .= random_int(1, 99);
        } elseif (random_int(0, 3) === 0) {
            $n = mb_strtolower($n);
        }
        $st = db()->prepare('SELECT 1 FROM usuarios WHERE nome = ?');
        $st->execute([$n]);
        if (!$st->fetchColumn() && mb_strlen($n) >= 3) {
            return $n;
        }
    }
    return 'Jogador' . random_int(1000, 9999);
}

/** Deck da mesma força: para cada carta do jogador, uma carta de poder parecido (Mestre por Mestre). */
function bot_deck(array $deckJogador): array
{
    $cat = catalogo();
    $grupos = ['n' => [], 'm' => []];
    foreach (catalogo_sorteio() as $c) {
        $grupos[$c['mestra'] ? 'm' : 'n'][] = ['id' => $c['id'], 'p' => poder_carta($c), 'r' => $c['raridade']];
    }
    $usadas = [];
    $deck = [];
    $divinas = 0;
    foreach ($deckJogador as $id) {
        $c = $cat[$id] ?? null;
        if (!$c) {
            continue;
        }
        $alvo = poder_carta($c);
        $lista = array_values(array_filter($grupos[$c['mestra'] ? 'm' : 'n'],
            fn($x) => !isset($usadas[$x['id']]) && $x['id'] !== $id && ($x['r'] !== 'divina' || $divinas < 1)));
        usort($lista, fn($x, $y) => abs($x['p'] - $alvo) <=> abs($y['p'] - $alvo));
        $op = array_slice($lista, 0, 8) ?: array_slice($lista, 0, 1);
        if (!$op) {
            continue;
        }
        $e = $op[random_int(0, count($op) - 1)];
        $usadas[$e['id']] = true;
        $divinas += $e['r'] === 'divina' ? 1 : 0;
        $deck[] = $e['id'];
    }
    return $deck;
}

/** Estrelas: o "jogador" automático tem nas cartas as mesmas estrelas que o jogador tem nas dele. */
function bot_estrelas(int $uid, array $meu, array $deck): array
{
    $est = estrelas($uid);
    $mine = array_filter(array_intersect_key($est, array_flip($meu)), fn($n) => $n > 1);
    $dele = [];
    foreach (array_values($meu) as $i => $id) {
        if (isset($deck[$i]) && ($est[$id] ?? 1) > 1) {
            $dele[$deck[$i]] = $est[$id];
        }
    }
    return ['estrelas' => ['1' => $mine, '2' => $dele]];
}

/** Dados do "jogador" automático guardados na partida. */
function bot_criar(int $pontosJogador): array
{
    $c = bot_cfg();
    $v = (int)$c['bot_variacao_pontos'];
    $pontos = max(0, $pontosJogador + random_int(-$v, $v));
    $versos = array_keys(array_filter(visual_itens('verso'), fn($i) => (int)($i['preco'] ?? 0) >= 0));
    // avatar como o de uma pessoa: às vezes as iniciais, às vezes um avatar de anime ou a arte de uma carta
    $avs = array_keys(array_filter(visual_itens('avatar'), fn($i) => $i['preco'] >= 0));
    $sorte = random_int(1, 10);
    $cartas = array_keys(array_filter(catalogo_sorteio(), fn($c) => in_array($c['raridade'], ['rara', 'epica', 'lendaria'], true)));
    $avatar = $sorte <= 3 || !$avs ? 'inicial' : ($sorte <= 6 && $cartas ? 'carta:' . $cartas[array_rand($cartas)] : $avs[array_rand($avs)]);
    return ['nome' => bot_nome(), 'pontos' => $pontos, 'nivel' => $pontos < 1400 ? 'normal' : 'dificil',
        'verso' => $versos ? $versos[array_rand($versos)] : 'kame', 'avatar' => $avatar];
}

/** Segundos que o "jogador" pensa antes de jogar (varia por rodada, como uma pessoa). */
function bot_pausa(int $partidaId, int $rodada): int
{
    return 3 + crc32($partidaId . '-' . $rodada) % 6; // 3 a 8 s
}
