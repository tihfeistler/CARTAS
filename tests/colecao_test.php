<?php
// Teste de estrelas (evoluir repetidas), álbuns por anime, missões diárias e arena/sinergia na partida.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/colecao_test.php http://127.0.0.1:8099
// Precisa rodar no computador do banco (dá cartas direto no banco). Para ir rápido: 'pausa_ia' => 0 no config.local.php.
declare(strict_types=1);
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';
require __DIR__ . '/../lib/extras.php';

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
$jar = tempnam(sys_get_temp_dir(), 'jar');
$r = chamar($jar, 'conta', 'cadastro', ['nome' => "Col$s", 'email' => "col$s@teste.com", 'senha' => 'segredo1']);
ok($r['ok'], 'cadastro');
$uid = $r['usuario']['id'];
$moedas0 = $r['usuario']['moedas'];
$m = chamar($jar, 'colecao', 'minha');
$deck = $m['deck'];

// ----- Estrelas -----
$alvo = $deck[0];
dar_carta($uid, $alvo, 3); // 4 cópias: 3 repetidas
$r = chamar($jar, 'colecao', 'evoluir', ['id' => $alvo]);
ok($r['ok'] && $r['estrelas'] === 2 && $r['colecao'][$alvo] === 3, 'evoluir: 1 repetida sobe para 2 estrelas');
$r = chamar($jar, 'colecao', 'evoluir', ['id' => $alvo]);
ok($r['ok'] && $r['estrelas'] === 3 && $r['colecao'][$alvo] === 1, 'evoluir: 2 repetidas sobem para 3 estrelas');
$r = chamar($jar, 'colecao', 'evoluir', ['id' => $alvo]);
ok(!$r['ok'] && str_contains($r['erro'], 'repetida'), 'sem repetidas suficientes não evolui');
ok(chamar($jar, 'colecao', 'minha')['estrelas'][$alvo] === 3, 'coleção mostra as estrelas');
$r = chamar($jar, 'colecao', 'vender_repetidas', []);
ok($r['ok'] && chamar($jar, 'colecao', 'minha')['estrelas'][$alvo] === 3, 'vender repetidas não tira estrelas');

// ----- Álbum -----
$al = chamar($jar, 'colecao', 'albuns')['albuns'];
usort($al, fn($a, $b) => $a['total'] <=> $b['total']);
$menor = $al[0];
ok(count($al) >= 60 && !$menor['completo'] && $menor['premio'] === $menor['total'] * 60, "álbuns por anime ({$menor['anime']}: {$menor['total']} cartas, prêmio {$menor['premio']})");
$r = chamar($jar, 'colecao', 'resgatar_album', ['anime' => $menor['anime']]);
ok(!$r['ok'], 'álbum incompleto não paga');
foreach ($menor['faltam'] as $id) {
    dar_carta($uid, $id);
}
$antes = chamar($jar, 'conta', 'eu')['usuario']['moedas'];
$r = chamar($jar, 'colecao', 'resgatar_album', ['anime' => $menor['anime']]);
ok($r['ok'] && $r['usuario']['moedas'] === $antes + $menor['premio'], 'álbum completo paga o prêmio');
ok(!chamar($jar, 'colecao', 'resgatar_album', ['anime' => $menor['anime']])['ok'], 'prêmio do álbum só uma vez');

// ----- Missões diárias -----
$d = chamar($jar, 'extras', 'missoes')['diarias'];
ok(count($d) === 4 && count(array_filter($d, fn($x) => $x['bau'])) === 1, 'missões diárias: 3 do dia + baú');
ok(count($d) === count(chamar($jar, 'extras', 'missoes')['diarias']), 'diárias não são sorteadas de novo no mesmo dia');
// Força uma diária conhecida para testar o progresso.
db()->prepare("UPDATE diarias SET objetivo = 'jogar', meta = 1 WHERE usuario_id = ? AND idx = 1")->execute([$uid]);
db()->prepare("UPDATE diarias SET objetivo = 'rodadas', meta = 3 WHERE usuario_id = ? AND idx = 2")->execute([$uid]);
ok(!chamar($jar, 'extras', 'resgatar_diaria', ['idx' => 1])['ok'], 'diária incompleta não paga');

// ----- Partida com arena, sinergia e estrelas -----
$cat = catalogo();
$col = colecao($uid);
// Deck com 4 cartas do mesmo anime (sinergia) + a carta evoluída.
$anime = $cat[$alvo]['titulo'];
$mesmo = array_values(array_filter(array_keys($cat), fn($id) => $cat[$id]['titulo'] === $anime && $id !== $alvo && !$cat[$id]['mestra']));
foreach (array_slice($mesmo, 0, 3) as $id) {
    dar_carta($uid, $id);
}
$novo = array_merge([$alvo], array_slice($mesmo, 0, 3));
foreach ($deck as $id) {
    if (count($novo) < 12 && !in_array($id, $novo, true) && $cat[$id]['titulo'] !== $anime) {
        $novo[] = $id;
    }
}
$r = chamar($jar, 'colecao', 'salvar_deck', ['cartas' => $novo]);
ok($r['ok'], 'salva deck com 4 cartas de ' . $anime);
$r = chamar($jar, 'partida', 'nova_ia', ['nivel' => 'normal']);
$p = $r['partida'];
$g = $p['jogo'];
ok(!empty($g['arena']['nome']) && $g['arena_muda_em'] >= 1 && $g['arena_muda_em'] <= 10, 'partida mostra a arena: ' . ($g['arena']['icone'] ?? '') . ' ' . ($g['arena']['nome'] ?? ''));
ok(($g['sinergia'][$anime] ?? 0) === 9, "sinergia de $anime com 4 cartas: +9%");
$est = json_decode((string)db()->query('SELECT estado FROM partidas WHERE id = ' . (int)$p['id'])->fetchColumn(), true);
ok(($est['estrelas']['1'][$alvo] ?? 0) === 3, 'a carta evoluída entra na partida com 3 estrelas');
$viuArena = false;
for ($i = 0; $i < 400 && !$p['jogo']['fim']; $i++) {
    if ($p['jogo']['minha_vez']) {
        $vals = $p['jogo']['carta']['valores'];
        arsort($vals);
        $r = chamar($jar, 'partida', 'jogar', ['id' => $p['id'], 'atributo' => $p['jogo']['arena']['atributo']]);
        if (!$r['ok']) {
            ok(false, 'jogada recusada: ' . $r['erro']);
            break;
        }
        $p = $r['partida'];
        $viuArena = $viuArena || isset($p['jogo']['ultima']['extras_meu']['arena']);
    } else {
        $p = chamar($jar, 'partida', 'estado', null, ['id' => $p['id']])['partida'];
    }
}
ok((bool)$p['jogo']['fim'], 'partida termina');
ok($viuArena, 'escolher o atributo da arena dá o bônus na rodada');
$d = chamar($jar, 'extras', 'missoes')['diarias'];
$porIdx = array_column($d, null, 'idx');
ok($porIdx[1]['progresso'] === 1, 'diária "jogar" avança com a partida');
$r = chamar($jar, 'extras', 'resgatar_diaria', ['idx' => 1]);
ok($r['ok'] && $r['moedas'] > 0, 'resgata a diária');
ok(!chamar($jar, 'extras', 'resgatar_diaria', ['idx' => 1])['ok'], 'diária só paga uma vez');
$porIdx = array_column($r['diarias'], null, 'idx');
ok($porIdx[0]['progresso'] === 1 && !chamar($jar, 'extras', 'resgatar_diaria', ['idx' => 0])['ok'], 'baú conta 1 de 3 e ainda não abre');
ok(chamar($jar, 'extras', 'novidades')['ok'], 'novidades do início funcionam com as diárias');

echo $falhas ? "\n$falhas teste(s) falharam.\n" : "\nTodos os testes passaram.\n";
exit($falhas ? 1 : 0);
