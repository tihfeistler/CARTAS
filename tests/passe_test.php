<?php
// Passe da temporada: pontos por partida, níveis, compra do premium e resgate (um prêmio ou tudo).
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/passe_test.php http://127.0.0.1:8099
// Precisa rodar no computador do banco (força o fim das partidas e muda pontos direto no banco).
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
    $r = json_decode((string)curl_exec($ch), true) ?? ['ok' => false, 'erro' => 'sem JSON'];
    unset($ch);
    return $r;
}
function terminar(int $id, int $vencedor): array
{
    return transacao(function () use ($id, $vencedor) {
        $p = partida_carregar($id, true);
        $p['estado']['fim'] = ['vencedor' => $vencedor, 'motivo' => 'cartas'];
        partida_premiar($p);
        $p['status'] = 'fim';
        partida_salvar($p);
        return $p['estado']['premios']['1'] ?? [];
    });
}
function moedas(int $uid): int
{
    return (int)db()->query("SELECT moedas FROM usuarios WHERE id = $uid")->fetchColumn();
}

$s = substr((string)(int)(microtime(true) * 10), -7);
$jar = tempnam(sys_get_temp_dir(), 'jar');
$uid = (int)chamar($jar, 'conta', 'cadastro', ['nome' => "Ps$s", 'email' => "ps$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];
$c = ps_cfg();
$tid = rq_temporada()['id'];

$t = chamar($jar, 'passe', 'tela', null)['passe'];
ok($t['nivel'] === 0 && !$t['premium'] && $t['prontos'] === 0 && count($t['niveis']) === $c['niveis'], 'passe novo: nível 0, sem premium, 30 níveis');
ok($t['niveis'][$c['niveis'] - 1]['p']['tipo'] === 'item' && $t['niveis'][4]['g']['tipo'] === 'carta', 'nível 30 premium dá item exclusivo; nível 5 grátis dá carta');

// Partida contra o computador vale pontos do passe; desistir não vale
$r = chamar($jar, 'partida', 'nova_ia', ['nivel' => 'facil']);
$pr = terminar((int)$r['partida']['id'], 1);
ok(($pr['passe']['pontos'] ?? 0) === $c['ganho']['vitorias'], 'vitória contra o computador: +' . ($pr['passe']['pontos'] ?? 0) . ' no passe');
$r = chamar($jar, 'partida', 'nova_ia', ['nivel' => 'facil']);
$pr = terminar((int)$r['partida']['id'], 2);
ok(($pr['passe']['pontos'] ?? 0) === $c['ganho']['derrotas'], 'derrota também vale: +' . ($pr['passe']['pontos'] ?? 0));
$antes = ps_linha($uid)['pontos'];
$r = chamar($jar, 'partida', 'nova_ia', ['nivel' => 'facil']);
chamar($jar, 'partida', 'desistir', ['id' => $r['partida']['id']]);
ok(ps_linha($uid)['pontos'] === $antes, 'desistir não dá pontos no passe');

// Sobe de nível
$g = ['pontos' => 0, 'subiu' => false];
while (ps_linha($uid)['pontos'] < $c['pontos_nivel']) {
    $g = ps_ganhar($uid, 'vitorias');
}
ok($g['subiu'] && $g['nivel'] === 1, 'chegou a 100 pontos: nível 1');
$t = chamar($jar, 'passe', 'tela', null)['passe'];
ok($t['nivel'] === 1 && $t['prontos'] === 1 && $t['niveis'][0]['g']['pronto'] && !$t['niveis'][0]['p']['pronto'], 'nível 1: só o prêmio grátis está pronto');

// Resgates
$m0 = moedas($uid);
$r = chamar($jar, 'passe', 'resgatar', ['nivel' => 1, 'trilha' => 'g']);
ok($r['ok'] && moedas($uid) === $m0 + $r['ganhos']['moedas'] && $r['ganhos']['moedas'] > 0, "resgata o nível 1 grátis: +{$r['ganhos']['moedas']} moedas");
ok(!chamar($jar, 'passe', 'resgatar', ['nivel' => 1, 'trilha' => 'g'])['ok'], 'não resgata duas vezes');
ok(!chamar($jar, 'passe', 'resgatar', ['nivel' => 1, 'trilha' => 'p'])['ok'], 'prêmio premium sem o premium: recusado');
ok(!chamar($jar, 'passe', 'resgatar', ['nivel' => 5, 'trilha' => 'g'])['ok'], 'nível ainda não alcançado: recusado');

// Compra do premium
db()->prepare('UPDATE usuarios SET moedas = ? WHERE id = ?')->execute([$c['preco'] - 1, $uid]);
ok(!chamar($jar, 'passe', 'comprar', [])['ok'], 'sem moedas suficientes não compra');
db()->prepare('UPDATE usuarios SET moedas = ? WHERE id = ?')->execute([$c['preco'] + 500, $uid]);
$r = chamar($jar, 'passe', 'comprar', []);
ok($r['ok'] && $r['passe']['premium'] && moedas($uid) === 500, 'compra o premium por ' . $c['preco'] . ' moedas');
ok(!chamar($jar, 'passe', 'comprar', [])['ok'], 'não compra duas vezes');
ok($r['passe']['prontos'] === 1 && $r['passe']['niveis'][0]['p']['pronto'], 'com o premium, o nível 1 premium fica pronto');

// Passe completo e "resgatar tudo"
db()->prepare('UPDATE passe SET pontos = ? WHERE usuario_id = ? AND temporada_id = ?')->execute([$c['niveis'] * $c['pontos_nivel'] + 50, $uid, $tid]);
$t = chamar($jar, 'passe', 'tela', null)['passe'];
ok($t['nivel'] === $c['niveis'] && $t['prontos'] === 2 * $c['niveis'] - 1, "passe completo: {$t['prontos']} prêmios prontos");
$esperado = ['moedas' => 0, 'cartas' => 0, 'itens' => 0];
foreach ($t['niveis'] as $l) {
    foreach (['g', 'p'] as $tr) {
        if ($l[$tr]['pronto']) {
            $esperado[$l[$tr]['tipo'] === 'moedas' ? 'moedas' : ($l[$tr]['tipo'] === 'carta' ? 'cartas' : 'itens')] += $l[$tr]['tipo'] === 'moedas' ? $l[$tr]['moedas'] : 1;
        }
    }
}
$m0 = moedas($uid);
$r = chamar($jar, 'passe', 'resgatar', []);
$gs = $r['ganhos'];
ok($r['ok'] && $gs['total'] === $t['prontos'] && $gs['moedas'] === $esperado['moedas'] && moedas($uid) === $m0 + $esperado['moedas'],
    "resgatar tudo: {$gs['total']} prêmios, {$gs['moedas']} moedas");
ok(count($gs['cartas']) === $esperado['cartas'] && count($gs['itens']) === $esperado['itens'], count($gs['cartas']) . ' cartas e ' . count($gs['itens']) . ' itens exclusivos');
$rar = array_map(fn($id) => catalogo()[$id]['raridade'], $gs['cartas']);
ok(in_array('lendaria', $rar, true) && !array_filter($gs['cartas'], fn($id) => catalogo()[$id]['mestra']), 'inclui Lendária e nenhuma Capitã');
$st = db()->prepare('SELECT COUNT(*) FROM visuais WHERE usuario_id = ? AND item LIKE ?');
$st->execute([$uid, 'passe-%']);
ok((int)$st->fetchColumn() === 3, 'os 3 itens exclusivos da temporada estão no Visual');
ok(chamar($jar, 'passe', 'tela', null)['passe']['prontos'] === 0, 'nada mais para resgatar');
ok(ps_ganhar($uid, 'vitorias')['pontos'] === 0, 'passe completo não acumula mais pontos');
ok(ps_colecao(1)[0][1] !== ps_colecao(2)[0][1] && ps_colecao(1) === ps_colecao(1 + count($c['colecoes'])), 'cada temporada tem itens próprios (em rodízio)');
$nv = chamar($jar, 'extras', 'novidades', null);
ok(($nv['passe']['nivel'] ?? -1) === $c['niveis'] && $nv['passe']['premium'] === true, 'o Início mostra o passe');

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
