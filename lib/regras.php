<?php
// Regras da partida (puras, sem banco): quem escolhe o atributo, comparação,
// elementos, habilidades, energia, carta Mestra, empates e fim de jogo.
// Testadas em tests/regras_test.php.
//
// $d (dados das regras) = [
//   'elementos' => ['fogo' => ['vence' => 'vento', ...], ...],
//   'bonus_elemento' => 10,                   // % a mais para quem tem vantagem
//   'efeitos' => ['bonus' => ['quando' => 'jogada'], 'espiar' => ['quando' => 'antes'], ...],
// Cada carta tem o próprio golpe: 'habilidade' => ['nome' => 'Kamehameha', 'efeito' => 'bonus', 'valor' => 50, 'custo' => 4].
//   'energia' => ['inicial' => 1, 'por_rodada' => 1, 'maximo' => 5],
// ]
declare(strict_types=1);

const EFEITOS_ANTES = ['espiar', 'trocar'];

/** Completa o golpe da carta com 'quando' (antes/jogada) e uma descrição do efeito. */
function regras_hab_carta(?array $h, array $d = []): ?array
{
    if (!$h || empty($h['efeito'])) {
        return null;
    }
    $h['custo'] = (int)($h['custo'] ?? 1);
    $h['valor'] = (int)($h['valor'] ?? 0);
    $h['quando'] = $d['efeitos'][$h['efeito']]['quando'] ?? (in_array($h['efeito'], EFEITOS_ANTES, true) ? 'antes' : 'jogada');
    $h['descricao'] = match ($h['efeito']) {
        'bonus' => "+{$h['valor']}% no atributo escolhido.",
        'espiar' => 'Mostra a carta do rival antes de você escolher.',
        'trocar' => 'Manda esta carta para o fim do monte e puxa a próxima.',
        'foco' => 'Ignora a vantagem de elemento e o poder de Mestra do rival.',
        'escudo' => 'Se perder a rodada, esta carta volta para o seu monte.',
        default => '',
    };
    return $h;
}

/** Modificadores de comparação que um golpe "jogada" dá a quem o usa. */
function regras_mods_hab(?array $h): array
{
    if (!$h) {
        return [];
    }
    return match ($h['efeito']) {
        'bonus' => ['mult' => 1 + $h['valor'] / 100],
        'foco' => ['foco' => true],
        default => [],
    };
}

function regras_nova(array $deck1, array $deck2, int $maxRodadas, int $agora = 0, int $segJogada = 0, array $d = []): array
{
    shuffle($deck1);
    shuffle($deck2);
    $en = (int)($d['energia']['inicial'] ?? 1);
    return [
        'rodada' => 1,
        'max_rodadas' => $maxRodadas,
        'vez' => random_int(1, 2),
        'montes' => ['1' => array_values($deck1), '2' => array_values($deck2)],
        'empate' => [],
        'energia' => ['1' => $en, '2' => $en],
        'usadas' => ['1' => [], '2' => []],   // cartas que já usaram a habilidade
        'espiada' => null,                     // lado que espiou nesta rodada
        'acoes' => [],                         // habilidades "antes" usadas nesta rodada
        'ultima' => null,
        'historico' => [],
        'fim' => null,
        'seg_jogada' => $segJogada,
        'prazo' => $segJogada > 0 ? $agora + $segJogada : 0,
    ];
}

function regras_vence_elemento(?string $a, ?string $b, array $d): bool
{
    return $a !== null && $b !== null && ($d['elementos'][$a]['vence'] ?? null) === $b;
}

/**
 * Compara duas cartas no atributo escolhido.
 * $mods: ['1' => ['mult' => 1.3, 'foco' => true], '2' => [...]] (habilidades da rodada).
 * Devolve ['vencedor' => 0|1|2, 'motivo' => ..., 'valores' => [v1, v2], 'bonus' => ['1' => [...], '2' => [...]]].
 * Carta Mestra vence qualquer carta, menos as do grupo A. Foco do rival anula a Mestra.
 */
function regras_comparar(array $c1, array $c2, array $atrib, array $d = [], array $mods = []): array
{
    $cs = ['1' => $c1, '2' => $c2];
    $bonus = ['1' => [], '2' => []];
    $mult = ['1' => 1.0, '2' => 1.0];
    foreach (['1', '2'] as $l) {
        $o = $l === '1' ? '2' : '1';
        if (!empty($mods[$l]['mult'])) {
            $mult[$l] *= $mods[$l]['mult'];
        }
        if (regras_vence_elemento($cs[$l]['elemento'] ?? null, $cs[$o]['elemento'] ?? null, $d)) {
            if (!empty($mods[$o]['foco'])) {
                $bonus[$l][] = 'elemento_anulado';
            } else {
                $mult[$l] *= 1 + ($d['bonus_elemento'] ?? 10) / 100;
                $bonus[$l][] = 'elemento';
            }
        }
    }
    $vals = [];
    foreach (['1', '2'] as $l) {
        $v = (float)$cs[$l]['valores'][$atrib['id']];
        $vals[$l] = round($atrib['maior_vence'] ? $v * $mult[$l] : $v / $mult[$l], 1);
    }
    $res = fn($v, $m) => ['vencedor' => $v, 'motivo' => $m, 'valores' => [$vals['1'], $vals['2']], 'bonus' => $bonus];

    $m1 = $c1['mestra'] && empty($mods['2']['foco']);
    $m2 = $c2['mestra'] && empty($mods['1']['foco']);
    if ($m1 xor $m2) {
        [$outra, $quem] = $m1 ? [$c2, 1] : [$c1, 2];
        return $outra['grupo'] === 'A' ? $res(3 - $quem, 'grupo_a') : $res($quem, 'mestra');
    }
    if ($vals['1'] == $vals['2']) {
        return $res(0, 'empate');
    }
    $maior = $vals['1'] > $vals['2'] ? 1 : 2;
    return $res($atrib['maior_vence'] ? $maior : 3 - $maior, 'atributo');
}

/** A habilidade da carta do topo de um lado, se ainda puder ser usada agora. */
function regras_habilidade_disponivel(array $e, int $jogador, array $cat, array $d): ?array
{
    $topo = $e['montes'][(string)$jogador][0] ?? null;
    if ($topo === null || $e['fim'] || $e['vez'] !== $jogador) {
        return null;
    }
    $h = $cat[$topo]['habilidade'] ?? null;
    if (is_array($h) && !isset($h['quando'])) {
        $h = regras_hab_carta($h, $d);
    }
    if (!$h || in_array($topo, $e['usadas'][(string)$jogador], true) || $e['energia'][(string)$jogador] < $h['custo']) {
        return null;
    }
    return $h;
}

/** Habilidades usadas antes de escolher o atributo: espiar e trocar. */
function regras_usar_antes(array $e, int $jogador, array $cat, array $d): array
{
    if ($e['fim'] || $e['vez'] !== $jogador) {
        throw new ErroJogo('Não é a sua vez.');
    }
    $h = regras_habilidade_disponivel($e, $jogador, $cat, $d);
    if (!$h) {
        throw new ErroJogo('Esta habilidade não pode ser usada agora (já usada ou sem energia).');
    }
    if ($h['quando'] !== 'antes') {
        throw new ErroJogo('Esta habilidade é usada junto com a escolha do atributo.');
    }
    $j = (string)$jogador;
    $topo = $e['montes'][$j][0];
    $e['energia'][$j] -= $h['custo'];
    $e['usadas'][$j][] = $topo;
    $e['acoes'][] = [$jogador, $h['nome'], $topo];
    if ($h['efeito'] === 'espiar') {
        $e['espiada'] = $jogador;
    } elseif ($h['efeito'] === 'trocar') {
        if (count($e['montes'][$j]) < 2) {
            throw new ErroJogo('Você só tem esta carta.');
        }
        $e['montes'][$j][] = array_shift($e['montes'][$j]);
        // Se já tinha espiado, continua vendo: a carta do rival não mudou.
    }
    return $e;
}

/**
 * Aplica a escolha de atributo do jogador da vez. $usarHab = usar a habilidade
 * "jogada" da carta (fúria, poder máximo, foco, escudo). Lança ErroJogo se não puder.
 */
function regras_jogar(array $e, int $jogador, string $atribId, array $cat, array $atributos, int $agora = 0, array $d = [], bool $usarHab = false): array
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
    $j = (string)$jogador;
    $mods = ['1' => [], '2' => []];
    $hab = null;
    if ($usarHab) {
        $h = regras_habilidade_disponivel($e, $jogador, $cat, $d);
        if (!$h || $h['quando'] !== 'jogada') {
            throw new ErroJogo('Esta habilidade não pode ser usada agora.');
        }
        $hab = $h;
        $e['energia'][$j] -= $h['custo'];
        $e['usadas'][$j][] = $e['montes'][$j][0];
        $mods[$j] = regras_mods_hab($h);
    }

    $id1 = array_shift($e['montes']['1']);
    $id2 = array_shift($e['montes']['2']);
    $r = regras_comparar($cat[$id1], $cat[$id2], $atrib, $d, $mods);
    $venc = $r['vencedor'];

    $mesa = array_merge([$id1, $id2], $e['empate']);
    $salva = false;
    if ($venc === 0) {
        $e['empate'] = $mesa;          // cartas ficam na mesa; quem escolheu escolhe de novo
    } else {
        $perdedor = (string)(3 - $venc);
        $proprias = $venc === 1 ? [$id1, $id2] : [$id2, $id1];
        $resto = array_slice($mesa, 2);
        if ($hab && $hab['efeito'] === 'escudo' && $j === $perdedor) {
            // Escudo: a carta de quem perdeu volta para o fim do próprio monte.
            $e['montes'][$perdedor][] = $proprias[1];
            $proprias = [$proprias[0]];
            $salva = true;
        }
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
        'motivo' => $r['motivo'],
        'valores' => $r['valores'],
        'bonus' => $r['bonus'],
        'habilidades' => array_merge(array_map(fn($a) => [$a[0], $a[1]], $e['acoes']), $hab ? [[$jogador, $hab['nome']]] : []),
        'escudo' => $salva,
        'na_mesa' => count($mesa),
    ];
    array_unshift($e['historico'], [$e['rodada'], $jogador, $atribId, $id1, $id2, $venc]);
    $e['historico'] = array_slice($e['historico'], 0, 10);
    $e['rodada']++;
    $e['acoes'] = [];
    $e['espiada'] = null;
    $max = (int)($d['energia']['maximo'] ?? 5);
    foreach (['1', '2'] as $l) {
        $e['energia'][$l] = min($max, $e['energia'][$l] + (int)($d['energia']['por_rodada'] ?? 1));
    }

    $n1 = count($e['montes']['1']);
    $n2 = count($e['montes']['2']);
    if ($n1 === 0 || $n2 === 0) {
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

/** O que um jogador pode ver: a carta do topo dele, contagens, energia e a última rodada revelada. */
function regras_visao(array $e, int $jogador, array $cat, array $d = []): array
{
    $j = (string)$jogador;
    $op = (string)(3 - $jogador);
    $ult = $e['ultima'];
    if ($ult) {
        $ult = [
            'rodada' => $ult['rodada'],
            'escolheu' => $ult['escolheu'] === $jogador ? 'eu' : 'oponente',
            'atributo' => $ult['atributo'],
            'minha' => $cat[$ult['carta' . $j]],
            'dele' => $cat[$ult['carta' . $op]],
            'resultado' => $ult['vencedor'] === 0 ? 'empate' : ($ult['vencedor'] === $jogador ? 'vitoria' : 'derrota'),
            'motivo' => $ult['motivo'],
            'valor_meu' => $ult['valores'][$jogador - 1] ?? null,
            'valor_dele' => $ult['valores'][2 - $jogador] ?? null,
            'bonus_meu' => $ult['bonus'][$j] ?? [],
            'bonus_dele' => $ult['bonus'][$op] ?? [],
            'hab_minhas' => array_values(array_map(fn($h) => $h[1], array_filter($ult['habilidades'] ?? [], fn($h) => $h[0] === $jogador))),
            'hab_dele' => array_values(array_map(fn($h) => $h[1], array_filter($ult['habilidades'] ?? [], fn($h) => $h[0] !== $jogador))),
            'escudo' => $ult['escudo'] ?? false,
            'na_mesa' => $ult['na_mesa'],
        ];
    }
    $topo = $e['montes'][$j][0] ?? null;
    $fim = null;
    if ($e['fim']) {
        $v = $e['fim']['vencedor'];
        $fim = ['resultado' => $v === 0 ? 'empate' : ($v === $jogador ? 'vitoria' : 'derrota'), 'motivo' => $e['fim']['motivo']];
    }
    $carta = $topo && !$e['fim'] ? $cat[$topo] : null;
    $hab = null;
    if ($carta && ($h = $carta['habilidade'] ?? null)) {
        $hab = (isset($h['quando']) ? $h : regras_hab_carta($h, $d)) + [
            'usada' => in_array($topo, $e['usadas'][$j] ?? [], true),
            'pode' => regras_habilidade_disponivel($e, $jogador, $cat, $d) !== null,
        ];
    }
    $espiada = null;
    if (($e['espiada'] ?? null) === $jogador && !$e['fim']) {
        $espiada = $cat[$e['montes'][$op][0]];
    }
    return [
        'rodada' => $e['rodada'],
        'max_rodadas' => $e['max_rodadas'],
        'minha_vez' => $e['vez'] === $jogador,
        'carta' => $carta,
        'habilidade' => $hab,
        'espiada' => $espiada,
        'energia' => (int)($e['energia'][$j] ?? 0),
        'energia_dele' => (int)($e['energia'][$op] ?? 0),
        'energia_max' => (int)($d['energia']['maximo'] ?? 5),
        'minhas' => count($e['montes'][$j]),
        'dele' => count($e['montes'][$op]),
        'mesa' => count($e['empate']),
        'ultima' => $ult,
        'fim' => $fim,
        'prazo' => $e['prazo'],
    ];
}
