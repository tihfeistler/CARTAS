<?php
// Regras de 17/12 (pedido do Tiago):
// - Sala (partida com amigo) não conta nada: moedas, pontos, XP, missões nem conquistas. Só o campeonato conta,
//   até 5 partidas por dia contra o mesmo rival (Online e Sala juntos).
// - Online: quem ficou não é punido porque o rival desistiu (a vitória conta normal).
// - Tempo por jogada no Online: estourou, o jogo escolhe o PIOR atributo da carta de quem sumiu; 3 vezes seguidas = derrota.
// Uso: php tests/rodar.php sala_tempo   (ou à mão, com o servidor de teste: veja tests/guarda.php)
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste

require __DIR__ . '/../lib/base.php';
// O campeonato semanal desliga os campeonatos de pontos corridos: liga de novo só durante este teste (como faria o painel).
db()->exec("REPLACE INTO config_jogo (caminho, valor) VALUES ('semanal.substitui_campeonatos', '0')");
register_shutdown_function(fn() => db()->exec("DELETE FROM config_jogo WHERE caminho = 'semanal.substitui_campeonatos'"));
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
function um_valor(string $sql, array $args): int
{
    $st = db()->prepare($sql);
    $st->execute($args);
    return (int)$st->fetchColumn();
}
$vencerDiaria = fn(int $uid) => um_valor("SELECT progresso FROM diarias WHERE usuario_id = ? AND dia = CURDATE() AND idx = 9", [$uid]);
$vitorias = fn(int $uid) => um_valor('SELECT vitorias FROM usuarios WHERE id = ?', [$uid]);
$moedas = fn(int $uid) => um_valor('SELECT moedas FROM usuarios WHERE id = ?', [$uid]);

$s = substr((string)time(), -6);
$jar = [];
$uid = [];
foreach (['a', 'b'] as $k) {
    $jar[$k] = tempnam(sys_get_temp_dir(), 'jar');
    $r = chamar($jar[$k], 'conta', 'cadastro', ['nome' => "Tempo$k$s", 'email' => "tp$k$s@teste.com", 'senha' => 'segredo1']);
    $uid[$k] = (int)($r['usuario']['id'] ?? 0);
}
ok($uid['a'] > 0 && $uid['b'] > 0, 'duas contas criadas');
chamar($jar['a'], 'extras', 'missoes'); // cria as missões do dia; e uma "vencer" de teste, para medir
db()->prepare("INSERT INTO diarias (usuario_id, dia, idx, objetivo, texto, meta, premio, progresso, resgatada)
    VALUES (?, CURDATE(), 9, 'vencer', 'Vença 9 partidas (teste)', 9, 1, 0, 0)
    ON DUPLICATE KEY UPDATE objetivo = 'vencer', meta = 9, progresso = 0, resgatada = 0")->execute([$uid['a']]);
db()->exec("INSERT INTO campeonatos (nome, inicio, fim, premios) VALUES ('Teste sala $s', NOW() - INTERVAL 1 HOUR, NOW() + INTERVAL 1 DAY, '[]')");
$cid = (int)db()->lastInsertId();
db()->prepare('INSERT INTO campeonato_jogadores (campeonato_id, usuario_id) VALUES (?, ?), (?, ?)')->execute([$cid, $uid['a'], $cid, $uid['b']]);
$pontosCamp = fn() => um_valor('SELECT pontos FROM campeonato_jogadores WHERE campeonato_id = ? AND usuario_id = ?', [$cid, $uid['a']]);

// 1) Sala: nada conta
[$v0, $d0, $m0, $c0] = [$vitorias($uid['a']), $vencerDiaria($uid['a']), $moedas($uid['a']), $pontosCamp()];
$r = chamar($jar['a'], 'online', 'criar_sala', []);
$pid = (int)($r['partida']['id'] ?? 0);
chamar($jar['b'], 'online', 'entrar_sala', ['codigo' => $r['partida']['codigo_sala'] ?? '']);
db()->prepare("UPDATE partidas SET estado = JSON_SET(estado, '$.rodada', 20) WHERE id = ?")->execute([$pid]);
chamar($jar['b'], 'partida', 'desistir', ['id' => $pid]);
$fim = chamar($jar['a'], 'partida', 'estado', null, ['id' => $pid])['partida']['jogo']['fim'] ?? [];
ok(($fim['resultado'] ?? '') === 'vitoria', 'sala: A vence');
ok($vitorias($uid['a']) === $v0 && $vencerDiaria($uid['a']) === $d0 && $moedas($uid['a']) === $m0, 'sala: não conta vitória, missão nem moedas');
ok($pontosCamp() === $c0 + 3, 'sala: soma no campeonato (é onde os inscritos se enfrentam)');
ok(!empty($fim['premio']['sem_premio']) && (int)($fim['premio']['xp'] ?? 0) === 0, 'sala: aviso de partida entre amigos e sem XP');

// 2) Online: o rival desiste na hora e quem ficou ganha normal (moedas, vitória, missão, campeonato)
$parear = function () use ($jar): int {
    db()->exec('DELETE FROM fila');
    chamar($jar['a'], 'online', 'entrar_fila', ['tipo' => 'casual']);
    chamar($jar['b'], 'online', 'entrar_fila', ['tipo' => 'casual']);
    for ($i = 0; $i < 25; $i++) {
        $pid = (int)(chamar($jar['a'], 'online', 'status_fila')['partida'] ?? 0) ?: (int)(chamar($jar['b'], 'online', 'status_fila')['partida'] ?? 0);
        if ($pid) {
            return $pid;
        }
        usleep(200000);
    }
    return 0;
};
$pid = $parear();
ok($pid > 0, 'online: pareados');
chamar($jar['b'], 'partida', 'desistir', ['id' => $pid]);
$fim = chamar($jar['a'], 'partida', 'estado', null, ['id' => $pid])['partida']['jogo']['fim'] ?? [];
ok(($fim['resultado'] ?? '') === 'vitoria' && (int)($fim['premio']['moedas'] ?? 0) > 0 && $moedas($uid['a']) > $m0, 'online: quem ficou recebe as moedas');
ok($vitorias($uid['a']) === $v0 + 1 && $vencerDiaria($uid['a']) === $d0 + 1, 'online: a vitória e a missão contam (sem punição)');
ok($pontosCamp() === $c0 + 6, 'online: campeonato soma 3 pontos');
// 2b) campeonato: a partir da 6ª partida do dia contra o mesmo rival (Sala + Online), não soma mais
$max = (int)(config('antitrapaca')['mesmo_rival_dia'] ?? 5);
for ($i = 2; $i < $max + 2; $i++) {
    $r = chamar($jar['a'], 'online', 'criar_sala', []);
    chamar($jar['b'], 'online', 'entrar_sala', ['codigo' => $r['partida']['codigo_sala'] ?? '']);
    chamar($jar['b'], 'partida', 'desistir', ['id' => (int)($r['partida']['id'] ?? 0)]);
    chamar($jar['a'], 'partida', 'estado', null, ['id' => (int)($r['partida']['id'] ?? 0)]);
}
ok($pontosCamp() === $c0 + 3 * $max, "campeonato: só as $max primeiras partidas do dia contra o mesmo rival somam");

// 3) Tempo por jogada: B some. A cada prazo vencido o jogo escolhe o pior atributo de B; na 3ª vez seguida, B perde.
$pid = $parear();
ok($pid > 0, 'tempo: pareados de novo');
$p = chamar($jar['a'], 'partida', 'estado', null, ['id' => $pid])['partida'];
ok((int)db()->query("SELECT JSON_EXTRACT(estado, '$.seg_jogada') FROM partidas WHERE id = $pid")->fetchColumn() > 0, 'tempo: a partida online tem prazo por jogada');
chamar($jar['a'], 'partida', 'parimpar', ['id' => $pid, 'escolha' => 'par', 'numero' => 1]);
$vencePrazo = fn() => db()->prepare("UPDATE partidas SET estado = JSON_SET(estado, '$.prazo', ?) WHERE id = ?")->execute([time() - 1, $pid]);
$piorOk = true;
$timeouts = 0;
$fim = null;
for ($i = 0; $i < 300 && !$fim; $i++) {
    $p = chamar($jar['a'], 'partida', 'estado', null, ['id' => $pid])['partida'] ?? [];
    $g = $p['jogo'] ?? [];
    if (!empty($g['fim'])) {
        $fim = $g['fim'];
        break;
    }
    if (!empty($g['parimpar']['pendente'])) { // B não jogou o par ou ímpar: o prazo vence
        $vencePrazo();
        continue;
    }
    if (!empty($g['minha_vez'])) { // A joga o atributo mais fraco (para B ter a vez de vez em quando)
        $v = $g['carta']['valores'];
        asort($v);
        chamar($jar['a'], 'partida', 'jogar', ['id' => $pid, 'atributo' => array_key_first($v)]);
        continue;
    }
    // vez de B, que sumiu: o prazo vence
    $antes = (int)($g['rodada'] ?? 0);
    $vencePrazo();
    $p = chamar($jar['a'], 'partida', 'estado', null, ['id' => $pid])['partida'] ?? [];
    $u = $p['jogo']['ultima'] ?? null;
    if ($u && (int)$u['rodada'] === $antes && $u['escolheu'] === 'oponente') {
        $timeouts++;
        $dele = $u['dele']['valores'] ?? [];
        // o escolhido é o pior atributo da carta dele (pelo percentil; aqui conferimos que não foi o maior valor bruto)
        if ($dele && $u['atributo'] === array_search(max($dele), $dele, true) && count(array_unique($dele)) > 1) {
            $piorOk = false;
        }
    }
    if (!empty($p['jogo']['fim'])) {
        $fim = $p['jogo']['fim'];
    }
}
ok($fim !== null, 'tempo: a partida termina (ninguém espera para sempre)');
ok(($fim['resultado'] ?? '') === 'vitoria' && ($fim['motivo'] ?? '') === 'abandono', 'tempo: quem sumiu perde por abandono depois de 3 prazos seguidos');
ok($timeouts >= 3 && $piorOk, "tempo: em cada prazo vencido o jogo escolheu o pior atributo de quem sumiu ($timeouts vezes)");

db()->prepare('DELETE FROM campeonatos WHERE id = ?')->execute([$cid]);
echo $falhas ? "\n$falhas falha(s).\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
