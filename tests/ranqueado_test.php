<?php
// Ranqueado com temporadas: divisões, prêmios exclusivos, encerramento e reinício dos pontos.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/colecao_test.php http://127.0.0.1:8099
// Precisa rodar no computador do banco (dá cartas direto no banco). Para ir rápido: 'pausa_ia' => 0 no config.local.php.
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';
require __DIR__ . '/../lib/extras.php';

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
require __DIR__ . '/../lib/ranqueado.php';

$s = substr((string)(int)(microtime(true) * 10), -7);
$jar = [];
$uid = [];
foreach (['a', 'b', 'c'] as $k) {
    $jar[$k] = tempnam(sys_get_temp_dir(), 'jar');
    $r = chamar($jar[$k], 'conta', 'cadastro', ['nome' => "Rq$k$s", 'email' => "rq$k$s@teste.com", 'senha' => 'segredo1']);
    $uid[$k] = $r['usuario']['id'];
}
exec('php ' . escapeshellarg(__DIR__ . '/../instalar.php') . ' ' . escapeshellarg("admin=Rqa$s"));

ok(rq_divisao(1000)['rotulo'] === 'Bronze IV' && rq_divisao(1399)['rotulo'] === 'Bronze I' && rq_divisao(1400)['rotulo'] === 'Prata IV' && rq_divisao(1850)['rotulo'] === 'Ouro IV' && rq_divisao(3100)['rotulo'] === 'Grão-Mestre', 'divisões e níveis pelos pontos (400 por divisão)');
ok(rq_pontos_partida(1000, 1000, 'vitorias') === 18 && rq_pontos_partida(1000, 1000, 'derrotas') === -12, 'rival do mesmo nível: +18 / −12');
ok(rq_pontos_partida(1000, 1400, 'derrotas') === -8 && rq_pontos_partida(1000, 600, 'derrotas') === -16, 'perder para mais forte tira 8; para mais fraco, 16');
ok(rq_pontos_partida(1000, 1400, 'vitorias') === 24 && rq_pontos_partida(1000, 600, 'vitorias') === 12 && rq_pontos_partida(1000, 900, 'empates') === 0, 'vencer mais forte dá 24; mais fraco, 12');
ok(rq_divisao(980)['rotulo'] === 'Bronze IV' && rq_divisao(2999)['proxima']['nome'] === 'Grão-Mestre', 'abaixo de 1000 continua Bronze IV; Diamante I sobe para Grão-Mestre');
$d = rq_divisao(1575);
ok($d['rotulo'] === 'Prata III' && $d['proxima']['nome'] === 'Prata II' && $d['proxima']['faltam'] === 25 && $d['progresso'] === 75, 'progresso até o próximo nível (1575 = Prata III: faltam 25 para Prata II)');

db()->prepare('UPDATE usuarios SET pontos = ?, jogos_temporada = ?, moedas = 0 WHERE id = ?')->execute([2700, 3, $uid['a']]);
db()->prepare('UPDATE usuarios SET pontos = ?, jogos_temporada = ?, moedas = 0 WHERE id = ?')->execute([1500, 1, $uid['b']]);
db()->prepare('UPDATE usuarios SET pontos = ?, jogos_temporada = 0, moedas = 0 WHERE id = ?')->execute([1300, $uid['c']]);

$t = chamar($jar['a'], 'conta', 'ranking');
ok($t['ok'] && !empty($t['temporada']['nome']) && $t['temporada']['segundos_restantes'] > 0, 'temporada em andamento: ' . ($t['temporada']['nome'] ?? '?'));
ok($t['eu']['divisao']['id'] === 'diamante' && $t['eu']['jogos'] === 3, 'minha divisão: Diamante (2700)');
$nomes = array_column($t['ranking'], 'nome');
ok(in_array("Rqa$s", $nomes, true) && !in_array("Rqc$s", $nomes, true), 'ranking da temporada só tem quem jogou ranqueado');
$dia = array_values(array_filter($t['divisoes'], fn($x) => $x['id'] === 'diamante'))[0];
ok(count($dia['premio']['itens']) === 5 && $dia['premio']['itens'][0]['nome'] !== '', 'prêmios mostram os itens exclusivos');

$r = chamar($jar['a'], 'loja', 'comprar_visual', ['tipo' => 'verso', 'id' => 'temporada-ouro']);
ok(!$r['ok'] && str_contains($r['erro'] ?? '', 'exclusivo'), 'verso exclusivo não se compra na Loja');
$vis = chamar($jar['a'], 'loja', 'visuais');
$vo = array_values(array_filter($vis['versos'], fn($v) => $v['id'] === 'temporada-ouro'))[0] ?? null;
ok($vo && !$vo['tenho'], 'verso exclusivo aparece na Loja, mas bloqueado');

ok(!chamar($jar['b'], 'admin', 'encerrar_temporada', [])['ok'], 'só admin encerra a temporada');
$e = chamar($jar['a'], 'admin', 'encerrar_temporada', []);
ok($e['ok'] && $e['nova']['nome'] !== $t['temporada']['nome'], 'admin encerra e começa a ' . ($e['nova']['nome'] ?? '?'));
$ua = db()->query('SELECT pontos, moedas, jogos_temporada FROM usuarios WHERE id = ' . $uid['a'])->fetch();
$ub = db()->query('SELECT pontos, moedas FROM usuarios WHERE id = ' . $uid['b'])->fetch();
$uc = db()->query('SELECT pontos, moedas FROM usuarios WHERE id = ' . $uid['c'])->fetch();
ok((int)$ua['moedas'] === 1600 && (int)$ub['moedas'] === 300 && (int)$uc['moedas'] === 0, 'prêmio em moedas por divisão (Diamante 1600, Prata 300, quem não jogou nada)');
ok((int)$ua['pontos'] === 1850 && (int)$ub['pontos'] === 1250 && (int)$uc['pontos'] === 1150 && (int)$ua['jogos_temporada'] === 0, 'pontos voltam metade do caminho até 1000');
$vis = chamar($jar['a'], 'loja', 'visuais');
$tem = fn($lista, $id) => (array_values(array_filter($lista, fn($v) => $v['id'] === $id))[0]['tenho'] ?? false);
ok($tem($vis['versos'], 'temporada-ouro') && $tem($vis['versos'], 'temporada-platina') && $tem($vis['arenas'], 'salao-campeoes') && !$tem($vis['versos'], 'coroa-mestre'),
    'Diamante ganha os versos Ouro e Platina e a arena Salão dos Campeões (não a Coroa do Grão-Mestre)');
ok(chamar($jar['a'], 'loja', 'usar_visual', ['tipo' => 'verso', 'id' => 'temporada-ouro'])['ok'], 'usa o verso exclusivo ganho');
$nov = chamar($jar['a'], 'extras', 'novidades');
ok(str_contains($nov['presentes'][0]['mensagem'] ?? '', 'Diamante'), 'aviso do prêmio: ' . ($nov['presentes'][0]['mensagem'] ?? ''));
$t2 = chamar($jar['a'], 'conta', 'ranking');
ok(($t2['historico'][0]['divisao'] ?? '') === 'diamante' && (int)$t2['historico'][0]['pontos'] === 2700, 'histórico guarda a temporada passada');

echo $falhas ? "\n$falhas teste(s) falharam.\n" : "\nTodos os testes passaram.\n";
exit($falhas ? 1 : 0);
