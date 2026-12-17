<?php
// Equilíbrio: o que decide cada rodada, simulador e alertas do painel.
// Uso: php tests/equilibrio_test.php  (não precisa de servidor; APAGA as partidas simuladas no fim)
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/simulador.php';

$falhas = 0;
function ok(bool $c, string $msg): void
{
    global $falhas;
    echo ($c ? '  ok  ' : 'FALHOU ') . $msg . "\n";
    $falhas += $c ? 0 : 1;
}

// 1) bônus decisivo: 50 x 52 em Força; a carta 1 com +5% de sinergia vira 52,5 e vence -> sinergia decidiu
$a = ['id' => 'forca', 'maior_vence' => true];
$c1 = ['valores' => ['forca' => 50], 'mestra' => false, 'grupo' => 'C', 'elemento' => null];
$c2 = ['valores' => ['forca' => 52], 'mestra' => false, 'grupo' => 'C', 'elemento' => null];
$mods = ['1' => ['extras' => ['sinergia' => 5]], '2' => []];
$r = regras_comparar($c1, $c2, $a, [], $mods);
$x = regras_bonus_decisivos($c1, $c2, $a, [], $mods, $r);
ok($r['vencedor'] === 1 && $x['p'] === ['sinergia'] && $x['d'] === ['sinergia'], 'sinergia que vira a rodada conta como decisiva');
$c2['valores']['forca'] = 40;
$r = regras_comparar($c1, $c2, $a, [], $mods);
$x = regras_bonus_decisivos($c1, $c2, $a, [], $mods, $r);
ok($x['p'] === ['sinergia'] && $x['d'] === [], 'sinergia que não muda nada só aparece como presente');
ok(regras_bonus_decisivos($c1, $c2, $a, [], ['1' => [], '2' => []], $r) === [], 'sem bônus: nada gravado');
$mods = ['1' => ['mult' => 1.1], '2' => []];
$c2['valores']['forca'] = 53;
$r = regras_comparar($c1, $c2, $a, [], $mods);
ok(regras_bonus_decisivos($c1, $c2, $a, [], $mods, $r)['d'] === ['golpe'], 'golpe de +10% que vira a rodada é decisivo');

// 2) intervalo de confiança
[$lo, $hi] = stat_wilson(50, 100);
ok($lo > 39 && $lo < 41 && $hi > 59 && $hi < 61, "Wilson 50/100 = {$lo}–{$hi}");
[$lo] = stat_wilson(9, 10);
ok($lo < 70, "poucos jogos não acendem alerta: 9/10 tem piso $lo%");

// 3) deck da simulação respeita as regras
$cat = catalogo();
$okDeck = true;
for ($i = 0; $i < 200; $i++) {
    $d = sim_deck(['tema', 'meio', 'livre'][$i % 3]);
    $m = count(array_filter($d, fn($c) => !empty($cat[$c]['mestra'])));
    $dv = count(array_filter($d, fn($c) => $cat[$c]['raridade'] === 'divina'));
    $okDeck = $okDeck && count($d) === 12 && count(array_unique($d)) === 12 && $m <= 1 && $dv <= 1;
}
ok($okDeck, 'decks simulados: 12 cartas diferentes, no máximo 1 Mestre e 1 Divina');
$foco = array_key_first($cat);
ok(in_array($foco, sim_deck('livre', null, $foco), true), 'carta escolhida entra sempre no deck');
$an = $cat[$foco]['titulo'];
ok(count(array_filter(sim_deck('meio', $an), fn($c) => $cat[$c]['titulo'] === $an)) >= 6 || count(array_filter($cat, fn($c) => $c['titulo'] === $an)) < 6, 'deck meio a meio tem 6 do anime');

// 4) simulação grava partidas e rodadas com bônus, motivo e quem começou
sim_apagar();
$r = sim_rodar(150, ['decks' => 'misto', 'estrelas' => true]);
ok($r['feitas'] === 150 && $r['vitorias_lado1'] + $r['vitorias_lado2'] + $r['empates'] === 150, "150 partidas simuladas em {$r['segundos']} s");
$q = db()->query("SELECT COUNT(*) n, SUM(bonus IS NOT NULL) b, SUM(motivo = 'mestra') m FROM stat_rodadas WHERE modo = 'simulacao'")->fetch();
ok((int)$q['n'] > 150 * 10 && (int)$q['b'] > 0, "rodadas gravadas: {$q['n']}, com bônus: {$q['b']}, vencidas pela Mestre: {$q['m']}");
ok((int)db()->query("SELECT COUNT(*) FROM stat_partidas WHERE modo = 'simulacao' AND comecou IN (1, 2) AND partida_id < 0")->fetchColumn() === 150,
    'partidas simuladas com id negativo e quem começou');
$valendo = stat_relatorio('valendo', 0);
$sim = stat_relatorio('simulacao', 0, true);
ok(!in_array('simulacao', array_column($valendo['totais']['por_modo'], 'modo'), true), 'simulação fica fora de "Tudo que vale"');
ok($sim['totais']['partidas'] === 150, 'filtro "Simulação" mostra as 150');

// 5) alertas
$al = stat_alertas('simulacao', 0, true);
ok(isset($al['alertas'], $al['bonus'], $al['mestre'], $al['raridades']) && $al['totais']['partidas'] === 150, 'relatório de alertas montado');
$tipos = array_column($al['bonus'], 'bonus');
ok(in_array('sinergia', $tipos, true) && in_array('estrelas', $tipos, true), 'bônus medidos: ' . implode(', ', $tipos));
$pesoOk = true;
for ($i = 1; $i < count($al['alertas']); $i++) {
    $pesoOk = $pesoOk && $al['alertas'][$i - 1]['peso'] >= $al['alertas'][$i]['peso'];
}
ok($pesoOk, 'alertas do mais grave para o menos grave (' . count($al['alertas']) . ')');
$passo = (int)config('balanceamento')['passo_max'];
$cuidado = true;
foreach ($al['alertas'] as $x) {
    foreach ($x['ajuste'] ?? [] as $k => $v) {
        $atual = str_starts_with($k, 'golpe_') ? (int)($cat[$x['id']]['habilidade'][$k === 'golpe_valor' ? 'valor' : 'custo'] ?? 0) : (int)$cat[$x['id']]['valores'][$k];
        $cuidado = $cuidado && abs($v - $atual) <= $passo && $v >= 1 && $v <= 99;
    }
}
ok($cuidado, "sugestões mexem no máximo $passo pontos");
$focoR = sim_rodar(60, ['carta' => $foco]);
$det = stat_detalhe('carta', $foco, 'simulacao', 0, true);
ok($det['partidas'] >= 60, "simular com uma carta: ela aparece em {$det['partidas']} partidas");

// 6) partida normal também grava o que decidiu a rodada
$e = sim_partida(sim_deck('tema'), sim_deck('livre'));
ok(!empty($e['fim']) && count(array_filter($e['log'], fn($l) => isset($l['bd']))) > 0, 'log da partida tem os bônus de cada rodada');

ok(sim_apagar() > 0 && sim_total() === 0, 'apagar simulações');
echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
