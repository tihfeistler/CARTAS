<?php
// Ajustes de balanceamento pelo painel: salvar, limites, desfazer na ordem, histórico com antes/depois e o instalar.php
// reaplicando o ajuste por cima do cartas.json. No fim desfaz e apaga tudo o que criou.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/ajustes_test.php http://127.0.0.1:8099
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8099', '/');
$falhas = 0;
function ok(bool $c, string $msg): void
{
    global $falhas;
    echo ($c ? '  ok  ' : 'FALHOU ') . $msg . "\n";
    $falhas += $c ? 0 : 1;
}
function chamar(string $jar, string $arq, string $acao, ?array $dados = null, array $get = []): array
{
    global $base;
    $ch = curl_init("$base/api/$arq.php?acao=$acao" . ($get ? '&' . http_build_query($get) : ''));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar]);
    if ($dados !== null) {
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($dados),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Cartas: 1']]);
    }
    $r = json_decode((string)curl_exec($ch), true) ?? ['ok' => false, 'erro' => 'sem JSON'];
    unset($ch);
    return $r;
}
function valores(string $id): array
{
    $st = db()->prepare('SELECT valores, habilidade FROM cartas WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    return ['v' => json_decode($r['valores'], true), 'h' => json_decode((string)$r['habilidade'], true)];
}

$s = substr((string)(int)(microtime(true) * 10), -7);
$adm = tempnam(sys_get_temp_dir(), 'jar');
$jog = tempnam(sys_get_temp_dir(), 'jar');
chamar($adm, 'conta', 'cadastro', ['nome' => "Aj$s", 'email' => "aj$s@teste.com", 'senha' => 'segredo1']);
chamar($jog, 'conta', 'cadastro', ['nome' => "Ajb$s", 'email' => "ajb$s@teste.com", 'senha' => 'segredo1']);
exec('php ' . escapeshellarg(__DIR__ . '/../instalar.php') . ' ' . escapeshellarg("admin=Aj$s"));

// uma carta ativa com golpe e sem ajuste anterior
$id = (string)db()->query("SELECT id FROM cartas WHERE ativa = 1 AND JSON_EXTRACT(habilidade, '$.valor') > 0
    AND id NOT IN (SELECT carta_id FROM carta_ajustes) ORDER BY id LIMIT 1")->fetchColumn();
$orig = valores($id);
$atr = 'forca';
$v0 = (int)$orig['v'][$atr];
$novo = $v0 > 50 ? $v0 - 4 : $v0 + 4;
$golpe0 = (float)$orig['h']['valor'];
$gmax = 3.0; // regra do Tiago (18/12): nenhum bônus passa de 3%
$golpeNovo = $golpe0 > 1 ? round($golpe0 - 0.3, 1) : 2.4; // golpe com uma casa decimal (vale 2,4%)

ok(!chamar($jog, 'admin', 'ajustar', ['carta' => $id, 'valores' => [$atr => $novo]])['ok'], 'conta comum não ajusta');

$r = chamar($adm, 'admin', 'ajustes', null, ['carta' => $id]);
ok($r['ok'] && $r['atual'][$atr] === $v0 && (float)$r['atual']['golpe_valor'] === $golpe0, 'mostra os valores atuais (atributo e golpe)');
ok(array_map('floatval', $r['limites']['golpe_valor']) === [0.1, $gmax], 'limite do golpe: de 0,1 a 3%');

ok(!chamar($adm, 'admin', 'ajustar', ['carta' => $id, 'valores' => [$atr => 150]])['ok'], 'recusa atributo acima de 99');
ok(!chamar($adm, 'admin', 'ajustar', ['carta' => $id, 'valores' => ['golpe_valor' => $gmax + 1]])['ok'], 'recusa golpe acima do teto');
ok(!chamar($adm, 'admin', 'ajustar', ['carta' => $id, 'valores' => ['xyz' => 5]])['ok'], 'recusa campo desconhecido');
$r = chamar($adm, 'admin', 'ajustar', ['carta' => $id, 'valores' => [$atr => $v0]]);
ok(!$r['ok'] && str_contains($r['erro'] ?? '', 'Nada mudou'), 'sem mudança não grava');

// rodadas "antes" (fora do período do ajuste) para o histórico
$antes = date('Y-m-d H:i:s', time() - 3600);
$ins = db()->prepare("INSERT INTO stat_rodadas (partida_id, criado, modo, carta1, carta2, atributo, escolheu, vencedor, humano1, humano2)
    VALUES (0, ?, 'ia', ?, 'x', ?, 1, ?, 1, 0)");
foreach ([1, 1, 1, 2] as $venc) {
    $ins->execute([$antes, $id, $atr, $venc]);
}
db()->prepare("INSERT INTO stat_rodadas (partida_id, criado, modo, carta1, carta2, atributo, escolheu, vencedor, humano1, humano2)
    VALUES (0, ?, 'treino', ?, 'x', ?, 1, 1, 1, 0)")->execute([$antes, $id, $atr]);

$r = chamar($adm, 'admin', 'ajustar', ['carta' => $id, 'valores' => [$atr => $novo, 'golpe_valor' => $golpeNovo], 'motivo' => 'teste']);
ok($r['ok'] && $r['mudou'] === 2, 'salva 2 mudanças');
ok(($r['atual'][$atr] ?? null) === $novo, 'devolve os valores novos');
$x = valores($id);
ok((int)$x['v'][$atr] === $novo && (float)$x['h']['valor'] === $golpeNovo, 'carta mudou no banco (golpe quebrado)');
$cat = array_values(array_filter(catalogo(), fn($c) => $c['id'] === $id))[0] ?? null;
ok($cat && (int)$cat['valores'][$atr] === $novo, 'catálogo do jogo já usa o valor novo');

// rodada "depois"
db()->prepare("INSERT INTO stat_rodadas (partida_id, criado, modo, carta1, carta2, atributo, escolheu, vencedor, humano1, humano2)
    VALUES (0, ?, 'ia', 'x', ?, ?, 1, 2, 1, 1)")->execute([date('Y-m-d H:i:s'), $id, $atr]);

$h = chamar($adm, 'admin', 'ajustes', null, ['carta' => $id])['ajustes'];
$ha = array_values(array_filter($h, fn($a) => $a['campo'] === $atr))[0] ?? null;
ok($ha && $ha['antes'] === $v0 && $ha['depois'] === $novo && $ha['motivo'] === 'teste' && $ha['admin'] === "Aj$s", 'histórico guarda antes, depois, motivo e quem');
ok($ha && $ha['antes_stats']['geral']['n'] === 4 && $ha['antes_stats']['geral']['taxa'] == 75, 'antes: 4 rodadas, 75% (Treino fora)');
ok($ha && $ha['antes_stats']['atributo']['n'] === 4, 'antes no atributo');
ok($ha && $ha['depois_stats']['geral']['n'] === 1 && $ha['depois_stats']['geral']['taxa'] == 100, 'depois: conta o lado 2 humano');
$todos = chamar($adm, 'admin', 'ajustes')['ajustes'];
ok(count(array_filter($todos, fn($a) => $a['carta'] === $id)) === 2, 'aba geral lista os ajustes');

// segundo ajuste no mesmo atributo: desfazer precisa ir do mais novo para o mais antigo
$r2 = chamar($adm, 'admin', 'ajustar', ['carta' => $id, 'valores' => [$atr => $novo + 1]]);
ok($r2['ok'], 'segundo ajuste');
$h = chamar($adm, 'admin', 'ajustes', null, ['carta' => $id])['ajustes'];
$ids = array_column(array_filter($h, fn($a) => $a['campo'] === $atr), 'id');
rsort($ids);
ok(!chamar($adm, 'admin', 'desfazer_ajuste', ['id' => $ids[1]])['ok'], 'não desfaz o mais antigo antes do mais novo');

// instalar.php recarrega o cartas.json e reaplica os ajustes
exec('php ' . escapeshellarg(__DIR__ . '/../instalar.php'), $saida);
$x = valores($id);
ok((int)$x['v'][$atr] === $novo + 1 && (float)$x['h']['valor'] === $golpeNovo, 'instalar.php mantém os ajustes');

ok(chamar($adm, 'admin', 'desfazer_ajuste', ['id' => $ids[0]])['ok'], 'desfaz o mais novo');
ok((int)valores($id)['v'][$atr] === $novo, 'volta ao valor do 1º ajuste');
ok(!chamar($adm, 'admin', 'desfazer_ajuste', ['id' => $ids[0]])['ok'], 'não desfaz duas vezes');
ok(chamar($adm, 'admin', 'desfazer_ajuste', ['id' => $ids[1]])['ok'], 'desfaz o 1º');
$g = array_values(array_filter($h, fn($a) => $a['campo'] === 'golpe_valor'))[0];
ok(chamar($adm, 'admin', 'desfazer_ajuste', ['id' => $g['id']])['ok'], 'desfaz o golpe');
$x = valores($id);
ok((int)$x['v'][$atr] === $v0 && (float)$x['h']['valor'] === $golpe0, 'carta voltou ao original');
exec('php ' . escapeshellarg(__DIR__ . '/../instalar.php'));
ok((int)valores($id)['v'][$atr] === $v0, 'desfeito não é reaplicado pelo instalar.php');

// golpe sem força (espiar, foco...) só deixa mexer no custo
$semForca = (string)db()->query("SELECT id FROM cartas WHERE ativa = 1 AND habilidade IS NOT NULL
    AND COALESCE(JSON_EXTRACT(habilidade, '$.valor'), 0) = 0 LIMIT 1")->fetchColumn();
$r = chamar($adm, 'admin', 'ajustes', null, ['carta' => $semForca]);
ok($semForca !== '' && !isset($r['atual']['golpe_valor']) && isset($r['atual']['golpe_custo']), 'golpe sem força: só o custo aparece');
ok(!chamar($adm, 'admin', 'ajustar', ['carta' => $semForca, 'valores' => ['golpe_valor' => 3]])['ok'], 'golpe sem força: recusa força');

// limpeza
db()->prepare('DELETE FROM carta_ajustes WHERE carta_id = ?')->execute([$id]);
db()->prepare('DELETE FROM stat_rodadas WHERE partida_id = 0 AND (carta1 = ? OR carta2 = ?)')->execute([$id, $id]);

echo $falhas ? "\n$falhas falha(s)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
