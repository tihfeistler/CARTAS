<?php
// Tutorial: partida guiada com cartas fixas, par ou ímpar a favor, golpe com energia cheia, Capitã e prêmio na 1ª vez.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/tutorial_test.php http://127.0.0.1:8099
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
$melhor = function (array $carta): string {
    $b = null;
    foreach (atributos() as $a) {
        if ($b === null || $carta['valores'][$a['id']] > $carta['valores'][$b]) {
            $b = $a['id'];
        }
    }
    return $b;
};

$s = substr((string)(int)(microtime(true) * 10), -7);
$jar = tempnam(sys_get_temp_dir(), 'jar');
$uid = chamar($jar, 'conta', 'cadastro', ['nome' => "Tu$s", 'email' => "tu$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];
ok(chamar($jar, 'conta', 'eu')['tutorial_feito'] === false, 'conta nova ainda não fez o tutorial');

[$eu, $ele] = tut_decks();
$cat = catalogo();
ok(count($eu) === 5 && count($ele) === 5 && $cat[$eu[2]]['mestra'] && ($cat[$eu[1]]['habilidade']['efeito'] ?? '') === 'bonus', 'cartas do tutorial: a 3ª é Capitã e a 2ª tem golpe de bônus');
ok(!str_ends_with($cat[$ele[2]]['codigo'], 'A'), 'a Mestre (rodada 3) enfrenta uma carta fora do grupo A');
ok(max(array_map(fn($id) => array_sum($cat[$id]['valores']), $ele)) > array_sum($cat[$eu[3]]['valores']), 'o Treinador tem uma carta forte para a rodada da derrota');

$premios = [];
for ($vez = 1; $vez <= 2; $vez++) {
    $m0 = usuario($uid)['moedas'];
    $r = chamar($jar, 'partida', 'nova_tutorial', []);
    $p = $r['partida'];
    $id = $p['id'];
    if ($vez === 1) {
        ok($r['ok'] && $p['tutorial'] && str_contains($p['oponente']['nome'], 'Treinador') && $p['jogo']['energia'] === 5 && $p['jogo']['max_rodadas'] === 8, 'tutorial começa: Treinador, energia cheia, 8 rodadas');
    }
    $esc = ['par', 'impar'][random_int(0, 1)];
    $p = chamar($jar, 'partida', 'parimpar', ['id' => $id, 'escolha' => $esc, 'numero' => random_int(0, 5)])['partida'];
    ok($p['jogo']['parimpar']['comeco'] === 'eu' && $p['jogo']['minha_vez'], "par ou ímpar ($esc) sempre dá para o jogador");
    $rod = 0;
    $res = [];
    for ($i = 0; !$p['jogo']['fim'] && $i < 30; $i++) {
        if (!$p['jogo']['minha_vez']) { // vez do Treinador: ele joga sozinho (pausa_ia 0)
            usleep(300000);
            $p = chamar($jar, 'partida', 'estado', null, ['id' => $id])['partida'];
            $res[$p['jogo']['rodada'] - 1] = $p['jogo']['ultima']['resultado'] ?? '?';
            continue;
        }
        $rod = $p['jogo']['rodada'];
        $c = $p['jogo']['carta'];
        if ($rod === 1 && $vez === 1) {
            ok($c['id'] === $eu[0], 'rodada 1: a carta do atributo alto');
        }
        $golpe = $rod === 2;
        if ($golpe && $vez === 1) {
            ok($c['id'] === $eu[1] && $p['jogo']['habilidade']['pode'], 'rodada 2: golpe disponível');
        }
        if ($rod === 3 && $vez === 1) {
            ok($c['mestra'], 'rodada 3: a Capitã');
        }
        $p = chamar($jar, 'partida', 'jogar', ['id' => $id, 'atributo' => $melhor($c), 'habilidade' => $golpe])['partida'];
        $res[$rod] = $p['jogo']['ultima']['resultado'] ?? '?';
    }
    $rod = $p['jogo']['rodada'];
    if ($vez === 1) {
        ok(($res[4] ?? '') === 'derrota' && ($res[5] ?? '') === 'vitoria', 'rodada 4: derrota de propósito; rodada 5: o Treinador escolhe e perde');
    }
    ok($p['jogo']['fim'] && $p['jogo']['fim']['resultado'] === 'vitoria' && $p['jogo']['fim']['motivo'] === 'cartas', "vitória com todas as cartas (" . json_encode($res) . ")");
    $premios[$vez] = $p['jogo']['fim']['premio'];
}
ok($premios[1]['tutorial'] === 200 && $premios[1]['moedas'] >= 200, '1ª vez: +200 de prêmio do tutorial');
ok($premios[2]['tutorial'] === 0, 'repetir o tutorial não paga de novo');
ok(chamar($jar, 'conta', 'eu')['tutorial_feito'] === true, 'tutorial marcado como feito');
$st = pf_stats($uid);
ok($st['golpes'] === 2, 'golpe usado nas duas partidas');
$h = chamar($jar, 'conta', 'perfil')['perfil']['historico'];
ok($h[0]['modo'] === '🎓 Tutorial', 'histórico mostra "Tutorial"');

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
