<?php
// Painel, aba Configurações: valores por cima do config.php (Loja, Mercado, recompensas), limites e voltar ao padrão.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/config_jogo_test.php http://127.0.0.1:8099
// Mexe na tabela config_jogo e devolve tudo como estava no fim.
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require_once __DIR__ . '/../lib/config_jogo.php';
require_once __DIR__ . '/../lib/cartas.php';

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
chamar($adm, 'conta', 'cadastro', ['nome' => "Cadm$s", 'email' => "cadm$s@teste.com", 'senha' => 'segredo1']);
chamar($ja, 'conta', 'cadastro', ['nome' => "Cj$s", 'email' => "cj$s@teste.com", 'senha' => 'segredo1']);
exec('php ' . escapeshellarg(__DIR__ . '/../instalar.php') . ' ' . escapeshellarg("admin=Cadm$s"));
$guardado = db()->query('SELECT * FROM config_jogo')->fetchAll();

ok(!chamar($ja, 'admin', 'configuracoes', null)['ok'], 'jogador comum não abre');
$t = chamar($adm, 'admin', 'configuracoes', null);
ok($t['ok'] && count($t['grupos']) >= 10, 'tela com os grupos');
$campos = array_merge(...array_map(fn($g) => $g['campos'], $t['grupos']));
$porCam = array_column($campos, null, 'caminho');
ok(isset($porCam['recompensas.ia_facil.0'], $porCam['mercado.taxa'], $porCam['pagamento.preco_passe']), 'campos principais existem');
$pac = db()->query('SELECT id, preco FROM pacotes ORDER BY ordem LIMIT 1')->fetch();
$cam = "pacotes_loja.{$pac['id']}.preco";
ok(isset($porCam[$cam]) && (int)$porCam[$cam]['padrao'] === (int)$pac['preco'], 'pacote da Loja aparece com o preço do banco');

$r = chamar($adm, 'admin', 'salvar_configuracoes', ['mudancas' => ['mercado.taxa' => 99]]);
ok(!$r['ok'] && str_contains($r['erro'], '0 a 50'), 'valor fora do limite é recusado');
$r = chamar($adm, 'admin', 'salvar_configuracoes', ['mudancas' => ['db_senha' => 1]]);
ok(!$r['ok'], 'caminho desconhecido é recusado');
$r = chamar($adm, 'admin', 'salvar_configuracoes', ['mudancas' => ['mercado.taxa' => 'abc']]);
ok(!$r['ok'], 'texto é recusado');

$r = chamar($adm, 'admin', 'salvar_configuracoes', ['mudancas' => ['mercado.taxa' => 7, $cam => 123, 'recompensas.ia_facil.0' => 999]]);
ok($r['ok'] && $r['salvos'] === 3, 'salva três valores');
ok(chamar($adm, 'admin', 'mercado', null)['config']['taxa'] === 7, 'Mercado passa a usar a taxa nova');
$loja = array_column(chamar($ja, 'loja', 'pacotes', null)['pacotes'] ?? [], null, 'id');
ok((int)($loja[$pac['id']]['preco_normal'] ?? 0) === 123, 'Loja mostra o preço novo do pacote');
ok(config('recompensas')['ia_facil'][0] === 999 && config('recompensas')['ia_facil'][1] === cj_padrao('recompensas.ia_facil.1'), 'recompensa nova vale e a outra fica igual');

ok(isset($porCam['deck_pontos.max'], $porCam['deck_pontos.custo.divina']), 'pontos do deck aparecem no painel');
$r = chamar($adm, 'admin', 'salvar_configuracoes', ['mudancas' => ['deck_pontos.max' => 70, 'deck_pontos.custo.divina' => 20]]);
cj_valores(true);
ok($r['ok'] && deck_pontos_max() === 70 && config('deck_pontos')['custo']['divina'] === 20 && config('deck_pontos')['custo']['comum'] === cj_padrao('deck_pontos.custo.comum'), 'painel muda o teto e o custo da Divina');
ok((int)(chamar($ja, 'colecao', 'catalogo', null)['deck_pontos_max'] ?? 0) === 70, 'o jogo mostra o teto novo');
chamar($adm, 'admin', 'salvar_configuracoes', ['mudancas' => ['deck_pontos.max' => '', 'deck_pontos.custo.divina' => '']]);
$r = chamar($adm, 'admin', 'salvar_configuracoes', ['mudancas' => ['mercado.taxa' => '', $cam => null, 'recompensas.ia_facil.0' => '']]);
ok($r['ok'], 'voltar ao padrão');
ok(chamar($adm, 'admin', 'mercado', null)['config']['taxa'] === cj_padrao('mercado.taxa'), 'Mercado volta à taxa do config.php');
$loja = array_column(chamar($ja, 'loja', 'pacotes', null)['pacotes'] ?? [], null, 'id');
ok((int)($loja[$pac['id']]['preco_normal'] ?? 0) === (int)$pac['preco'], 'Loja volta ao preço original');

db()->exec('DELETE FROM config_jogo');
$ins = db()->prepare('INSERT INTO config_jogo (caminho, valor, admin_id) VALUES (?, ?, ?)');
foreach ($guardado as $g) {
    $ins->execute([$g['caminho'], $g['valor'], $g['admin_id']]);
}
echo $falhas ? "\n$falhas falha(s).\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
