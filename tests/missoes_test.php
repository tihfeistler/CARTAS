<?php
// Missões da semana e de nível.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/missoes_test.php http://127.0.0.1:8099
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/partida.php';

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
    return json_decode((string)curl_exec($ch), true) ?? ['ok' => false, 'erro' => 'sem JSON'];
}
require_once __DIR__ . '/../lib/extras.php';
$s = substr((string)(int)(microtime(true) * 10), -7);
$jar = tempnam(sys_get_temp_dir(), 'jar');
$uid = chamar($jar, 'conta', 'cadastro', ['nome' => "Ms$s", 'email' => "ms$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];

$j = chamar($jar, 'extras', 'missoes', null);
$sem = $j['semanais'];
ok(count($sem) === 5 && count(array_filter($sem, fn($m) => $m['bau'])) === 1, '4 missões da semana + baú da semana');
ok(count($j['diarias']) === 4 && !array_filter($j['diarias'], fn($d) => $d['idx'] >= 10), 'as do dia continuam 3 + baú, sem misturar com as da semana');
ok(count($j['nivel']) === 14 && !array_filter($j['nivel'], fn($m) => $m['liberada']), 'missões de nível: 14, nenhuma liberada no nível 1');

$obj = $sem[0]['objetivo'];
missoes_registrar($uid, $obj, 1000);
$j = chamar($jar, 'extras', 'missoes', null);
$m = array_values(array_filter($j['semanais'], fn($x) => $x['idx'] === $sem[0]['idx']))[0];
ok($m['progresso'] === $m['meta'], "progresso da semana conta ($obj)");
$m0 = (int)usuario($uid)['moedas'];
$r = chamar($jar, 'extras', 'resgatar_diaria', ['idx' => $m['idx']]);
ok($r['ok'] && (int)usuario($uid)['moedas'] - $m0 === $m['premio'], 'resgatou a missão da semana');
$bau = array_values(array_filter(semanais_do_jogador($uid), fn($x) => $x['bau']))[0];
ok($bau['progresso'] === 1 && !chamar($jar, 'extras', 'resgatar_diaria', ['idx' => 10])['ok'], 'baú da semana conta 1 de 4 e ainda está trancado');

db()->prepare('UPDATE usuarios SET xp = 600 WHERE id = ?')->execute([$uid]); // nível 4
$j = chamar($jar, 'extras', 'missoes', null);
$lib = array_values(array_column(array_filter($j['nivel'], fn($m) => $m['liberada']), 'id'));
ok($lib === ['n2', 'n3', 'n4'] && $j['meu_nivel'] === 4, 'nível 4 libera as missões dos níveis 2, 3 e 4');
ok(!chamar($jar, 'extras', 'resgatar_nivel', ['id' => 'n4'])['ok'], 'incompleta não resgata');
missoes_registrar($uid, 'vencer_historia', 3);
missoes_registrar($uid, 'vencer_dificil', 9); // n10 ainda bloqueada: não conta
$antes = colecao($uid);
$m0 = (int)usuario($uid)['moedas'];
$r = chamar($jar, 'extras', 'resgatar_nivel', ['id' => 'n4']);
$c = catalogo()[$r['premio']['carta'] ?? ''] ?? null;
ok($r['ok'] && (int)usuario($uid)['moedas'] - $m0 === 200 && $c && $c['raridade'] === 'rara' && empty($antes[$c['id']]), 'nível 4: 200 moedas + carta rara nova (' . ($c['nome'] ?? '?') . ')');
ok(!chamar($jar, 'extras', 'resgatar_nivel', ['id' => 'n4'])['ok'], 'não resgata duas vezes');
db()->prepare('UPDATE usuarios SET xp = 99999 WHERE id = ?')->execute([$uid]);
$n10 = array_values(array_filter(nm_lista($uid), fn($m) => $m['id'] === 'n10'))[0];
ok($n10['liberada'] && $n10['progresso'] === 0, 'progresso de nível só conta depois de liberar');

// Nível máximo 40
require_once __DIR__ . '/../lib/nivel.php';
$t = xp_total_max();
ok(xp_nivel(99999)['nivel'] === 40 && xp_nivel(99999)['max'] && xp_nivel($t - 1)['nivel'] === 39 && xp_nivel($t)['nivel'] === 40, "nível máximo 40 (precisa $t XP)");
db()->prepare('UPDATE usuarios SET xp = ? WHERE id = ?')->execute([$t - 10, $uid]);
$m0 = (int)usuario($uid)['moedas'];
[$g, $sub, $md] = xp_ganhar($uid, 'vitorias');
ok($g === 10 && $sub === 1 && $md === 100 && (int)usuario($uid)['xp'] === $t, 'chega no 40: ganha só o XP que falta e o prêmio do nível');
[$g, $sub, $md] = xp_ganhar($uid, 'vitorias');
ok($g === 0 && $sub === 0 && $md === 0 && (int)usuario($uid)['xp'] === $t && (int)usuario($uid)['moedas'] - $m0 === 100, 'no 40 não ganha mais XP, nível nem moedas');
$nv = array_values(array_filter(nm_lista($uid), fn($m) => $m['id'] === 'n40'))[0];
ok($nv['liberada'] && $nv['carta_raridade'] === 'mitica', 'missão do nível 40 libera e dá carta mítica');

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
