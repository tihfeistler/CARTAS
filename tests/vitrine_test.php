<?php
// "Minha vitrine": arena de fundo e 3 cartas do herói da tela Jogar, que também é o topo do perfil.
// Uso: php tests/rodar.php vitrine
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';
require_once __DIR__ . '/../lib/visual.php';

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
foreach (['a', 'b'] as $k) {
    $jar[$k] = tempnam(sys_get_temp_dir(), 'jar');
    chamar($jar[$k], 'conta', 'cadastro', ['nome' => "Vt$k$s", 'email' => "vt$k$s@teste.com", 'senha' => 'segredo1']);
}

// padrão: sem escolha, as cartas vêm do deck ativo e a vitrine tem 3 cartas diferentes
$v = chamar($jar['a'], 'conta', 'vitrine')['vitrine'] ?? null;
$deck = deck((int)db()->query("SELECT id FROM usuarios WHERE nome = 'Vta$s'")->fetchColumn());
ok($v && $v['escolha']['arena'] === null && $v['escolha']['cartas'] === [null, null, null], 'sem escolha: nada salvo');
ok($v && count(array_filter($v['cartas'])) === 3 && count(array_unique($v['cartas'])) === 3 && !array_diff($v['cartas'], $deck), 'padrão: 3 cartas diferentes do deck');
$op = chamar($jar['a'], 'conta', 'vitrine')['opcoes'];
ok(count($op['cartas']) >= 3 && count($op['arenas']) >= 1, 'opções: cartas da coleção e arenas que tem');

// escolhe arena e duas cartas (a vaga do meio fica livre = carta do deck)
$arena = $op['arenas'][0]['id'];
$c = $op['cartas'];
$r = chamar($jar['a'], 'conta', 'salvar_vitrine', ['arena' => $arena, 'cartas' => [$c[1], null, $c[0]]]);
ok(($r['vitrine']['escolha']['arena'] ?? '') === $arena && $r['vitrine']['arena']['id'] === $arena, 'arena salva');
ok($r['vitrine']['cartas'][0] === $c[1] && $r['vitrine']['cartas'][2] === $c[0] && $r['vitrine']['cartas'][1]
    && !in_array($r['vitrine']['cartas'][1], [$c[0], $c[1]], true), 'cartas nas vagas escolhidas; a do meio vem do deck sem repetir');

// os outros veem a mesma vitrine no perfil; a tela Jogar usa a mesma arena
$pb = chamar($jar['b'], 'conta', 'perfil', null, ['nome' => "Vta$s"])['perfil'];
ok($pb['vitrine']['cartas'] === $r['vitrine']['cartas'] && $pb['vitrine']['arena']['id'] === $arena, 'perfil público mostra a vitrine');
$nv = chamar($jar['a'], 'extras', 'novidades');
ok(($nv['arena']['id'] ?? '') === $arena && $nv['vitrine']['cartas'][0] === $c[1], 'tela Jogar usa a arena e as cartas da vitrine');

// recusas
ok(!chamar($jar['a'], 'conta', 'salvar_vitrine', ['arena' => 'nao-existe', 'cartas' => []])['ok'], 'arena que não tem: recusada');
$fora = array_values(array_diff(array_keys(catalogo()), $c))[0];
ok(!chamar($jar['a'], 'conta', 'salvar_vitrine', ['arena' => '', 'cartas' => [$fora]])['ok'], 'carta fora da coleção: recusada');
ok(!chamar($jar['a'], 'conta', 'salvar_vitrine', ['arena' => '', 'cartas' => [$c[0], $c[0]]])['ok'], 'mesma carta em duas vagas: recusada');

// carta que saiu da coleção some da vitrine sem erro; limpar volta ao padrão
$ida = (int)db()->query("SELECT id FROM usuarios WHERE nome = 'Vta$s'")->fetchColumn();
db()->prepare('DELETE FROM colecao WHERE usuario_id = ? AND carta_id = ?')->execute([$ida, $c[1]]);
$v = chamar($jar['a'], 'conta', 'vitrine')['vitrine'];
ok($v['escolha']['cartas'][0] === null && $v['cartas'][0] !== $c[1], 'carta vendida/perdida sai da vitrine');
$r = chamar($jar['a'], 'conta', 'salvar_vitrine', ['arena' => '', 'cartas' => [null, null, null]]);
ok($r['vitrine']['escolha'] === ['arena' => null, 'cartas' => [null, null, null]], 'limpar volta ao padrão');
ok(db()->query("SELECT vitrine_cartas FROM usuarios WHERE id = $ida")->fetchColumn() === null, 'limpo: nada guardado');

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
