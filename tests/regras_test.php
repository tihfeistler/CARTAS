<?php
// Testes das regras puras. Rode: php tests/regras_test.php
declare(strict_types=1);
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/regras.php';

$falhas = 0;
function ok(bool $c, string $msg): void
{
    global $falhas;
    echo ($c ? '  ok  ' : 'FALHOU ') . $msg . "\n";
    $falhas += $c ? 0 : 1;
}

$atr = [['id' => 'f', 'maior_vence' => true], ['id' => 'p', 'maior_vence' => false]];
$c = fn($id, $g, $f, $p, $m = false) => ['id' => $id, 'grupo' => $g, 'mestra' => $m, 'valores' => ['f' => $f, 'p' => $p]];
$cat = [
    'a1' => $c('a1', 'A', 50, 10), 'b1' => $c('b1', 'B', 90, 5), 'b2' => $c('b2', 'B', 50, 10),
    'm' => $c('m', 'H', 1, 99, true), 'c1' => $c('c1', 'C', 10, 1),
];

ok(regras_comparar($cat['b1'], $cat['a1'], $atr[0])[0] === 1, 'maior valor vence');
ok(regras_comparar($cat['b1'], $cat['a1'], $atr[1])[0] === 1, 'menor vence quando o atributo pede');
ok(regras_comparar($cat['a1'], $cat['b2'], $atr[0])[0] === 0, 'valores iguais empatam');
ok(regras_comparar($cat['m'], $cat['b1'], $atr[0]) === [1, 'mestra'], 'Mestra vence carta fora do grupo A');
ok(regras_comparar($cat['b1'], $cat['m'], $atr[0]) === [2, 'mestra'], 'Mestra vence do lado 2 também');
ok(regras_comparar($cat['m'], $cat['a1'], $atr[0]) === [2, 'grupo_a'], 'grupo A vence a Mestra');

// Partida controlada: monta o estado na mão.
$e = regras_nova(['b1', 'a1'], ['b2', 'c1'], 50);
$e['montes'] = ['1' => ['b1', 'a1'], '2' => ['b2', 'c1']];
$e['vez'] = 1;
try {
    regras_jogar($e, 2, 'f', $cat, $atr);
    ok(false, 'recusa jogada fora da vez');
} catch (ErroJogo $x) {
    ok(true, 'recusa jogada fora da vez');
}
$e = regras_jogar($e, 1, 'f', $cat, $atr);
ok($e['montes']['1'] === ['a1', 'b1', 'b2'], 'vencedor leva as duas cartas para o fim do monte');
ok($e['vez'] === 1 && $e['rodada'] === 2, 'vencedor continua escolhendo');
$e = regras_jogar($e, 1, 'f', $cat, $atr); // a1 50 x c1 10
ok($e['fim'] && $e['fim']['vencedor'] === 1 && $e['fim']['motivo'] === 'cartas', 'acaba quando um lado fica sem cartas');

// Empate: cartas vão para a mesa e quem vencer depois leva tudo.
$e = regras_nova([], [], 50);
$e['montes'] = ['1' => ['a1', 'b1', 'c1'], '2' => ['b2', 'c1', 'a1']];
$e['vez'] = 2;
$e = regras_jogar($e, 2, 'f', $cat, $atr); // a1 50 x b2 50
ok(count($e['empate']) === 2 && $e['vez'] === 2, 'empate deixa cartas na mesa e mantém a vez');
$e = regras_jogar($e, 2, 'f', $cat, $atr); // b1 90 x c1 10 -> 1 vence
ok($e['empate'] === [] && count($e['montes']['1']) === 5 && $e['vez'] === 1, 'vencedor leva também as cartas da mesa');
$v = regras_visao($e, 2, $cat);
ok($v['minhas'] === 1 && $v['dele'] === 5 && !$v['minha_vez'] && $v['ultima']['resultado'] === 'derrota', 'visão do jogador 2');
ok(!isset($v['montes']), 'visão não mostra o monte do oponente');

// Limite de rodadas
$e = regras_nova([], [], 1);
$e['montes'] = ['1' => ['b1', 'a1'], '2' => ['b2', 'c1']];
$e['vez'] = 1;
$e = regras_jogar($e, 1, 'f', $cat, $atr);
ok($e['fim'] && $e['fim']['motivo'] === 'rodadas' && $e['fim']['vencedor'] === 1, 'limite de rodadas: mais cartas vence');
$e = regras_desistir(regras_nova(['a1'], ['b1'], 10), 1);
ok($e['fim']['vencedor'] === 2, 'desistência dá a vitória ao outro');

echo $falhas ? "\n$falhas teste(s) falharam.\n" : "\nTodos os testes passaram.\n";
exit($falhas ? 1 : 0);
