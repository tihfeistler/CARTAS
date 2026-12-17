<?php
// Loja › Moedas: pacotes de moedas pagos pelo Mercado Pago (falso: tests/mp_falso.php). As moedas entram uma vez só.
// Uso: php tests/moedas_pagas_test.php (precisa do banco; não precisa do servidor do jogo)
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require_once __DIR__ . '/../lib/moedas_pagas.php';

$falhas = 0;
function ok(bool $c, string $msg): void
{
    global $falhas;
    echo ($c ? '  ok  ' : 'FALHOU ') . $msg . "\n";
    $falhas += $c ? 0 : 1;
}
$s = substr((string)time(), -6) . random_int(10, 99);
db()->prepare('INSERT INTO usuarios (nome, email, senha_hash, moedas) VALUES (?, ?, ?, 100)')->execute(["Mp$s", "mp$s@teste.com", 'x']);
$uid = (int)db()->lastInsertId();
$moedas = fn() => (int)db()->query("SELECT moedas FROM usuarios WHERE id = $uid")->fetchColumn();

$pacs = mp_pacotes();
ok(count($pacs) >= 3, 'pacotes de moedas no config');
$GLOBALS['pagamento_teste'] = ['access_token' => ''];
try { mp_pagar($uid, 'p1'); ok(false, 'sem token não abre'); } catch (Throwable $e) { ok(true, 'sem token o pagamento não abre'); }

$porta = 8096;
$mpDir = sys_get_temp_dir() . '/mp_moedas_' . getmypid();
@mkdir($mpDir);
$srv = proc_open(['php', '-S', "127.0.0.1:$porta", __DIR__ . '/mp_falso.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp, null, ['MP_FALSO_DIR' => $mpDir] + getenv());
usleep(400000);
$GLOBALS['pagamento_teste'] = ['access_token' => 'TESTE-123', 'api' => "http://127.0.0.1:$porta"];
try { mp_pagar($uid, 'nao-existe'); ok(false, 'pacote inválido'); } catch (Throwable $e) { ok(true, 'pacote inválido é recusado'); }
$p = $pacs['p2'];
$c1 = mp_pagar($uid, 'p2');
ok(str_contains($c1['link'], '/checkout/') && mp_pagar($uid, 'p2')['id'] === $c1['id'], 'cria o pedido (e reaproveita o aberto do mesmo pacote)');
$cp = pg_compra($c1['id']);
$pedido = json_decode((string)@file_get_contents("$mpDir/preferencia.json"), true);
ok(abs(($pedido['items'][0]['unit_price'] ?? 0) - $p['preco']) < 0.001, 'preço certo no pedido');
ok(mp_verificar($uid)['creditadas'] === 0 && $moedas() === 100, 'sem pagamento: nada entra');
file_put_contents("$mpDir/pagamentos.json", json_encode([['id' => 1, 'status' => 'approved', 'transaction_amount' => 0.5, 'external_reference' => $cp['referencia']]]));
ok(mp_verificar($uid)['creditadas'] === 0, 'valor menor não credita');
file_put_contents("$mpDir/pagamentos.json", json_encode([['id' => 2, 'status' => 'approved', 'transaction_amount' => $p['preco'], 'external_reference' => $cp['referencia']]]));
$total = $p['moedas'] + $p['bonus'];
ok(mp_verificar($uid)['creditadas'] === $total && $moedas() === 100 + $total, "aprovado: +$total moedas (com bônus)");
ok(mp_verificar($uid)['creditadas'] === 0 && $moedas() === 100 + $total, 'conferir de novo não credita duas vezes');
$c2 = mp_pagar($uid, 'p2');
ok($c2['id'] !== $c1['id'], 'pode comprar o mesmo pacote outra vez (pedido novo)');
proc_terminate($srv);
unset($GLOBALS['pagamento_teste']);
db()->exec("DELETE FROM compras WHERE usuario_id = $uid");
db()->exec("DELETE FROM usuarios WHERE id = $uid");
echo $falhas ? "\n$falhas falha(s)\n" : "\nTudo certo!\n";
exit($falhas ? 1 : 0);
