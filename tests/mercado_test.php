<?php
// Mercado e trocas entre jogadores.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/mercado_test.php http://127.0.0.1:8099
// Precisa rodar no computador do banco (dá cartas direto no banco).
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
function qtd(int $uid, string $c): int
{
    $st = db()->prepare('SELECT quantidade FROM colecao WHERE usuario_id = ? AND carta_id = ?');
    $st->execute([$uid, $c]);
    return (int)$st->fetchColumn();
}
function moedas(int $uid): int
{
    return (int)db()->query("SELECT moedas FROM usuarios WHERE id = $uid")->fetchColumn();
}

$s = substr((string)(int)(microtime(true) * 10), -7);
$jar = [];
$uid = [];
$nome = [];
foreach (['a', 'b', 'c'] as $k) {
    $jar[$k] = tempnam(sys_get_temp_dir(), 'jar');
    $nome[$k] = "Mc$k$s";
    $r = chamar($jar[$k], 'conta', 'cadastro', ['nome' => $nome[$k], 'email' => "mc$k$s@teste.com", 'senha' => 'segredo1']);
    $uid[$k] = $r['usuario']['id'];
}
$comuns = array_values(array_filter(catalogo(), fn($c) => $c['raridade'] === 'comum'));
$X = $comuns[0]['id'];
$Y = $comuns[1]['id'];
$Z = $comuns[2]['id'];
db()->exec('DELETE FROM colecao WHERE usuario_id IN (' . implode(',', $uid) . ')');
dar_carta($uid['a'], $X, 3);
dar_carta($uid['a'], $Z, 1);
dar_carta($uid['b'], $Y, 2);
db()->exec('UPDATE usuarios SET moedas = 1000, xp = 1000 WHERE id IN (' . implode(',', $uid) . ')'); // nível 5: o mercado abre no nível 3

// ---- Mercado ----
$m = chamar($jar['a'], 'mercado', 'meus');
ok($m['ok'] && ($m['repetidas'][$X] ?? 0) === 2 && !isset($m['repetidas'][$Z]), 'repetidas: 2 cópias livres de X, nenhuma de Z');
ok($m['faixas'][$X]['min'] === 5 && $m['faixas'][$X]['max'] === 100, 'faixa de preço da comum: 5 a 100');
ok(!chamar($jar['a'], 'mercado', 'anunciar', ['carta' => $Z, 'preco' => 10])['ok'], 'não anuncia a última cópia');
ok(!chamar($jar['a'], 'mercado', 'anunciar', ['carta' => $X, 'preco' => 500])['ok'], 'preço acima do máximo é recusado');
ok(chamar($jar['a'], 'mercado', 'anunciar', ['carta' => $X, 'preco' => 50])['ok'] && qtd($uid['a'], $X) === 2, 'anuncia X por 50 (a cópia sai da coleção)');
ok(chamar($jar['a'], 'mercado', 'anunciar', ['carta' => $X, 'preco' => 60])['ok'] && qtd($uid['a'], $X) === 1, 'anuncia a 2ª cópia');
ok(!chamar($jar['a'], 'mercado', 'anunciar', ['carta' => $X, 'preco' => 60])['ok'], 'sem mais repetidas, não anuncia');
$meus = chamar($jar['a'], 'mercado', 'meus');
ok(count($meus['anuncios']) === 2, 'meus anúncios: 2 abertos');
$lista = chamar($jar['b'], 'mercado', 'lista', null, ['ordem' => 'barato', 'busca' => $comuns[0]['nome']]);
$meusIds = array_column($meus['anuncios'], 'id');
$vistos = array_values(array_filter($lista['anuncios'], fn($a) => in_array($a['id'], $meusIds, true)));
ok(count($vistos) === 2 && $vistos[0]['preco'] === 50 && $vistos[0]['vendedor'] === $nome['a'], 'outro jogador vê os anúncios (mais barato primeiro)');
$propria = chamar($jar['a'], 'mercado', 'lista');
ok(!array_intersect(array_column($propria['anuncios'], 'id'), $meusIds), 'não vejo meus anúncios em Comprar');
ok(!chamar($jar['a'], 'mercado', 'comprar', ['id' => $vistos[0]['id']])['ok'], 'não compro o próprio anúncio');
$c = chamar($jar['b'], 'mercado', 'comprar', ['id' => $vistos[0]['id']]);
ok($c['ok'] && qtd($uid['b'], $X) === 1 && moedas($uid['b']) === 950, 'B compra X por 50');
ok(moedas($uid['a']) === 1045, 'A recebe 45 (50 menos 10% de taxa)');
ok(!chamar($jar['c'], 'mercado', 'comprar', ['id' => $vistos[0]['id']])['ok'], 'anúncio vendido não se compra de novo');
$nov = chamar($jar['a'], 'extras', 'novidades');
ok(str_contains(end($nov['presentes'])['mensagem'] ?? '', $nome['b']), 'aviso de venda para A');
ok(chamar($jar['a'], 'mercado', 'cancelar', ['id' => $vistos[1]['id']])['ok'] && qtd($uid['a'], $X) === 2, 'cancelar devolve a carta');
db()->exec('UPDATE usuarios SET moedas = 10 WHERE id = ' . $uid['c']);
chamar($jar['a'], 'mercado', 'anunciar', ['carta' => $X, 'preco' => 80]);
$an = chamar($jar['a'], 'mercado', 'meus')['anuncios'][0]['id'];
ok(!chamar($jar['c'], 'mercado', 'comprar', ['id' => $an])['ok'] && qtd($uid['c'], $X) === 0, 'sem moedas não compra');
chamar($jar['a'], 'mercado', 'cancelar', ['id' => $an]);

// ---- Trocas ----
// A tem X x2 (1 repetida). B tem Y x2 (1 repetida) e X x1.
$rb = chamar($jar['a'], 'mercado', 'repetidas_de', null, ['nome' => $nome['b']]);
ok($rb['ok'] && ($rb['repetidas'][$Y] ?? 0) === 1, 'vejo as repetidas de B');
ok(!chamar($jar['a'], 'mercado', 'propor', ['para' => $nome['b'], 'dou' => $X, 'quero' => $X])['ok'], 'não pede carta que o outro não tem repetida');
ok(!chamar($jar['a'], 'mercado', 'propor', ['para' => $nome['a'], 'dou' => $X, 'quero' => $Y])['ok'], 'não propõe para si mesmo');
$p = chamar($jar['a'], 'mercado', 'propor', ['para' => $nome['b'], 'dou' => $X, 'quero' => $Y, 'moedas' => 20]);
ok($p['ok'] && qtd($uid['a'], $X) === 1 && moedas($uid['a']) === 1025, 'A propõe X + 20 moedas por Y (carta e moedas ficam guardadas)');
$tb = chamar($jar['b'], 'mercado', 'trocas');
ok(count($tb['recebidas']) === 1 && $tb['recebidas'][0]['posso'], 'B vê a proposta recebida');
$ta = chamar($jar['a'], 'mercado', 'trocas');
ok(count($ta['enviadas']) === 1, 'A vê a proposta enviada');
ok(!chamar($jar['c'], 'mercado', 'responder', ['id' => $tb['recebidas'][0]['id'], 'resposta' => 'aceitar'])['ok'], 'outro jogador não responde');
$r = chamar($jar['b'], 'mercado', 'responder', ['id' => $tb['recebidas'][0]['id'], 'resposta' => 'aceitar']);
ok($r['ok'] && qtd($uid['b'], $Y) === 1 && qtd($uid['b'], $X) === 2 && qtd($uid['a'], $Y) === 1 && moedas($uid['b']) === 970, 'troca aceita: cartas e moedas trocam de dono');
ok(!chamar($jar['b'], 'mercado', 'responder', ['id' => $tb['recebidas'][0]['id'], 'resposta' => 'aceitar'])['ok'], 'não aceita duas vezes');
// recusar e cancelar devolvem
dar_carta($uid['a'], $X, 1); // A volta a ter 1 X repetida
chamar($jar['b'], 'mercado', 'propor', ['para' => $nome['a'], 'dou' => $X, 'quero' => $X]);
$ta = chamar($jar['a'], 'mercado', 'trocas');
$tid = $ta['recebidas'][0]['id'] ?? 0;
ok(qtd($uid['b'], $X) === 1 && chamar($jar['a'], 'mercado', 'responder', ['id' => $tid, 'resposta' => 'recusar'])['ok'] && qtd($uid['b'], $X) === 2, 'recusar devolve a carta para quem propôs');
chamar($jar['b'], 'mercado', 'propor', ['para' => $nome['a'], 'dou' => $X, 'quero' => $X]);
$tid = chamar($jar['b'], 'mercado', 'trocas')['enviadas'][0]['id'];
ok(!chamar($jar['a'], 'mercado', 'responder', ['id' => $tid, 'resposta' => 'cancelar'])['ok'], 'só quem propôs cancela');
ok(chamar($jar['b'], 'mercado', 'responder', ['id' => $tid, 'resposta' => 'cancelar'])['ok'] && qtd($uid['b'], $X) === 2, 'cancelar devolve a carta');
// aceitar sem ter mais a repetida
chamar($jar['b'], 'mercado', 'propor', ['para' => $nome['a'], 'dou' => $X, 'quero' => $X]);
chamar($jar['a'], 'mercado', 'anunciar', ['carta' => $X, 'preco' => 30]);
$ta = chamar($jar['a'], 'mercado', 'trocas');
ok(!$ta['recebidas'][0]['posso'] && !chamar($jar['a'], 'mercado', 'responder', ['id' => $ta['recebidas'][0]['id'], 'resposta' => 'aceitar'])['ok'], 'sem a repetida (foi para o mercado), não dá para aceitar');
$h = chamar($jar['a'], 'mercado', 'trocas');
ok(count($h['historico']) >= 3, 'histórico de trocas');

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
