<?php
// Prêmio de login diário: 7 dias seguidos, um resgate por dia, sequência zera quando falta um dia, carta no 7º.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/login_diario_test.php http://127.0.0.1:8099
// Precisa rodar no computador do banco (volta a data do último resgate direto no banco para simular os dias).
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/extras.php';

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8099', '/');
$falhas = 0;
function ok(bool $c, string $msg): void
{
    global $falhas;
    echo ($c ? '  ok  ' : 'FALHOU ') . $msg . "\n";
    $falhas += $c ? 0 : 1;
}
function chamar(string $jar, string $acao, ?array $dados = null, bool $comCabecalho = true): array
{
    global $base;
    $ch = curl_init("$base/api/extras.php?acao=$acao");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar]);
    if ($dados !== null) {
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($dados),
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $comCabecalho ? ['X-Cartas: 1'] : [])]);
    }
    $r = json_decode((string)curl_exec($ch), true) ?? ['ok' => false, 'erro' => 'sem JSON'];
    unset($ch);
    return $r;
}
function cadastrar(string $jar, string $nome): int
{
    global $base;
    $ch = curl_init("$base/api/conta.php?acao=cadastro");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['nome' => $nome, 'email' => strtolower($nome) . '@teste.com', 'senha' => 'segredo1']),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Cartas: 1']]);
    $r = json_decode((string)curl_exec($ch), true);
    unset($ch);
    return (int)$r['usuario']['id'];
}
function moedas(int $uid): int
{
    return (int)db()->query("SELECT moedas FROM usuarios WHERE id = $uid")->fetchColumn();
}
function voltar_um_dia(int $uid, int $dias = 1): void
{
    $d = (new DateTimeImmutable(hoje()))->modify("-$dias day")->format('Y-m-d');
    db()->prepare('UPDATE login_diario SET ultimo = ? WHERE usuario_id = ?')->execute([$d, $uid]);
}

$premios = config('login_diario');
$s = substr((string)(int)(microtime(true) * 10), -7);
$jar = tempnam(sys_get_temp_dir(), 'jar');
$uid = cadastrar($jar, "Ld$s");

$e = chamar($jar, 'login_diario');
ok($e['ok'] && $e['dia'] === 1 && $e['pode'] && !$e['perdeu'] && count($e['premios']) === 7, 'conta nova: dia 1, pode pegar, 7 prêmios');
ok($e['premios'][6]['carta'] === 'epica' && $e['premios'][6]['moedas'] > $e['premios'][5]['moedas'], 'o 7º dia é o maior (moedas + carta Épica)');
$nov = chamar($jar, 'novidades');
ok(isset($nov['login']) && $nov['login']['pode'], 'novidades do Início trazem o login diário');

ok(!chamar($jar, 'login_resgatar', [], false)['ok'], 'resgatar sem o cabeçalho X-Cartas é recusado');
$m0 = moedas($uid);
$r = chamar($jar, 'login_resgatar', []);
ok($r['ok'] && $r['dia'] === 1 && $r['moedas'] === $premios[1]['moedas'] && moedas($uid) === $m0 + $premios[1]['moedas'], 'dia 1 pago: ' . $premios[1]['moedas'] . ' moedas');
ok($r['login']['pegou_hoje'] && !$r['login']['pode'] && $r['login']['dia'] === 1, 'depois de pegar: já pegou hoje');
$r2 = chamar($jar, 'login_resgatar', []);
ok(!$r2['ok'] && str_contains($r2['erro'], 'já pegou') && moedas($uid) === $m0 + $premios[1]['moedas'], 'não paga duas vezes no mesmo dia');

// Dias seguidos até o 7º
for ($d = 2; $d <= 7; $d++) {
    voltar_um_dia($uid);
    $e = chamar($jar, 'login_diario');
    $antes = moedas($uid);
    $r = chamar($jar, 'login_resgatar', []);
    ok($e['dia'] === $d && $r['ok'] && $r['dia'] === $d && moedas($uid) === $antes + $premios[$d]['moedas'], "dia $d seguido: " . $premios[$d]['moedas'] . ' moedas');
}
$cat = db()->prepare('SELECT raridade, mestra FROM cartas WHERE id = ?');
$cat->execute([$r['carta'] ?? '']);
$c = $cat->fetch();
ok($c && $c['raridade'] === 'epica' && !(int)$c['mestra'], 'dia 7 deu uma carta Épica (não Capitã): ' . ($r['carta'] ?? '?'));
$q = db()->prepare('SELECT quantidade FROM colecao WHERE usuario_id = ? AND carta_id = ?');
$q->execute([$uid, $r['carta'] ?? '']);
ok((int)$q->fetchColumn() >= 1, 'a carta entrou na coleção');
ok($r['login']['semanas'] === 1 && $r['login']['total'] === 7, 'contou 1 semana completa e 7 resgates');

// Depois do 7º, recomeça no dia 1
voltar_um_dia($uid);
$e = chamar($jar, 'login_diario');
ok($e['dia'] === 1 && $e['pode'] && !$e['perdeu'], 'depois do 7º dia a sequência recomeça no dia 1');
chamar($jar, 'login_resgatar', []);
voltar_um_dia($uid);
chamar($jar, 'login_resgatar', []);

// Faltou um dia: volta para o dia 1 e avisa
voltar_um_dia($uid, 2);
$e = chamar($jar, 'login_diario');
ok($e['dia'] === 1 && $e['perdeu'], 'faltou um dia: volta para o dia 1 e avisa que perdeu');
$r = chamar($jar, 'login_resgatar', []);
ok($r['ok'] && $r['dia'] === 1 && $r['moedas'] === $premios[1]['moedas'], 'paga o prêmio do dia 1 de novo');

// Dois pedidos ao mesmo tempo: só um paga
voltar_um_dia($uid);
$antes = moedas($uid);
$mh = curl_multi_init();
$hs = [];
for ($i = 0; $i < 4; $i++) {
    $h = curl_init("$base/api/extras.php?acao=login_resgatar");
    curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_POST => true, CURLOPT_POSTFIELDS => '{}',
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Cartas: 1']]);
    curl_multi_add_handle($mh, $h);
    $hs[] = $h;
}
do { curl_multi_exec($mh, $rodando); curl_multi_select($mh); } while ($rodando);
$oks = 0;
foreach ($hs as $h) { $oks += (json_decode(curl_multi_getcontent($h), true)['ok'] ?? false) ? 1 : 0; }
ok($oks === 1 && moedas($uid) === $antes + $premios[2]['moedas'], "4 pedidos ao mesmo tempo: só 1 pagou ($oks)");

echo $falhas ? "\n$falhas falha(s)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
