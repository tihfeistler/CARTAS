<?php
// Fila do Online com vários jogadores ao mesmo tempo: ninguém pode receber erro do banco (deadlock)
// nem cair em duas partidas. Uso: PHP_CLI_SERVER_WORKERS=8 php -S 127.0.0.1:8099 e depois: php tests/fila_concorrencia_test.php http://127.0.0.1:8099
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
$base = rtrim($argv[1] ?? 'http://127.0.0.1:8099', '/');
$falhas = 0;
function ok(bool $c, string $msg): void
{
    global $falhas;
    echo ($c ? '  ok  ' : 'FALHOU ') . $msg . "\n";
    $falhas += $c ? 0 : 1;
}
function req(string $jar, string $arq, string $acao, ?array $dados = null)
{
    global $base;
    $ch = curl_init("$base/api/$arq.php?acao=$acao");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar]);
    if ($dados !== null) {
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($dados),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Cartas: 1']]);
    }
    return $ch;
}
$N = (int)($argv[2] ?? 12);
db()->exec('DELETE FROM fila');
$s = substr((string)(int)(microtime(true) * 10), -6);
$jars = $uids = [];
for ($i = 0; $i < $N; $i++) {
    $jars[$i] = tempnam(sys_get_temp_dir(), 'jar');
    $ch = req($jars[$i], 'conta', 'cadastro', ['nome' => "Fc$i$s", 'email' => "fc$i$s@teste.com", 'senha' => 'segredo1']);
    $uids[$i] = json_decode((string)curl_exec($ch), true)['usuario']['id'];
    unset($ch); // o cookie só é gravado no arquivo quando a conexão fecha
}
db()->exec('UPDATE usuarios SET pontos = 1000 WHERE id IN (' . implode(',', $uids) . ')');
$erros = 0;
$partida = [];
for ($volta = 0; $volta < 6; $volta++) {
    $mh = curl_multi_init();
    $hs = [];
    foreach ($jars as $i => $jar) {
        if (isset($partida[$i])) {
            continue;
        }
        $hs[$i] = req($jar, 'online', $volta === 0 ? 'entrar_fila' : 'status_fila', $volta === 0 ? [] : null);
        curl_multi_add_handle($mh, $hs[$i]);
    }
    do {
        curl_multi_exec($mh, $rodando);
        curl_multi_select($mh);
    } while ($rodando);
    foreach ($hs as $i => $h) {
        $r = json_decode((string)curl_multi_getcontent($h), true);
        curl_multi_remove_handle($mh, $h);
        if (!($r['ok'] ?? false)) {
            $erros++;
        } elseif (!empty($r['partida'])) {
            $partida[$i] = (int)$r['partida'];
        }
    }
}
ok($erros === 0, "nenhum erro com $N jogadores procurando ao mesmo tempo ($erros erros)");
ok(count($partida) === $N, count($partida) . " de $N acharam partida");
$porPartida = array_count_values($partida);
ok($porPartida && max($porPartida) === 2 && min($porPartida) === 2, 'cada partida tem exatamente 2 jogadores');
$st = db()->query('SELECT j1, j2 FROM partidas WHERE status = \'andamento\' AND (j1 IN (' . implode(',', $uids) . ') OR j2 IN (' . implode(',', $uids) . '))');
$cont = [];
foreach ($st->fetchAll() as $p) {
    $cont[$p['j1']] = ($cont[$p['j1']] ?? 0) + 1;
    if ($p['j2']) {
        $cont[$p['j2']] = ($cont[$p['j2']] ?? 0) + 1;
    }
}
ok($cont && max($cont) === 1, 'ninguém ficou em duas partidas');
db()->exec("UPDATE partidas SET status = 'fim' WHERE j1 IN (" . implode(',', $uids) . ')');
echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
