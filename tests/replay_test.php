<?php
// Replay das partidas: rodadas completas, quem pode ver, Partidas do topo e partidas antigas (sem os dados novos).
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/replay_test.php http://127.0.0.1:8099
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/partida.php';
require __DIR__ . '/../lib/replay.php';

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
foreach (['a', 'b', 'c'] as $k) {
    $jar[$k] = tempnam(sys_get_temp_dir(), 'jar');
    $uid[$k] = (int)chamar($jar[$k], 'conta', 'cadastro', ['nome' => "Rp$k$s", 'email' => "rp$k$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];
}

// A joga uma Batalha inteira, usando golpe quando der
$r = chamar($jar['a'], 'partida', 'nova_ia', ['nivel' => 'facil']);
$pid = (int)$r['partida']['id'];
$falta = chamar($jar['a'], 'partida', 'replay', null, ['id' => $pid]);
ok(!$falta['ok'], 'partida em andamento ainda não tem replay');
$p = chamar($jar['a'], 'partida', 'parimpar', ['id' => $pid, 'escolha' => 'par', 'numero' => 1])['partida'];
for ($i = 0; $i < 400 && !$p['jogo']['fim']; $i++) {
    if ($p['jogo']['minha_vez']) {
        $vals = $p['jogo']['carta']['valores'];
        arsort($vals);
        $usar = !empty($p['jogo']['habilidade']['pode']) && ($p['jogo']['habilidade']['quando'] ?? '') === 'jogada';
        $p = chamar($jar['a'], 'partida', 'jogar', ['id' => $pid, 'atributo' => array_key_first($vals), 'habilidade' => $usar])['partida'];
    } else {
        usleep(50000);
        $p = chamar($jar['a'], 'partida', 'estado', null, ['id' => $pid])['partida'];
    }
}
ok((bool)$p['jogo']['fim'], 'Batalha terminou');
$est = json_decode((string)db()->query("SELECT estado FROM partidas WHERE id = $pid")->fetchColumn(), true);

$rp = chamar($jar['a'], 'partida', 'replay', null, ['id' => $pid]);
ok($rp['ok'] ?? false, 'dono vê o replay da própria partida');
$R = $rp['replay'] ?? ['rodadas' => []];
ok(count($R['rodadas']) === count($est['log']) && count($R['rodadas']) > 0, 'uma rodada no replay para cada rodada jogada (' . count($R['rodadas']) . ')');
ok($R['completo'] === true && $R['meu'] === true, 'partida nova tem os dados completos');
$ult = end($R['rodadas']);
ok($ult['placar'] === [(int)($est['stats']['1']['rodadas'] ?? 0), (int)($est['stats']['2']['rodadas'] ?? 0)], 'placar do fim confere com as rodadas vencidas');
ok($ult['montes'] === [count($est['montes']['1']), count($est['montes']['2'])], 'montes do fim conferem com a partida');
ok(array_sum($ult['montes']) + $ult['mesa'] === 24, 'nenhuma carta some no meio do replay');
$v1 = array_values(array_filter($R['rodadas'], fn($x) => $x['valores'] !== null));
ok(count($v1) === count($R['rodadas']), 'todas as rodadas trazem os valores com bônus');
$algum = $R['rodadas'][0];
ok(isset(catalogo()[$algum['cartas'][0]], catalogo()[$algum['cartas'][1]]), 'cartas da rodada existem no catálogo');
ok($R['jogadores'][0]['nome'] === "Rpa$s" && str_starts_with($R['jogadores'][1]['nome'], 'Computador'), 'quem jogou à esquerda, o computador à direita');
$golpes = array_merge(...array_map(fn($x) => $x['golpes'], $R['rodadas']));
ok(count($golpes) === (int)($est['stats']['1']['golpes'] ?? 0) + (int)($est['stats']['2']['golpes'] ?? 0), 'golpes do replay = golpes usados (' . count($golpes) . ')');

$hist = chamar($jar['a'], 'conta', 'perfil', null, [])['perfil']['historico'] ?? [];
ok(($hist[0]['id'] ?? 0) === $pid && !empty($hist[0]['replay']), 'Perfil > Últimas partidas marca o replay');

$outro = chamar($jar['c'], 'partida', 'replay', null, ['id' => $pid]);
ok(!$outro['ok'] && str_contains($outro['erro'] ?? '', 'só pode ver'), 'quem não jogou não vê uma Batalha de outro');

// Partida ranqueada entre A e B (mesmo registro, gravado como Online)
$ins = db()->prepare("INSERT INTO partidas (modo, j1, j2, status, vencedor, estado) VALUES ('online', ?, ?, 'fim', ?, ?)");
$ins->execute([$uid['a'], $uid['b'], (int)$est['fim']['vencedor'], json_encode($est)]);
$rk = (int)db()->lastInsertId();
$casual = $est + ['casual' => true];
$ins->execute([$uid['a'], $uid['b'], (int)$est['fim']['vencedor'], json_encode($casual)]);
$cs = (int)db()->lastInsertId();
db()->prepare('UPDATE usuarios SET pontos = 1000, jogos_temporada = 0 WHERE id IN (?, ?, ?)')->execute([$uid['a'], $uid['b'], $uid['c']]);

// B joga do lado 2: no replay dele, ele fica à esquerda
$rb = chamar($jar['b'], 'partida', 'replay', null, ['id' => $rk])['replay'] ?? null;
ok($rb && $rb['jogadores'][0]['nome'] === "Rpb$s" && $rb['rodadas'][0]['cartas'] === array_reverse($R['rodadas'][0]['cartas']), 'jogador 2 vê o replay do lado dele (cartas trocadas de lado)');
$va = $R['fim']['vencedor'];
ok($rb && $rb['fim']['vencedor'] === ($va === 0 ? 0 : 3 - $va), 'vencedor também troca de lado');

$top = rp_ids_topo();
$naoTopo = !in_array($uid['a'], $top, true) && !in_array($uid['b'], $top, true);
ok($naoTopo, 'A e B não estão no topo do ranking');
ok(!chamar($jar['c'], 'partida', 'replay', null, ['id' => $rk])['ok'], 'ranqueada de quem não é do topo: outros não veem');

// B vira Grão-Mestre
db()->prepare('UPDATE usuarios SET pontos = ? WHERE id = ?')->execute([rp_min_topo() + 50, $uid['b']]);
$rc = chamar($jar['c'], 'partida', 'replay', null, ['id' => $rk]);
ok($rc['ok'] ?? false, 'ranqueada do Grão-Mestre: qualquer um assiste');
ok(($rc['replay']['meu'] ?? true) === false && $rc['replay']['jogadores'][0]['nome'] === "Rpa$s", 'quem assiste vê o jogador 1 à esquerda');
ok(!chamar($jar['c'], 'partida', 'replay', null, ['id' => $cs])['ok'], 'partida casual do Grão-Mestre continua fechada');
$lista = chamar($jar['c'], 'partida', 'replays_topo', null, []);
$ids = array_column($lista['partidas'] ?? [], 'id');
ok(in_array($rk, $ids, true) && !in_array($cs, $ids, true), 'Partidas do topo mostra a ranqueada e não a casual');
$item = array_values(array_filter($lista['partidas'], fn($x) => $x['id'] === $rk))[0] ?? null;
ok($item && $item['jogadores'][1]['nome'] === "Rpb$s" && $item['rodadas'] === count($est['log']), 'item da lista com jogadores e rodadas');

// Partida antiga: registro sem valores nem montes
$velho = $est;
$velho['log'] = array_map(fn($l) => array_intersect_key($l, array_flip(['c', 'a', 'e', 'v', 'g'])), $est['log']);
db()->prepare('UPDATE partidas SET estado = ? WHERE id = ?')->execute([json_encode($velho), $pid]);
$ra = chamar($jar['a'], 'partida', 'replay', null, ['id' => $pid])['replay'] ?? null;
ok($ra && $ra['completo'] === false && $ra['rodadas'][0]['valores'] === null, 'partida antiga abre sem os valores');
$ua = $ra ? end($ra['rodadas']) : null;
$esc = count(array_filter($est['log'], fn($l) => !empty($l['s'])));
ok($ua && ($esc > 0 || $ua['montes'] === $ult['montes']), 'partida antiga: montes recontados pelas regras' . ($esc ? ' (teve Escudo, pulado)' : ''));
db()->prepare('UPDATE partidas SET estado = ? WHERE id = ?')->execute([json_encode($est), $pid]);

db()->prepare('DELETE FROM partidas WHERE id IN (?, ?)')->execute([$rk, $cs]);
echo $falhas ? "\n$falhas falha(s).\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
