<?php
// Modo História com enredo: capítulos, rival certo em cada duelo, falas, chefe do enredo e as peculiaridades de cada
// combate (regras da partida e regra do deck), também editadas pelo painel. Usa o Naruto Clássico do data/historia.json.
// Uso: php tests/rodar.php historia_enredo (só em banco de teste)
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/partida.php';
require_once __DIR__ . '/../lib/historia_admin.php';

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8099', '/');
$falhas = 0;
function ok(bool $c, string $msg): void
{
    global $falhas;
    echo ($c ? '  ok  ' : 'FALHOU ') . $msg . "\n";
    $falhas += $c ? 0 : 1;
}
function recusa(callable $f): bool
{
    try { $f(); return false; } catch (ErroJogo $e) { return true; }
}
function chamar(string $jar, string $arq, string $acao, ?array $dados = null): array
{
    global $base;
    $ch = curl_init("$base/api/$arq.php?acao=$acao");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar]);
    if ($dados !== null) {
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($dados),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Cartas: 1']]);
    }
    return json_decode((string)curl_exec($ch), true) ?? ['ok' => false, 'erro' => 'sem JSON'];
}
function desistir(string $jar): void
{
    $p = chamar($jar, 'partida', 'estado', null);
    db()->exec("UPDATE partidas SET status = 'fim' WHERE status = 'andamento'"); // banco de teste
}

$anime = 'Naruto Clássico';
$antes = db()->query('SELECT dados FROM historia_ajustes WHERE anime = ' . db()->quote($anime))->fetchColumn();
db()->prepare('DELETE FROM historia_ajustes WHERE anime = ?')->execute([$anime]);
hist_dados(null, true);

$s = substr((string)(int)(microtime(true) * 10), -7);
$jar = tempnam(sys_get_temp_dir(), 'jar');
$uid = chamar($jar, 'conta', 'cadastro', ['nome' => "En$s", 'email' => "en$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];

// ----- enredo do arquivo -----
$en = hist_enredo($anime);
ok($en !== null && count($en['duelos']) === 12 && count($en['capitulos']) >= 4, 'Naruto Clássico tem enredo: ' . count($en['capitulos']) . ' capítulos');
$fases = hist_fases($anime, $uid);
$lid = array_column(array_slice($fases, 0, 11), 'lider');
ok($lid[0] === 'naruto-uzumaki' && $lid[3] === 'zabuza-momochi' && $lid[10] === 'sasuke-uchiha-selo-amaldicoado', 'rivais na ordem da história (Naruto, ..., Zabuza, ..., Sasuke)');
ok(hist_rivais($anime, $uid) === hist_rivais($anime, $uid + 777), 'com enredo, todos enfrentam os mesmos rivais');
ok($fases[11]['lider'] === 'orochimaru' && hist_animes()[$anime]['premio'] === 'hiruzen-sarutobi', 'chefe do enredo: Orochimaru; prêmio continua a carta Mestre (Hiruzen)');
ok($fases[0]['capitulo'] === 0 && $fases[2]['capitulo'] === 1 && $fases[11]['capitulo'] === count($en['capitulos']) - 1, 'cada duelo sabe o capítulo dele');
ok(str_starts_with(hist_fala($anime, 1, false, 'naruto-uzumaki'), 'Ei, você!') && $fases[0]['depois'] !== '', 'falas antes e depois vêm do enredo');
ok(count($fases[3]['regras']) === 1 && $fases[3]['regras'][0]['tipo'] === 'sem_efeito' && str_contains($fases[3]['regras'][0]['texto'], 'Espiar'),
    'peculiaridade do Zabuza: sem Espiar — ' . ($fases[3]['regras'][0]['texto'] ?? ''));
ok($fases[1]['entrada']['raridade_max'] === 'rara' && str_contains($fases[1]['entrada_texto'], 'Rara'), 'peculiaridade do Kakashi: deck até Rara');

// ----- tela -----
$h = chamar($jar, 'partida', 'historia', null);
$a = array_values(array_filter($h['animes'], fn($x) => $x['anime'] === $anime))[0];
ok(count($a['capitulos']) === count($en['capitulos']) && $a['final'] !== '' && isset($a['fases'][1]['decks_erro']) && !isset($a['fases'][0]['decks_erro'])
    && !isset($a['fases'][1]['entrada']), 'a tela traz capítulos, epílogo e, só na fase com regra de deck, quais decks valem');
ok(count($h['decks']) >= 1, 'a tela traz os decks completos do jogador');

// ----- partida: peculiaridades entram nas regras -----
db()->prepare('INSERT INTO historia_progresso (usuario_id, anime, fase, estrelas) VALUES (?, ?, 1, 1), (?, ?, 2, 1), (?, ?, 3, 1)')
    ->execute([$uid, $anime, $uid, $anime, $uid, $anime]);
$r = chamar($jar, 'partida', 'nova_historia', ['anime' => $anime, 'fase' => 4]);
$rg = $r['partida']['historia']['regras'] ?? [];
ok($r['ok'] && count($rg) === 3 && $rg[2]['tipo'] === 'sem_efeito' && ($r['partida']['historia']['capitulo'] ?? '') !== '' && $r['partida']['historia']['fala_derrota'] !== '',
    'duelo 4: 2 regras do anime + a peculiaridade, capítulo e fala de derrota na partida');
$est = json_decode((string)db()->query('SELECT estado FROM partidas WHERE id = ' . (int)$r['partida']['id'])->fetchColumn(), true);
ok(in_array('zabuza-momochi', $est['montes']['2'], true), 'o deck do inimigo tem o Zabuza');
desistir($jar);

// sem_efeito: a carta do topo com golpe Espiar não pode usar
$espia = array_values(array_filter(catalogo(), fn($c) => ($c['habilidade']['efeito'] ?? '') === 'espiar'))[0]['id'];
$bonus = array_values(array_filter(catalogo(), fn($c) => ($c['habilidade']['efeito'] ?? '') === 'bonus'))[0]['id'];
$e = ['historia' => ['regras' => [['tipo' => 'sem_efeito', 'efeito' => 'espiar', 'nome' => 'Névoa']]], 'montes' => ['1' => [$espia], '2' => [$bonus]],
    'fim' => null, 'vez' => 1, 'usadas' => ['1' => [], '2' => []], 'energia' => ['1' => 5, '2' => 5]];
$e2 = $e;
$e2['montes']['1'] = [$bonus];
ok(regras_habilidade_disponivel($e, 1, catalogo(), regras_dados()) === null && regras_habilidade_disponivel($e2, 1, catalogo(), regras_dados()) !== null,
    'peculiaridade "sem Espiar": só o golpe Espiar fica proibido');

// regra do deck (fase 2: até Rara)
$deck = deck($uid);
$temAcima = (bool)array_filter($deck, fn($id) => array_search(catalogo()[$id]['raridade'], RARIDADES, true) > 2);
$r2 = chamar($jar, 'partida', 'nova_historia', ['anime' => $anime, 'fase' => 2]);
ok($temAcima ? (!$r2['ok'] && str_contains($r2['erro'], 'Regra de deck')) : $r2['ok'], 'regra do deck "até Rara" vale ao começar: ' . ($r2['erro'] ?? 'deck ok'));
if ($r2['ok']) {
    desistir($jar);
}

// ----- painel: criar e excluir peculiaridades, capítulos e rivais -----
$l = array_values(array_filter(ha_lista()['anime'], fn($x) => $x['anime'] === $anime))[0];
ok(count($l['fases']) === 12 && $l['fases'][0]['lider'] === 'naruto-uzumaki' && $l['chefe'] === 'orochimaru' && $l['chefe_padrao'] !== '', 'o painel lista os 12 combates com o enredo');
$in = ['intro' => $l['intro'], 'derrota' => $l['derrota'], 'regras' => $l['regras'], 'final' => 'Fim de teste.', 'chefe' => '',
    'capitulos' => [['titulo' => 'Só um capítulo', 'narracao' => 'Narração de teste.', 'de' => 1]], 'fases' => $l['fases']];
$proibida = $deck[0];
$in['fases'][0]['regras'] = [['tipo' => 'bloqueio', 'atributo' => 'forca', 'nome' => 'Sem força'], ['tipo' => 'sem_efeito', 'efeito' => 'escudo', 'nome' => 'Sem escudo']];
$in['fases'][0]['entrada'] = ['proibidas' => [$proibida]];
$in['fases'][0]['lider'] = 'rock-lee';
$in['fases'][2]['regras'] = []; // exclui a peculiaridade do Haku
ha_salvar($anime, $in, 1);
$f2 = hist_fases($anime, $uid);
ok($f2[0]['lider'] === 'rock-lee' && count($f2[0]['regras']) === 2 && $f2[2]['regras'] === [] && $f2[11]['lider'] === hist_chefe_padrao($anime)
    && count(hist_enredo($anime)['capitulos']) === 1, 'painel: troca o rival, cria 2 peculiaridades, exclui outra, chefe volta ao de sempre, 1 capítulo');
$r3 = chamar($jar, 'partida', 'nova_historia', ['anime' => $anime, 'fase' => 1]);
ok(!$r3['ok'] && str_contains($r3['erro'], 'proibida'), 'carta proibida no deck impede o combate: ' . ($r3['erro'] ?? ''));

ok(recusa(fn() => ha_salvar($anime, ['capitulos' => [['titulo' => 'Começa tarde', 'de' => 3]]] + $in, 1)), 'o 1º capítulo precisa começar no duelo 1');
ok(recusa(fn() => ha_salvar($anime, ['fases' => [['fase' => 1, 'lider' => 'nao-existe']]] + $in, 1)), 'rival que não existe é recusado');
ok(recusa(fn() => ha_salvar($anime, ['fases' => [['fase' => 1, 'regras' => array_fill(0, 5, ['tipo' => 'sem_golpe', 'nome' => 'Xx'])]]] + $in, 1)), 'mais de 4 peculiaridades é recusado');
ok(recusa(fn() => ha_salvar($anime, ['fases' => [['fase' => 1, 'regras' => [['tipo' => 'sem_efeito', 'nome' => 'Xx']]]]] + $in, 1)), 'golpe proibido sem dizer qual é recusado');
ok(recusa(fn() => ha_salvar($anime, ['fases' => [['fase' => 1, 'entrada' => ['animes' => ['Naruto Clássico'], 'raridade_max' => 'comum', 'minimo' => 0]]]] + $in, 1)),
    'regra de deck impossível de cumprir é recusada');

ha_padrao($anime);
ok(hist_fases($anime, $uid)[0]['lider'] === 'naruto-uzumaki', 'voltar ao padrão traz o enredo do arquivo');

// todo enredo do arquivo é válido (cartas existem, 11 duelos, peculiaridades com texto)
foreach (hist_dados(null, true) as $t => $x) {
    if (!empty($x['capitulos'])) {
        $fs = hist_fases($t, $uid);
        if (count(array_filter(array_slice($fs, 0, 11), fn($f) => $f['lider'] === null)) || array_filter($fs, fn($f) => array_filter($f['regras'], fn($r) => $r['texto'] === ''))) {
            ok(false, "enredo de $t com rival ou peculiaridade inválida");
        }
    }
}
ok(true, 'enredos do arquivo conferidos');

if ($antes !== false) {
    db()->prepare('INSERT INTO historia_ajustes (anime, dados) VALUES (?, ?) ON DUPLICATE KEY UPDATE dados = VALUES(dados)')->execute([$anime, $antes]);
}
echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
