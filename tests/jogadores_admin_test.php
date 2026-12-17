<?php
// Painel, aba Jogadores: busca, ficha, bloqueio, código de recuperação de senha e admin.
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

$s = substr((string)(int)(microtime(true) * 10), -7);
$jar = [];
$uid = [];
foreach (['adm' => "Jadm$s", 'a' => "Ja$s", 'b' => "Jb$s"] as $k => $nome) {
    $jar[$k] = tempnam(sys_get_temp_dir(), 'jar');
    $r = chamar($jar[$k], 'conta', 'cadastro', ['nome' => $nome, 'email' => strtolower($nome) . '@teste.com', 'senha' => 'segredo1']);
    $uid[$k] = (int)$r['usuario']['id'];
}
exec('php ' . escapeshellarg(__DIR__ . '/../instalar.php') . ' ' . escapeshellarg("admin=Jadm$s"));

ok(!chamar($jar['a'], 'admin', 'jogadores', null)['ok'], 'jogador comum não vê a lista');
$r = chamar($jar['adm'], 'admin', 'jogadores', null, ['q' => "Ja$s"]);
ok($r['ok'] && $r['total'] === 1 && $r['jogadores'][0]['id'] === $uid['a'], 'busca pelo nome acha 1');
$r = chamar($jar['adm'], 'admin', 'jogadores', null, ['q' => "jb$s@teste"]);
ok($r['total'] === 1 && $r['jogadores'][0]['id'] === $uid['b'], 'busca pelo e-mail');
$todos = chamar($jar['adm'], 'admin', 'jogadores', null);
ok(count($todos['jogadores']) <= 50 && $todos['paginas'] === (int)ceil($todos['total'] / 50), 'páginas de 50');
ok(count(chamar($jar['adm'], 'admin', 'jogadores_nomes', null)['jogadores']) === $todos['total'], 'lista de nomes traz todos');
$f = chamar($jar['adm'], 'admin', 'jogador', null, ['id' => $uid['a']]);
ok($f['ok'] && $f['jogador']['nome'] === "Ja$s" && !isset($f['jogador']['senha_hash']) && $f['jogador']['cartas'] > 0, 'ficha abre sem a senha e com as cartas');

// bloqueio
ok(!chamar($jar['adm'], 'admin', 'bloquear', ['id' => $uid['a'], 'dias' => 3, 'motivo' => ''])['ok'], 'bloquear sem motivo é recusado');
ok(!chamar($jar['adm'], 'admin', 'bloquear', ['id' => $uid['adm'], 'dias' => 3, 'motivo' => 'x'])['ok'], 'não bloqueia a si mesmo');
ok(chamar($jar['a'], 'conta', 'eu', null)['ok'], 'antes do bloqueio o jogador joga');
ok(chamar($jar['adm'], 'admin', 'bloquear', ['id' => $uid['a'], 'dias' => 3, 'motivo' => 'Teste de bloqueio'])['ok'], 'bloqueia por 3 dias');
$r = chamar($jar['a'], 'conta', 'eu', null);
ok(!$r['ok'] && str_contains($r['erro'], 'bloqueada') && str_contains($r['erro'], 'Teste de bloqueio'), 'sessão aberta cai com o motivo: ' . ($r['erro'] ?? ''));
$r = chamar($jar['a'], 'conta', 'login', ['login' => "Ja$s", 'senha' => 'segredo1']);
ok(!$r['ok'] && str_contains($r['erro'], 'bloqueada'), 'login recusado enquanto bloqueado');
$r = chamar($jar['adm'], 'admin', 'jogadores', null, ['filtro' => 'bloqueados', 'q' => "Ja$s"]);
ok($r['total'] === 1 && $r['jogadores'][0]['bloqueado'], 'filtro de bloqueados');
ok(chamar($jar['adm'], 'admin', 'desbloquear', ['id' => $uid['a']])['ok'] && chamar($jar['a'], 'conta', 'login', ['login' => "Ja$s", 'senha' => 'segredo1'])['ok'], 'desbloqueia e entra de novo');

// código de recuperação de senha
$c = chamar($jar['adm'], 'admin', 'codigo_senha', ['id' => $uid['b']]);
ok($c['ok'] && preg_match('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/', $c['codigo']), 'admin gera o código: ' . ($c['codigo'] ?? ''));
$outro = tempnam(sys_get_temp_dir(), 'jar');
ok(!chamar($outro, 'conta', 'recuperar', ['login' => "Jb$s", 'codigo' => 'AAAA-BBBB', 'senha' => 'novasenha'])['ok'], 'código errado não troca');
ok(!chamar($outro, 'conta', 'recuperar', ['login' => "Ja$s", 'codigo' => $c['codigo'], 'senha' => 'novasenha'])['ok'], 'código de outra conta não troca');
ok(!chamar($outro, 'conta', 'recuperar', ['login' => "Jb$s", 'codigo' => $c['codigo'], 'senha' => '123'])['ok'], 'senha curta recusada');
ok(chamar($outro, 'conta', 'recuperar', ['login' => "jb$s@teste.com", 'codigo' => strtolower(str_replace('-', '', $c['codigo'])), 'senha' => 'novasenha'])['ok'], 'troca com o código (sem hífen, minúsculo)');
ok(chamar($outro, 'conta', 'login', ['login' => "Jb$s", 'senha' => 'novasenha'])['ok'] && !chamar(tempnam(sys_get_temp_dir(), 'j'), 'conta', 'login', ['login' => "Jb$s", 'senha' => 'segredo1'])['ok'], 'senha nova vale, a antiga não');
ok(!chamar($outro, 'conta', 'recuperar', ['login' => "Jb$s", 'codigo' => $c['codigo'], 'senha' => 'outrasenha'])['ok'], 'código só vale uma vez');

// admin
ok(!chamar($jar['adm'], 'admin', 'definir_admin', ['id' => $uid['adm'], 'admin' => false])['ok'], 'não tira o próprio admin');
ok(chamar($jar['adm'], 'admin', 'definir_admin', ['id' => $uid['b'], 'admin' => true])['ok'] && chamar($outro, 'admin', 'jogadores', null)['ok'], 'torna admin');
ok(!chamar($jar['adm'], 'admin', 'bloquear', ['id' => $uid['b'], 'dias' => 1, 'motivo' => 'x'])['ok'], 'admin não pode ser bloqueado');
ok(chamar($jar['adm'], 'admin', 'definir_admin', ['id' => $uid['b'], 'admin' => false])['ok'] && !chamar($outro, 'admin', 'jogadores', null)['ok'], 'tira o admin');
echo $falhas ? "$falhas falha(s).\n" : "Tudo certo.\n";
exit($falhas ? 1 : 0);
