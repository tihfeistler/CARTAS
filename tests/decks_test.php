<?php
// Vários decks: 5 espaços com nome, deck ativo nas partidas e espaços extras comprados.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/decks_test.php http://127.0.0.1:8099
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/partida.php';
require_once __DIR__ . '/../lib/decks.php';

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

$s = substr((string)(int)(microtime(true) * 10), -7);
$jar = tempnam(sys_get_temp_dir(), 'jar');
$uid = chamar($jar, 'conta', 'cadastro', ['nome' => "Dk$s", 'email' => "dk$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];
$original = deck($uid);

$r = chamar($jar, 'colecao', 'decks', null);
ok($r['ok'] && $r['espacos'] === 5 && count($r['decks']) === 5 && $r['ativo'] === 1, '5 espaços de deck, o 1 em uso');
ok($r['decks'][0]['cartas'] === $original && $r['decks'][0]['valido'] && $r['decks'][1]['vazio'], 'o deck de antes virou o espaço 1; os outros estão vazios');
ok($r['preco_espaco'] === 1000, 'próximo espaço custa 1000');

// deck 2: outras cartas da coleção (dá cartas para ter 24 diferentes)
$cat = catalogo();
$livres = array_values(array_filter(array_keys($cat), fn($id) => !in_array($id, $original, true) && !$cat[$id]['mestra'] && $cat[$id]['raridade'] === 'comum'));
$d2 = array_slice($livres, 0, 12);
foreach ($d2 as $id) {
    dar_carta($uid, $id);
}
$r = chamar($jar, 'colecao', 'salvar_deck', ['slot' => 2, 'cartas' => $d2, 'nome' => '  Só  comuns  ']);
ok($r['ok'] && $r['decks'][1]['nome'] === 'Só comuns' && $r['decks'][1]['valido'], 'salvou o deck 2 com nome');
ok(deck($uid) === $original, 'salvar outro espaço não muda o deck das partidas');
ok(!chamar($jar, 'colecao', 'salvar_deck', ['slot' => 3, 'cartas' => array_slice($d2, 0, 5)])['ok'], 'deck incompleto não salva');
ok(!chamar($jar, 'colecao', 'ativar_deck', ['slot' => 3])['ok'], 'não dá para usar um deck vazio');
ok(!chamar($jar, 'colecao', 'salvar_deck', ['slot' => 6, 'cartas' => $d2])['ok'], 'espaço 6 não existe antes de comprar');

$r = chamar($jar, 'colecao', 'ativar_deck', ['slot' => 2]);
ok($r['ok'] && $r['ativo'] === 2 && deck($uid) === $d2, 'deck 2 em uso nas partidas');
$p = chamar($jar, 'partida', 'nova_ia', ['nivel' => 'facil']);
$e = json_decode((string)db()->query('SELECT estado FROM partidas WHERE id = ' . (int)$p['partida']['id'])->fetchColumn(), true);
ok(count(array_intersect($e['decks']['1'], $d2)) === 12, 'a partida usa o deck escolhido');
chamar($jar, 'partida', 'desistir', [], ['id' => $p['partida']['id']]);

$r = chamar($jar, 'colecao', 'renomear_deck', ['slot' => 1, 'nome' => 'Principal']);
ok($r['decks'][0]['nome'] === 'Principal' && $r['decks'][0]['cartas'] === $original, 'renomear não mexe nas cartas');
$d2b = $d2;
$d2b[0] = $livres[12];
dar_carta($uid, $livres[12]);
chamar($jar, 'colecao', 'salvar_deck', ['cartas' => $d2b]);
ok(deck($uid) === $d2b, 'salvar sem espaço = salva o deck em uso e já vale nas partidas');

db()->prepare('UPDATE usuarios SET moedas = 500 WHERE id = ?')->execute([$uid]);
ok(!chamar($jar, 'colecao', 'comprar_espaco', [])['ok'], 'sem moedas não compra espaço');
db()->prepare('UPDATE usuarios SET moedas = 10000 WHERE id = ?')->execute([$uid]);
$r = chamar($jar, 'colecao', 'comprar_espaco', []);
ok($r['ok'] && $r['pago'] === 1000 && $r['espacos'] === 6 && $r['usuario']['moedas'] === 9000 && $r['preco_espaco'] === 1250, 'comprou o 6º espaço por 1000; o próximo custa 1250');
ok(chamar($jar, 'colecao', 'salvar_deck', ['slot' => 6, 'cartas' => $original])['ok'], 'espaço 6 já pode ser usado');
for ($i = 0; $i < 4; $i++) {
    $r = chamar($jar, 'colecao', 'comprar_espaco', []);
}
ok($r['espacos'] === 10 && $r['preco_espaco'] === null && (int)usuario($uid)['moedas'] === 9000 - 1250 - 1500 - 1750 - 2000, 'até 10 espaços (1250, 1500, 1750, 2000)');
ok(!chamar($jar, 'colecao', 'comprar_espaco', [])['ok'], 'não passa de 10');

$n = chamar($jar, 'extras', 'novidades', null);
ok($n['ok'] && $n['divisao']['rotulo'] === 'Bronze IV' && $n['decks']['ativo'] === 2 && isset($n['diarias']['total']), 'início recebe divisão, decks e missões do dia');

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
