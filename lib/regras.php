<?php
// Regras da partida (puras, sem banco): quem escolhe o atributo, comparação,
// carta Mestra, empates e fim de jogo. Testadas em tests/regras_test.php.
declare(strict_types=1);

/**
 * Cria o estado inicial. Cada jogador joga com o próprio deck embaralhado.
 * $agora entra só para o prazo da jogada (online).
 */
function regras_nova(array $deck1, array $deck2, int $maxRodadas, int $agora = 0, int $segJogada = 0): array
{
    shuffle($deck1);
    shuffle($deck2);
    return [
        'rodada' => 1,
        'max_rodadas' => $maxRodadas,
        'vez' => random_int(1, 2),
        'montes' => ['1' => array_values($deck1), '2' => array_values($deck2)],
        'empate' => [],
        'ultima' => null,
        'historico' => [],
        'fim' => null,
        'seg_jogada' => $segJogada,
        'prazo' => $segJogada > 0 ? $agora + $segJogada : 0,
    ];
}

/**
 * Compara duas cartas no atributo escolhido. Devolve 1, 2 ou 0 (empate) e o motivo.
 * Carta Mestra vence qualquer carta, menos as do grupo A (que vencem a Mestra).
 */
function regras_comparar(array $c1, array $c2, array $atrib): array
{
    if ($c1['mestra'] xor $c2['mestra']) {
        [$mestra, $outra, $quemMestra] = $c1['mestra'] ? [$c1, $c2, 1] : [$c2, $c1, 2];
        if ($outra['grupo'] === 'A') {
            return [3 - $quemMestra, 'grupo_a'];
        }
        return [$quemMestra, 'mestra'];
    }
    $v1 = (float)$c1['valores'][$atrib['id']];
    $v2 = (float)$c2['valores'][$atrib['id']];
    if ($v1 == $v2) {
        return [0, 'empate'];
    }
    $maior = $v1 > $v2 ? 1 : 2;
    return [$atrib['maior_vence'] ? $maior : 3 - $maior, 'atributo'];
}

/** Aplica a escolha de atributo do jogador da vez. Lança ErroJogo se não puder. */
function regras_jogar(array $e, int $jogador, string $atribId, array $cat, array $atributos, int $agora = 0): array
{
    if ($e['fim']) {
        throw new ErroJogo('A partida já terminou.');
    }
    if ($e['vez'] !== $jogador) {
        throw new ErroJogo('Não é a sua vez de escolher.');
    }
    $atrib = null;
    foreach ($atributos as $a) {
        if ($a['id'] === $atribId) {
            $atrib = $a;
        }
    }
    if (!$atrib) {
        throw new ErroJogo('Atributo inválido.');
    }
    $id1 = array_shift($e['montes']['1']);
    $id2 = array_shift($e['montes']['2']);
    [$venc, $motivo] = regras_comparar($cat[$id1], $cat[$id2], $atrib);

    $mesa = array_merge([$id1, $id2], $e['empate']);
    if ($venc === 0) {
        $e['empate'] = $mesa;          // cartas ficam na mesa; quem escolheu escolhe de novo
    } else {
        // Vencedor põe as cartas no fim do monte: a própria primeiro, depois as ganhas.
        $proprias = $venc === 1 ? [$id1, $id2] : [$id2, $id1];
        $resto = array_slice($mesa, 2);
        $e['montes'][(string)$venc] = array_merge($e['montes'][(string)$venc], $proprias, $resto);
        $e['empate'] = [];
        $e['vez'] = $venc;
    }
    $e['ultima'] = [
        'rodada' => $e['rodada'],
        'escolheu' => $jogador,
        'atributo' => $atribId,
        'carta1' => $id1,
        'carta2' => $id2,
        'vencedor' => $venc,
        'motivo' => $motivo,
        'na_mesa' => count($mesa),
    ];
    array_unshift($e['historico'], [$e['rodada'], $jogador, $atribId, $id1, $id2, $venc]);
    $e['historico'] = array_slice($e['historico'], 0, 10);
    $e['rodada']++;

    $n1 = count($e['montes']['1']);
    $n2 = count($e['montes']['2']);
    if ($n1 === 0 || $n2 === 0) {
        // Quem ficou sem cartas perde; se os dois zeraram no empate, decide quem tinha mais na mesa.
        $e['fim'] = ['vencedor' => $n1 === $n2 ? 0 : ($n1 > $n2 ? 1 : 2), 'motivo' => 'cartas'];
    } elseif ($e['rodada'] > $e['max_rodadas']) {
        $e['fim'] = ['vencedor' => $n1 === $n2 ? 0 : ($n1 > $n2 ? 1 : 2), 'motivo' => 'rodadas'];
    }
    $e['prazo'] = $e['seg_jogada'] > 0 && !$e['fim'] ? $agora + $e['seg_jogada'] : 0;
    return $e;
}

function regras_desistir(array $e, int $jogador): array
{
    if (!$e['fim']) {
        $e['fim'] = ['vencedor' => 3 - $jogador, 'motivo' => 'desistencia'];
        $e['prazo'] = 0;
    }
    return $e;
}

/** O que um jogador pode ver: a carta do topo dele, contagens e a última rodada revelada. */
function regras_visao(array $e, int $jogador, array $cat): array
{
    $op = 3 - $jogador;
    $ult = $e['ultima'];
    if ($ult) {
        $ult = [
            'rodada' => $ult['rodada'],
            'escolheu' => $ult['escolheu'] === $jogador ? 'eu' : 'oponente',
            'atributo' => $ult['atributo'],
            'minha' => $cat[$ult['carta' . $jogador]],
            'dele' => $cat[$ult['carta' . $op]],
            'resultado' => $ult['vencedor'] === 0 ? 'empate' : ($ult['vencedor'] === $jogador ? 'vitoria' : 'derrota'),
            'motivo' => $ult['motivo'],
            'na_mesa' => $ult['na_mesa'],
        ];
    }
    $topo = $e['montes'][(string)$jogador][0] ?? null;
    $fim = null;
    if ($e['fim']) {
        $v = $e['fim']['vencedor'];
        $fim = ['resultado' => $v === 0 ? 'empate' : ($v === $jogador ? 'vitoria' : 'derrota'), 'motivo' => $e['fim']['motivo']];
    }
    return [
        'rodada' => $e['rodada'],
        'max_rodadas' => $e['max_rodadas'],
        'minha_vez' => $e['vez'] === $jogador,
        'carta' => $topo && !$e['fim'] ? $cat[$topo] : null,
        'minhas' => count($e['montes'][(string)$jogador]),
        'dele' => count($e['montes'][(string)$op]),
        'mesa' => count($e['empate']),
        'ultima' => $ult,
        'fim' => $fim,
        'prazo' => $e['prazo'],
    ];
}
