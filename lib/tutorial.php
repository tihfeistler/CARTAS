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
    $cat = array_values(catalogo());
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
    $eu = [$c1['id'], $c2['id'], $capitas[0]['id']];
    foreach ($normais as $c) {
        if (count($eu) >= $n) {
            break;
        }
        if (!in_array($c['id'], $eu, true)) {
            $eu[] = $c['id'];
        }
    }
    // computador: as comuns mais fracas, fora do grupo A (a carta Mestre vence todas)
    $fracas = array_values(array_filter($cat, fn($c) => !$c['mestra'] && $c['raridade'] === 'comum' && !str_ends_with($c['codigo'], 'A')));
    usort($fracas, fn($x, $y) => $soma($x) <=> $soma($y));
    $ele = array_map(fn($c) => $c['id'], array_slice($fracas, 0, $n));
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
