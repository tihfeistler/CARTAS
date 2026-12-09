<?php
// Estatísticas de balanceamento do painel do administrador.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/estatisticas_test.php http://127.0.0.1:8099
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
require_once __DIR__ . '/../lib/estatisticas.php';
$s = substr((string)(int)(microtime(true) * 10), -7);
$jar = tempnam(sys_get_temp_dir(), 'jar');
$uid = chamar($jar, 'conta', 'cadastro', ['nome' => "Es$s", 'email' => "es$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];

// joga uma Batalha inteira, usando golpe quando der
$r = chamar($jar, 'partida', 'nova_ia', ['nivel' => 'facil']);
$pid = (int)$r['partida']['id'];
$p = chamar($jar, 'partida', 'parimpar', ['id' => $pid, 'escolha' => 'par', 'numero' => 1])['partida'];
for ($i = 0; $i < 400 && !$p['jogo']['fim']; $i++) {
    if ($p['jogo']['minha_vez']) {
        $vals = $p['jogo']['carta']['valores'];
        arsort($vals);
        $r = chamar($jar, 'partida', 'jogar', ['id' => $pid, 'atributo' => array_key_first($vals), 'habilidade' => $i % 3 === 0]);
        if (!$r['ok']) {
            $r = chamar($jar, 'partida', 'jogar', ['id' => $pid, 'atributo' => array_key_first($vals)]);
        }
        $p = $r['partida'];
    } else {
        $p = chamar($jar, 'partida', 'estado', null, ['id' => $pid])['partida'];
    }
}
ok((bool)$p['jogo']['fim'], 'partida termina');
$sp = db()->query("SELECT * FROM stat_partidas WHERE partida_id = $pid")->fetch();
$n = (int)db()->query("SELECT COUNT(*) FROM stat_rodadas WHERE partida_id = $pid")->fetchColumn();
ok($sp && $sp['modo'] === 'batalha' && $sp['nivel'] === 'facil' && (int)$sp['humano2'] === 0 && count(json_decode($sp['deck1'], true)) === 12,
    'partida gravada: Batalha fácil, deck de 12, computador marcado');
ok($n > 0 && $n === (int)$sp['rodadas'], "rodadas gravadas: $n");
$g = (int)db()->query("SELECT COUNT(*) FROM stat_rodadas WHERE partida_id = $pid AND golpes IS NOT NULL")->fetchColumn();
ok($g > 0, "golpes gravados nas rodadas: $g");
// gravar de novo não duplica
$pp = partida_carregar($pid);
stat_registrar($pp);
ok((int)db()->query("SELECT COUNT(*) FROM stat_rodadas WHERE partida_id = $pid")->fetchColumn() === $n, 'não grava a mesma partida duas vezes');

// relatório só para admin
ok(!chamar($jar, 'admin', 'estatisticas', null, ['modo' => 'batalha'])['ok'], 'jogador comum não vê as estatísticas');
db()->prepare('UPDATE usuarios SET admin = 1 WHERE id = ?')->execute([$uid]);
$j = chamar($jar, 'admin', 'estatisticas', null, ['modo' => 'batalha', 'dias' => 1]);
ok($j['ok'] && $j['totais']['partidas'] >= 1 && $j['totais']['rodadas'] >= $n, 'relatório da Batalha no último dia');
$ids = json_decode($sp['deck1'], true);
$c = array_values(array_filter($j['cartas'], fn($x) => in_array($x['id'], $ids, true)));
ok(count($c) === 12 && $c[0]['partidas'] >= 1 && $c[0]['vit_partida'] !== null, 'cartas do deck aparecem com presença e vitória');
ok($j['atributos'] && $j['raridades'] && $j['animes'] && $j['decks'] && $j['golpes'] && $j['efeitos'], 'atributos, raridades, animes, decks e golpes preenchidos');
$sem = chamar($jar, 'admin', 'estatisticas', null, ['modo' => 'batalha', 'dias' => 1, 'todos' => 1]);
ok($sem['totais']['rodadas'] === $j['totais']['rodadas'] && array_sum(array_column($sem['cartas'], 'jogadas')) > array_sum(array_column($j['cartas'], 'jogadas')),
    'com "contar o computador" entram as cartas do outro lado');
ok(chamar($jar, 'admin', 'estatisticas', null, ['modo' => 'ranqueado', 'dias' => 1])['ok'], 'filtro por modo funciona');
$r = stat_relatorio('treino', 1);
ok(!in_array($pid, [], true) && $r['totais']['partidas'] >= 0, 'filtro de treino não quebra');
// cruzamento: detalhe de uma carta e de um anime
$cid = $c[0]['id'];
$d = chamar($jar, 'admin', 'estatisticas_detalhe', null, ['tipo' => 'carta', 'id' => $cid, 'modo' => 'batalha', 'dias' => 1]);
$jog = (int)db()->query("SELECT COUNT(*) FROM stat_rodadas WHERE partida_id = $pid AND carta1 = " . db()->quote($cid))->fetchColumn();
ok($d['ok'] && $d['rodadas'] >= $jog && $d['partidas'] >= 1, "detalhe da carta: $d[rodadas] rodadas, $d[partidas] partidas");
$somaAtr = array_sum(array_column($d['ataque'], 'n')) + array_sum(array_column($d['defesa'], 'n'));
ok($somaAtr === $d['rodadas'] && array_sum(array_column($d['golpe'], 'n')) === $d['rodadas'] && array_sum(array_column($d['rival_raridade'], 'n')) === $d['rodadas'],
    'atributos (ela escolhe + rival escolhe), golpe e raridade do rival somam as rodadas');
ok(count($d['junto_cartas']) > 0 && !in_array($cid, array_column($d['junto_cartas'], 'carta'), true), 'parceiras de deck sem a própria carta');
$an = catalogo()[$cid]['titulo'];
$da = chamar($jar, 'admin', 'estatisticas_detalhe', null, ['tipo' => 'anime', 'id' => $an, 'modo' => 'batalha', 'dias' => 1]);
ok($da['ok'] && $da['rodadas'] >= $d['rodadas'] && in_array($cid, array_column($da['cartas'], 'carta'), true), "detalhe do anime $an inclui a carta");
ok(!chamar($jar, 'admin', 'estatisticas_detalhe', null, ['tipo' => 'carta', 'id' => 'nao-existe'])['ok'], 'carta inexistente dá erro');
db()->prepare('UPDATE usuarios SET admin = 0 WHERE id = ?')->execute([$uid]);

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
