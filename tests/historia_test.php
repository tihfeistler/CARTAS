<?php
// Modo história: fases por anime, liberação em ordem, prêmio só na 1ª vitória e carta do chefe.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/historia_test.php http://127.0.0.1:8099
// Precisa rodar no computador do banco (força o fim das partidas direto no banco).
declare(strict_types=1);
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
// Termina a partida com vitória (ou derrota) do jogador, como se as cartas tivessem acabado.
function terminar(int $id, int $uid, int $vencedor): array
{
    return transacao(function () use ($id, $uid, $vencedor) {
        $p = partida_carregar($id, true);
        $p['estado']['fim'] = ['vencedor' => $vencedor, 'motivo' => 'cartas'];
        partida_premiar($p);
        $p['status'] = 'fim';
        partida_salvar($p);
        return partida_visao($p, $uid);
    });
}
function moedas(int $uid): int
{
    return (int)db()->query("SELECT moedas FROM usuarios WHERE id = $uid")->fetchColumn();
}

$s = substr((string)(int)(microtime(true) * 10), -7);
$jar = tempnam(sys_get_temp_dir(), 'jar');
$uid = chamar($jar, 'conta', 'cadastro', ['nome' => "Hi$s", 'email' => "hi$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];

// anime da semana fora do deck, para o bônus de moedas não mudar as contas
$noDeck = array_map(fn($id) => catalogo()[$id]['titulo'], deck($uid));
dq_definir(array_values(array_diff(array_keys(dq_animes()), $noDeck))[0]);
$h = chamar($jar, 'partida', 'historia', null);
ok($h['ok'] && count($h['animes']) === count(array_unique(array_column(catalogo(), 'titulo'))) && $h['concluidos'] === 0, 'um caminho por anime: ' . count($h['animes'] ?? []));
// escolhe um anime com bastante carta
usort($h['animes'], fn($a, $b) => $b['cartas'] <=> $a['cartas']);
$a = $h['animes'][0];
$anime = $a['anime'];
ok(count($a['fases']) === 4 && $a['fases'][0]['liberada'] && !$a['fases'][1]['liberada'] && $a['fases'][3]['chefe'], "4 fases em $anime, só a 1ª liberada, a última é o chefe");
$capita = array_values(array_filter(catalogo(), fn($c) => $c['titulo'] === $anime && $c['mestra']))[0]['id'] ?? null;
ok($a['fases'][3]['lider'] === $capita, 'o chefe é a Capitã do anime');
$lid = array_column($a['fases'], 'lider');
ok(count(array_unique($lid)) === 4 && poder_carta(catalogo()[$lid[0]]) <= poder_carta(catalogo()[$lid[2]]), 'inimigos diferentes e cada vez mais fortes');

ok(!chamar($jar, 'partida', 'nova_historia', ['anime' => $anime, 'fase' => 2])['ok'], 'fase 2 bloqueada antes de vencer a 1');
$r = chamar($jar, 'partida', 'nova_historia', ['anime' => $anime, 'fase' => 1]);
ok($r['ok'] && str_starts_with($r['partida']['oponente']['nome'], 'Desafio 1:') && $r['partida']['historia']['fase'] === 1, 'fase 1 começa contra ' . ($r['partida']['oponente']['nome'] ?? '?'));
$est = json_decode((string)db()->query('SELECT estado FROM partidas WHERE id = ' . (int)$r['partida']['id'])->fetchColumn(), true);
$deck2 = array_merge($est['montes']['2'] ?? [], $est['mao']['2'] ?? []);
$ids2 = array_map(fn($x) => is_array($x) ? ($x['id'] ?? '') : $x, $deck2);
$doAnime = count(array_filter($ids2, fn($id) => (catalogo()[$id]['titulo'] ?? '') === $anime));
ok(in_array($lid[0], $ids2, true) && $doAnime >= 2, "deck do inimigo tem o líder e cartas do anime ($doAnime)");
$m0 = moedas($uid);
$v = terminar((int)$r['partida']['id'], $uid, 1);
$pr = $v['jogo']['fim']['premio'] ?? [];
ok(($pr['historia']['primeira'] ?? false) && moedas($uid) - $m0 === 20 + 60, '1ª vitória: 20 da partida + 60 da fase');

$h = chamar($jar, 'partida', 'historia', null);
$a = array_values(array_filter($h['animes'], fn($x) => $x['anime'] === $anime))[0];
ok($a['vencidas'] === 1 && $a['fases'][1]['liberada'] && !$a['fases'][2]['liberada'], 'fase 2 liberada');

$r = chamar($jar, 'partida', 'nova_historia', ['anime' => $anime, 'fase' => 1]);
$m0 = moedas($uid);
$v = terminar((int)$r['partida']['id'], $uid, 1);
ok(!($v['jogo']['fim']['premio']['historia']['primeira'] ?? true) && moedas($uid) - $m0 === 20, 'repetir a fase só paga a partida normal');

$r = chamar($jar, 'partida', 'nova_historia', ['anime' => $anime, 'fase' => 2]);
terminar((int)$r['partida']['id'], $uid, 2);
$h = chamar($jar, 'partida', 'historia', null);
$a = array_values(array_filter($h['animes'], fn($x) => $x['anime'] === $anime))[0];
ok($a['vencidas'] === 1, 'derrota não avança');

$antes = colecao($uid);
foreach ([2, 3, 4] as $f) {
    $r = chamar($jar, 'partida', 'nova_historia', ['anime' => $anime, 'fase' => $f]);
    $v = terminar((int)$r['partida']['id'], $uid, 1);
}
ok(str_contains($r['partida']['oponente']['nome'], 'Chefe') && $r['partida']['nivel_ia'] === 'dificil', 'chefe: ' . $r['partida']['oponente']['nome']);
$carta = $v['jogo']['fim']['premio']['historia']['carta'] ?? null;
$c = catalogo()[$carta] ?? null;
ok($c && $c['titulo'] === $anime && empty($antes[$carta]) && in_array($c['raridade'], ['comum', 'incomum', 'rara', 'epica'], true) && (colecao($uid)[$carta] ?? 0) === 1,
    'vencer o chefe dá uma carta nova do anime: ' . ($c['nome'] ?? '?') . ' (' . ($c['raridade'] ?? '') . ')');
$h = chamar($jar, 'partida', 'historia', null);
ok($h['concluidos'] === 1, 'anime concluído');
ok(!chamar($jar, 'partida', 'nova_historia', ['anime' => 'Não existe', 'fase' => 1])['ok'], 'anime inválido');

// ----- Estrelas, regra especial e falas -----
$anime2 = 'Dragon Ball'; // regra: bônus de Força para o inimigo
db()->prepare('DELETE FROM historia_progresso WHERE usuario_id = ? AND anime = ?')->execute([$uid, $anime2]);
$r = chamar($jar, 'partida', 'nova_historia', ['anime' => $anime2, 'fase' => 1]);
$h2 = $r['partida']['historia'];
ok($h2['regra']['tipo'] === 'bonus' && $h2['regra']['atributo'] === 'forca' && $h2['fala'] !== '', 'fase traz a regra do anime e a fala do líder');
$id2 = (int)$r['partida']['id'];
$m0 = moedas($uid);
$v = transacao(function () use ($id2, $uid) {
    $p = partida_carregar($id2, true);
    $p['estado']['stats']['1']['rodadas'] = 8; // 8 x 2 = 80% das rodadas: 3 estrelas
    $p['estado']['stats']['2']['rodadas'] = 2;
    $p['estado']['fim'] = ['vencedor' => 1, 'motivo' => 'cartas'];
    partida_premiar($p);
    $p['status'] = 'fim';
    partida_salvar($p);
    return partida_visao($p, $uid);
});
$ph = $v['jogo']['fim']['premio']['historia'];
ok($ph['estrelas'] === 3 && $ph['moedas_estrelas'] === 40 && moedas($uid) - $m0 === 20 + 60 + 40, '3 estrelas na 1ª vitória: fase + 2 estrelas extras (40)');
ok(hist_estrelas(['stats' => ['1' => ['rodadas' => 6], '2' => ['rodadas' => 4]]]) === 2 && hist_estrelas(['stats' => ['1' => ['rodadas' => 5], '2' => ['rodadas' => 5]]]) === 1, '60% = 2★, 50% = 1★');
$x = regras_extras(['historia' => ['regra' => $h2['regra']], 'sinergia' => [], 'estrelas' => []], 2, 'goku', catalogo(), 'forca', 1, regras_dados());
$y = regras_extras(['historia' => ['regra' => $h2['regra']], 'sinergia' => [], 'estrelas' => []], 1, 'goku', catalogo(), 'forca', 1, regras_dados());
ok(($x['regra'] ?? 0) === 8 && !isset($y['regra']), 'regra de bônus vale só para o inimigo no atributo dela');
// bloqueio: Death Note bloqueia Força
$r = chamar($jar, 'partida', 'nova_historia', ['anime' => 'Death Note', 'fase' => 1]);
$id3 = (int)$r['partida']['id'];
db()->query("UPDATE partidas SET estado = JSON_SET(estado, '$.vez', 1, '$.parimpar.resultado', JSON_OBJECT('vencedor', 1)) WHERE id = $id3");
$j3 = chamar($jar, 'partida', 'jogar', ['id' => $id3, 'atributo' => 'forca']);
ok(!$j3['ok'] && str_contains($j3['erro'], 'não pode ser escolhido'), 'regra de bloqueio recusa o atributo: ' . ($j3['erro'] ?? ''));
$p3 = partida_carregar($id3);
ok(!in_array('forca', array_column(partida_atributos($p3), 'id'), true) && count(partida_atributos($p3)) === 5, 'o computador também não escolhe o atributo bloqueado');
chamar($jar, 'partida', 'desistir', ['id' => $id3]);
// energia: Jujutsu Kaisen, inimigo começa com energia cheia
$r = chamar($jar, 'partida', 'nova_historia', ['anime' => 'Jujutsu Kaisen', 'fase' => 1]);
$p4 = partida_carregar((int)$r['partida']['id']);
ok($p4['estado']['energia']['2'] === 5 && $p4['estado']['energia']['1'] < 5, 'regra de energia: o inimigo começa com a energia cheia');
chamar($jar, 'partida', 'desistir', ['id' => (int)$r['partida']['id']]);
$h = chamar($jar, 'partida', 'historia', null);
$a2 = array_values(array_filter($h['animes'], fn($x) => $x['anime'] === $anime2))[0];
ok($a2['estrelas'] === 3 && $a2['fases'][0]['estrelas'] === 3 && $a2['estrelas_max'] === 12 && $a2['regra']['nome'] !== '' && $a2['fases'][3]['fala'] !== '', 'tela mostra estrelas, regra e falas');
// baú do anime: todas as estrelas
foreach ([2, 3, 4] as $f) {
    db()->prepare('INSERT INTO historia_progresso (usuario_id, anime, fase, estrelas) VALUES (?, ?, ?, 3) ON DUPLICATE KEY UPDATE estrelas = 3')->execute([$uid, $anime2, $f]);
}
db()->prepare('UPDATE historia_progresso SET estrelas = 2 WHERE usuario_id = ? AND anime = ? AND fase = 4')->execute([$uid, $anime2]);
$m0 = moedas($uid);
$b = transacao(fn() => hist_vitoria($uid, ['anime' => $anime2, 'fase' => 4], 3));
ok($b['bau_anime'] === 150 && $b['moedas_estrelas'] === 20 && moedas($uid) - $m0 === 170, 'completar as 12 estrelas abre o baú do anime (+150)');
$b = transacao(fn() => hist_vitoria($uid, ['anime' => $anime2, 'fase' => 4], 3));
ok($b['bau_anime'] === 0 && $b['moedas_estrelas'] === 0, 'baú e estrelas não pagam duas vezes');

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
