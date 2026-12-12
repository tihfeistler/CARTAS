<?php
// Tutorial: partida guiada e curta contra o computador. As cartas e a ordem são escolhidas para ensinar,
// rodada a rodada: o atributo mais alto (1ª), o golpe com energia cheia (2ª) e a carta Mestre (3ª). O par ou ímpar
// sempre dá para o jogador, e terminar a primeira vez paga um prêmio.
declare(strict_types=1);

require_once __DIR__ . '/cartas.php';

function tut_cfg(): array
{
    return (config('tutorial') ?? []) + ['rodadas' => 8, 'cartas' => 5, 'premio' => 200];
}

/** Cartas do tutorial: [jogador, computador], já na ordem em que saem. */
function tut_decks(): array
{
    $cat = array_values(catalogo_sorteio());
    $n = tut_cfg()['cartas'];
    $soma = fn($c) => array_sum(array_map(fn($a) => (float)$c['valores'][$a['id']], atributos()));
    $maxAtr = fn($c) => max(array_map(fn($a) => (float)$c['valores'][$a['id']], atributos()));
    $normais = array_values(array_filter($cat, fn($c) => !$c['mestra'] && in_array($c['raridade'], ['rara', 'epica'], true)));
    usort($normais, fn($x, $y) => $soma($y) <=> $soma($x));
    // 1ª: a que tem um atributo bem alto; 2ª: forte e com golpe de bônus (usa na hora da jogada)
    $c1 = $normais[0];
    foreach (array_slice($normais, 0, 60) as $c) {
        if ($maxAtr($c) > $maxAtr($c1)) {
            $c1 = $c;
        }
    }
    $c2 = null;
    foreach ($normais as $c) {
        if ($c['id'] !== $c1['id'] && ($c['habilidade']['efeito'] ?? '') === 'bonus') {
            $c2 = $c;
            break;
        }
    }
    $c2 ??= $normais[1];
    $capitas = array_values(array_filter($cat, fn($c) => $c['mestra']));
    usort($capitas, fn($x, $y) => [$x['titulo'] !== 'Naruto Shippuden', $x['id']] <=> [$y['titulo'] !== 'Naruto Shippuden', $y['id']]);
    $mestre = $capitas[0];
    $atr = array_column(atributos(), 'id');
    $el = regras_dados()['elementos'] ?? [];
    $vence = fn($a, $b) => $a['elemento'] && $b['elemento'] && ($el[$a['elemento']]['vence'] ?? null) === $b['elemento'];
    // ganha em TODOS os atributos com folga (o bônus de golpe, elemento ou sinergia não vira o jogo)
    $domina = fn($a, $b) => !$vence($b, $a) && !array_filter($atr, fn($k) => (float)$a['valores'][$k] < (float)$b['valores'][$k] * 1.3 + 3);
    // computador: as comuns mais fracas, fora do grupo A (a carta Mestre vence todas)
    $fracas = array_values(array_filter($cat, fn($c) => !$c['mestra'] && $c['raridade'] === 'comum' && !str_ends_with($c['codigo'], 'A')));
    usort($fracas, fn($x, $y) => $soma($x) <=> $soma($y));
    $usadas = [$c1['id'], $c2['id'], $mestre['id']];
    $ele = [];
    foreach ($fracas as $c) {
        if (count($ele) >= 4) {
            break;
        }
        if (!in_array($c['id'], $usadas, true)) {
            $ele[] = $c;
            $usadas[] = $c['id'];
        }
    }
    // 4ª rodada (de propósito): a sua carta é fraca e a do Treinador bem forte -> você perde e vê o que acontece.
    // A carta forte dele perde para a sua 1ª carta no atributo mais alto dela (na 6ª rodada você recupera).
    $topo = array_reduce($atr, fn($b, $k) => $b === null || $c1['valores'][$k] > $c1['valores'][$b] ? $k : $b);
    // ...e na 7ª rodada ela enfrenta a carta que você ganhou na 1ª (o jogador escolhe o atributo mais alto dela): tem que perder ali.
    $e0 = $ele[0];
    $topoE0 = array_reduce($atr, fn($b, $k) => $b === null || $e0['valores'][$k] > $e0['valores'][$b] ? $k : $b);
    $c4 = null;
    foreach (array_slice($fracas, 4) as $c) {
        if (!in_array($c['id'], $usadas, true) && (float)$e0['valores'][$topoE0] > (float)$c['valores'][$topoE0] * 1.3 + 3 && !$vence($c, $e0)) {
            $c4 = $c;
            break;
        }
    }
    $forte = null;
    foreach ($normais as $c) {
        if (!in_array($c['id'], $usadas, true) && $c['id'] !== $c4['id'] && $domina($c, $c4)
            && (float)$c['valores'][$topo] * 1.2 < (float)$c1['valores'][$topo] && !$vence($c, $c1)) {
            $forte = $c;
            break;
        }
    }
    $usadas[] = $c4['id'];
    $usadas[] = $forte['id'];
    // 5ª rodada: o Treinador escolhe o atributo, mas a sua carta é melhor em tudo
    $c5 = null;
    foreach ($normais as $c) {
        if (!in_array($c['id'], $usadas, true) && $domina($c, $ele[3])) {
            $c5 = $c;
            break;
        }
    }
    $eu = [$c1['id'], $c2['id'], $mestre['id'], $c4['id'], $c5['id']];
    $ele = [$ele[0]['id'], $ele[1]['id'], $ele[2]['id'], $forte['id'], $ele[3]['id']];
    return [$eu, $ele];
}

/** Monta o estado extra da partida do tutorial (aplicado depois de criar). */
function tut_ajustar(array $e): array
{
    [$eu, $ele] = tut_decks();
    $e['tutorial'] = true;
    $e['montes'] = ['1' => $eu, '2' => $ele];
    $e['decks'] = ['1' => $eu, '2' => $ele];
    $e['max_rodadas'] = (int)tut_cfg()['rodadas'];
    $e['energia']['1'] = (int)(regras_dados()['energia']['maximo'] ?? 5); // energia cheia para testar o golpe
    $e['estrelas'] = ['1' => [], '2' => []];
    return $e;
}

/** Par ou ímpar do tutorial: o computador escolhe um número que faz o jogador ganhar. */
function tut_numero_ia(string $escolhaJogador, int $numJogador): int
{
    $quer = $escolhaJogador === 'par' ? 0 : 1;
    $op = array_values(array_filter(range(0, 5), fn($m) => ($numJogador + $m) % 2 === $quer));
    return $op[random_int(0, count($op) - 1)];
}

/** Fim do tutorial com vitória: paga o prêmio na primeira vez. Devolve as moedas pagas. */
function tut_concluir(int $uid): int
{
    $st = db()->prepare('UPDATE usuarios SET tutorial_feito = 1 WHERE id = ? AND tutorial_feito = 0');
    $st->execute([$uid]);
    return $st->rowCount() ? (int)tut_cfg()['premio'] : 0;
}

function tut_feito(int $uid): bool
{
    $st = db()->prepare('SELECT tutorial_feito FROM usuarios WHERE id = ?');
    $st->execute([$uid]);
    return (bool)$st->fetchColumn();
}
