<?php
// Passe de Iniciante: missões de primeiros passos, baú por etapa, bônus de XP até o nível 10 e formatura com escolha.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/iniciante_test.php http://127.0.0.1:8099
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';
require __DIR__ . '/../lib/extras.php';
require_once __DIR__ . '/../lib/iniciante.php';

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8099', '/');
$falhas = 0;
function ok(bool $c, string $msg): void
{
    global $falhas;
    echo ($c ? '  ok  ' : 'FALHOU ') . $msg . "\n";
    $falhas += $c ? 0 : 1;
}
function chamar(string $jar, string $acao, ?array $dados = null): array
{
    global $base;
    $ch = curl_init("$base/api/extras.php?acao=$acao");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar]);
    if ($dados !== null) {
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($dados),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Cartas: 1']]);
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
function xp(int $uid): int
{
    return (int)db()->query("SELECT xp FROM usuarios WHERE id = $uid")->fetchColumn();
}
function xp_do_nivel(int $n): int
{
    $t = 0;
    while (xp_nivel($t)['nivel'] < $n) {
        $t++;
    }
    return $t;
}
$cfg = config('iniciante');
$s = substr((string)(int)(microtime(true) * 10), -7);
$jar = tempnam(sys_get_temp_dir(), 'jar');
$uid = cadastrar($jar, "In$s");

$t = chamar($jar, 'iniciante')['iniciante'] ?? null;
ok($t && $t['ativo'] && count($t['etapas']) === 10 && $t['ate_nivel'] === 10 && $t['nivel'] === 1, 'conta nova entra no passe: 10 etapas até o nível 10');
ok($t['bonus_xp'] === (int)$cfg['bonus_xp'] && $t['etapa_atual'] === 1 && $t['etapas'][0]['liberada'] && !$t['etapas'][1]['liberada'], 'bônus de XP ligado; etapa 1 liberada, etapa 2 trancada');
$nov = chamar($jar, 'novidades');
ok(($nov['iniciante']['etapa'] ?? 0) === 1 && ($nov['iniciante']['total'] ?? 0) === 10, 'faixa Hoje traz o resumo do passe');

ok(!chamar($jar, 'iniciante_missao', ['id' => 'tutorial'])['ok'], 'missão do tutorial não resgata sem fazer o tutorial');
ok(!chamar($jar, 'iniciante_missao', ['id' => 'xyz'])['ok'], 'missão desconhecida é recusada');
db()->prepare('UPDATE usuarios SET tutorial_feito = 1 WHERE id = ?')->execute([$uid]);
$m0 = moedas($uid);
$x0 = xp($uid);
$r = chamar($jar, 'iniciante_missao', ['id' => 'tutorial']);
ok($r['ok'] && moedas($uid) === $m0 + 50 && xp($uid) === $x0 + 30, 'tutorial feito: resgata 50 moedas + 30 XP (XP da missão sem bônus)');
ok(!chamar($jar, 'iniciante_missao', ['id' => 'tutorial'])['ok'], 'não resgata duas vezes');
ok(!chamar($jar, 'iniciante_etapa', ['etapa' => 1])['ok'], 'baú da etapa 1 fechado antes de todas as missões');

// missões de contador: abrir pacote (etapa 1) e vencer Batalha (etapa 2, trancada no nível 1)
missoes_registrar($uid, 'abrir_pacote');
missoes_registrar($uid, 'vencer_ia');
$r = chamar($jar, 'iniciante_missao', ['id' => 'batalha1']);
ok(!$r['ok'] && str_contains($r['erro'] ?? '', 'anteriores'), 'missão da etapa 2 conta, mas não resgata com a etapa 1 incompleta');
// nível alto não fura a fila: com a etapa 1 incompleta (falta a Mestre), as etapas 2 a 10 seguem trancadas também na API
$xpAntes = xp($uid);
$mAntes = moedas($uid);
db()->prepare('UPDATE usuarios SET xp = ? WHERE id = ?')->execute([xp_do_nivel(9), $uid]);
$t = chamar($jar, 'iniciante')['iniciante'];
ok($t['etapas'][0]['liberada'] && !array_filter(array_slice($t['etapas'], 1), fn($e) => $e['liberada'] || $e['trava'] !== 'etapa'), 'nível 9 com a etapa 1 incompleta: etapas 2 a 10 trancadas');
$r = chamar($jar, 'iniciante_missao', ['id' => 'batalha1']);
$r2 = chamar($jar, 'iniciante_etapa', ['etapa' => 2]);
ok(!$r['ok'] && !$r2['ok'] && str_contains($r['erro'] . $r2['erro'], 'anteriores') && moedas($uid) === $mAntes, 'API recusa missão e baú da etapa 2 e não paga nada');
db()->prepare('UPDATE usuarios SET capita_ganha = 1 WHERE id = ?')->execute([$uid]);
$t = chamar($jar, 'iniciante')['iniciante'];
ok($t['etapas'][1]['liberada'] && !$t['etapas'][2]['liberada'] && $t['etapas'][2]['trava'] === 'etapa', 'etapa 1 completa: libera a 2, e a 3 segue trancada');
db()->prepare('UPDATE usuarios SET xp = ? WHERE id = ?')->execute([$xpAntes, $uid]);
$r = chamar($jar, 'iniciante_missao', ['id' => 'batalha1']);
ok(!$r['ok'] && str_contains($r['erro'] ?? '', 'nível 2'), 'etapa 1 completa, mas ainda no nível 1: a etapa 2 espera o nível 2');
$t = chamar($jar, 'iniciante')['iniciante'];
ok($t['etapas'][1]['missoes'][0]['progresso'] === 1 && $t['etapas'][1]['missoes'][0]['feita'] && !$t['etapas'][1]['missoes'][0]['pronta'], 'progresso da etapa trancada aparece');
ok(chamar($jar, 'iniciante_missao', ['id' => 'pacote1'])['ok'], 'abriu 1 pacote: resgata');
db()->prepare('UPDATE usuarios SET capita_ganha = 1 WHERE id = ?')->execute([$uid]);
ok(chamar($jar, 'iniciante_missao', ['id' => 'mestre'])['ok'], 'escolheu a Mestre: resgata');
$m0 = moedas($uid);
$r = chamar($jar, 'iniciante_etapa', ['etapa' => 1]);
ok($r['ok'] && moedas($uid) === $m0 + 100 && $r['iniciante']['etapas'][0]['completa'], 'baú da etapa 1: +100 moedas');
ok(!chamar($jar, 'iniciante_etapa', ['etapa' => 1])['ok'], 'baú não abre duas vezes');

// bônus de XP nas partidas
[$g, , , $b] = xp_ganhar($uid, 'vitorias');
ok($g === (int)round(30 * (1 + $cfg['bonus_xp'] / 100)) && $b === (int)$cfg['bonus_xp'], "vitória dá $g XP com o bônus do iniciante");

// etapa 3 tem carta rara no baú
db()->prepare('UPDATE usuarios SET xp = ? WHERE id = ?')->execute([xp_do_nivel(3), $uid]);
db()->prepare('INSERT INTO login_diario (usuario_id, ultimo, dia, total) VALUES (?, ?, 1, 1)')->execute([$uid, hoje()]);
missoes_registrar($uid, 'deck');
foreach (['batalha1', 'deck', 'login1'] as $id) {
    $rr = chamar($jar, 'iniciante_missao', ['id' => $id]);
    ok($rr['ok'], "etapa 2: resgata $id");
}
ok(chamar($jar, 'iniciante_etapa', ['etapa' => 2])['ok'], 'baú da etapa 2');
missoes_registrar($uid, 'usar_golpe', 3);
missoes_registrar($uid, 'sinergia', 5);
missoes_registrar($uid, 'vencer', 3);
foreach (['golpes3', 'sinergia5', 'vencer3'] as $id) {
    chamar($jar, 'iniciante_missao', ['id' => $id]);
}
$r = chamar($jar, 'iniciante_etapa', ['etapa' => 3]);
$c = catalogo()[$r['premio']['carta'] ?? ''] ?? null;
ok($r['ok'] && $c && $c['raridade'] === 'rara' && !$c['mestra'], 'baú da etapa 3 dá uma carta Rara (' . ($c['nome'] ?? '?') . ')');

// formatura: precisa do nível 10 e das etapas 1-9
ok(!chamar($jar, 'iniciante_etapa', ['etapa' => 10])['ok'], 'formatura fechada antes do nível 10');
db()->prepare('UPDATE usuarios SET xp = ? WHERE id = ?')->execute([xp_do_nivel(10), $uid]);
ok(in_bonus_xp($uid, 10) === 0, 'no nível 10 o bônus de XP acaba');
$r = chamar($jar, 'iniciante_etapa', ['etapa' => 10]);
ok(!$r['ok'] && str_contains($r['erro'] ?? '', 'anteriores'), 'formatura pede as etapas anteriores');
$ins = db()->prepare('INSERT IGNORE INTO iniciante (usuario_id, chave, resgatada) VALUES (?, ?, 1)');
for ($n = 4; $n <= 9; $n++) {
    $ins->execute([$uid, "e$n"]);
}
$m0 = moedas($uid);
$r = chamar($jar, 'iniciante_etapa', ['etapa' => 10]);
$op = $r['premio']['opcoes'] ?? [];
$cats = catalogo();
ok($r['ok'] && moedas($uid) === $m0 + 500 && count($op) === 3 && count(array_unique($op)) === 3
    && !array_filter($op, fn($id) => $cats[$id]['raridade'] !== 'lendaria' || $cats[$id]['mestra']), 'formatura: +500 moedas e 3 Lendárias diferentes para escolher');
ok($r['premio']['avatar'] === 'av-aprendiz' && db()->query("SELECT COUNT(*) FROM visuais WHERE usuario_id = $uid AND tipo = 'avatar' AND item = 'av-aprendiz'")->fetchColumn() == 1, 'ganha o avatar Aprendiz Formado');
ok($r['iniciante']['prontos'] >= 1 && !empty($r['iniciante']['etapas'][9]['opcoes']), 'a escolha aparece na tela');
ok(!chamar($jar, 'iniciante_escolher', ['carta' => 'nao-existe'])['ok'], 'não escolhe carta fora das sorteadas');
$antes = colecao($uid)[$op[1]] ?? 0;
$r = chamar($jar, 'iniciante_escolher', ['carta' => $op[1]]);
ok($r['ok'] && (colecao($uid)[$op[1]] ?? 0) === $antes + 1 && $r['iniciante']['formado'] && !$r['iniciante']['ativo'], 'escolhe a carta e se forma');
ok(!chamar($jar, 'iniciante_escolher', ['carta' => $op[0]])['ok'], 'não escolhe duas vezes');
ok(in_resumo($uid) === null && ($nv2 = chamar($jar, 'novidades'))['ok'] && array_key_exists('iniciante', $nv2) && $nv2['iniciante'] === null, 'formado: some da faixa Hoje');

// conta que já era veterana quando o passe chegou
$jar2 = tempnam(sys_get_temp_dir(), 'jar');
$vet = cadastrar($jar2, "Iv$s");
db()->prepare('UPDATE usuarios SET xp = ? WHERE id = ?')->execute([xp_do_nivel(12), $vet]);
ok(($t2 = chamar($jar2, 'iniciante'))['ok'] && array_key_exists('iniciante', $t2) && $t2['iniciante'] === null && in_bonus_xp($vet, 12) === 0, 'conta que já estava no nível 10+ fica fora do passe');

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
