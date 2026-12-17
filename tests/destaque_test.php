<?php
// Anime da semana: sorteio, pacote temático, mais chance nos pacotes, troca pelo admin e bônus de moedas.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/destaque_test.php http://127.0.0.1:8099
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

$s = substr((string)(int)(microtime(true) * 10), -7);
$jar = [];
$uid = [];
foreach (['a', 'b'] as $k) {
    $jar[$k] = tempnam(sys_get_temp_dir(), 'jar');
    $uid[$k] = chamar($jar[$k], 'conta', 'cadastro', ['nome' => "Dq$k$s", 'email' => "dq$k$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];
}
exec('php ' . escapeshellarg(__DIR__ . '/../instalar.php') . ' ' . escapeshellarg("admin=Dqa$s"));

$sem = dq_semana(new DateTimeImmutable('2026-12-10 15:00', dq_fuso()));
ok($sem['chave'] === '2026-W50' && $sem['inicio']->format('Y-m-d') === '2026-12-07' && $sem['fim']->format('Y-m-d') === '2026-12-14', 'semana vai de segunda a segunda');
$d1 = dq_atual();
ok($d1['anime'] !== '' && dq_atual()['anime'] === $d1['anime'] && $d1['segundos_restantes'] > 0, 'anime da semana: ' . $d1['anime'] . ' (fica o mesmo)');

$l = chamar($jar['b'], 'loja', 'pacotes');
$normais = array_values(array_filter($l['pacotes'] ?? [], fn($p) => empty($p['evento']))); // pacotes de evento temático vêm antes
ok($l['ok'] && $normais[0]['id'] === 'destaque' && str_contains($normais[0]['nome'], $l['destaque']['anime']), 'pacote temático primeiro na Loja (depois dos de evento): ' . ($normais[0]['nome'] ?? '?'));

// o admin troca para o anime com mais cartas
$animes = dq_animes();
uasort($animes, fn($x, $y) => $y['cartas'] <=> $x['cartas']);
$alvo = array_key_first($animes);
ok(!chamar($jar['b'], 'loja', 'definir_destaque', ['anime' => $alvo])['ok'], 'só o admin troca o anime da semana');
$r = chamar($jar['a'], 'loja', 'definir_destaque', ['anime' => $alvo]);
ok($r['ok'] && $r['destaque']['anime'] === $alvo && dq_atual()['anime'] === $alvo, "admin troca para $alvo");

// pacote temático: a maior parte das cartas vem do anime
db()->prepare('UPDATE usuarios SET moedas = 100000 WHERE id = ?')->execute([$uid['b']]);
$doAnime = 0;
$total = 0;
for ($i = 0; $i < 12; $i++) {
    $r = chamar($jar['b'], 'loja', 'abrir', ['pacote' => 'destaque']);
    foreach ($r['cartas'] ?? [] as $id) {
        $total++;
        $doAnime += catalogo()[$id]['titulo'] === $alvo ? 1 : 0;
    }
}
ok($total === 60 && $doAnime >= 30, "pacote temático: $doAnime de $total cartas de $alvo");
$m = (int)db()->query('SELECT moedas FROM usuarios WHERE id = ' . $uid['b'])->fetchColumn();
ok($m === 100000 - 12 * 400, 'pacote temático custa 400');
// pacotes normais: chance um pouco maior (20% de troca) — confere a função direto
$n = 0;
$pac = ['qtd_cartas' => 5, 'chances' => ['comum' => 100], 'garantia' => null];
for ($i = 0; $i < 200; $i++) {
    foreach (dq_sortear_pacote($pac) as $id) {
        $n += catalogo()[$id]['titulo'] === $alvo ? 1 : 0;
    }
}
ok($n > 1000 * 0.1 && $n < 1000 * 0.4, "pacote normal: $n de 1000 comuns do anime (uns 20% + o sorteio normal)");

// bônus de moedas: vencer com 3+ cartas do anime no deck
$cartasAlvo = array_values(array_map(fn($c) => $c['id'], array_filter(catalogo(), fn($c) => $c['titulo'] === $alvo && !$c['mestra'])));
$outras = array_values(array_map(fn($c) => $c['id'], array_filter(catalogo(), fn($c) => $c['titulo'] !== $alvo && !$c['mestra'])));
$vencer = function (array $deck) use ($uid, $outras) {
    $id = partida_criar('ia', $uid['b'], null, $deck, array_slice($outras, 20, 12), 'facil');
    return transacao(function () use ($id, $uid) {
        $p = partida_carregar($id, true);
        $p['estado']['fim'] = ['vencedor' => 1, 'motivo' => 'cartas'];
        partida_premiar($p);
        partida_salvar($p);
        return $p['estado']['premios']['1'];
    });
};
$pr = $vencer(array_merge(array_slice($cartasAlvo, 0, 3), array_slice($outras, 0, 9)));
ok(($pr['destaque'] ?? 0) === 10 && $pr['moedas'] === (int)round(20 * (1 + (evento_bonus('moedas') + 10) / 100)), 'vitória com 3 cartas do anime: +10% (' . $pr['moedas'] . ' moedas)');
$pr = $vencer(array_merge(array_slice($cartasAlvo, 0, 2), array_slice($outras, 0, 10)));
ok(!isset($pr['destaque']), 'com 2 cartas do anime, sem bônus');

$nov = chamar($jar['b'], 'extras', 'novidades');
ok(($nov['destaque']['anime'] ?? '') === $alvo, 'o início mostra o anime da semana');
$h = chamar($jar['b'], 'partida', 'historia');
ok(($h['destaque'] ?? '') === $alvo, 'o modo história marca o anime da semana');

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
