<?php
// Painel: aba Temporada e Passe (nome/fim da atual, tema do Passe, prêmios por divisão e próxima temporada preparada).
// Mexe na temporada atual do banco e no fim devolve nome, fim, tema e prêmios como estavam (a próxima preparada é apagada).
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
require_once __DIR__ . '/../lib/ranqueado.php';
require_once __DIR__ . '/../lib/ranqueado.php';
require_once __DIR__ . '/../lib/passe.php';

$s = substr((string)(int)(microtime(true) * 10), -7);
$adm = tempnam(sys_get_temp_dir(), 'jar');
$jog = tempnam(sys_get_temp_dir(), 'jar');
chamar($adm, 'conta', 'cadastro', ['nome' => "Ta$s", 'email' => "ta$s@teste.com", 'senha' => 'segredo1']);
$rj = chamar($jog, 'conta', 'cadastro', ['nome' => "Tj$s", 'email' => "tj$s@teste.com", 'senha' => 'segredo1']);
exec('php ' . escapeshellarg(__DIR__ . '/../instalar.php') . ' ' . escapeshellarg("admin=Ta$s"));

ok(!chamar($jog, 'admin', 'temporadas', null)['ok'], 'jogador comum não abre a aba');
$t = chamar($adm, 'admin', 'temporadas', null);
ok($t['ok'] && $t['atual']['id'] > 0 && count($t['divisoes']) >= 5 && count($t['itens']) > 10, 'aba abre com a temporada atual, divisões e itens');
$orig = db()->query('SELECT nome, fim, tema, premios FROM temporadas WHERE id = ' . (int)$t['atual']['id'])->fetch();
$tid = (int)$t['atual']['id'];
$fim = date('Y-m-d\TH:i', time() + 10 * 86400);
$itensRef = array_column($t['itens'], 'ref');
$verso = array_values(array_filter($itensRef, fn($r) => str_starts_with($r, 'verso:')))[0];
$arena = array_values(array_filter($itensRef, fn($r) => str_starts_with($r, 'arena:')))[0];
$anime = db()->query('SELECT titulo FROM cartas WHERE ativa = 1 AND exclusiva = 0 GROUP BY titulo ORDER BY COUNT(*) DESC LIMIT 1')->fetchColumn();

ok(!chamar($adm, 'admin', 'salvar_temporada', ['alvo' => 'atual', 'nome' => 'X', 'fim' => date('Y-m-d\TH:i', time() + 60)])['ok'], 'fim daqui a 1 minuto é recusado');
ok(!chamar($adm, 'admin', 'salvar_temporada', ['alvo' => 'atual', 'nome' => 'Teste', 'fim' => $fim, 'tema' => ['nome' => 'T', 'animes' => ['Não existe']]])['ok'], 'anime inexistente no tema é recusado');
$premios = [];
foreach ($t['divisoes'] as $d) {
    $premios[$d['id']] = ['moedas' => 7, 'itens' => []];
}
$premios['bronze'] = ['moedas' => 123, 'itens' => [$verso]];
$r = chamar($adm, 'admin', 'salvar_temporada', ['alvo' => 'atual', 'nome' => "Temporada Teste $s", 'fim' => $fim,
    'tema' => ['nome' => 'Tema Teste', 'icone' => '🧪', 'cor1' => '#112233', 'cor2' => '#445566', 'animes' => [$anime], 'itens' => [$arena, '', $verso, '']],
    'premios' => $premios]);
ok($r['ok'] ?? false, 'salva a temporada atual: ' . ($r['erro'] ?? ''));
$t2 = chamar($adm, 'admin', 'temporadas', null)['atual'];
ok($t2['nome'] === "Temporada Teste $s" && abs(strtotime($t2['fim']) - strtotime(str_replace('T', ' ', $fim))) < 61, 'nome e fim mudaram');
ok($t2['tema']['nome'] === 'Tema Teste' && $t2['tema']['animes'] === [$anime] && $t2['tema']['itens'][0] === $arena && !$t2['tema_auto'], 'tema do painel guardado');
ok($t2['premios']['bronze']['moedas'] === 123 && $t2['premios']['bronze']['itens'] === [$verso] && !$t2['premios_auto'], 'prêmios do painel guardados');
$tela = chamar($jog, 'passe', 'tela', null);
$tema = $tela['tema'] ?? ($tela['passe']['tema'] ?? []);
ok(($tema['nome'] ?? '') === 'Tema Teste', 'jogador vê o tema novo no Passe: ' . ($tema['nome'] ?? '?'));
[$tpA, $idA] = explode(':', $arena);
ok(ps_premio('g', 50, $tid)['tipo'] === 'item' && ps_premio('g', 50, $tid)['item'] === $idA, 'nível 50 grátis entrega o item 1 do tema');
ok(ps_premio('p', 30, $tid)['tipo'] === 'moedas', 'item vazio vira moedas');
$rk = chamar($jog, 'conta', 'ranking', null);
$div = array_values(array_filter($rk['divisoes'] ?? [], fn($d) => $d['id'] === 'bronze'))[0] ?? [];
ok(($div['premio']['moedas'] ?? 0) === 123, 'tela do Ranking mostra o prêmio do painel');

// próxima temporada preparada
ok(!chamar($adm, 'admin', 'salvar_temporada', ['alvo' => 'proxima', 'nome' => 'Próxima', 'dias' => 0])['ok'], 'duração 0 é recusada');
$r = chamar($adm, 'admin', 'salvar_temporada', ['alvo' => 'proxima', 'nome' => "Próxima $s", 'dias' => 14, 'tema' => ['auto' => true], 'premios' => ['auto' => true]]);
ok(($r['ok'] ?? false) && ($r['id'] ?? 0) > $tid, 'prepara a próxima temporada');
ok((int)rq_temporada()['id'] === $tid, 'a atual continua sendo a atual');
$p = chamar($adm, 'admin', 'temporadas', null)['proxima'] ?? null;
ok($p && $p['nome'] === "Próxima $s" && $p['dias'] === 14 && $p['tema_auto'], 'painel mostra a próxima');
ok(chamar($adm, 'admin', 'apagar_temporada_proxima', [])['ok'] && chamar($adm, 'admin', 'temporadas', null)['proxima'] === null, 'desfaz a próxima');

// a preparada começa quando a atual acaba (num banco de teste: simula com uma temporada de mentira)
$r = chamar($adm, 'admin', 'salvar_temporada', ['alvo' => 'proxima', 'nome' => "Virada $s", 'dias' => 9]);
$pid = (int)$r['id'];
$bak = db()->query('SELECT fim FROM temporadas WHERE id = ' . $tid)->fetchColumn();
if (getenv('TESTE_VIRADA') === '1') { // encerra de verdade (premia todo mundo): só no banco de teste
    $jid = (int)$rj['usuario']['id'];
    db()->prepare('UPDATE usuarios SET jogos_temporada = 1, pontos = 1000 WHERE id = ?')->execute([$jid]);
    $m0 = (int)usuario($jid)['moedas'];
    db()->prepare('UPDATE temporadas SET fim = NOW() - INTERVAL 1 MINUTE WHERE id = ?')->execute([$tid]);
    $nova = rq_temporada();
    ok($nova['id'] === $pid && $nova['nome'] === "Virada $s" && abs($nova['segundos_restantes'] - 9 * 86400) < 120, 'quando a atual acaba, a preparada começa com 9 dias');
    ok((int)db()->query("SELECT COUNT(*) FROM temporadas WHERE encerrada = 0 AND planejada = 0")->fetchColumn() === 1, 'só uma temporada em andamento');
    ok((int)usuario($jid)['moedas'] === $m0 + 123 && (int)db()->query("SELECT COUNT(*) FROM visuais WHERE usuario_id = $jid AND CONCAT(tipo, ':', item) = " . db()->quote($verso))->fetchColumn() === 1,
        'no fim da temporada o Bronze recebeu o prêmio do painel (123 moedas + item)');
} else {
    echo "  (pulei a virada de temporada: rode com TESTE_VIRADA=1 só num banco de teste)\n";
    chamar($adm, 'admin', 'apagar_temporada_proxima', []);
    db()->prepare('UPDATE temporadas SET nome = ?, fim = ?, tema = ?, premios = ? WHERE id = ?')->execute([$orig['nome'], $orig['fim'], $orig['tema'], $orig['premios'], $tid]);
    echo "  temporada atual devolvida como estava\n";
}
echo $falhas ? "$falhas falha(s).\n" : "Tudo certo.\n";
exit($falhas ? 1 : 0);
