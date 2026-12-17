<?php
// Segurança: ações que mudam algo só por POST com o cabeçalho do jogo, limite de senha errada, limite de contas novas
// por endereço, testes que não rodam pelo navegador e cookie de sessão protegido.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/seguranca_test.php http://127.0.0.1:8099
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';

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
    $r = json_decode((string)curl_exec($ch), true) ?? ['ok' => false, 'erro' => 'sem JSON'];
    unset($ch);
    return $r;
}
require_once __DIR__ . '/../lib/seguranca.php';
function bruto(string $url, array $opt = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true] + $opt);
    $r = (string)curl_exec($ch);
    $cod = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $tam = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    unset($ch);
    return [$cod, substr($r, 0, $tam), substr($r, $tam)];
}

$s = substr((string)(int)(microtime(true) * 10), -7);
$jar = tempnam(sys_get_temp_dir(), 'jar');
$u = chamar($jar, 'conta', 'cadastro', ['nome' => "Sg$s", 'email' => "sg$s@teste.com", 'senha' => 'segredo1'])['usuario'];
db()->prepare('UPDATE colecao SET quantidade = 3 WHERE usuario_id = ? LIMIT 1')->execute([$u['id']]);
$m0 = (int)db()->query("SELECT moedas FROM usuarios WHERE id = {$u['id']}")->fetchColumn();

// Ações que mudam algo: GET (link, imagem de outro site) é recusado
$r = chamar($jar, 'colecao', 'vender_repetidas', null);
ok(!$r['ok'] && (int)db()->query("SELECT moedas FROM usuarios WHERE id = {$u['id']}")->fetchColumn() === $m0, 'vender repetidas por GET é recusado');
foreach ([['loja', 'abrir'], ['conta', 'sair'], ['online', 'entrar_fila'], ['partida', 'nova_ia'], ['extras', 'resgatar'], ['amigos', 'pedir']] as [$a, $acao]) {
    ok(!chamar($jar, $a, $acao, null)['ok'], "$a/$acao por GET é recusado");
}
ok(chamar($jar, 'conta', 'eu', null)['ok'] && chamar($jar, 'colecao', 'minha', null)['ok'], 'leituras continuam por GET');
// POST sem o cabeçalho do jogo (formulário de outro site) é recusado
[$cod] = bruto("$base/api/colecao.php?acao=vender_repetidas", [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '{}', CURLOPT_COOKIEFILE => $jar]);
ok($cod === 403, 'POST sem o cabeçalho do jogo é recusado (403)');

// Senha errada demais bloqueia a conta por um tempo, mesmo com a senha certa depois
$jar2 = tempnam(sys_get_temp_dir(), 'jar');
$max = (int)seg_cfg()['falhas_conta'];
for ($i = 0; $i < $max; $i++) {
    chamar($jar2, 'conta', 'login', ['login' => "Sg$s", 'senha' => "errada$i"]);
}
$r = chamar($jar2, 'conta', 'login', ['login' => "Sg$s", 'senha' => 'segredo1']);
ok(!$r['ok'] && str_contains($r['erro'], 'Muitas tentativas'), "depois de $max erros, a conta fica bloqueada por alguns minutos");
ok(!chamar($jar2, 'conta', 'login', ['login' => "SG$s", 'senha' => 'segredo1'])['ok'], 'maiúsculas não escapam do bloqueio');
db()->prepare('DELETE FROM tentativas WHERE login = ?')->execute([mb_strtolower("Sg$s")]);
ok(chamar($jar2, 'conta', 'login', ['login' => "Sg$s", 'senha' => 'segredo1'])['ok'], 'passado o tempo, entra normalmente');
chamar($jar2, 'conta', 'login', ['login' => "Sg$s", 'senha' => 'errada']);
chamar($jar2, 'conta', 'login', ['login' => "Sg$s", 'senha' => 'segredo1']);
ok((int)db()->query("SELECT COUNT(*) FROM tentativas WHERE tipo = 'falha' AND login = " . db()->quote(mb_strtolower("Sg$s")))->fetchColumn() === 0, 'login certo zera os erros da conta');

// Contas novas por endereço (o próprio computador não tem limite)
$_SERVER['REMOTE_ADDR'] = '203.0.113.' . random_int(1, 250);
db()->prepare('DELETE FROM tentativas WHERE ip = ?')->execute([$_SERVER['REMOTE_ADDR']]);
$bloq = false;
for ($i = 0; $i <= (int)seg_cfg()['cadastros_ip_hora']; $i++) {
    try {
        seg_antes_cadastro();
        seg_cadastrou();
    } catch (ErroJogo $e) {
        $bloq = $i === (int)seg_cfg()['cadastros_ip_hora'];
    }
}
ok($bloq, 'no máximo ' . seg_cfg()['cadastros_ip_hora'] . ' contas novas por endereço por hora');
db()->prepare('DELETE FROM tentativas WHERE ip = ?')->execute([$_SERVER['REMOTE_ADDR']]);
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
ok((function () { try { for ($i = 0; $i < 10; $i++) { seg_antes_cadastro(); } return true; } catch (ErroJogo $e) { return false; } })(), 'localhost não tem limite de contas');

// Testes não rodam pelo navegador; cookie da sessão não é lido por scripts
[, , $corpo] = bruto("$base/tests/semanal_test.php");
ok(str_contains($corpo, 'linha de comando'), 'arquivos de teste não rodam pelo navegador');
[, $cab] = bruto("$base/api/conta.php?acao=login", [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['login' => "Sg$s", 'senha' => 'segredo1']),
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Cartas: 1']]);
ok((bool)preg_match('/Set-Cookie: cartas_sessao=[^\r\n]*HttpOnly[^\r\n]*SameSite=Lax/i', $cab), 'cookie da sessão é HttpOnly e SameSite');
ok(stripos($cab, 'X-Frame-Options: DENY') !== false && stripos($cab, 'nosniff') !== false, 'respostas com proteção contra moldura e tipo falso');
db()->prepare('UPDATE usuarios SET admin = 0 WHERE id = ?')->execute([$u['id']]);

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
