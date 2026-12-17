<?php
// Campeonato semanal: horário que vale ponto (seg-sex 19h-22h, só Online), pontos 3/1/0, plano das fases
// (Preliminar quando não fecha potência de 2, sábado jogo único, domingo MD3 com 3º lugar), mata-mata inteiro
// com 80 e com 130 classificados, série melhor de 3 pela API, quem pode entrar na tela e os prêmios.
// ATENÇÃO: apaga o campeonato semanal desta semana. Rode só num banco de teste (php tests/rodar.php semanal).
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/semanal.php';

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
function apagar_semana(string $sem): void
{
    foreach (['semanal', 'semanal_pontos', 'semanal_classificados', 'semanal_jogos'] as $tb) {
        db()->prepare("DELETE FROM $tb WHERE semana = ?")->execute([$sem]);
    }
}
function moedas(int $uid): int
{
    return (int)db()->query("SELECT moedas FROM usuarios WHERE id = $uid")->fetchColumn();
}
$fuso = cs_fuso();
$ts = fn(string $quando) => (new DateTimeImmutable($quando, $fuso))->getTimestamp();

// ---------- Horário que vale ponto ----------
ok(cs_janela($ts('2020-01-06 19:00')) === '2020-01-06', 'segunda 19h00 vale (semana de 06/01)');
ok(cs_janela($ts('2020-01-10 21:59')) === '2020-01-06', 'sexta 21h59 vale');
ok(cs_janela($ts('2020-01-08 22:00')) === null && cs_janela($ts('2020-01-08 18:59')) === null, 'antes das 19h e a partir das 22h não vale');
ok(cs_janela($ts('2020-01-11 20:00')) === null && cs_janela($ts('2020-01-12 20:00')) === null, 'sábado e domingo não valem ponto');
ok(cs_sorteio_em('2020-01-06') === $ts('2020-01-10 22:30'), 'sorteio na sexta às 22h30 (30 min de folga)');

// ---------- Plano das fases ----------
$nomes = fn(int $n) => array_column(cs_plano('2020-01-06', $n), 'nome');
$p80 = cs_plano('2020-01-06', 80);
ok(array_column($p80, 'nome') === ['Preliminar', 'Fase de 64', 'Fase de 32', 'Oitavas de final', 'Quartas de final', 'Semifinal', 'Final e 3º lugar'],
    '80 classificados: Preliminar, 64, 32, oitavas (sábado), quartas, semi, final + 3º (domingo)');
ok(array_column($p80, 'dia') === ['sab', 'sab', 'sab', 'sab', 'dom', 'dom', 'dom'], '80: as 4 primeiras no sábado, as 3 últimas no domingo');
ok(array_column($p80, 'vitorias') === [1, 1, 1, 1, 2, 2, 2], 'sábado jogo único, domingo melhor de 3');
ok(array_column($p80, 'horario') === [$ts('2020-01-11 13:00'), $ts('2020-01-11 15:00'), $ts('2020-01-11 17:00'), $ts('2020-01-11 19:00'),
    $ts('2020-01-12 14:00'), $ts('2020-01-12 16:00'), $ts('2020-01-12 18:00')], 'horários: sábado 13h, 15h, 17h, 19h; domingo 14h, 16h, 18h');
ok($p80[0]['abre'] === $ts('2020-01-11 12:50') && $p80[0]['prazo'] === $ts('2020-01-11 13:30'), 'lobby abre 12h50, tolerância até 13h30');
ok(empty($p80[4]['chave']) && !empty($p80[5]['chave']) && !empty($p80[6]['terceiro']), 'quartas sorteadas, semi em chave fixa, final com 3º lugar');
ok($nomes(128) === ['Fase de 128', 'Fase de 64', 'Fase de 32', 'Oitavas de final', 'Quartas de final', 'Semifinal', 'Final e 3º lugar'], '128: sem preliminar');
ok($nomes(8) === ['Quartas de final', 'Semifinal', 'Final e 3º lugar'], '8: começa direto nas quartas de domingo');
ok($nomes(5) === ['Preliminar', 'Semifinal', 'Final e 3º lugar'], '5: preliminar no sábado, semi e final no domingo');
ok($nomes(2) === ['Final'], '2: só a final');

// ---------- Contas de teste ----------
$s = substr((string)(int)(microtime(true) * 10), -7);
$c = [];
foreach (['A', 'B', 'C', 'D', 'E'] as $k) {
    $jar = tempnam(sys_get_temp_dir(), 'jar');
    $u = chamar($jar, 'conta', 'cadastro', ['nome' => "Cs$k$s", 'email' => "cs$k$s@teste.com", 'senha' => 'segredo1'])['usuario'];
    $c[$k] = ['jar' => $jar, 'id' => (int)$u['id']];
}
[$A, $B, $C, $D, $E] = [$c['A'], $c['B'], $c['C'], $c['D'], $c['E']];
db()->prepare('UPDATE usuarios SET admin = 1 WHERE id = ?')->execute([$E['id']]);

// ---------- Pontos da semana ----------
$sem = '2020-01-06';
apagar_semana($sem);
$dA = deck_para_jogar($A['id']);
$dB = deck_para_jogar($B['id']);
$jogo = function (string $modo, ?int $j2, string $quando, int $vencedor, array $extra = []) use ($A, $dA, $dB, $ts) {
    $pid = partida_criar($modo, $A['id'], $j2, $dA, $j2 ? $dB : bot_deck($dA), $modo === 'ia' ? 'facil' : null, $extra + ['criada_em' => $ts($quando)]);
    terminar($pid, $vencedor);
};
$jogo('online', $B['id'], '2020-01-06 19:30', 1);                        // ranqueado: A vence
$jogo('online', $B['id'], '2020-01-07 21:00', 0, ['casual' => true]);     // casual: empate
$jogo('online', null, '2020-01-08 20:00', 2, ['casual' => true, 'bot' => bot_criar(1000)]); // contra o rival automático: A perde
$jogo('sala', $B['id'], '2020-01-08 20:30', 1);                           // Sala: não conta
$jogo('online', $B['id'], '2020-01-09 22:10', 1, ['casual' => true]);     // depois das 22h: não conta
$jogo('online', $B['id'], '2020-01-11 20:00', 1, ['casual' => true]);     // sábado: não conta
$jogo('ia', null, '2020-01-09 20:00', 1);                                 // contra o computador: não conta
$tab = cs_tabela($sem);
$la = array_values(array_filter($tab, fn($l) => $l['id'] === $A['id']))[0] ?? null;
$lb = array_values(array_filter($tab, fn($l) => $l['id'] === $B['id']))[0] ?? null;
ok($la && $la['pontos'] === 4 && $la['jogos'] === 3 && $la['vitorias'] === 1 && $la['empates'] === 1 && $la['derrotas'] === 1,
    'A: vitória 3 + empate 1 + derrota 0 = 4 pts em 3 jogos (ranqueado, casual e rival automático contam)');
ok($lb && $lb['pontos'] === 1 && $lb['jogos'] === 2, 'B: 1 pt em 2 jogos (Sala, fora do horário e fim de semana não contam)');
ok($tab[0]['id'] === $A['id'], 'A lidera a tabela');
db()->prepare("INSERT INTO semanal (semana, status) VALUES (?, 'cancelado')")->execute([$sem]);
$jogo('online', $B['id'], '2020-01-10 21:00', 1);
ok(cs_tabela($sem)[0]['pontos'] === 4, 'depois que a tabela fecha (sorteio feito), não soma mais');
apagar_semana($sem);

// ---------- Mata-mata inteiro com 80 (prazos vencidos: tudo vai por W.O. até o fim) ----------
function criar_jogadores(int $n, string $pref): array
{
    $ids = [];
    $ins = db()->prepare('INSERT INTO usuarios (nome, email, senha_hash, moedas) VALUES (?, ?, ?, 0)');
    for ($i = 0; $i < $n; $i++) {
        $ins->execute([substr("$pref$i", 0, 40), "$pref$i@teste.com", 'x']);
        $ids[] = (int)db()->lastInsertId();
    }
    return $ids;
}
$sem = '2020-01-13';
apagar_semana($sem);
$ids = criar_jogadores(80, "Cs80x$s");
$pt = db()->prepare('INSERT INTO semanal_pontos (semana, usuario_id, pontos, vitorias, jogos) VALUES (?, ?, ?, ?, ?)');
foreach ($ids as $i => $u) {
    $pt->execute([$sem, $u, 300 - 3 * $i, 100 - $i, 100]); // posição i+1
}
db()->prepare('INSERT INTO semanal (semana) VALUES (?)')->execute([$sem]);
for ($i = 0; $i < 10 && cs_carregar($sem)['status'] !== 'fim'; $i++) {
    cs_avancar($sem, true); // admin "encerrar a fase agora": W.O. em quem não jogou, fase por fase
}
$sx = cs_carregar($sem);
$f1 = cs_jogos($sem, 1);
$duelos = array_values(array_filter($f1, fn($j) => $j['b'] !== null));
$diretos = array_values(array_filter($f1, fn($j) => $j['b'] === null));
ok(count($duelos) === 16 && count($diretos) === 48, 'Preliminar: 16 duelos (32 jogadores) e 48 passam direto');
ok(array_column($diretos, 'a') == array_slice($ids, 0, 48), 'passam direto os 48 melhores da tabela');
$noDuelo = array_merge(array_column($duelos, 'a'), array_column($duelos, 'b'));
sort($noDuelo);
ok($noDuelo === array_slice($ids, 48), 'jogam a Preliminar os 32 de menor pontuação');
$f2 = cs_jogos($sem, 2);
$na2 = array_merge(array_column($f2, 'a'), array_column($f2, 'b'));
ok(count($f2) === 32 && count(array_unique($na2)) === 64 && !array_diff(array_slice($ids, 0, 48), $na2), 'Fase de 64: 32 jogos com os 48 diretos + 16 vencedores');
ok(count(cs_jogos($sem, 4)) === 8 && count(cs_jogos($sem, 5)) === 4, 'oitavas com 8 jogos (sobram 8) e quartas com 4');
$semi = cs_jogos($sem, 6);
$qf = cs_jogos($sem, 5);
ok($semi[0]['a'] === $qf[0]['vencedor'] && $semi[0]['b'] === $qf[1]['vencedor'] && $semi[1]['a'] === $qf[2]['vencedor'] && $semi[1]['b'] === $qf[3]['vencedor'],
    'semifinal: vencedor do 1 x vencedor do 2, vencedor do 3 x vencedor do 4');
$fin = cs_jogos($sem, 7);
$perdSemi = array_map(fn($j) => $j['vencedor'] === $j['a'] ? $j['b'] : $j['a'], $semi);
ok(count($fin) === 2 && !$fin[0]['terceiro'] && $fin[1]['terceiro'] && [$fin[1]['a'], $fin[1]['b']] === $perdSemi
    && [$fin[0]['a'], $fin[0]['b']] === array_column($semi, 'vencedor'), 'final entre os vencedores e 3º lugar entre os perdedores das semis');
ok($sx['status'] === 'fim' && (int)$sx['campeao'] === $fin[0]['vencedor'], 'campeonato termina com o campeão gravado');
$soma = (int)db()->query('SELECT SUM(moedas) FROM usuarios WHERE id IN (' . implode(',', $ids) . ')')->fetchColumn();
ok($soma === 5000 + 2500 + 1500 + 1000 + 4 * 500 && moedas($fin[0]['vencedor']) === 5000, 'prêmios: 5000 / 2500 / 1500 / 1000 / 500 para cada um das quartas');
ok(cs_participa($sx, $fin[0]['vencedor']) && !cs_participa($sx, $C['id']), 'no fim, os classificados entram na tela; os outros não');

// ---------- 130 jogadores: só os 128 melhores ----------
$sem = '2020-01-20';
apagar_semana($sem);
$ids130 = criar_jogadores(130, "Cs130x$s");
foreach ($ids130 as $i => $u) {
    $pt->execute([$sem, $u, 1000 - $i, 0, 1]);
}
db()->prepare('INSERT INTO semanal (semana) VALUES (?)')->execute([$sem]);
cs_avancar($sem);
$nc = (int)db()->query("SELECT COUNT(*) FROM semanal_classificados WHERE semana = '$sem'")->fetchColumn();
$f1 = cs_jogos($sem, 1);
ok($nc === 128 && count($f1) === 64 && !array_filter($f1, fn($j) => $j['b'] === null), '130 pontuaram: 128 classificados, Fase de 128 com 64 jogos, ninguém passa direto');
ok(!in_array($ids130[128], array_merge(array_column($f1, 'a'), array_column($f1, 'b')), true), 'o 129º fica de fora');

// ---------- Domingo pela API: lobby, 2 min para o deck, MD3 e W.O. por não aparecer ----------
$sem = cs_semana();
apagar_semana($sem);
$plano = [['nome' => 'Final e 3º lugar', 'dia' => 'dom', 'jogadores' => 2, 'horario' => time() - 60, 'abre' => time() - 660, 'prazo' => time() + 1740, 'vitorias' => 2, 'terceiro' => true]];
db()->prepare("INSERT INTO semanal (semana, status, fase, plano) VALUES (?, 'mata', 1, ?)")->execute([$sem, json_encode($plano)]);
transacao(fn($pdo) => cs_gravar_jogos($pdo, $sem, 1, [[$A['id'], $B['id']], [$C['id'], $D['id'], true]], time() - 60));
$mA = moedas($A['id']);
$v = chamar($E['jar'], 'semanal', 'vitrine', null)['vitrine'];
ok($v['status'] === 'mata' && !$v['participa'] && count($v['jogos']) === 2, 'vitrine aparece para todos (E não participa)');
$r = chamar($E['jar'], 'semanal', 'tela', null);
ok($r['ok'] && $r['admin'], 'o admin entra na tela mesmo sem participar');
db()->prepare('UPDATE usuarios SET admin = 0 WHERE id = ?')->execute([$E['id']]);
$r = chamar($E['jar'], 'semanal', 'tela', null);
ok(!$r['ok'] && str_contains($r['erro'], 'mata-mata'), 'quem não está no mata-mata não entra na tela');
ok(!chamar($E['jar'], 'semanal', 'lobby', [])['ok'], 'quem não está no mata-mata não entra no lobby');
$t = chamar($A['jar'], 'semanal', 'tela', null);
ok($t['ok'] && $t['meu_jogo']['md3'] && $t['meu_jogo']['rival'] === "CsB$s", 'A vê o confronto da final (MD3) contra B');
$jogoAB = fn() => cs_jogos($sem, 1)[0];
$hora = fn(int $jogo) => db()->prepare("UPDATE semanal_jogos SET inicio = ? WHERE semana = ? AND fase = 1 AND jogo = ?")->execute([time() - 1, $sem, $jogo]);
$r = chamar($A['jar'], 'semanal', 'lobby', []);
ok($r['lobby'] === 'aberto' && !$r['rival_aqui'] && $r['inicio'] === null, 'A entra no lobby e espera B');
$r = chamar($B['jar'], 'semanal', 'lobby', []);
ok($r['rival_aqui'] && $r['inicio'] >= time() + 115 && $r['inicio'] <= time() + 121, 'B chega: a partida é marcada para 2 minutos depois (tempo do deck)');
ok(empty(chamar($A['jar'], 'semanal', 'lobby', [])['partida']), 'antes dos 2 minutos a partida não começa');
$hora(1); // passaram os 2 minutos
$r = chamar($A['jar'], 'semanal', 'lobby', []);
ok(!empty($r['partida']), 'na hora marcada a partida começa');
$p1 = (int)$r['partida'];
ok((int)(chamar($B['jar'], 'semanal', 'lobby', [])['partida'] ?? 0) === $p1, 'B cai na mesma partida');
$vis = chamar($B['jar'], 'partida', 'estado', null, ['id' => $p1])['partida'] ?? [];
ok(($vis['semanal']['md3'] ?? false) && str_contains($vis['semanal']['fase'] ?? '', 'jogo 1'), 'a partida mostra "Final · jogo 1" (MD3)');
terminar($p1, 2); // j1 = A, j2 = B: B vence a 1ª
$j = $jogoAB();
ok($j['vit_b'] === 1 && $j['vit_a'] === 0 && $j['vencedor'] === null && $j['pronto_a'] === null && $j['inicio'] === null && $j['horario'] >= time() - 5,
    'série 0 x 1 para B; os dois voltam ao lobby para a próxima (10 min de tolerância)');
foreach ([2, 3] as $n) { // A vence as duas seguintes
    chamar($A['jar'], 'semanal', 'lobby', []);
    chamar($B['jar'], 'semanal', 'lobby', []);
    $hora(1);
    $pid = (int)(chamar($B['jar'], 'semanal', 'lobby', [])['partida'] ?? 0);
    terminar($pid, 1);
}
$j = $jogoAB();
ok($j['vit_a'] === 2 && $j['vit_b'] === 1 && $j['vencedor'] === $A['id'], 'A vira a série 2 x 1 e é campeão');
ok(chamar($B['jar'], 'semanal', 'tela', null)['ok'], 'na última fase o vice ainda entra na tela (para ver o 3º lugar)');
// 3º lugar: lobby ainda fechado; depois só C aparece e D perde por W.O. quando passa a tolerância
db()->prepare('UPDATE semanal_jogos SET horario = ? WHERE semana = ? AND fase = 1 AND jogo = 2')->execute([time() + 3600, $sem]);
$r = chamar($C['jar'], 'semanal', 'lobby', []);
ok($r['lobby'] === 'fechado' && $r['abre'] === $r['horario'] - 600, 'antes de 10 min da hora o lobby está fechado');
db()->prepare('UPDATE semanal_jogos SET horario = ? WHERE semana = ? AND fase = 1 AND jogo = 2')->execute([time() - 60, $sem]);
chamar($C['jar'], 'semanal', 'lobby', []);
cs_avancar($sem);
ok(cs_jogos($sem, 1)[1]['vencedor'] === null, 'dentro da tolerância ninguém perde por W.O.');
db()->prepare('UPDATE semanal_jogos SET horario = ? WHERE semana = ? AND fase = 1 AND jogo = 2')->execute([time() - 31 * 60, $sem]);
cs_avancar($sem);
$j3 = cs_jogos($sem, 1)[1];
ok($j3['vencedor'] === $C['id'] && $j3['wo'], 'passaram os 30 min: D não apareceu e perde por W.O.');
$v = chamar($A['jar'], 'semanal', 'vitrine', null)['vitrine'];
ok($v['status'] === 'fim' && $v['podio'] == [1 => "CsA$s", 2 => "CsB$s", 3 => "CsC$s", 4 => "CsD$s"], 'pódio: A campeão, B vice, C 3º, D 4º');
ok(moedas($A['id']) - $mA >= 5000, 'A recebeu o prêmio de campeão');
ok((int)db()->query("SELECT COUNT(*) FROM visuais WHERE usuario_id = {$A['id']} AND item IN ('taca-torneio', 'av-campeao-torneio')")->fetchColumn() === 2,
    'o campeão ganha o verso Taça do Campeonato e o avatar exclusivo');
require_once __DIR__ . '/../lib/perfil.php';
ok((int)db()->query("SELECT COUNT(*) FROM semanal WHERE campeao = {$A['id']} AND status = 'fim'")->fetchColumn() === 1, 'o título conta para a conquista Campeão da semana');
$msg = db()->query("SELECT mensagem FROM presentes WHERE usuario_id = {$C['id']} ORDER BY id DESC LIMIT 1")->fetchColumn();
ok(str_contains((string)$msg, '3º lugar'), 'C recebeu o aviso de 3º lugar');
apagar_semana($sem);

// ---------- Mais W.O.: ninguém aparece; na série MD3, quem não volta ao lobby em 10 min perde mesmo liderando ----------
$plano = [['nome' => 'Semifinal', 'dia' => 'dom', 'jogadores' => 4, 'horario' => time() - 60, 'abre' => time() - 660, 'prazo' => time() + 1740, 'vitorias' => 2],
    ['nome' => 'Final', 'dia' => 'dom', 'jogadores' => 2, 'horario' => time() + 7200, 'abre' => time() + 6600, 'prazo' => time() + 9000, 'vitorias' => 2, 'chave' => true]];
db()->prepare("INSERT INTO semanal (semana, status, fase, plano) VALUES (?, 'mata', 1, ?)")->execute([$sem, json_encode($plano)]);
transacao(fn($pdo) => cs_gravar_jogos($pdo, $sem, 1, [[$A['id'], $B['id']], [$C['id'], $D['id']]], time() - 60));
// Jogo 1 (A x B): série 1 x 0 para A; B volta ao lobby e A não
db()->prepare('UPDATE semanal_jogos SET vit_a = 1, horario = ? WHERE semana = ? AND fase = 1 AND jogo = 1')->execute([time() - 5 * 60, $sem]);
chamar($B['jar'], 'semanal', 'lobby', []);
cs_avancar($sem);
ok(cs_jogos($sem, 1)[0]['vencedor'] === null, 'série: com 5 min fora do lobby ainda não é W.O. (10 min entre as partidas)');
db()->prepare('UPDATE semanal_jogos SET horario = ? WHERE semana = ? AND fase = 1 AND jogo = 1')->execute([time() - 11 * 60, $sem]);
// Jogo 2 (C x D): ninguém aparece em 30 min
db()->prepare('UPDATE semanal_jogos SET horario = ? WHERE semana = ? AND fase = 1 AND jogo = 2')->execute([time() - 31 * 60, $sem]);
cs_avancar($sem);
[$j1, $j2] = cs_jogos($sem, 1);
ok($j1['vencedor'] === $B['id'] && $j1['wo'], 'série 1 x 0 para A, mas só B voltou ao lobby: B passa por W.O.');
ok(in_array($j2['vencedor'], [$C['id'], $D['id']], true) && $j2['wo'], 'ninguém apareceu: um dos dois passa por sorteio (W.O.)');
$fin = cs_jogos($sem, 2);
ok(count($fin) === 1 && $fin[0]['a'] === $B['id'] && $fin[0]['b'] === $j2['vencedor'], 'a final é montada com os dois que passaram');
// Os dois sumiram na série: passa quem lidera
db()->prepare('UPDATE semanal_jogos SET vit_b = 1, horario = ? WHERE semana = ? AND fase = 2')->execute([time() - 11 * 60, $sem]);
cs_avancar($sem);
ok(cs_jogos($sem, 2)[0]['vencedor'] === $j2['vencedor'], 'os dois sumiram no meio da série: passa quem estava ganhando');
apagar_semana($sem);

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
