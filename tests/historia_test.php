<?php
// Modo história: fases por anime, liberação em ordem, prêmio só na 1ª vitória e carta do chefe.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/historia_test.php http://127.0.0.1:8099
// Precisa rodar no computador do banco (força o fim das partidas direto no banco).
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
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

// Este teste confere o caminho SEM enredo (rivais sorteados por força, chefe de sempre): desliga o enredo de todos os
// animes por um ajuste do painel e devolve como estava no fim. O enredo tem teste próprio (historia_enredo_test.php).
$ajustesAntes = db()->query('SELECT anime, dados, admin_id FROM historia_ajustes')->fetchAll();
$semEnredo = db()->prepare('INSERT INTO historia_ajustes (anime, dados, admin_id) VALUES (?, ?, NULL) ON DUPLICATE KEY UPDATE dados = VALUES(dados)');
foreach (hist_dados(null, true) as $t => $x) {
    $semEnredo->execute([$t, json_encode(['capitulos' => [], 'fases' => new stdClass(), 'chefe' => '', 'final' => ''])]);
}
register_shutdown_function(function () use ($ajustesAntes) {
    db()->exec('DELETE FROM historia_ajustes');
    $st = db()->prepare('INSERT INTO historia_ajustes (anime, dados, admin_id) VALUES (?, ?, ?)');
    foreach ($ajustesAntes as $a) {
        $st->execute([$a['anime'], $a['dados'], $a['admin_id']]);
    }
});
hist_dados(null, true);

$s = substr((string)(int)(microtime(true) * 10), -7);
$jar = tempnam(sys_get_temp_dir(), 'jar');
$uid = chamar($jar, 'conta', 'cadastro', ['nome' => "Hi$s", 'email' => "hi$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];

// anime da semana fora do deck, para o bônus de moedas não mudar as contas
$noDeck = array_map(fn($id) => catalogo()[$id]['titulo'], deck($uid));
dq_definir(array_values(array_diff(array_keys(dq_animes()), $noDeck))[0]);
$h = chamar($jar, 'partida', 'historia', null);
$completos = []; // animes (partes) com Capitã e cartas para um deck
foreach (catalogo() as $k) {
    $completos[$k['titulo']]['n'] = ($completos[$k['titulo']]['n'] ?? 0) + 1;
    $completos[$k['titulo']]['cap'] = ($completos[$k['titulo']]['cap'] ?? false) || $k['mestra'];
}
$completos = array_filter($completos, fn($a) => $a['cap'] && $a['n'] >= (int)config('tamanho_deck'));
ok($h['ok'] && count($h['animes']) === count($completos) && $h['concluidos'] === 0, 'um caminho por anime: ' . count($h['animes'] ?? []));
// escolhe um anime com bastante carta (mais de 12: os rivais são sorteados)
usort($h['animes'], fn($a, $b) => $b['cartas'] <=> $a['cartas']);
$a = $h['animes'][0];
$anime = $a['anime'];
$nf = count(hist_cfg()['fases']);
ok($nf === 12 && count($a['fases']) === 12 && $a['fases'][0]['liberada'] && !$a['fases'][1]['liberada'] && $a['fases'][11]['chefe'] && !$a['fases'][10]['chefe'],
    "12 fases em $anime (11 duelos + chefe), só a 1ª liberada");
$an = hist_animes()[$anime];
ok($a['fases'][11]['lider'] === $an['chefe'], 'o chefe é a versão mais forte da Capitã: ' . $an['chefe']);
$lid = array_column(array_slice($a['fases'], 0, 11), 'lider');
$pod = array_map(fn($id) => poder_carta(catalogo()[$id]), $lid);
$ord = $pod;
sort($ord);
ok(count(array_unique($lid)) === 11 && $pod === $ord && !in_array($an['chefe'], $lid, true)
    && !array_filter($lid, fn($id) => catalogo()[$id]['titulo'] !== $anime), '11 rivais diferentes, do anime, do mais fraco ao mais forte');
ok(hist_rivais($anime, $uid) === $lid, 'os rivais sorteados são sempre os mesmos para o jogador');
$outros = 0;
foreach ([1, 2, 3, 4, 5] as $k) {
    $outros += hist_rivais($anime, $uid + 1000 * $k) !== $lid ? 1 : 0;
}
ok($outros > 0, 'outro jogador pode enfrentar outros rivais (anime com ' . $a['cartas'] . ' cartas)');
$premio = $an['premio'];
ok($a['premio'] === $premio && empty(catalogo()[$premio]['versao']), 'prêmio do caminho: carta básica do chefe (' . $premio . ')');
$db = hist_animes()['Dragon Ball'];
ok($db['chefe'] === 'freeza-golden-freeza' && $db['premio'] === 'freeza', 'Dragon Ball: enfrenta Golden Freeza e ganha o Freeza básico');
ok(hist_animes()['Bleach']['premio'] === 'ichigo-kurosaki', 'Bleach: a Capitã é uma versão, o prêmio é o Ichigo básico');

ok(!chamar($jar, 'partida', 'nova_historia', ['anime' => $anime, 'fase' => 2])['ok'], 'fase 2 bloqueada antes de vencer a 1');
$r = chamar($jar, 'partida', 'nova_historia', ['anime' => $anime, 'fase' => 1]);
ok($r['ok'] && str_starts_with($r['partida']['oponente']['nome'], 'Duelo 1:') && $r['partida']['historia']['fase'] === 1 && count($r['partida']['historia']['regras']) === 2,
    'fase 1 começa contra ' . ($r['partida']['oponente']['nome'] ?? '?') . ', com 2 regras');
$est = json_decode((string)db()->query('SELECT estado FROM partidas WHERE id = ' . (int)$r['partida']['id'])->fetchColumn(), true);
$ids2 = $est['montes']['2'] ?? [];
ok(in_array($lid[0], $ids2, true), 'deck do inimigo tem o líder');
$m0 = moedas($uid);
$v = terminar((int)$r['partida']['id'], $uid, 1);
$pr = $v['jogo']['fim']['premio'] ?? [];
ok(($pr['historia']['primeira'] ?? false) && moedas($uid) - $m0 === 20 + 20, '1ª vitória: 20 da partida + 20 da fase');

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

for ($f = 2; $f <= 11; $f++) { // pula os duelos direto no banco
    db()->prepare('INSERT INTO historia_progresso (usuario_id, anime, fase, estrelas) VALUES (?, ?, ?, 1)')->execute([$uid, $anime, $f]);
}
$antes = colecao($uid)[$premio] ?? 0;
$r = chamar($jar, 'partida', 'nova_historia', ['anime' => $anime, 'fase' => 12]);
$est = json_decode((string)db()->query('SELECT estado FROM partidas WHERE id = ' . (int)$r['partida']['id'])->fetchColumn(), true);
ok(str_contains($r['partida']['oponente']['nome'], 'Chefe') && $r['partida']['nivel_ia'] === 'dificil' && in_array($an['chefe'], $est['montes']['2'], true),
    'chefe: ' . $r['partida']['oponente']['nome']);
$v = terminar((int)$r['partida']['id'], $uid, 1);
$carta = $v['jogo']['fim']['premio']['historia']['carta'] ?? null;
ok($carta === $premio && (colecao($uid)[$premio] ?? 0) === $antes + 1, 'vencer o chefe dá a carta básica dele: ' . (catalogo()[$carta]['nome'] ?? '?'));
$h = chamar($jar, 'partida', 'historia', null);
ok($h['concluidos'] === 1, 'anime concluído');
ok(!chamar($jar, 'partida', 'nova_historia', ['anime' => 'Não existe', 'fase' => 1])['ok'], 'anime inválido');

// ----- Estrelas, regras do anime e falas -----
$anime2 = 'Dragon Ball'; // regras: bônus de Força para o inimigo (+1,2%) + suas cartas de Dragon Ball +3%
db()->prepare('DELETE FROM historia_progresso WHERE usuario_id = ? AND anime = ?')->execute([$uid, $anime2]);
$r = chamar($jar, 'partida', 'nova_historia', ['anime' => $anime2, 'fase' => 1]);
$h2 = $r['partida']['historia'];
ok($h2['regras'][0]['tipo'] === 'bonus' && $h2['regras'][0]['atributo'] === 'forca' && $h2['regras'][0]['texto'] === 'O inimigo tem +1,2% em Força.' && $h2['fala'] !== '',
    'fase traz as regras do anime (com texto) e a fala do líder');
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
ok($ph['estrelas'] === 3 && $ph['moedas_estrelas'] === 20 && moedas($uid) - $m0 === 20 + 20 + 20, '3 estrelas na 1ª vitória: fase + 2 estrelas extras (20)');
ok(hist_estrelas(['stats' => ['1' => ['rodadas' => 6], '2' => ['rodadas' => 4]]]) === 2 && hist_estrelas(['stats' => ['1' => ['rodadas' => 5], '2' => ['rodadas' => 5]]]) === 1, '60% = 2★, 50% = 1★');
$eDB = ['historia' => ['anime' => $anime2, 'regras' => $h2['regras']], 'sinergia' => [], 'estrelas' => []];
$x = regras_extras($eDB, 2, 'goku', catalogo(), 'forca', 1, regras_dados());
$y = regras_extras($eDB, 1, 'goku', catalogo(), 'forca', 1, regras_dados());
$z = regras_extras($eDB, 1, 'rem', catalogo(), 'forca', 1, regras_dados());
ok(($x['regra'] ?? 0) === 1.2 && !isset($y['regra']), 'regra de bônus vale só para o inimigo no atributo dela');
ok(($y['casa'] ?? 0) === 3.0 && !isset($x['casa']) && !isset($z['casa']), 'regra "casa": só as suas cartas do anime ganham +3%');
ok((regras_extras(['historia' => ['regra' => $h2['regras'][0]]], 2, 'goku', catalogo(), 'forca', 1, regras_dados())['regra'] ?? 0) === 1.2, 'partida antiga (uma regra só) continua valendo');
// bloqueio: Death Note bloqueia Força e Velocidade
$r = chamar($jar, 'partida', 'nova_historia', ['anime' => 'Death Note', 'fase' => 1]);
$id3 = (int)$r['partida']['id'];
db()->query("UPDATE partidas SET estado = JSON_SET(estado, '$.vez', 1, '$.parimpar.resultado', JSON_OBJECT('vencedor', 1)) WHERE id = $id3");
$j3 = chamar($jar, 'partida', 'jogar', ['id' => $id3, 'atributo' => 'forca']);
ok(!$j3['ok'] && str_contains($j3['erro'], 'não pode ser escolhido'), 'regra de bloqueio recusa o atributo: ' . ($j3['erro'] ?? ''));
$p3 = partida_carregar($id3);
$ids3 = array_column(partida_atributos($p3), 'id');
ok(!in_array('forca', $ids3, true) && !in_array('velocidade', $ids3, true) && count($ids3) === 4, 'o computador também não escolhe os atributos bloqueados');
chamar($jar, 'partida', 'desistir', ['id' => $id3]);
// energia + invertido: Jujutsu Kaisen
$r = chamar($jar, 'partida', 'nova_historia', ['anime' => 'Jujutsu Kaisen', 'fase' => 1]);
$p4 = partida_carregar((int)$r['partida']['id']);
ok($p4['estado']['energia']['2'] === 5 && $p4['estado']['energia']['1'] < 5, 'regra de energia: o inimigo começa com a energia cheia');
$res = array_values(array_filter(partida_atributos($p4), fn($x) => $x['id'] === 'resistencia'))[0];
ok($res['maior_vence'] === false && !empty($res['invertido']), 'regra invertida: em Resistência vence o menor (o computador sabe)');
$notas = ia_notas(['valores' => ['forca' => 50, 'velocidade' => 50, 'poder' => 50, 'inteligencia' => 50, 'resistencia' => 5, 'espirito' => 50]], partida_atributos($p4), 'percentil');
ok(array_key_first($notas) === 'resistencia', 'computador prefere Resistência baixa quando ela está invertida');
$e4 = $p4['estado'];
$fraca = 'goku-crianca';
$forte = 'gohan-gohan-fera';
ok(catalogo()[$fraca]['valores']['resistencia'] < catalogo()[$forte]['valores']['resistencia'], 'cartas do teste: resistência diferente');
$e4['vez'] = 1;
$e4['espiada'] = null;
$e4['montes']['1'] = [$fraca, ...$e4['montes']['1']];
$e4['montes']['2'] = [$forte, ...$e4['montes']['2']];
$j4 = regras_jogar($e4, 1, 'resistencia', catalogo(), atributos(), time(), regras_dados());
$e5 = $e4;
unset($e5['historia']);
$j5 = regras_jogar($e5, 1, 'resistencia', catalogo(), atributos(), time(), regras_dados());
ok($j4['ultima']['vencedor'] === 1 && $j5['ultima']['vencedor'] === 2, 'com a regra, a Resistência menor vence; sem ela, a maior');
chamar($jar, 'partida', 'desistir', ['id' => (int)$r['partida']['id']]);
// sem golpe (Cowboy Bebop) e Capitã sem poder (Naruto)
$eCB = ['historia' => ['anime' => 'Cowboy Bebop', 'regras' => hist_dados('Cowboy Bebop')['regras']], 'montes' => ['1' => ['goku'], '2' => ['rem']],
    'fim' => null, 'vez' => 1, 'usadas' => ['1' => [], '2' => []], 'energia' => ['1' => 5, '2' => 5]];
ok(regras_habilidade_disponivel($eCB, 1, catalogo(), regras_dados()) === null && regras_habilidade_disponivel(['historia' => null] + $eCB, 1, catalogo(), regras_dados()) !== null,
    'regra sem golpe: ninguém usa golpe');
$capFraca = null;
foreach (catalogo() as $c) {
    if ($c['mestra'] && ($capFraca === null || $c['valores']['forca'] < catalogo()[$capFraca]['valores']['forca'])) {
        $capFraca = $c['id'];
    }
}
$rival = null;
foreach (catalogo() as $c) {
    if (!$c['mestra'] && $c['grupo'] !== 'A' && $c['valores']['forca'] > catalogo()[$capFraca]['valores']['forca'] * 1.3) {
        $rival = $c['id'];
        break;
    }
}
$eN = $e4;
$eN['historia'] = ['anime' => 'Naruto Shippuden', 'regras' => hist_dados('Naruto Shippuden')['regras']];
$eN['montes']['1'][0] = $capFraca;
$eN['montes']['2'][0] = $rival;
$e6 = $eN;
unset($e6['historia']);
ok(regras_jogar($eN, 1, 'forca', catalogo(), atributos(), time(), regras_dados())['ultima']['vencedor'] === 2
    && regras_jogar($e6, 1, 'forca', catalogo(), atributos(), time(), regras_dados())['ultima']['vencedor'] === 1, 'regra Selamento: a Capitã perde o poder');
$tipos = [];
foreach (hist_dados() as $t => $dd) {
    foreach ($dd['regras'] as $rg) {
        $tipos[$rg['tipo']] = true;
        if ($rg['texto'] === '') {
            ok(false, "regra sem texto em $t");
        }
    }
}
ok(count(hist_dados()) === count(hist_animes()) && count($tipos) === 8 && !array_filter(hist_dados(), fn($dd) => count($dd['regras']) !== 2), 'todos os animes têm 2 regras (8 tipos)');
$h = chamar($jar, 'partida', 'historia', null);
$a2 = array_values(array_filter($h['animes'], fn($x) => $x['anime'] === $anime2))[0];
ok($a2['estrelas'] === 3 && $a2['fases'][0]['estrelas'] === 3 && $a2['estrelas_max'] === 36 && count($a2['regras']) === 2 && $a2['fases'][11]['fala'] !== '', 'tela mostra estrelas, regras e falas');
// baú do anime: todas as estrelas
for ($f = 2; $f <= 12; $f++) {
    db()->prepare('INSERT INTO historia_progresso (usuario_id, anime, fase, estrelas) VALUES (?, ?, ?, 3) ON DUPLICATE KEY UPDATE estrelas = 3')->execute([$uid, $anime2, $f]);
}
db()->prepare('UPDATE historia_progresso SET estrelas = 2 WHERE usuario_id = ? AND anime = ? AND fase = 12')->execute([$uid, $anime2]);
$m0 = moedas($uid);
$b = transacao(fn() => hist_vitoria($uid, ['anime' => $anime2, 'fase' => 12], 3));
ok($b['bau_anime'] === 200 && $b['moedas_estrelas'] === 10 && moedas($uid) - $m0 === 210, 'completar as 36 estrelas abre o baú do anime (+200)');
$b = transacao(fn() => hist_vitoria($uid, ['anime' => $anime2, 'fase' => 12], 3));
ok($b['bau_anime'] === 0 && $b['moedas_estrelas'] === 0, 'baú e estrelas não pagam duas vezes');

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
