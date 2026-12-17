<?php
// Torneios de sábado e domingo: inscrição, chave com rivais automáticos, partida entre pessoas (os dois prontos),
// partida contra rival automático, W.O. no prazo e prêmios.
// ATENÇÃO: apaga os torneios desta semana. Rode só num banco de teste.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/torneio_test.php http://127.0.0.1:8099
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/torneio.php';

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
function terminar(int $id, int $vencedor): void
{
    transacao(function () use ($id, $vencedor) {
        $p = partida_carregar($id, true);
        $p['estado']['fim'] = ['vencedor' => $vencedor, 'motivo' => 'cartas'];
        partida_premiar($p);
        $p['status'] = 'fim';
        partida_salvar($p);
    });
}
function moedas(int $uid): int
{
    return (int)db()->query("SELECT moedas FROM usuarios WHERE id = $uid")->fetchColumn();
}
function limpar(): void
{
    $st = db()->prepare('SELECT id FROM torneios WHERE sabado IN (?, ?)');
    $st->execute([tn_dia('sab'), tn_dia('dom')]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
        foreach (['torneio_jogos', 'torneio_jogadores', 'torneio_inscritos'] as $tb) {
            db()->prepare("DELETE FROM $tb WHERE torneio_id = ?")->execute([$id]);
        }
        db()->prepare('DELETE FROM torneios WHERE id = ?')->execute([$id]);
    }
}

// O campeonato semanal desliga o torneio automático: liga de novo só durante este teste (como faria o painel).
db()->exec("REPLACE INTO config_jogo (caminho, valor) VALUES ('semanal.substitui_torneio', '0')");
register_shutdown_function(fn() => db()->exec("DELETE FROM config_jogo WHERE caminho = 'semanal.substitui_torneio'"));
$cfg = tn_cfg();
limpar();
$s = substr((string)(int)(microtime(true) * 10), -7);
$c = [];
foreach (['A', 'B', 'C'] as $k) {
    $jar = tempnam(sys_get_temp_dir(), 'jar');
    $u = chamar($jar, 'conta', 'cadastro', ['nome' => "Tn$k$s", 'email' => "tn$k$s@teste.com", 'senha' => 'segredo1'])['usuario'];
    $c[$k] = ['jar' => $jar, 'id' => (int)$u['id'], 'nome' => $u['nome']];
    db()->prepare('UPDATE usuarios SET moedas = 1000 WHERE id = ?')->execute([$u['id']]);
}
[$A, $B, $C] = [$c['A'], $c['B'], $c['C']];
db()->prepare('UPDATE usuarios SET admin = 1 WHERE id = ?')->execute([$A['id']]);

// Prêmios: % das inscrições de pessoas, com mínimo garantido
$p16 = tn_premios(16);
ok($p16['total'] === 2880 && $p16['pos'] === [1 => 1440, 2 => 720, 3 => 360], '16 pessoas: total 2880 = 1440 / 720 / 360 (cada semi)');
ok(tn_premios(1)['total'] === (int)$cfg['garantia'] && tn_premios(0)['pos'][1] === 200, 'poucas pessoas: mínimo garantido de ' . $cfg['garantia']);
ok($p16['pos'][1] + $p16['pos'][2] + 2 * $p16['pos'][3] <= $p16['total'] && $p16['total'] < 16 * $cfg['inscricao'], 'prêmio nunca passa do que as inscrições pagam (com 16 pessoas)');

// Datas: um torneio no sábado e outro no domingo, começam às 14h de Brasília
$t = chamar($A['jar'], 'torneio', 'tela', null, ['dia' => 'sab']);
ok($t['ok'] && $t['torneio']['status'] === 'inscricoes' && $t['torneio']['sabado'] === tn_sabado() && $t['torneio']['qual'] === 'sab', 'torneio de sábado aberto para inscrição (' . $t['torneio']['sabado'] . ')');
$dt = (new DateTimeImmutable('@' . $t['torneio']['inicio']))->setTimezone(tn_fuso());
ok($dt->format('N H:i') === '6 14:00', 'sábado começa às 14h (Brasília)');
ok(count($t['fases']) === 4 && $t['fases'][0]['nome'] === 'Oitavas de final' && $t['fases'][3]['nome'] === 'Final', 'quatro fases: oitavas, quartas, semifinal e final');
$dtf = (new DateTimeImmutable('@' . $t['fases'][3]['prazo']))->setTimezone(tn_fuso());
ok($dtf->format('N H:i') === '6 22:00', 'a final acaba no mesmo dia, às 22h');
ok(count($t['dias']) === 2 && $t['dias'][1]['qual'] === 'dom', 'abas de sábado e domingo');
$d = chamar($A['jar'], 'torneio', 'tela', null, ['dia' => 'dom']);
$dtd = (new DateTimeImmutable('@' . $d['torneio']['inicio']))->setTimezone(tn_fuso());
ok($d['torneio']['id'] !== $t['torneio']['id'] && $dtd->format('N H:i') === '7 14:00', 'torneio de domingo é outro e começa domingo às 14h');
$r = chamar($C['jar'], 'torneio', 'inscrever', ['dia' => 'dom']);
ok($r['ok'] && $r['inscrito'] && $r['torneio']['qual'] === 'dom' && moedas($C['id']) === 1000 - $cfg['inscricao'], 'C se inscreve no de domingo');
ok(!chamar($C['jar'], 'torneio', 'tela', null, ['dia' => 'sab'])['inscrito'], 'inscrição de domingo não vale no sábado');
chamar($C['jar'], 'torneio', 'sair', ['dia' => 'dom']);

// Inscrição
$r = chamar($A['jar'], 'torneio', 'inscrever', []);
ok($r['ok'] && $r['inscrito'] && moedas($A['id']) === 1000 - $cfg['inscricao'], 'A se inscreve e paga ' . $cfg['inscricao']);
ok(!chamar($A['jar'], 'torneio', 'inscrever', [])['ok'], 'não se inscreve duas vezes');
chamar($B['jar'], 'torneio', 'inscrever', []);
$r = chamar($B['jar'], 'torneio', 'sair', []);
ok($r['ok'] && !$r['inscrito'] && moedas($B['id']) === 1000, 'B sai antes de começar e recebe de volta');
$r = chamar($B['jar'], 'torneio', 'inscrever', []);
ok($r['inscritos'] === 2, '2 inscritos');
ok(!chamar($B['jar'], 'torneio', 'adiantar', [])['ok'], 'só o admin adianta o torneio');

// Começa: chave de 16 com rivais automáticos
$r = chamar($A['jar'], 'torneio', 'adiantar', []);
ok($r['ok'] && $r['torneio']['status'] === 'andamento' && $r['torneio']['rodada'] === 1, 'admin fecha as inscrições: torneio começa');
$tid = $r['torneio']['id'];
$lug = tn_lugares($tid);
ok(count($lug) === 16 && count(array_filter($lug, fn($l) => $l['bot'])) === 14, '16 lugares: 2 pessoas e 14 rivais automáticos');
ok(!chamar($C['jar'], 'torneio', 'inscrever', [])['ok'], 'depois de começar ninguém se inscreve');
ok(!chamar($C['jar'], 'torneio', 'jogar', [])['ok'], 'quem não está no torneio não joga');

// Coloca A e B no jogo 1 (A x B) para testar a partida entre pessoas
$slotA = array_values(array_filter($lug, fn($l) => $l['uid'] === $A['id']))[0]['slot'];
$slotB = array_values(array_filter($lug, fn($l) => $l['uid'] === $B['id']))[0]['slot'];
$troca = function (int $s1, int $s2) use ($tid) {
    db()->prepare('UPDATE torneio_jogadores SET slot = 99 WHERE torneio_id = ? AND slot = ?')->execute([$tid, $s1]);
    db()->prepare('UPDATE torneio_jogadores SET slot = ? WHERE torneio_id = ? AND slot = ?')->execute([$s1, $tid, $s2]);
    db()->prepare('UPDATE torneio_jogadores SET slot = ? WHERE torneio_id = ? AND slot = 99')->execute([$s2, $tid]);
};
$troca($slotA, 1);
$lug = tn_lugares($tid);
$slotB = array_values(array_filter($lug, fn($l) => $l['uid'] === $B['id']))[0]['slot'];
$troca($slotB, 2);
db()->prepare('UPDATE torneio_jogos SET vencedor = NULL, wo = 0 WHERE torneio_id = ? AND rodada = 1')->execute([$tid]);
$t = chamar($A['jar'], 'torneio', 'tela', null);
$j1 = $t['fases'][0]['jogos'][0];
ok($j1['a']['eu'] && $j1['b']['nome'] === $B['nome'] && $t['situacao'] === 'jogar', 'jogo 1: A x B');
ok(count(array_filter($t['fases'][0]['jogos'], fn($j) => $j['vencedor'] !== null)) === 7, 'os 7 jogos entre rivais automáticos já foram decididos');

$r = chamar($A['jar'], 'torneio', 'jogar', []);
ok($r['ok'] && !empty($r['esperando']), 'A fica pronto e espera B');
$r = chamar($B['jar'], 'torneio', 'jogar', []);
ok($r['ok'] && !empty($r['partida']), 'B fica pronto: a partida começa');
$pid = (int)$r['partida'];
$r = chamar($A['jar'], 'torneio', 'jogar', []);
ok((int)($r['partida'] ?? 0) === $pid, 'A recebe a mesma partida');
$v = chamar($A['jar'], 'partida', 'estado', null, ['id' => $pid])['partida'];
ok($v['modo'] === 'online' && !empty($v['casual']) && ($v['torneio']['fase'] ?? '') === 'Oitavas de final', 'partida Online casual marcada como Oitavas de final');
$pts = (int)db()->query("SELECT pontos FROM usuarios WHERE id = {$B['id']}")->fetchColumn();
$ladoA = (int)db()->query("SELECT IF(j1 = {$A['id']}, 1, 2) FROM partidas WHERE id = $pid")->fetchColumn();
terminar($pid, $ladoA);
ok((int)db()->query("SELECT pontos FROM usuarios WHERE id = {$B['id']}")->fetchColumn() === $pts, 'derrota no torneio não tira pontos do ranqueado');
$t = chamar($A['jar'], 'torneio', 'tela', null);
ok($t['torneio']['rodada'] === 2 && $t['fases'][0]['jogos'][0]['vencedor'] === 1, 'A vence e a chave vai para as quartas');
ok(chamar($B['jar'], 'torneio', 'tela', null)['situacao'] === 'eliminado', 'B aparece como eliminado');

// Quartas e semifinal contra rivais automáticos: começam na hora
$rival = $t['fases'][1]['jogos'][0]['b']['nome'];
$r = chamar($A['jar'], 'torneio', 'jogar', []);
ok($r['ok'] && !empty($r['partida']), 'quartas contra rival automático começa na hora');
$v = chamar($A['jar'], 'partida', 'estado', null, ['id' => $r['partida']])['partida'];
ok($v['oponente']['nome'] === $rival, "o rival é $rival, como na chave");
terminar((int)$r['partida'], 1);
$r = chamar($A['jar'], 'torneio', 'jogar', []);
terminar((int)$r['partida'], 1);
$t = chamar($A['jar'], 'torneio', 'tela', null);
ok($t['torneio']['rodada'] === 4 && $t['fases'][2]['jogos'][1]['vencedor'] !== null && $t['torneio']['fase'] === 'Final', 'A na final (a outra semi já foi decidida)');

// Final: A não joga e o prazo acaba (admin adianta) = W.O.
$m0 = moedas($A['id']);
$r = chamar($A['jar'], 'torneio', 'adiantar', []);
ok($r['torneio']['status'] === 'fim' && $r['fases'][3]['jogos'][0]['wo'] && $r['torneio']['campeao'] !== $A['nome'], 'sem jogar a final, A perde por W.O.');
$vice = tn_premios(2)['pos'][2];
ok(moedas($A['id']) === $m0 + $vice, "vice-campeão ganha $vice moedas (2 pessoas: vale o mínimo garantido)");
$pr = db()->query("SELECT mensagem FROM presentes WHERE usuario_id = {$A['id']} ORDER BY id DESC LIMIT 1")->fetchColumn();
ok(str_contains((string)$pr, 'vice'), 'aviso de prêmio para A');
ok((int)db()->query("SELECT COUNT(*) FROM presentes WHERE usuario_id = {$B['id']} AND mensagem LIKE '%Torneio%'")->fetchColumn() === 0, 'B (eliminado nas oitavas) não ganha prêmio');

// Campeão humano (no domingo) ganha o verso exclusivo
limpar();
tn_atual('dom');
chamar($C['jar'], 'torneio', 'inscrever', ['dia' => 'dom']);
chamar($A['jar'], 'torneio', 'adiantar', ['dia' => 'dom']);
$jogadas = 0;
$m0 = moedas($C['id']);
while (($t = chamar($C['jar'], 'torneio', 'tela', null, ['dia' => 'dom']))['situacao'] === 'jogar' && $jogadas++ < 6) {
    $r = chamar($C['jar'], 'torneio', 'jogar', ['dia' => 'dom']);
    terminar((int)$r['partida'], 1);
}
$t = chamar($C['jar'], 'torneio', 'tela', null, ['dia' => 'dom']);
ok($t['torneio']['status'] === 'fim' && $t['torneio']['campeao'] === $C['nome'] && $jogadas === 4, 'C vence as 4 partidas e é campeão de domingo');
ok(moedas($C['id']) - $m0 >= tn_premios(1)['pos'][1], 'campeão recebe ' . tn_premios(1)['pos'][1] . ' moedas');
$pr = db()->query("SELECT mensagem FROM presentes WHERE usuario_id = {$C['id']} ORDER BY id DESC LIMIT 1")->fetchColumn();
ok(str_contains((string)$pr, 'domingo'), 'aviso diz que foi o torneio de domingo');
ok((int)db()->query("SELECT COUNT(*) FROM visuais WHERE usuario_id = {$C['id']} AND item = 'taca-torneio'")->fetchColumn() === 1, 'campeão ganha o verso Taça do Torneio');

// Empate decide por rodadas vencidas
ok((function () {
    $id = (int)db()->query('SELECT id FROM torneios ORDER BY id DESC LIMIT 1')->fetchColumn();
    db()->prepare('INSERT IGNORE INTO torneio_jogos (torneio_id, rodada, jogo, a, b) VALUES (?, 9, 1, 3, 4)')->execute([$id]);
    tn_resultado(['torneio' => ['id' => $id, 'rodada' => 9, 'jogo' => 1, 'slots' => ['1' => 3, '2' => 4]], 'stats' => ['1' => ['rodadas' => 5], '2' => ['rodadas' => 9]]], 0);
    $v = (int)db()->query("SELECT vencedor FROM torneio_jogos WHERE torneio_id = $id AND rodada = 9")->fetchColumn();
    db()->exec("DELETE FROM torneio_jogos WHERE torneio_id = $id AND rodada = 9");
    return $v === 4;
})(), 'empate: passa quem venceu mais rodadas');

// Sem inscritos: cancelado
limpar();
tn_atual('sab');
$r = chamar($A['jar'], 'torneio', 'adiantar', ['dia' => 'sab']);
ok($r['torneio']['status'] === 'cancelado', 'sem inscritos, o torneio é cancelado');
limpar();

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
