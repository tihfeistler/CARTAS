<?php
// Carta desativada no painel: partida em andamento termina, decks trocam a carta, Mercado cancelado e aviso.
// ATENÇÃO: desativa uma carta de verdade por alguns segundos (decks de outros jogadores que a usam são trocados e eles recebem aviso). Rode só num banco de teste.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/colecao_test.php http://127.0.0.1:8099
// Precisa rodar no computador do banco (dá cartas direto no banco). Para ir rápido: 'pausa_ia' => 0 no config.local.php.
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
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
$adm = tempnam(sys_get_temp_dir(), 'jar');
$ja = tempnam(sys_get_temp_dir(), 'jar');
chamar($adm, 'conta', 'cadastro', ['nome' => "Cradm$s", 'email' => "cradm$s@teste.com", 'senha' => 'segredo1']);
$r = chamar($ja, 'conta', 'cadastro', ['nome' => "Cra$s", 'email' => "cra$s@teste.com", 'senha' => 'segredo1']);
$uid = (int)$r['usuario']['id'];
exec('php ' . escapeshellarg(__DIR__ . '/../instalar.php') . ' ' . escapeshellarg("admin=Cradm$s"));
// mais cartas na coleção para haver substituta
foreach (array_slice(array_keys(array_filter(catalogo(), fn($c) => !$c['mestra'] && $c['raridade'] === 'rara')), 0, 5) as $extra) {
    dar_carta($uid, $extra);
}
$deckAntes = chamar($ja, 'colecao', 'decks', null);
$slot = db()->query("SELECT slot, cartas FROM decks_salvos WHERE usuario_id = $uid ORDER BY slot LIMIT 1")->fetch();
if (!$slot) {
    chamar($ja, 'colecao', 'deck_automatico', []);
    $slot = db()->query("SELECT slot, cartas FROM decks_salvos WHERE usuario_id = $uid ORDER BY slot LIMIT 1")->fetch();
}
$deck = json_decode($slot['cartas'], true);
ok(count($deck) === 12, 'jogador tem deck de 12');
$x = array_values(array_filter($deck, fn($id) => !catalogo()[$id]['mestra']))[0];
dar_carta($uid, $x);
db()->prepare("INSERT INTO mercado (vendedor_id, carta_id, preco) VALUES (?, ?, 50)")->execute([$uid, $x]);
$anuncio = (int)db()->lastInsertId();

$u = chamar($adm, 'admin', 'uso_carta', null, ['id' => $x]);
ok($u['ok'] && $u['decks'] >= 1 && $u['donos'] >= 1 && $u['anuncios'] >= 1, 'painel mostra quem usa a carta');

// partida em andamento com a carta
$r = chamar($ja, 'partida', 'nova_ia', ['nivel' => 'facil']);
$pid = (int)$r['partida']['id'];
chamar($ja, 'partida', 'parimpar', ['id' => $pid, 'escolha' => 'par', 'numero' => 2]);
$r = chamar($adm, 'admin', 'ativar_carta', ['id' => $x, 'ativa' => false]);
ok($r['ok'] && $r['retirada']['decks'] + $r['retirada']['sem_troca'] >= 1 && $r['retirada']['anuncios'] === 1 && $r['retirada']['avisados'] >= 1, 'desativar devolve o resumo: ' . json_encode($r['retirada'] ?? $r));
$p = chamar($ja, 'partida', 'estado', null, ['id' => $pid])['partida'] ?? null;
$erro = '';
for ($i = 0; $p && $i < 400 && !$p['jogo']['fim']; $i++) {
    if ($p['jogo']['minha_vez']) {
        $vals = $p['jogo']['carta']['valores'];
        arsort($vals);
        $r = chamar($ja, 'partida', 'jogar', ['id' => $pid, 'atributo' => array_key_first($vals)]);
        if (!$r['ok']) {
            $erro = $r['erro'];
            break;
        }
        $p = $r['partida'];
    } else {
        usleep(100000);
        $p = chamar($ja, 'partida', 'estado', null, ['id' => $pid])['partida'] ?? null;
    }
}
ok($p && $p['jogo']['fim'] && $erro === '', 'partida que já tinha a carta vai até o fim: ' . $erro);
$novo = json_decode(db()->query("SELECT cartas FROM decks_salvos WHERE usuario_id = $uid AND slot = {$slot['slot']}")->fetchColumn(), true);
ok(!in_array($x, $novo, true) && count($novo) === 12, 'deck trocou a carta e continua com 12');
ok(db()->query("SELECT status FROM mercado WHERE id = $anuncio")->fetchColumn() === 'cancelado', 'anúncio cancelado');
ok((int)db()->query("SELECT COUNT(*) FROM presentes WHERE usuario_id = $uid AND mensagem LIKE '%saiu do jogo%'")->fetchColumn() === 1, 'jogador recebeu um aviso');
$r = chamar($ja, 'partida', 'nova_ia', ['nivel' => 'facil']);
ok($r['ok'], 'joga de novo com o deck consertado: ' . ($r['erro'] ?? ''));
if ($r['ok']) {
    chamar($ja, 'partida', 'desistir', [], ['id' => $r['partida']['id']]);
}
chamar($adm, 'admin', 'ativar_carta', ['id' => $x, 'ativa' => true]); // devolve a carta ao jogo
echo $falhas ? "$falhas falha(s).\n" : "Tudo certo.\n";
exit($falhas ? 1 : 0);
