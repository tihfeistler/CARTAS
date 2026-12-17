<?php
// Painel, aba Mercado: resumo, anúncios, vendas com alertas, cancelar anúncio e troca.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/colecao_test.php http://127.0.0.1:8099
// Precisa rodar no computador do banco (dá cartas direto no banco). Para ir rápido: 'pausa_ia' => 0 no config.local.php.
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';
require __DIR__ . '/../lib/extras.php';
require_once __DIR__ . '/../lib/mercado.php';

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
$adm = tempnam(sys_get_temp_dir(), 'jar');
$ja = tempnam(sys_get_temp_dir(), 'jar');
$jb = tempnam(sys_get_temp_dir(), 'jar');
chamar($adm, 'conta', 'cadastro', ['nome' => "Madm$s", 'email' => "madm$s@teste.com", 'senha' => 'segredo1']);
$a = (int)chamar($ja, 'conta', 'cadastro', ['nome' => "Ma$s", 'email' => "ma$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];
$b = (int)chamar($jb, 'conta', 'cadastro', ['nome' => "Mb$s", 'email' => "mb$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];
exec('php ' . escapeshellarg(__DIR__ . '/../instalar.php') . ' ' . escapeshellarg("admin=Madm$s"));
$carta = array_keys(array_filter(catalogo(), fn($c) => $c['raridade'] === 'rara' && !$c['mestra']))[0];
$qtd = fn($u) => (int)db()->query("SELECT COALESCE(SUM(quantidade), 0) FROM colecao WHERE usuario_id = $u AND carta_id = " . db()->quote($carta))->fetchColumn();
$antes = $qtd($a);
db()->prepare("INSERT INTO mercado (vendedor_id, carta_id, preco) VALUES (?, ?, 77)")->execute([$a, $carta]); // cópia já "guardada"
$an = (int)db()->lastInsertId();
$max = mc_faixa($carta)['max'];
for ($i = 0; $i < 3; $i++) {
    db()->prepare("INSERT INTO mercado (vendedor_id, carta_id, preco, status, comprador_id, fechado_em) VALUES (?, ?, ?, 'vendido', ?, NOW())")->execute([$a, $carta, $max, $b]);
}
dar_carta($a, $carta);
db()->prepare("INSERT INTO trocas (de_id, para_id, carta_dou, carta_quero, moedas) VALUES (?, ?, ?, ?, 30)")->execute([$a, $b, $carta, $carta]);
$tr = (int)db()->lastInsertId();

ok(!chamar($ja, 'admin', 'mercado', null)['ok'], 'jogador comum não abre');
$t = chamar($adm, 'admin', 'mercado', null, ['q' => "Ma$s"]);
ok($t['ok'] && count($t['abertos']) === 1 && $t['abertos'][0]['id'] === $an, 'busca pelo vendedor acha o anúncio');
$v = array_values(array_filter($t['vendas'], fn($x) => $x['vid'] === $a));
ok(count($v) === 3 && in_array('preço no teto', $v[0]['alertas'], true) && (bool)array_filter($v[0]['alertas'], fn($x) => str_contains($x, 'mesma dupla')), 'vendas com alertas de teto e mesma dupla');
ok($t['resumo']['vendas_7d'] >= 3, 'resumo conta as vendas');
$m0 = (int)usuario($a)['moedas'];
$qAntes = $qtd($a);
ok(chamar($adm, 'admin', 'mercado_cancelar', ['id' => $an, 'motivo' => 'Preço estranho'])['ok'], 'admin cancela o anúncio');
ok($qtd($a) === $qAntes + 1 && db()->query("SELECT status FROM mercado WHERE id = $an")->fetchColumn() === 'cancelado', 'carta voltou ao vendedor');
ok((int)db()->query("SELECT COUNT(*) FROM presentes WHERE usuario_id = $a AND mensagem LIKE '%Preço estranho%'")->fetchColumn() === 1, 'vendedor recebeu o aviso com o motivo');
ok(!chamar($adm, 'admin', 'mercado_cancelar', ['id' => $an])['ok'], 'não cancela duas vezes');
ok(chamar($adm, 'admin', 'troca_cancelar', ['id' => $tr, 'motivo' => 'teste'])['ok'], 'admin cancela a troca');
ok((int)usuario($a)['moedas'] === $m0 + 30 && db()->query("SELECT status FROM trocas WHERE id = $tr")->fetchColumn() === 'cancelada', 'moedas da troca voltaram');
echo $falhas ? "$falhas falha(s).\n" : "Tudo certo.\n";
exit($falhas ? 1 : 0);
