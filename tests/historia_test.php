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

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
