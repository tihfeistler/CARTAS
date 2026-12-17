<?php
// Conta reserva que desiste na hora não vira fábrica de vitórias (análise de 17/12):
// Sala não conta missões; vitória "relâmpago" (rival saiu antes de rodadas_min_vitoria) não conta missões,
// conquistas nem campeonato; Sala entre contas da mesma conexão não conta nada; o campeonato respeita o mesmo rival.
// Uso: php tests/rodar.php sala_trapaca   (ou à mão, com o servidor de teste: veja tests/guarda.php)
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste

require __DIR__ . '/../lib/base.php';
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
function vencer_diaria(int $uid): int
{
    $st = db()->prepare("SELECT COALESCE(SUM(progresso), 0) FROM diarias WHERE usuario_id = ? AND objetivo = 'vencer'");
    $st->execute([$uid]);
    return (int)$st->fetchColumn();
}
function vitorias(int $uid): int
{
    $st = db()->prepare('SELECT vitorias FROM usuarios WHERE id = ?');
    $st->execute([$uid]);
    return (int)$st->fetchColumn();
}
function pontos_camp(int $cid, int $uid): int
{
    $st = db()->prepare('SELECT pontos FROM campeonato_jogadores WHERE campeonato_id = ? AND usuario_id = ?');
    $st->execute([$cid, $uid]);
    return (int)$st->fetchColumn();
}

$s = substr((string)time(), -6);
$jar = [];
$uid = [];
foreach (['a', 'b'] as $k) {
    $jar[$k] = tempnam(sys_get_temp_dir(), 'jar');
    $r = chamar($jar[$k], 'conta', 'cadastro', ['nome' => "Trapaca$k$s", 'email' => "tr$k$s@teste.com", 'senha' => 'segredo1']);
    $uid[$k] = (int)($r['usuario']['id'] ?? 0);
}
ok($uid['a'] > 0 && $uid['b'] > 0, 'duas contas criadas');
chamar($jar['a'], 'extras', 'missoes'); // cria as missões do dia (há sempre uma "vencer"? se não houver, a conta abaixo vale 0 = 0)
db()->prepare("INSERT INTO diarias (usuario_id, dia, idx, objetivo, texto, meta, premio, progresso, resgatada)
    VALUES (?, CURDATE(), 9, 'vencer', 'Vença 9 partidas (teste)', 9, 1, 0, 0)
    ON DUPLICATE KEY UPDATE objetivo = 'vencer', meta = 9, progresso = 0, resgatada = 0")->execute([$uid['a']]);
db()->exec("INSERT INTO campeonatos (nome, inicio, fim, premios) VALUES ('Teste trapaça $s', NOW() - INTERVAL 1 HOUR, NOW() + INTERVAL 1 DAY, '[]')");
$cid = (int)db()->lastInsertId();
db()->prepare('INSERT INTO campeonato_jogadores (campeonato_id, usuario_id) VALUES (?, ?), (?, ?)')->execute([$cid, $uid['a'], $cid, $uid['b']]);

/** Sala de A com B; põe a partida na rodada $rodada e B desiste. Devolve o prêmio de A. */
$sala = function (int $rodada) use ($jar): array {
    $r = chamar($jar['a'], 'online', 'criar_sala', []);
    $pid = (int)($r['partida']['id'] ?? 0);
    chamar($jar['b'], 'online', 'entrar_sala', ['codigo' => $r['partida']['codigo_sala'] ?? '']);
    db()->prepare("UPDATE partidas SET estado = JSON_SET(estado, '$.rodada', ?) WHERE id = ?")->execute([$rodada, $pid]);
    chamar($jar['b'], 'partida', 'desistir', ['id' => $pid]);
    $f = chamar($jar['a'], 'partida', 'estado', null, ['id' => $pid]);
    return $f['partida']['jogo']['fim'] ?? [];
};

// 1) Sala, rival desiste na 1ª rodada: nada conta
[$v0, $d0, $c0] = [vitorias($uid['a']), vencer_diaria($uid['a']), pontos_camp($cid, $uid['a'])];
$fim = $sala(1);
ok(($fim['resultado'] ?? '') === 'vitoria', 'sala relâmpago: A vence');
ok(vitorias($uid['a']) === $v0, 'sala relâmpago: a vitória não entra na contagem (conquistas)');
ok(vencer_diaria($uid['a']) === $d0, 'sala relâmpago: missão "vencer" não anda');
ok(pontos_camp($cid, $uid['a']) === $c0, 'sala relâmpago: campeonato não soma');
ok(!empty($fim['premio']['nao_conta']), 'sala relâmpago: o jogador vê o aviso de que não conta');

// 2) Sala jogada de verdade (rival sai na rodada 15): conta vitória e campeonato, mas não missão (Sala não vale prêmio)
$fim = $sala(16);
ok(vitorias($uid['a']) === $v0 + 1, 'sala longa: a vitória conta');
ok(pontos_camp($cid, $uid['a']) === $c0 + 3, 'sala longa: campeonato soma 3 pontos');
ok(vencer_diaria($uid['a']) === $d0, 'sala longa: missão "vencer" não anda na Sala');
ok(empty($fim['premio']['nao_conta']), 'sala longa: sem aviso');

// 3) Contas da mesma conexão: a Sala continua liberada, mas nada conta
$ip = '203.0.113.' . random_int(1, 250);
db()->prepare('INSERT INTO usuario_ips (usuario_id, ip, visto) VALUES (?, ?, CURDATE()), (?, ?, CURDATE())')->execute([$uid['a'], $ip, $uid['b'], $ip]);
$fim = $sala(16);
ok(($fim['resultado'] ?? '') === 'vitoria', 'mesma conexão: a Sala continua jogável');
ok(vitorias($uid['a']) === $v0 + 1, 'mesma conexão: a vitória não entra na contagem');
ok(pontos_camp($cid, $uid['a']) === $c0 + 3, 'mesma conexão: campeonato não soma');
ok(!empty($fim['premio']['nao_conta']), 'mesma conexão: o jogador vê o aviso');
db()->prepare('DELETE FROM usuario_ips WHERE ip = ?')->execute([$ip]);

// 4) Campeonato: a mesma dupla só soma em 'mesmo_rival_dia' partidas por dia (Online e Sala juntos)
$max = (int)(config('antitrapaca')['mesmo_rival_dia'] ?? 5);
for ($i = 0; $i < $max; $i++) {
    $sala(16);
}
ok(pontos_camp($cid, $uid['a']) === $c0 + 3 * ($max - 2), "campeonato: só as $max primeiras partidas do dia contra o mesmo rival somam");

// 5) Online: rival desiste na hora. O prêmio da partida continua (decisão à parte), mas missão e conquista não contam
db()->exec('DELETE FROM fila');
$v1 = vitorias($uid['a']);
$d1 = vencer_diaria($uid['a']);
chamar($jar['a'], 'online', 'entrar_fila', ['tipo' => 'casual']);
chamar($jar['b'], 'online', 'entrar_fila', ['tipo' => 'casual']);
$pid = 0;
for ($i = 0; $i < 20 && !$pid; $i++) {
    $pid = (int)(chamar($jar['a'], 'online', 'status_fila')['partida'] ?? 0) ?: (int)(chamar($jar['b'], 'online', 'status_fila')['partida'] ?? 0);
    usleep(200000);
}
ok($pid > 0, 'online: as duas contas foram pareadas');
chamar($jar['b'], 'partida', 'desistir', ['id' => $pid]);
$fim = chamar($jar['a'], 'partida', 'estado', null, ['id' => $pid])['partida']['jogo']['fim'] ?? [];
ok(($fim['resultado'] ?? '') === 'vitoria' && (int)($fim['premio']['moedas'] ?? 0) > 0, 'online relâmpago: o vencedor ainda recebe as moedas da partida');
ok(vitorias($uid['a']) === $v1 && vencer_diaria($uid['a']) === $d1, 'online relâmpago: vitória e missão não contam');

db()->prepare('DELETE FROM campeonatos WHERE id = ?')->execute([$cid]);
echo $falhas ? "\n$falhas falha(s).\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
