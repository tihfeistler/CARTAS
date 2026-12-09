<?php
// Perfil: números, cartas favoritas, histórico e conquistas com prêmio.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/perfil_test.php http://127.0.0.1:8099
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
    return json_decode((string)curl_exec($ch), true) ?? ['ok' => false, 'erro' => 'sem JSON'];
}

$s = substr((string)(int)(microtime(true) * 10), -7);
$jar = [];
$uid = [];
foreach (['a', 'b'] as $k) {
    $jar[$k] = tempnam(sys_get_temp_dir(), 'jar');
    $uid[$k] = chamar($jar[$k], 'conta', 'cadastro', ['nome' => "Pf$k$s", 'email' => "pf$k$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];
}
$a = $uid['a'];

$p = chamar($jar['a'], 'conta', 'perfil')['perfil'] ?? null;
ok($p && $p['proprio'] && $p['numeros']['jogos'] === 0 && $p['historico'] === [] && $p['conquistas_feitas'] === 0 && count($p['conquistas']) >= 10, 'perfil novo: zerado, ' . count($p['conquistas'] ?? []) . ' conquistas');

// uma rodada de verdade: a carta que venceu fica anotada
$r = chamar($jar['a'], 'partida', 'nova_ia', ['nivel' => 'facil']);
$pid = $r['partida']['id'];
$r = chamar($jar['a'], 'partida', 'parimpar', ['id' => $pid, 'escolha' => 'par', 'numero' => 1]);
for ($i = 0; $i < 20 && !$r['partida']['jogo']['minha_vez']; $i++) {
    usleep(300000);
    $r = chamar($jar['a'], 'partida', 'estado', null, ['id' => $pid]);
}
chamar($jar['a'], 'partida', 'jogar', ['id' => $pid, 'atributo' => 'forca']);
$e = json_decode((string)db()->query("SELECT estado FROM partidas WHERE id = $pid")->fetchColumn(), true);
$soma = array_sum($e['stats']['1']['cartas'] ?? []) + array_sum($e['stats']['2']['cartas'] ?? []);
ok($soma === $e['stats']['1']['rodadas'] + $e['stats']['2']['rodadas'] && $soma >= 0 && count($e['decks']['1']) === 12, "rodada jogada: carta vencedora anotada ($soma)");
chamar($jar['a'], 'partida', 'desistir', ['id' => $pid]);

// partidas forçadas: 3 vitórias, 1 derrota
$deck = deck($a);
$jogar = function (int $vencedor, array $stats) use ($a, $deck) {
    $id = partida_criar('ia', $a, null, $deck, array_slice(array_keys(catalogo()), 40, 12), 'facil');
    transacao(function () use ($id, $vencedor, $stats) {
        $p = partida_carregar($id, true);
        $p['estado']['stats']['1'] = $stats + $p['estado']['stats']['1'];
        $p['estado']['fim'] = ['vencedor' => $vencedor, 'motivo' => 'cartas'];
        partida_premiar($p);
        partida_salvar($p);
    });
};
$st0 = pf_stats($a);
for ($i = 0; $i < 3; $i++) {
    $jogar(1, ['rodadas' => 5, 'golpes' => 2, 'cartas' => [$deck[0] => 3, $deck[1] => 2]]);
}
$st = pf_stats($a);
ok($st['sequencia'] === 3 && $st['melhor_sequencia'] === 3 && $st['golpes'] - $st0['golpes'] === 6 && $st['rodadas'] - $st0['rodadas'] === 15, 'soma golpes, rodadas e sequência de vitórias');
$jogar(2, ['rodadas' => 1, 'golpes' => 0, 'cartas' => []]);
$st = pf_stats($a);
ok($st['sequencia'] === 0 && $st['melhor_sequencia'] === 3, 'derrota zera a sequência, a melhor fica');

$p = chamar($jar['a'], 'conta', 'perfil')['perfil'];
ok($p['cartas']['mais_vencem'][0]['carta'] === $deck[0] && $p['cartas']['mais_vencem'][0]['rodadas'] >= 9, 'carta que mais vence: ' . catalogo()[$deck[0]]['nome']);
ok(count($p['cartas']['mais_usadas']) === 5 && $p['cartas']['mais_usadas'][0]['partidas'] >= 4, 'cartas mais usadas');
$fac = array_values(array_filter($p['por_modo'], fn($m) => $m['modo'] === 'ia_facil'))[0] ?? null;
ok($fac && $fac['v'] === 3 && $fac['d'] >= 1, 'por modo: Computador fácil 3V');
ok(count($p['historico']) === 5 && $p['historico'][4]['motivo'] === 'desistencia' && $p['historico'][0]['resultado'] === 'derrota' && $p['historico'][1]['resultado'] === 'vitoria' && $p['historico'][1]['rodadas'] === 5,
    'histórico: as 5 partidas, a mais recente primeiro');
ok($p['numeros']['vitorias'] === 3 && $p['numeros']['aproveitamento'] === 60, 'aproveitamento 3 de 5 = 60%');

$cq = array_column($p['conquistas'], null, 'id');
ok($cq['vitorias']['para_resgatar'] === 1 && $cq['sequencia']['para_resgatar'] === 1 && $cq['vitorias']['proxima']['meta'] === 10, 'conquistas: 1ª vitória e 3 seguidas prontas');
$nov = chamar($jar['a'], 'extras', 'novidades');
ok(($nov['conquistas_prontas'] ?? 0) >= 2, 'aviso no início: conquistas para resgatar');
$m0 = usuario($a)['moedas'];
$esperado = array_sum(array_map(fn($c) => array_sum(array_map(fn($n) => $n['alcancado'] && !$n['resgatado'] ? $n['moedas'] : 0, $c['niveis'])), $p['conquistas']));
$r = chamar($jar['a'], 'conta', 'resgatar_conquista', []);
ok($r['ok'] && $r['moedas'] === $esperado && usuario($a)['moedas'] === $m0 + $esperado && $esperado >= 150, "resgata todas: +$esperado moedas");
ok(!chamar($jar['a'], 'conta', 'resgatar_conquista', [])['ok'], 'não resgata duas vezes');

$pb = chamar($jar['b'], 'conta', 'perfil', null, ['nome' => "Pfa$s"])['perfil'] ?? null;
ok($pb && !$pb['proprio'] && !isset($pb['historico']) && $pb['numeros']['vitorias'] === 3, 'perfil público de outro jogador (sem histórico)');
ok(!chamar($jar['b'], 'conta', 'perfil', null, ['nome' => 'ninguem-' . $s])['ok'], 'jogador inexistente');

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
