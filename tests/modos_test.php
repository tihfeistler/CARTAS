<?php
// Modos: Online casual (só moedas e XP), Treino (nada em jogo), nível do jogador (XP).
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/modos_test.php http://127.0.0.1:8099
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
function terminar(int $id, int $uid, int $vencedor, string $motivo = 'cartas'): array
{
    return transacao(function () use ($id, $uid, $vencedor, $motivo) {
        $p = partida_carregar($id, true);
        $p['estado']['fim'] = ['vencedor' => $vencedor, 'motivo' => $motivo];
        partida_premiar($p);
        $p['status'] = 'fim';
        partida_salvar($p);
        return partida_visao($p, $uid);
    });
}
$u = fn(int $id) => usuario($id);

ok(xp_nivel(0)['nivel'] === 1 && xp_nivel(99)['nivel'] === 1 && xp_nivel(100)['nivel'] === 2 && xp_nivel(249)['nivel'] === 2 && xp_nivel(250)['nivel'] === 3,
    'níveis: 100 XP para o 2, +150 para o 3');
ok(xp_nivel(130)['no_nivel'] === 30 && xp_nivel(130)['precisa'] === 150 && xp_nivel(130)['progresso'] === 20, 'progresso dentro do nível');

$s = substr((string)(int)(microtime(true) * 10), -7);
$jar = [];
$uid = [];
foreach (['a', 'b', 'c'] as $k) {
    $jar[$k] = tempnam(sys_get_temp_dir(), 'jar');
    $uid[$k] = chamar($jar[$k], 'conta', 'cadastro', ['nome' => "Md$k$s", 'email' => "md$k$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];
}
// anime da semana fora dos decks (para não mudar as moedas)
require_once __DIR__ . '/../lib/destaque.php';
$noDeck = array_merge(...array_values(array_map(fn($x) => array_map(fn($id) => catalogo()[$id]['titulo'], deck($x)), $uid)));
dq_definir(array_values(array_diff(array_keys(dq_animes()), $noDeck))[0]);
db()->exec('DELETE FROM fila');

// casual não pareia com ranqueado
chamar($jar['a'], 'online', 'entrar_fila', ['tipo' => 'casual']);
$r = chamar($jar['b'], 'online', 'entrar_fila', []);
ok($r['na_fila'] && !$r['partida'], 'quem procura ranqueado não cai com quem procura casual');
$r = chamar($jar['c'], 'online', 'entrar_fila', ['tipo' => 'casual']);
$pid = (int)($r['partida'] ?? 0);
ok($pid > 0, 'dois no casual: partida criada');
chamar($jar['b'], 'online', 'sair_fila', []);
$v = chamar($jar['a'], 'partida', 'estado', null, ['id' => $pid])['partida'];
ok(!empty($v['casual']) && $v['modo'] === 'online', 'a partida é online casual');
$pa = $u($uid['a'])['pontos'];
$ma = $u($uid['a'])['moedas'];
$v = terminar($pid, $uid['a'], 1);
$pr = $v['jogo']['fim']['premio'];
ok($pr['moedas'] === 60 && $pr['pontos'] === 0 && !isset($pr['dif_rival']) && $u($uid['a'])['pontos'] === $pa, 'vitória no casual: 60 moedas, pontos do ranqueado não mudam');
$bx = 1 + (int)(config('iniciante')['bonus_xp'] ?? 0) / 100; // contas novas têm o bônus do Passe de Iniciante
ok($pr['xp'] === (int)round(30 * $bx) && $u($uid['a'])['xp'] === (int)round(30 * $bx) && $u($uid['c'])['xp'] === (int)round(10 * $bx)
    && ($pr['xp_iniciante'] ?? 0) === (int)(config('iniciante')['bonus_xp'] ?? 0), 'XP: +30 na vitória, +10 na derrota (mais o bônus do iniciante)');
ok((int)db()->query("SELECT jogos_temporada FROM usuarios WHERE id = {$uid['a']}")->fetchColumn() === 0, 'casual não conta jogo do ranqueado');

// casual: computador para qualquer divisão depois de 30 s
db()->prepare('UPDATE usuarios SET pontos = 2500 WHERE id = ?')->execute([$uid['b']]);
chamar($jar['b'], 'online', 'entrar_fila', ['tipo' => 'casual']);
db()->prepare('UPDATE fila SET entrou_em = NOW() - INTERVAL 40 SECOND WHERE usuario_id = ?')->execute([$uid['b']]);
$r = chamar($jar['b'], 'online', 'status_fila');
ok(($r['partida'] ?? 0) > 0, 'casual: Platina também enfrenta o rival automático depois de 30 s');
chamar($jar['b'], 'partida', 'desistir', [], ['id' => $r['partida']]);
ok($u($uid['b'])['xp'] === 0, 'desistir não dá XP');

// treino
$cat = catalogo();
$animes = array_count_values(array_map(fn($c) => $c['titulo'], $cat));
arsort($animes);
$grande = array_key_first($animes);
$deck = treino_deck($grande);
$doAnime = count(array_filter($deck, fn($id) => $cat[$id]['titulo'] === $grande));
$cap = count(array_filter($deck, fn($id) => $cat[$id]['mestra']));
ok(count($deck) === 12 && $doAnime === 12 && $cap === 1, "deck temático de $grande: 12 cartas do anime com a Capitã");
$pequeno = array_key_last($animes);
$d2 = treino_deck($pequeno);
ok(count($d2) === 12 && count(array_unique($d2)) === 12, "anime pequeno ($pequeno, {$animes[$pequeno]} cartas) completa com outras");
ok(!chamar($jar['a'], 'partida', 'nova_treino', ['anime' => 'Não existe'])['ok'], 'anime inválido');
ok(!chamar($jar['a'], 'partida', 'nova_treino', ['anime' => $grande, 'slot' => 3])['ok'], 'deck vazio não treina');
$r = chamar($jar['a'], 'partida', 'nova_treino', ['anime' => $grande, 'nivel' => 'dificil']);
ok($r['ok'] && $r['partida']['treino']['anime'] === $grande && str_contains($r['partida']['oponente']['nome'], $grande), 'treino começa: ' . ($r['partida']['oponente']['nome'] ?? '?'));
$antes = $u($uid['a']);
$v = terminar((int)$r['partida']['id'], $uid['a'], 1);
$depois = $u($uid['a']);
ok(!empty($v['jogo']['fim']['premio']['treino']) && $depois['moedas'] === $antes['moedas'] && $depois['xp'] === $antes['xp'] && $depois['vitorias'] === $antes['vitorias'],
    'treino: nem moedas, XP ou vitória');
$pf = chamar($jar['a'], 'conta', 'perfil')['perfil'];
ok(str_contains($pf['historico'][0]['modo'], 'Treino') && in_array('treino', array_column($pf['por_modo'], 'modo'), true), 'perfil mostra o treino à parte');

// subir de nível paga moedas
db()->prepare('UPDATE usuarios SET xp = 90 WHERE id = ?')->execute([$uid['a']]);
$r = chamar($jar['a'], 'partida', 'nova_ia', ['nivel' => 'facil']);
$m0 = $u($uid['a'])['moedas'];
$v = terminar((int)$r['partida']['id'], $uid['a'], 1);
$pr = $v['jogo']['fim']['premio'];
ok($pr['nivel_subiu'] === 1 && $pr['nivel']['nivel'] === 2 && $pr['moedas_nivel'] === 100 && $u($uid['a'])['moedas'] - $m0 === 20 + 100, 'subiu para o nível 2: +100 moedas além do prêmio');
ok($u($uid['a'])['nivel']['nivel'] === 2, 'nível aparece nos dados do jogador');

echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
