<?php
// Fila do Online: faixa de pontos pelo tempo e "jogador" automático depois de 30 s (até o Ouro).
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/bot_test.php http://127.0.0.1:8099
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/partida.php';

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
    $txt = (string)curl_exec($ch);
    $GLOBALS['ultimo_json'] = $txt;
    return json_decode($txt, true) ?? ['ok' => false, 'erro' => 'sem JSON'];
}
function estado(int $pid): array
{
    return json_decode((string)db()->query("SELECT estado FROM partidas WHERE id = $pid")->fetchColumn(), true);
}
function atrasar(int $pid, int $seg, string $col = 'lance_em'): void
{
    $e = estado($pid);
    $e[$col] = time() - $seg;
    db()->prepare('UPDATE partidas SET estado = ? WHERE id = ?')->execute([json_encode($e), $pid]);
}

ok(fila_faixa(0) === 100 && fila_faixa(15) === 100, 'até 15 s: só rivais com até 100 pontos de diferença');
ok(fila_faixa(22) > 100 && fila_faixa(22) < 400 && fila_faixa(30) === 400, 'de 15 a 30 s a faixa abre até 400 (' . fila_faixa(22) . ' aos 22 s)');
ok(!bot_pode(1500, 30) && bot_pode(1500, 31) && bot_pode(2199, 40) && !bot_pode(2200, 60), 'computador só depois de 30 s e até o Ouro (Platina não)');

$s = substr((string)(int)(microtime(true) * 10), -7);
$jar = tempnam(sys_get_temp_dir(), 'jar');
$uid = chamar($jar, 'conta', 'cadastro', ['nome' => "Bt$s", 'email' => "bt$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];
db()->prepare('UPDATE usuarios SET pontos = 1500 WHERE id = ?')->execute([$uid]);

$meu = deck_para_jogar($uid);
$dele = bot_deck($meu);
$pm = array_sum(array_map(fn($id) => poder_carta(catalogo()[$id]), $meu));
$pd = array_sum(array_map(fn($id) => poder_carta(catalogo()[$id]), $dele));
ok(count($dele) === count($meu) && count(array_unique($dele)) === count($dele) && abs($pd - $pm) <= 0.1 * $pm, "deck do computador com a mesma força ($pd x $pm)");
$cap = fn($d) => count(array_filter($d, fn($id) => catalogo()[$id]['mestra']));
ok($cap($dele) === $cap($meu), 'Capitã por Capitã');

$r = chamar($jar, 'online', 'entrar_fila', []);
ok($r['ok'] && $r['na_fila'] && !$r['partida'], 'entrou na fila');
db()->prepare('UPDATE fila SET entrou_em = NOW() - INTERVAL 20 SECOND WHERE usuario_id = ?')->execute([$uid]);
$r = chamar($jar, 'online', 'status_fila');
ok($r['na_fila'] && !$r['partida'], 'aos 20 s ainda procura gente');
db()->prepare('UPDATE fila SET entrou_em = NOW() - INTERVAL 31 SECOND WHERE usuario_id = ?')->execute([$uid]);
$r = chamar($jar, 'online', 'status_fila');
$pid = (int)($r['partida'] ?? 0);
ok($pid > 0 && !$r['na_fila'], 'depois de 30 s, sem ninguém: partida contra o computador');

$v = chamar($jar, 'partida', 'estado', null, ['id' => $pid])['partida'];
$e = estado($pid);
ok($v['modo'] === 'online' && $v['oponente']['nome'] === $e['bot']['nome'] && !str_contains($v['oponente']['nome'], 'Computador'), 'parece uma partida online: rival "' . $v['oponente']['nome'] . '"');
ok(abs($v['oponente']['pontos'] - 1500) <= 60, 'pontos do rival parecidos: ' . $v['oponente']['pontos']);
ok(!str_contains($GLOBALS['ultimo_json'], '"bot"') && ($v['jogo']['visual']['verso_dele']['id'] ?? 'ia') !== 'ia', 'nada na resposta entrega que é o computador (verso ' . ($v['jogo']['visual']['verso_dele']['id'] ?? '?') . ')');

$v = chamar($jar, 'partida', 'parimpar', ['escolha' => 'par', 'numero' => 3], ['id' => $pid])['partida'];
ok($v['jogo']['parimpar']['pendente'], 'o rival ainda está "pensando" no par ou ímpar');
atrasar($pid, 20);
$v = chamar($jar, 'partida', 'estado', null, ['id' => $pid])['partida'];
ok(!$v['jogo']['parimpar']['pendente'], 'rival jogou o número: soma ' . $v['jogo']['parimpar']['soma']);

$atr = array_column(atributos(), 'id');
$jogou = false;
for ($i = 0; $i < 12 && !$jogou; $i++) {
    $v = chamar($jar, 'partida', 'estado', null, ['id' => $pid])['partida'];
    if ($v['jogo']['minha_vez']) {
        $j = chamar($jar, 'partida', 'jogar', ['atributo' => $atr[$i % count($atr)]], ['id' => $pid]);
        if (!$j['ok']) {
            echo '      (jogar: ' . ($j['erro'] ?? '?') . ")\n";
        }
        continue;
    }
    $r0 = $v['jogo']['rodada'];
    $v = chamar($jar, 'partida', 'estado', null, ['id' => $pid])['partida'];
    ok($v['jogo']['rodada'] === $r0, 'o rival não joga na hora (pensa uns segundos)');
    atrasar($pid, 10);
    $v = chamar($jar, 'partida', 'estado', null, ['id' => $pid])['partida'];
    ok($v['jogo']['rodada'] === $r0 + 1, 'depois ele escolhe o atributo sozinho');
    $jogou = true;
}
ok($jogou, 'o computador jogou uma rodada');

$e = estado($pid);
$bp = (int)$e['bot']['pontos'];
$antes = (int)usuario($uid)['pontos'];
$v = transacao(function () use ($pid, $uid) {
    $p = partida_carregar($pid, true);
    $p['estado']['fim'] = ['vencedor' => 1, 'motivo' => 'cartas'];
    partida_premiar($p);
    $p['status'] = 'fim';
    partida_salvar($p);
    return partida_visao($p, $uid);
});
$ganhou = (int)usuario($uid)['pontos'] - $antes;
ok($ganhou === rq_pontos_partida($antes, $bp, 'vitorias') && $ganhou >= 17 && $ganhou <= 19, "vitória vale ranqueado normal: +$ganhou (rival com $bp)");
$pf = chamar($jar, 'conta', 'perfil');
$h = $pf['perfil']['historico'][0] ?? [];
ok(($h['oponente'] ?? '') === $e['bot']['nome'], 'histórico do perfil mostra o nome do rival');

db()->prepare('UPDATE usuarios SET pontos = 2300 WHERE id = ?')->execute([$uid]);
chamar($jar, 'online', 'entrar_fila', []);
db()->prepare('UPDATE fila SET entrou_em = NOW() - INTERVAL 60 SECOND WHERE usuario_id = ?')->execute([$uid]);
$r = chamar($jar, 'online', 'status_fila');
ok($r['na_fila'] && !$r['partida'], 'Platina: continua esperando gente de verdade');
chamar($jar, 'online', 'sair_fila', []);

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
