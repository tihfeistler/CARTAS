<?php
// Testes das regras puras. Rode: php tests/regras_test.php
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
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

ok(regras_comparar($cat['b1'], $cat['a1'], $atr[0])['vencedor'] === 1, 'maior valor vence');
ok(regras_comparar($cat['b1'], $cat['a1'], $atr[1])['vencedor'] === 1, 'menor vence quando o atributo pede');
ok(regras_comparar($cat['a1'], $cat['b2'], $atr[0])['vencedor'] === 0, 'valores iguais empatam');
ok(array_slice(regras_comparar($cat['m'], $cat['b1'], $atr[0]), 0, 2) === ['vencedor' => 1, 'motivo' => 'mestra'], 'Mestra vence carta fora do grupo A');
ok(array_slice(regras_comparar($cat['b1'], $cat['m'], $atr[0]), 0, 2) === ['vencedor' => 2, 'motivo' => 'mestra'], 'Mestra vence do lado 2 também');
ok(array_slice(regras_comparar($cat['m'], $cat['a1'], $atr[0]), 0, 2) === ['vencedor' => 2, 'motivo' => 'grupo_a'], 'grupo A vence a Mestra');
$cat['m2'] = $c('m2', 'G', 5, 50, true);
ok(array_slice(regras_comparar($cat['m'], $cat['m2'], $atr[0]), 0, 2) === ['vencedor' => 2, 'motivo' => 'atributo'], 'Capitã x Capitã: vence o maior atributo');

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

// Online: o prazo da próxima jogada soma a pausa em que o resultado fica na tela (seg_resultado).
$eP = regras_nova(['b1', 'a1'], ['b2', 'c1'], 50, 1000, 25);
$eP['montes'] = ['1' => ['b1', 'a1'], '2' => ['b2', 'c1']];
$eP['vez'] = 1;
ok(regras_jogar($eP, 1, 'f', $cat, $atr, 2000, ['seg_resultado' => 5])['prazo'] === 2030, 'prazo da jogada = agora + 25 s + 5 s do resultado na tela');
ok(regras_jogar($eP, 1, 'f', $cat, $atr, 2000, [])['prazo'] === 2025, 'sem seg_resultado o prazo segue só os 25 s');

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

// ---------- Elementos, habilidades e energia ----------
$d = [
    'elementos' => ['fogo' => ['vence' => 'vento'], 'vento' => ['vence' => 'terra'], 'terra' => ['vence' => 'fogo']],
    'bonus_elemento' => 1.5,
    'efeitos' => ['bonus' => ['quando' => 'jogada'], 'espiar' => ['quando' => 'antes'], 'trocar' => ['quando' => 'antes'],
        'foco' => ['quando' => 'jogada'], 'escudo' => ['quando' => 'jogada']],
    'energia' => ['inicial' => 1, 'por_rodada' => 1, 'maximo' => 5],
    'golpe_max' => 100, // mesmo pedindo mais, o golpe nunca passa de 3% (regra do Tiago, 18/12)
];
ok(regras_hab_carta(['efeito' => 'bonus', 'valor' => 90, 'custo' => 3])['valor'] === 3.0, 'golpe tem teto de +3%');
ok(regras_hab_carta(['efeito' => 'bonus', 'valor' => 90, 'custo' => 3], $d)['valor'] === 3.0, 'golpe nunca passa de 3%, mesmo com golpe_max maior');
ok(regras_hab_carta(['efeito' => 'bonus', 'valor' => 2.4, 'custo' => 3])['valor'] === 2.4, 'golpe quebrado abaixo do teto fica igual (2,4%)');
ok(regras_hab_carta(['efeito' => 'bonus', 'valor' => 2.44, 'custo' => 3])['valor'] === 2.4, 'golpe tem uma casa decimal');
$golpes = [
    'furia' => ['nome' => 'Fúria', 'efeito' => 'bonus', 'valor' => 30, 'custo' => 2],
    'dobro' => ['nome' => 'Poder máximo', 'efeito' => 'bonus', 'valor' => 100, 'custo' => 4],
    'espiar' => ['nome' => 'Sharingan', 'efeito' => 'espiar', 'custo' => 1],
    'trocar' => ['nome' => 'Troca', 'efeito' => 'trocar', 'custo' => 1],
    'foco' => ['nome' => 'Foco', 'efeito' => 'foco', 'custo' => 2],
    'escudo' => ['nome' => 'Infinito', 'efeito' => 'escudo', 'custo' => 2],
];
$k = fn($id, $g, $f, $el, $hab, $m = false) => ['id' => $id, 'grupo' => $g, 'mestra' => $m, 'elemento' => $el,
    'habilidade' => regras_hab_carta($golpes[$hab], $d), 'valores' => ['f' => $f, 'p' => 50]];
$cat = [
    'fogo95' => $k('fogo95', 'B', 99, 'fogo', 'furia'), 'vento100' => $k('vento100', 'B', 100, 'vento', 'espiar'),
    'terra60' => $k('terra60', 'C', 99, 'terra', 'dobro'), 'vento50' => $k('vento50', 'C', 50, 'vento', 'escudo'),
    'mestra' => $k('mestra', 'H', 10, 'terra', 'trocar', true), 'foco' => $k('foco', 'B', 40, 'fogo', 'foco'),
];
$f = $atr[0];
$r = regras_comparar($cat['fogo95'], $cat['vento100'], $f, $d);
ok($r['vencedor'] === 1 && $r['valores'] === [100.5, 100.0] && $r['bonus']['1'] === ['elemento'], 'fogo vence vento: +1,5% vira 99 em 100,5 e ganha de 100');
ok(regras_comparar($cat['vento100'], $cat['fogo95'], $f, $d)['vencedor'] === 2, 'vantagem vale dos dois lados (fogo 100,5 x vento 100)');
$r = regras_comparar($cat['fogo95'], $cat['vento100'], $f, $d, ['2' => ['foco' => true]]);
ok($r['vencedor'] === 2 && $r['bonus']['1'] === ['elemento_anulado'], 'Foco anula a vantagem de elemento do rival');
ok(regras_comparar($cat['mestra'], $cat['foco'], $f, $d, ['2' => ['foco' => true]])['vencedor'] === 2, 'Foco anula a Mestra do rival (compara o atributo)');
ok(regras_comparar($cat['terra60'], $cat['vento100'], $f, $d, ['1' => ['mult' => 2.0]])['vencedor'] === 1, 'Poder máximo dobra o atributo');

$e = regras_nova([], [], 50, 0, 0, $d);
$e['montes'] = ['1' => ['terra60', 'vento50'], '2' => ['vento100', 'fogo95']];
$e['vez'] = 1;
ok($e['energia'] === ['1' => 1, '2' => 1], 'energia começa em 1');
try {
    regras_jogar($e, 1, 'f', $cat, $atr, 0, $d, true);
    ok(false, 'sem energia não usa Poder máximo (custo 4)');
} catch (ErroJogo $x) {
    ok(true, 'sem energia não usa Poder máximo (custo 4)');
}
$e['energia']['1'] = 4;
$e2 = regras_jogar($e, 1, 'f', $cat, $atr, 0, $d, true); // terra 99 +3% = 102 x vento100 (vento vence terra: +1,5% = 101,5) -> 102 vence
ok($e2['ultima']['vencedor'] === 1 && $e2['ultima']['valores'] === [102.0, 101.5], 'golpe de +3% vence mesmo contra vantagem de elemento (+1,5%)');
ok($e2['energia']['1'] === 1 && $e2['energia']['2'] === 2, 'gasta energia e todos ganham +1 por rodada');
ok(in_array('terra60', $e2['usadas']['1'], true), 'carta fica marcada como já usada');
$e2['montes']['1'] = array_values(array_diff($e2['montes']['1'], ['terra60']));
array_unshift($e2['montes']['1'], 'terra60');
$e2['energia']['1'] = 5;
try {
    regras_jogar($e2, 1, 'f', $cat, $atr, 0, $d, true);
    ok(false, 'habilidade só uma vez por partida');
} catch (ErroJogo $x) {
    ok(true, 'habilidade só uma vez por partida');
}

// Espiar e trocar
$e = regras_nova([], [], 50, 0, 0, $d);
$e['montes'] = ['1' => ['vento100', 'mestra'], '2' => ['fogo95', 'terra60']];
$e['vez'] = 1;
$e = regras_usar_antes($e, 1, $cat, $d);
$v = regras_visao($e, 1, $cat, $d);
ok($v['espiada']['id'] === 'fogo95' && $v['energia'] === 0, 'Espiar mostra a carta do rival e gasta 1 de energia');
ok(regras_visao($e, 2, $cat, $d)['espiada'] === null, 'o rival não vê a carta de quem espiou');
$e = regras_jogar($e, 1, 'f', $cat, $atr, 0, $d);
ok(regras_visao($e, 1, $cat, $d)['espiada'] === null, 'espiada vale só para a rodada');
$e = regras_nova([], [], 50, 0, 0, $d);
$e['montes'] = ['1' => ['mestra', 'vento50', 'foco'], '2' => ['fogo95']];
$e['vez'] = 1;
$e = regras_usar_antes($e, 1, $cat, $d);
ok($e['montes']['1'] === ['vento50', 'foco', 'mestra'], 'Trocar manda a carta para o fim e puxa a próxima');
try {
    regras_usar_antes($e, 1, $cat, $d);
    ok(false, 'habilidade de jogada não é usada como "antes"');
} catch (ErroJogo $x) {
    ok(true, 'habilidade de jogada não é usada como "antes"');
}
// Escudo: vento50 perde para fogo95 (com bônus) mas volta para o monte
$e['energia']['1'] = 2;
$e = regras_jogar($e, 1, 'f', $cat, $atr, 0, $d, true);
ok($e['ultima']['vencedor'] === 2 && $e['ultima']['escudo'] && in_array('vento50', $e['montes']['1'], true) && $e['montes']['2'] === ['fogo95'],
    'Escudo: perdeu, mas a carta volta para o próprio monte');
$v = regras_visao($e, 2, $cat, $d);
ok($v['ultima']['hab_dele'] === ['Troca', 'Infinito'], 'o rival vê os golpes usados na rodada, pelo nome');
ok(regras_hab_carta(['nome' => 'Meteoro de Pégaso', 'efeito' => 'bonus', 'valor' => 2.4, 'custo' => 3], $d)['descricao'] === '+2,4% no atributo escolhido.', 'golpe com porcentagem própria (quebrada: 2,4%)');


// ----- Arena, sinergia e estrelas -----
$atr2 = [['id' => 'f', 'maior_vence' => true], ['id' => 'p', 'maior_vence' => true]];
$cat2 = [
    'n1' => ['id' => 'n1', 'grupo' => 'B', 'mestra' => false, 'titulo' => 'Naruto', 'valores' => ['f' => 100, 'p' => 50]],
    'n2' => ['id' => 'n2', 'grupo' => 'B', 'mestra' => false, 'titulo' => 'Naruto', 'valores' => ['f' => 10, 'p' => 10]],
    'n3' => ['id' => 'n3', 'grupo' => 'B', 'mestra' => false, 'titulo' => 'Naruto', 'valores' => ['f' => 10, 'p' => 10]],
    'd1' => ['id' => 'd1', 'grupo' => 'B', 'mestra' => false, 'titulo' => 'Dragon Ball', 'valores' => ['f' => 110, 'p' => 50]],
    'd2' => ['id' => 'd2', 'grupo' => 'B', 'mestra' => false, 'titulo' => 'Bleach', 'valores' => ['f' => 10, 'p' => 10]],
];
$d2 = ['bonus_estrela' => 1];
ok(regras_sinergia(['n1', 'n2', 'n3', 'd1', 'd2'], $cat2, [2 => 3, 3 => 6, 4 => 9, 5 => 12]) === ['Naruto' => 6], 'sinergia: 3 cartas de Naruto dão +6%, anime com 1 carta não dá');
$e = regras_nova([], [], 50, 0, 0, $d2);
ok(!isset($e['arena']), 'arena não entra nas regras (é só visual)');
$e['montes'] = ['1' => ['n1', 'n2'], '2' => ['d1', 'd2']];
$e['vez'] = 1;
$e2 = regras_jogar($e, 1, 'f', $cat2, $atr2, 0, $d2);
ok($e2['ultima']['vencedor'] === 2 && empty($e2['ultima']['extras']['1']), 'sem bônus de arena: 100 perde para 110');
ok($e2['stats']['2']['rodadas'] === 1, 'conta rodada vencida');
$e4 = $e;
$e4['sinergia']['1'] = ['Naruto' => 3];
$e4['estrelas']['1'] = ['n1' => 3];
$e4 = regras_jogar($e4, 1, 'p', $cat2, $atr2, 0, $d2);
ok($e4['ultima']['vencedor'] === 1 && $e4['ultima']['extras']['1'] === ['sinergia' => 3, 'estrelas' => 2.0], 'sinergia +3% e 3 estrelas +2% desempatam 50 x 50');
$e5 = $e;
$e5['sinergia']['1'] = ['Naruto' => 9];
$e5['estrelas']['1'] = ['n1' => 6];
$e5 = regras_jogar($e5, 1, 'p', $cat2, $atr2, 0, ['bonus_estrela' => 3]);
ok($e5['ultima']['extras']['1'] === ['sinergia' => 3, 'estrelas' => 3.0], 'sinergia e estrelas nunca passam de 3% cada');
$e6 = $e;
$e6['estrelas']['1'] = ['n1' => 6];
$e6 = regras_jogar($e6, 1, 'p', $cat2, $atr2, 0, ['bonus_estrela' => 0.6]);
ok($e6['ultima']['extras']['1'] === ['estrelas' => 3.0], '5 estrelas x 0,6% = 3%');
ok($e4['stats']['1']['sinergia'] === 1, 'conta rodada vencida com sinergia');

// ----- Energia: +1 a cada 2 rodadas; derrotas seguidas a partir da 2ª dão +1 extra -----
$d3 = $d2 + ['energia' => ['inicial' => 1, 'maximo' => 5], 'energia_cada' => 2, 'energia_sequencia' => 2];
$fortes = [];
$fracas = [];
for ($i = 0; $i < 8; $i++) {
    $cat2["f$i"] = ['id' => "f$i", 'grupo' => 'B', 'mestra' => false, 'titulo' => "X$i", 'valores' => ['f' => 90, 'p' => 90]];
    $cat2["w$i"] = ['id' => "w$i", 'grupo' => 'B', 'mestra' => false, 'titulo' => "Y$i", 'valores' => ['f' => 10, 'p' => 10]];
    $fortes[] = "f$i";
    $fracas[] = "w$i";
}
$e = regras_nova($fortes, $fracas, 50, 0, 0, ['energia' => ['inicial' => 1, 'maximo' => 5]]);
$e['montes'] = ['1' => $fortes, '2' => $fracas];
$e['vez'] = 1;
$en = [];
for ($i = 0; $i < 5; $i++) {
    $e = regras_jogar($e, 1, 'f', $cat2, $atr2, 0, $d3);
    $en[] = [$e['energia']['1'], $e['energia']['2']];
}
// rodada 1: ninguém ganha (1,1); rodada 2: +1 normal e o lado 2 perdeu 2 seguidas (+1) -> (2,3);
// rodada 3: só a 3ª derrota seguida -> (2,4); rodada 4: normal + 4ª derrota -> (3,5 no teto); rodada 5: (3,5)
ok($en === [[1, 1], [2, 3], [2, 4], [3, 5], [3, 5]], 'energia: +1 a cada 2 rodadas e +1 por derrota seguida a partir da 2ª (' . json_encode($en) . ')');
$v = regras_visao($e, 2, $cat2, $d3);
ok($v['seq_derrotas'] === 5 && $v['energia_extra'] === true, 'tela sabe da sequência de derrotas e da energia extra');
$e['montes']['2'] = array_merge(['f7'], $e['montes']['2']);
$e['montes']['1'] = array_values(array_diff($e['montes']['1'], ['f7']));
$e['energia'] = ['1' => 0, '2' => 0];
$e = regras_jogar($e, 1, 'f', $cat2, $atr2, 0, $d3); // lado 1 tira w? contra f7: 90 x 90 -> empate
$e2 = $e;
ok($e2['seq']['2'] === 5, 'empate não zera a sequência');

// Trunfo (Capitã): contra carta comum decide na hora; contra outra Capitã revela e espera o atributo
$catT = ['cap1' => ['id' => 'cap1', 'mestra' => true, 'grupo' => 'B'], 'cap2' => ['id' => 'cap2', 'mestra' => true, 'grupo' => 'C'],
    'com' => ['id' => 'com', 'mestra' => false, 'grupo' => 'E']];
$eT = ['fim' => null, 'vez' => 1, 'montes' => ['1' => ['cap1', 'com'], '2' => ['com']], 'espiada' => null];
ok(regras_trunfo($eT, 1, $catT) === null, 'trunfo contra carta comum: a rodada se decide direto');
$eT['montes']['2'] = ['cap2'];
$t = regras_trunfo($eT, 1, $catT);
ok($t && $t['trunfo'] === 1 && $t['espiada'] === 1, 'trunfo contra Capitã: revela a carta e espera o atributo');
$erro = false;
try { regras_trunfo(['montes' => ['1' => ['com'], '2' => ['cap2']]] + $eT, 1, $catT); } catch (ErroJogo $x) { $erro = true; }
ok($erro, 'sem Capitã não declara Trunfo');

// 👑 Mestre declarado contra carta que não é Mestre: nenhum atributo é escolhido nem registrado
$atrM = [['id' => 'f', 'maior_vence' => true], ['id' => 'p', 'maior_vence' => false]];
$catM = ['a1' => $c('a1', 'A', 50, 10), 'b1' => $c('b1', 'B', 90, 5), 'b2' => $c('b2', 'B', 50, 10), 'c1' => $c('c1', 'C', 10, 1),
    'm' => $c('m', 'H', 1, 99, true), 'm2' => $c('m2', 'G', 5, 50, true)];
$eM = regras_nova([], [], 50);
$eM['montes'] = ['1' => ['m', 'b2'], '2' => ['a1', 'c1']];
$eM['vez'] = 1;
$rM = regras_jogar($eM, 1, '', $catM, $atrM);
ok($rM['ultima']['vencedor'] === 2 && $rM['ultima']['motivo'] === 'grupo_a', 'Mestre declarado contra grupo A: o grupo A vence');
ok($rM['ultima']['atributo'] === null && end($rM['log'])['a'] === '', 'Mestre contra grupo A: nenhum atributo fica registrado');
$eM['montes']['2'] = ['b1', 'c1'];
$rM = regras_jogar($eM, 1, '', $catM, $atrM);
ok($rM['ultima']['vencedor'] === 1 && $rM['ultima']['motivo'] === 'mestra' && $rM['ultima']['atributo'] === null, 'Mestre declarado contra carta comum: vence sem atributo');
$rM = regras_jogar($eM, 1, 'p', $catM, $atrM);
ok($rM['ultima']['motivo'] === 'mestra' && $rM['ultima']['atributo'] === null, 'Mestre jogada por atributo: a Mestre decide e o atributo não conta');
$eM['montes']['2'] = ['m2', 'c1'];
$erro = false;
try { regras_jogar($eM, 1, '', $catM, $atrM); } catch (ErroJogo $x) { $erro = true; }
ok($erro, 'Mestre contra Mestre: precisa escolher o atributo');
$eM['montes'] = ['1' => ['b1', 'b2'], '2' => ['a1', 'c1']];
$erro = false;
try { regras_jogar($eM, 1, '', $catM, $atrM); } catch (ErroJogo $x) { $erro = true; }
ok($erro, 'sem carta Mestre não joga sem atributo');
$rN = regras_jogar($eM, 1, 'f', $catM, $atrM);
ok($rN['ultima']['atributo'] === 'f' && end($rN['log'])['a'] === 'f', 'rodada normal continua registrando o atributo');

// Sinergia de grupo (Akatsuki, Kage...): soma à do anime, com teto
$catG = ['a1' => ['id' => 'a1', 'titulo' => 'N', 'tags' => ['Akatsuki', 'Renegados']], 'a2' => ['id' => 'a2', 'titulo' => 'N', 'tags' => ['Akatsuki', 'Renegados']],
    'a3' => ['id' => 'a3', 'titulo' => 'N', 'tags' => ['Akatsuki']], 'x' => ['id' => 'x', 'titulo' => 'O', 'tags' => []]];
$sg = regras_sinergia_grupos(['a1', 'a2', 'a3', 'x'], $catG, [2 => 1, 3 => 2]);
ok($sg === ['Akatsuki' => 2, 'Renegados' => 1], 'sinergia de grupo: 3 da Akatsuki = +2%, 2 renegados = +1%');
$eG = ['sinergia' => ['1' => ['N' => 2]], 'sinergia_grupos' => ['1' => $sg], 'estrelas' => ['1' => []], 'historia' => null];
ok((regras_extras($eG, 1, 'a1', $catG, '', 0, ['sinergia_teto' => 2])['sinergia'] ?? 0) === 2, 'anime 2% + grupos 3% fica no teto do painel (2%)');
ok((regras_extras($eG, 1, 'a3', $catG, '', 0, ['sinergia_teto' => 5])['sinergia'] ?? 0) === 3, 'anime 2% + Akatsuki 2% = 4%, mas para em 3%');
ok((regras_extras(['sinergia' => ['1' => ['N' => 3]]] + $eG, 1, 'a1', $catG, '', 0, ['sinergia_teto' => 9])['sinergia'] ?? 0) === 3, 'anime 3% + grupos 3% com teto 9 no painel: vale 3% (nunca passa)');
ok(!isset(regras_extras($eG, 1, 'x', $catG, '', 0, ['sinergia_teto' => 6])['sinergia']), 'carta sem grupo e de outro anime não ganha nada');

echo $falhas ? "\n$falhas teste(s) falharam.\n" : "\nTodos os testes passaram.\n";
exit($falhas ? 1 : 0);
