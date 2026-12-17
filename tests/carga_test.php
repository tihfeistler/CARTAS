<?php
// Teste de carga e de trapaça com várias contas ao mesmo tempo: compras, prêmios, mercado, trocas, partidas contra o
// computador e Online acontecendo em paralelo. Confere que nada paga duas vezes, que moedas e cartas não aparecem
// do nada, que ninguém fica em duas partidas e que o servidor não devolve erro (500) com muita gente.
//
// Uso: PHP_CLI_SERVER_WORKERS=8 php -S 127.0.0.1:8099   (na raiz do jogo, com 'pausa_ia' => 0 no config.local.php)
//      php tests/carga_test.php http://127.0.0.1:8099 [contas=24]
// No XAMPP: C:\xampp\php\php.exe tests\carga_test.php http://localhost/cartas 24
// Cria contas "Cg..." de teste (dá para apagar depois no Admin > Jogadores ou deixar).
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';
require_once __DIR__ . '/../lib/seguranca.php';

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8099', '/');
$N = max(6, (int)($argv[2] ?? 24));
$falhas = 0;
$http500 = 0;
$pedidos = 0;
$inicio = microtime(true);
function ok(bool $c, string $msg): void
{
    global $falhas;
    echo ($c ? '  ok  ' : 'FALHOU ') . $msg . "\n";
    $falhas += $c ? 0 : 1;
}
function req(string $jar, string $arq, string $acao, ?array $dados = null, array $get = [])
{
    global $base;
    $ch = curl_init("$base/api/$arq.php?acao=$acao" . ($get ? '&' . http_build_query($get) : ''));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 60]);
    if ($dados !== null) {
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($dados),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Cartas: 1']]);
    }
    return $ch;
}
/** Dispara todos os pedidos ao mesmo tempo. Cada item: [jar, arquivo, ação, dados POST ou null, GET]. Devolve as respostas na mesma ordem. */
function juntos(array $lista): array
{
    global $http500, $pedidos;
    $mh = curl_multi_init();
    $hs = [];
    foreach ($lista as $k => $r) {
        $hs[$k] = req($r[0], $r[1], $r[2], $r[3] ?? null, $r[4] ?? []);
        curl_multi_add_handle($mh, $hs[$k]);
    }
    do {
        curl_multi_exec($mh, $rodando);
        curl_multi_select($mh, 0.2);
    } while ($rodando);
    $res = [];
    foreach ($hs as $k => $h) {
        $cod = curl_getinfo($h, CURLINFO_HTTP_CODE);
        $pedidos++;
        if ($cod >= 500 || $cod === 0) {
            $http500++;
            echo "      (erro $cod em {$lista[$k][1]}/{$lista[$k][2]}: " . substr((string)curl_multi_getcontent($h), 0, 160) . ")\n";
        }
        $res[$k] = (json_decode((string)curl_multi_getcontent($h), true) ?? ['ok' => false, 'erro' => 'sem JSON']) + ['_http' => $cod];
        curl_multi_remove_handle($mh, $h);
    }
    curl_multi_close($mh);
    return $res;
}
function um(string $jar, string $arq, string $acao, ?array $dados = null, array $get = []): array
{
    return juntos([[$jar, $arq, $acao, $dados, $get]])[0];
}
function moedas(int $uid): int
{
    $st = db()->prepare('SELECT moedas FROM usuarios WHERE id = ?');
    $st->execute([$uid]);
    return (int)$st->fetchColumn();
}
function copias(string $carta, array $uids): int
{
    $st = db()->prepare('SELECT COALESCE(SUM(quantidade), 0) FROM colecao WHERE carta_id = ? AND usuario_id IN (' . implode(',', $uids) . ')');
    $st->execute([$carta]);
    return (int)$st->fetchColumn();
}
function okcount(array $rs): int
{
    return count(array_filter($rs, fn($r) => !empty($r['ok'])));
}

echo "== $N contas ==\n";
$s = substr((string)(int)(microtime(true) * 10), -6);
$jars = [];
$cad = [];
for ($i = 0; $i < $N; $i++) {
    $jars[$i] = tempnam(sys_get_temp_dir(), 'cg');
    $cad[$i] = [$jars[$i], 'conta', 'cadastro', ['nome' => "Cg$i-$s", 'email' => "cg$i$s@teste.com", 'senha' => 'segredo1']];
}
$r = juntos($cad);
$uids = array_map(fn($x) => (int)($x['usuario']['id'] ?? 0), $r);
ok(okcount($r) === $N, "$N contas criadas ao mesmo tempo");
$lista = implode(',', $uids);
// Contas de teste "maduras" (nível 5, para o mercado) e sem a conexão em comum com ninguém
db()->exec("UPDATE usuarios SET xp = 1000, pontos = 1000 WHERE id IN ($lista)");
db()->exec("DELETE FROM usuario_ips WHERE usuario_id IN ($lista)");
db()->exec('DELETE FROM fila');

// ---------- 1. Pacotes: 12 cliques ao mesmo tempo em cada conta, com moedas para só 3 ----------
$pac = null;
foreach (um($jars[0], 'loja', 'pacotes', null)['pacotes'] as $p) {
    if ($p['id'] === 'basico') {
        $pac = $p;
    }
}
db()->exec('UPDATE usuarios SET moedas = ' . (3 * $pac['preco']) . " WHERE id IN ($lista)");
$antes = (int)db()->query("SELECT SUM(quantidade) FROM colecao WHERE usuario_id IN ($lista)")->fetchColumn();
$l = [];
foreach ($jars as $i => $jar) {
    for ($k = 0; $k < 12; $k++) {
        $l[] = [$jar, 'loja', 'abrir', ['pacote' => 'basico']];
    }
}
$r = juntos($l);
$depois = (int)db()->query("SELECT SUM(quantidade) FROM colecao WHERE usuario_id IN ($lista)")->fetchColumn();
$neg = (int)db()->query("SELECT COUNT(*) FROM usuarios WHERE moedas <> 0 AND id IN ($lista)")->fetchColumn();
ok(okcount($r) === 3 * $N, 'pacotes: ' . okcount($r) . ' de ' . count($l) . ' abertos (esperado ' . 3 * $N . ': só o que as moedas pagam)');
ok($neg === 0, 'pacotes: todas as contas terminaram com 0 moedas (nenhuma negativa ou sobrando)');
ok($depois - $antes === 3 * $N * (int)$pac['qtd_cartas'], 'pacotes: cartas recebidas = pacotes pagos x ' . $pac['qtd_cartas']);

// ---------- 2. Prêmio de login: 8 cliques ao mesmo tempo, paga 1 vez ----------
db()->exec("UPDATE usuarios SET moedas = 1000 WHERE id IN ($lista)");
$l = [];
foreach ($jars as $jar) {
    for ($k = 0; $k < 8; $k++) {
        $l[] = [$jar, 'extras', 'login_resgatar', []];
    }
}
$r = juntos($l);
$soma = (int)db()->query("SELECT SUM(moedas) FROM usuarios WHERE id IN ($lista)")->fetchColumn();
ok(okcount($r) === $N, "login diário: {$N} prêmios para " . count($l) . ' cliques');
ok($soma === $N * (1000 + (int)config('login_diario')[1]['moedas']), 'login diário: moedas pagas uma vez por conta');

// ---------- 3. Mercado: todo mundo tenta comprar o mesmo anúncio ----------
$carta = array_values(array_filter(catalogo(), fn($c) => $c['raridade'] === 'rara' && !$c['mestra']))[0]['id'];
dar_carta($uids[0], $carta, 2);
db()->exec("UPDATE usuarios SET moedas = 5000 WHERE id IN ($lista)");
$totCarta = copias($carta, $uids);
$totMoedas = (int)db()->query("SELECT SUM(moedas) FROM usuarios WHERE id IN ($lista)")->fetchColumn();
$preco = mc_preco_teste($carta);
$a = um($jars[0], 'mercado', 'anunciar', ['carta' => $carta, 'preco' => $preco]);
ok(!empty($a['ok']), 'mercado: anúncio criado' . (empty($a['ok']) ? ' (' . ($a['erro'] ?? '') . ')' : ''));
$aid = (int)db()->query("SELECT MAX(id) FROM mercado WHERE vendedor_id = {$uids[0]}")->fetchColumn();
$l = [];
for ($i = 1; $i < $N; $i++) {
    $l[] = [$jars[$i], 'mercado', 'comprar', ['id' => $aid]];
    $l[] = [$jars[$i], 'mercado', 'comprar', ['id' => $aid]];
}
$l[] = [$jars[0], 'mercado', 'cancelar', ['id' => $aid]]; // o vendedor cancela no mesmo instante
$r = juntos($l);
$taxa = (int)floor($preco * (int)config('mercado')['taxa'] / 100);
$vendeu = okcount(array_slice($r, 0, -1));
$cancelou = !empty(end($r)['ok']);
ok($vendeu + (int)$cancelou === 1, "mercado: só 1 resultado com " . count($l) . " cliques (vendeu $vendeu, cancelou " . (int)$cancelou . ')');
ok(copias($carta, $uids) === $totCarta, 'mercado: nenhuma cópia da carta sumiu ou duplicou');
$agora = (int)db()->query("SELECT SUM(moedas) FROM usuarios WHERE id IN ($lista)")->fetchColumn();
ok($agora === $totMoedas - ($vendeu ? $taxa : 0), 'mercado: moedas conferem (só a taxa do jogo saiu)');

// ---------- 4. Troca: aceitar e cancelar ao mesmo tempo ----------
[$A, $B] = [1, 2];
$dou = array_values(array_filter(catalogo(), fn($c) => $c['raridade'] === 'comum' && !$c['mestra']))[3]['id'];
$quero = array_values(array_filter(catalogo(), fn($c) => $c['raridade'] === 'incomum' && !$c['mestra']))[3]['id'];
dar_carta($uids[$A], $dou, 2);
dar_carta($uids[$B], $quero, 2);
$cDou = copias($dou, $uids);
$cQuero = copias($quero, $uids);
$totMoedas = (int)db()->query("SELECT SUM(moedas) FROM usuarios WHERE id IN ($lista)")->fetchColumn();
$nomeB = "Cg$B-$s";
$p = um($jars[$A], 'mercado', 'propor', ['para' => $nomeB, 'dou' => $dou, 'quero' => $quero, 'moedas' => 300]);
ok(!empty($p['ok']), 'troca: proposta com 300 moedas' . (empty($p['ok']) ? ' (' . ($p['erro'] ?? '') . ')' : ''));
$tid = (int)db()->query("SELECT MAX(id) FROM trocas WHERE de_id = {$uids[$A]}")->fetchColumn();
$l = [];
for ($k = 0; $k < 5; $k++) {
    $l[] = [$jars[$B], 'mercado', 'responder', ['id' => $tid, 'resposta' => 'aceitar']];
    $l[] = [$jars[$A], 'mercado', 'responder', ['id' => $tid, 'resposta' => 'cancelar']];
}
$r = juntos($l);
ok(okcount($r) === 1, 'troca: aceitar x5 e cancelar x5 ao mesmo tempo dá só 1 resultado (' . okcount($r) . ')');
ok(copias($dou, $uids) === $cDou && copias($quero, $uids) === $cQuero, 'troca: cartas conferem');
ok((int)db()->query("SELECT SUM(moedas) FROM usuarios WHERE id IN ($lista)")->fetchColumn() === $totMoedas, 'troca: moedas conferem');

// ---------- 5. Contas do mesmo dono e contas novas ----------
[$C, $D] = [3, 4];
db()->prepare('INSERT INTO usuario_ips (usuario_id, ip, visto) VALUES (?, ?, CURDATE()), (?, ?, CURDATE())')
    ->execute([$uids[$C], '203.0.113.77', $uids[$D], '203.0.113.77']);
dar_carta($uids[$C], $carta, 2);
$r = um($jars[$C], 'mercado', 'anunciar', ['carta' => $carta, 'preco' => $preco * 10]); // o preço mais alto possível
ok(!empty($r['ok']), 'mesmo dono: anúncio caro criado' . (empty($r['ok']) ? ' (' . ($r['erro'] ?? '') . ')' : ''));
$aid2 = (int)db()->query("SELECT MAX(id) FROM mercado WHERE vendedor_id = {$uids[$C]}")->fetchColumn();
$r = um($jars[$D], 'mercado', 'comprar', ['id' => $aid2]);
ok(empty($r['ok']) && str_contains($r['erro'] ?? '', 'mesma conexão'), 'mesmo dono: compra entre contas da mesma conexão é recusada');
dar_carta($uids[$C], $dou, 2);
dar_carta($uids[$D], $quero, 2);
$r = um($jars[$C], 'mercado', 'propor', ['para' => "Cg$D-$s", 'dou' => $dou, 'quero' => $quero, 'moedas' => 5000]);
ok(empty($r['ok']), 'mesmo dono: troca com moedas entre contas da mesma conexão é recusada');
ok((int)db()->query("SELECT COUNT(*) FROM suspeitas WHERE tipo = 'negociacao' AND usuario_id IN ({$uids[$C]}, {$uids[$D]})")->fetchColumn() >= 2, 'mesmo dono: tentativa fica anotada para o admin');
um($jars[$C], 'mercado', 'cancelar', ['id' => $aid2]);
db()->exec("UPDATE usuarios SET xp = 0 WHERE id = {$uids[5]}");
dar_carta($uids[5], $carta, 2);
$r = um($jars[5], 'mercado', 'anunciar', ['carta' => $carta, 'preco' => $preco]);
ok(empty($r['ok']) && str_contains($r['erro'] ?? '', 'nível'), 'conta nova (nível 1) ainda não usa o mercado');
db()->exec("UPDATE usuarios SET xp = 1000 WHERE id = {$uids[5]}");

// ---------- 6. Partida nova: 6 cliques ao mesmo tempo abrem 1 partida ----------
$l = [];
foreach ($jars as $jar) {
    for ($k = 0; $k < 6; $k++) {
        $l[] = [$jar, 'partida', 'nova_ia', ['nivel' => 'facil']];
    }
}
$r = juntos($l);
$dup = (int)db()->query("SELECT COUNT(*) FROM (SELECT j1 FROM partidas WHERE status = 'andamento' AND j1 IN ($lista) GROUP BY j1 HAVING COUNT(*) > 1) x")->fetchColumn();
ok(okcount($r) === $N && $dup === 0, "partida nova: $N partidas para " . count($l) . ' cliques, ninguém com duas');

// ---------- 7. "Começa e desiste" não junta moedas ----------
$m0 = moedas($uids[0]);
$pid = (int)db()->query("SELECT id FROM partidas WHERE status = 'andamento' AND j1 = {$uids[0]}")->fetchColumn();
$d = um($jars[0], 'partida', 'desistir', ['id' => $pid]);
ok(moedas($uids[0]) === $m0 && ($d['partida']['jogo']['fim']['premio']['moedas'] ?? -1) === 0, 'desistir não paga moedas (antes pagava a derrota: dava para repetir sem parar)');
$r = um($jars[0], 'partida', 'nova_ia', ['nivel' => 'facil']);
ok(!empty($r['ok']), 'depois de desistir abre partida nova');

// ---------- 8. Todas as contas jogando contra o computador ao mesmo tempo (com backup rodando junto) ----------
$jogos = [];
foreach ($uids as $i => $u) {
    $jogos[$i] = (int)db()->query("SELECT id FROM partidas WHERE status = 'andamento' AND j1 = $u")->fetchColumn();
}
$vAntes = [];
foreach (db()->query("SELECT id, vitorias + derrotas + empates AS n FROM usuarios WHERE id IN ($lista)") as $x) {
    $vAntes[(int)$x['id']] = (int)$x['n'];
}
$bkDir = sys_get_temp_dir() . '/cartas_bk_' . getmypid();
$bk = proc_open([PHP_BINARY, __DIR__ . '/../scripts/backup.php', "--pasta=$bkDir", '--sem-estornos'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $bkPipes);
$estado = juntos(array_map(fn($i) => [$jars[$i], 'partida', 'estado', null, ['id' => $jogos[$i]]], array_keys($jogos)));
$t0 = microtime(true);
for ($volta = 0; $volta < 200; $volta++) {
    $l = [];
    foreach ($estado as $i => $e) {
        $g = $e['partida']['jogo'] ?? null;
        if (!$g || $g['fim']) {
            continue;
        }
        if ($g['parimpar']['pendente'] ?? false) {
            $l[$i] = [$jars[$i], 'partida', 'parimpar', ['id' => $jogos[$i], 'escolha' => 'par', 'numero' => random_int(0, 5)]];
        } elseif ($g['minha_vez']) {
            $vals = $g['carta']['valores'];
            arsort($vals);
            $l[$i] = [$jars[$i], 'partida', 'jogar', ['id' => $jogos[$i], 'atributo' => array_key_first($vals)]];
        } else {
            $l[$i] = [$jars[$i], 'partida', 'estado', null, ['id' => $jogos[$i]]];
        }
    }
    if (!$l) {
        break;
    }
    foreach (juntos($l) as $i => $x) {
        $estado[$i] = !empty($x['ok']) ? $x : um($jars[$i], 'partida', 'estado', null, ['id' => $jogos[$i]]);
    }
}
$fim = count(array_filter($estado, fn($e) => !empty($e['partida']['jogo']['fim'])));
ok($fim === $N, "contra o computador: $fim de $N partidas terminaram juntas (" . round(microtime(true) - $t0, 1) . ' s)');
$pagas = (int)db()->query('SELECT COUNT(*) FROM partidas WHERE recompensa_paga = 1 AND id IN (' . implode(',', $jogos) . ')')->fetchColumn();
$cont = 0;
foreach (db()->query("SELECT id, vitorias + derrotas + empates AS n FROM usuarios WHERE id IN ($lista)") as $x) {
    $cont += (int)$x['n'] - $vAntes[(int)$x['id']];
}
ok($pagas === $N && $cont === $N, "contra o computador: prêmio pago 1 vez por partida ($cont resultados para $N partidas)");
$saida = stream_get_contents($bkPipes[1]);
$bkCod = proc_close($bk);
$bkArq = glob("$bkDir/cartas-*.sql.gz")[0] ?? '';
$bkLinhas = $bkArq ? gzfile($bkArq) : [];
ok($bkCod === 0 && trim((string)end($bkLinhas)) === '-- FIM DO BACKUP', 'backup feito com todo mundo jogando: ' . trim($saida));
array_map('unlink', glob("$bkDir/*") ?: []);
@unlink("$bkDir/.htaccess");
@rmdir($bkDir);

// ---------- 9. Online: todos na fila ao mesmo tempo e jogando ----------
db()->exec('DELETE FROM fila');
$r = juntos(array_map(fn($j) => [$j, 'online', 'entrar_fila', []], $jars));
$partida = [];
for ($volta = 0; $volta < 10 && count($partida) < $N; $volta++) {
    $l = [];
    foreach ($jars as $i => $jar) {
        if (!isset($partida[$i])) {
            $l[$i] = [$jar, 'online', 'status_fila', null];
        }
    }
    foreach (juntos($l) as $i => $x) {
        if (!empty($x['partida'])) {
            $partida[$i] = (int)$x['partida'];
        }
    }
}
$porPartida = array_count_values($partida);
ok(count($partida) === $N && max($porPartida) === 2 && min($porPartida) === 2, 'online: ' . count($partida) . " de $N pareados, 2 por partida");
$estado = juntos(array_map(fn($i) => [$jars[$i], 'partida', 'estado', null, ['id' => $partida[$i]]], array_keys($partida)));
$vazou = false;
foreach ($estado as $e) {
    $txt = json_encode($e);
    $vazou = $vazou || str_contains($txt, '"montes"') || str_contains($txt, '"decks"');
}
ok(!$vazou, 'online: a resposta não traz o monte nem o deck do rival');
$t0 = microtime(true);
for ($volta = 0; $volta < 400; $volta++) {
    $l = [];
    foreach ($estado as $i => $e) {
        $g = $e['partida']['jogo'] ?? null;
        if (!$g || $g['fim']) {
            continue;
        }
        $pi = $g['parimpar'] ?? [];
        if (($pi['pendente'] ?? false) && ($pi['meu_num'] ?? null) === null) {
            $l[$i] = [$jars[$i], 'partida', 'parimpar', ['id' => $partida[$i], 'escolha' => 'impar', 'numero' => random_int(0, 5)]];
        } elseif ($g['minha_vez']) {
            $vals = $g['carta']['valores'];
            arsort($vals);
            $l[$i] = [$jars[$i], 'partida', 'jogar', ['id' => $partida[$i], 'atributo' => array_key_first($vals)]];
        } else {
            $l[$i] = [$jars[$i], 'partida', 'estado', null, ['id' => $partida[$i]]];
        }
    }
    if (!$l) {
        break;
    }
    foreach (juntos($l) as $i => $x) {
        $estado[$i] = !empty($x['ok']) ? $x : um($jars[$i], 'partida', 'estado', null, ['id' => $partida[$i]]);
    }
}
$fim = count(array_filter($estado, fn($e) => !empty($e['partida']['jogo']['fim'])));
ok($fim === $N, "online: $fim de $N jogadores terminaram (" . round(microtime(true) - $t0, 1) . ' s)');
$ids = implode(',', array_unique($partida));
ok((int)db()->query("SELECT COUNT(*) FROM partidas WHERE recompensa_paga = 1 AND id IN ($ids)")->fetchColumn() === count(array_unique($partida)), 'online: todas as partidas pagas uma vez');
$opostos = true;
foreach (array_unique($partida) as $pid) {
    $rs = [];
    foreach ($partida as $i => $p) {
        if ($p === $pid) {
            $rs[] = $estado[$i]['partida']['jogo']['fim']['resultado'] ?? '?';
        }
    }
    sort($rs);
    $opostos = $opostos && ($rs === ['derrota', 'vitoria'] || $rs === ['empate', 'empate']);
}
ok($opostos, 'online: cada partida tem um vencedor e um perdedor (ou empate para os dois)');

// ---------- 10. Mesmo rival muitas vezes no dia: não vale prêmio ----------
[$E, $F] = [6, 7];
$max = (int)config('antitrapaca')['mesmo_rival_dia'];
$ins = db()->prepare("INSERT INTO partidas (modo, j1, j2, status, recompensa_paga, estado) VALUES ('online', ?, ?, 'fim', 1, '{}')");
for ($k = 0; $k < $max; $k++) {
    $ins->execute([$uids[$E], $uids[$F]]);
}
db()->exec('DELETE FROM fila');
db()->exec("UPDATE usuarios SET pontos = 5000 WHERE id IN ({$uids[$E]}, {$uids[$F]})"); // longe dos outros
um($jars[$E], 'online', 'entrar_fila', []);
$x = um($jars[$F], 'online', 'entrar_fila', []);
for ($k = 0; $k < 10 && empty($x['partida']); $k++) {
    usleep(200000);
    $x = um($jars[$F], 'online', 'status_fila', null);
}
$pid = (int)($x['partida'] ?? 0);
$mE = moedas($uids[$E]);
$ptsE = (int)db()->query("SELECT pontos FROM usuarios WHERE id = {$uids[$E]}")->fetchColumn();
um($jars[$F], 'partida', 'desistir', ['id' => $pid]);
$v = um($jars[$E], 'partida', 'estado', null, ['id' => $pid]);
ok($pid && moedas($uids[$E]) === $mE && (int)db()->query("SELECT pontos FROM usuarios WHERE id = {$uids[$E]}")->fetchColumn() === $ptsE
    && !empty($v['partida']['jogo']['fim']['premio']['sem_premio']), "mesmo rival: depois de $max partidas no dia, vitória não paga moedas nem pontos");
db()->exec("UPDATE usuarios SET pontos = 1000 WHERE id IN ({$uids[$E]}, {$uids[$F]})");

// ---------- 11. Contas da mesma conexão podem cair juntas no Online, sem punição (decisão de 17/12) ----------
db()->exec('DELETE FROM fila');
db()->exec("UPDATE usuarios SET pontos = 7000 WHERE id IN ({$uids[$C]}, {$uids[$D]})");
um($jars[$C], 'online', 'entrar_fila', []);
$x = um($jars[$D], 'online', 'entrar_fila', []);
$y = um($jars[$C], 'online', 'status_fila', null);
$pid = (int)($x['partida'] ?? 0) ?: (int)($y['partida'] ?? 0);
ok($pid > 0, 'online: contas da mesma conexão podem ser pareadas');
if ($pid) {
    $mC = moedas($uids[$C]);
    um($jars[$D], 'partida', 'desistir', ['id' => $pid]);
    $v = um($jars[$C], 'partida', 'estado', null, ['id' => $pid]);
    ok(moedas($uids[$C]) > $mC && empty($v['partida']['jogo']['fim']['premio']['sem_premio']), 'online: vencer conta da mesma conexão paga normal');
}
juntos([[$jars[$C], 'online', 'sair_fila', []], [$jars[$D], 'online', 'sair_fila', []]]);
db()->exec("UPDATE usuarios SET pontos = 1000 WHERE id IN ({$uids[$C]}, {$uids[$D]})");

// ---------- 12. Pagamento aprovado conferido 10 vezes ao mesmo tempo: moedas entram 1 vez ----------
require_once __DIR__ . '/../lib/moedas_pagas.php';
$api = (string)pg_cfg()['api'];
$mpDir = getenv('MP_FALSO_DIR') ?: '';
if (!str_starts_with($api, 'http://127.0.0.1') || $mpDir === '') {
    echo "  --  pagamento: pulado (ligue o Mercado Pago falso: tests/mp_falso.php e 'pagamento' => ['access_token' => 'T', 'api' => 'http://127.0.0.1:8097'] no config.local.php, e MP_FALSO_DIR)\n";
} else {
    $pac = array_values(mp_pacotes())[0];
    $c = um($jars[8], 'loja', 'pagar_moedas', ['id' => $pac['id']]);
    $ref = (string)db()->query('SELECT referencia FROM compras WHERE id = ' . (int)($c['compra']['id'] ?? 0))->fetchColumn();
    file_put_contents("$mpDir/pagamentos.json", json_encode([['id' => 991, 'status' => 'approved', 'external_reference' => $ref, 'transaction_amount' => $pac['preco']]]));
    $m0 = moedas($uids[8]);
    $r = juntos(array_fill(0, 10, [$jars[8], 'loja', 'moedas', null]));
    ok(moedas($uids[8]) === $m0 + $pac['moedas'] + $pac['bonus'], 'pagamento: 10 conferências ao mesmo tempo creditam o pacote 1 vez');
    file_put_contents("$mpDir/pagamentos.json", json_encode([['id' => 991, 'status' => 'refunded', 'external_reference' => $ref, 'transaction_amount' => $pac['preco']]]));
    $e = pg_conferir_estornos();
    ok(count($e) === 1 && moedas($uids[8]) === $m0, 'pagamento: estorno no Mercado Pago tira as moedas de volta');
    ok(count(pg_conferir_estornos()) === 0, 'pagamento: o mesmo estorno não desconta duas vezes');
    @unlink("$mpDir/pagamentos.json");
}

// ---------- 13. Limite de pedidos (robô clicando sem parar) ----------
$_SERVER['REMOTE_ADDR'] = '198.51.100.' . random_int(1, 250);
$lim = (int)seg_cfg()['limite_ip'];
$barrou = false;
for ($k = 0; $k <= $lim + 1 && !$barrou; $k++) {
    try {
        seg_limite(null);
    } catch (ErroJogo $e) {
        $barrou = $e->getCode() === 429 && $k >= $lim;
    }
}
ok($barrou, "limite: o endereço é barrado depois de $lim pedidos em " . seg_cfg()['limite_seg'] . ' s');
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4';
ok(seg_ip() === '127.0.0.1' && !seg_local(), 'proxy: X-Forwarded-For inventado é ignorado e não passa por "localhost"');
unset($_SERVER['HTTP_X_FORWARDED_FOR']);

ok($http500 === 0, "nenhum erro do servidor em $pedidos pedidos ($http500 erros 5xx)");
printf("\n%d pedidos em %.1f s.\n", $pedidos, microtime(true) - $inicio);
db()->exec("UPDATE partidas SET status = 'fim' WHERE status <> 'fim' AND (j1 IN ($lista) OR j2 IN ($lista))");
db()->exec('DELETE FROM fila');
echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);

function mc_preco_teste(string $carta): int
{
    require_once __DIR__ . '/../lib/mercado.php';
    return mc_faixa($carta)['min'] * 2;
}
