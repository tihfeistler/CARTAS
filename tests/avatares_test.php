<?php
// Avatares (a bolinha do perfil): avatar de cada anime, comprar/usar na Loja, carta da coleção como avatar,
// prêmio do chefe da História, missão de nível, avatar de outros jogadores (ranking/amigos) e no placar.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/avatares_test.php http://127.0.0.1:8099
declare(strict_types=1);
require __DIR__ . '/guarda.php'; // só roda num banco de teste
if (PHP_SAPI !== 'cli') { exit('Só pela linha de comando.'); }
require __DIR__ . '/../lib/base.php';
require_once __DIR__ . '/../lib/cartas.php';
require_once __DIR__ . '/../lib/extras.php';
require_once __DIR__ . '/../lib/visual.php';
require_once __DIR__ . '/../lib/historia.php';

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8099', '/');
$falhas = 0;
function ok(bool $c, string $msg): void
{
    global $falhas;
    echo ($c ? '  ok  ' : 'FALHOU ') . $msg . "\n";
    $falhas += $c ? 0 : 1;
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
    $r = json_decode((string)curl_exec($ch), true) ?? ['ok' => false, 'erro' => 'sem JSON'];
    unset($ch);
    return $r;
}

$sufixo = substr((string)time(), -6);
$jar = tempnam(sys_get_temp_dir(), 'av');
$r = chamar($jar, 'conta', 'cadastro', ['nome' => "Avat$sufixo", 'email' => "avat$sufixo@teste.com", 'senha' => 'segredo1']);
$uid = (int)($r['usuario']['id'] ?? 0);
ok($uid > 0, 'cadastro');
ok(($r['usuario']['avatar']['tipo'] ?? '') === 'inicial', 'conta nova usa as iniciais');

// avatar de cada anime
visual_avatares_animes();
$animes = db()->query('SELECT COUNT(DISTINCT titulo) FROM cartas WHERE ativa = 1')->fetchColumn();
$avAnimes = db()->query("SELECT COUNT(*) FROM itens_visuais WHERE tipo = 'avatar' AND id LIKE 'an-%'")->fetchColumn();
ok($avAnimes >= $animes, "um avatar por anime ($avAnimes para $animes animes)");
ok(visual_avatares_animes() === 0, 'rodar de novo não duplica');
ok(strlen(visual_id_anime('Um nome de anime bem comprido demais: a saga final')) <= 30, 'id do avatar cabe na coluna');

$j = chamar($jar, 'loja', 'visuais');
ok(isset($j['avatares']) && count($j['avatares']) > 10, 'Loja lista os avatares');
$gratis = array_values(array_filter($j['avatares'], fn($a) => $a['preco'] === 0));
ok($gratis && $gratis[0]['tenho'], 'avatares grátis já são do jogador');

// comprar um avatar de anime
$alvo = null;
foreach ($j['avatares'] as $a) {
    if (str_starts_with($a['id'], 'an-')) {
        $alvo = $a;
        break;
    }
}
db()->exec("UPDATE usuarios SET moedas = 5000 WHERE id = $uid");
$r = chamar($jar, 'loja', 'comprar_visual', ['tipo' => 'avatar', 'id' => $alvo['id']]);
ok(($r['escolha']['avatar'] ?? '') === $alvo['id'], 'comprou e já usa o avatar ' . $alvo['id']);
ok(($r['usuario']['avatar']['id'] ?? '') === $alvo['id'], 'o perfil do topo já vem com o avatar novo');
ok((int)db()->query("SELECT moedas FROM usuarios WHERE id = $uid")->fetchColumn() === 5000 - $alvo['preco'], 'cobrou o preço');
$r = chamar($jar, 'loja', 'comprar_visual', ['tipo' => 'avatar', 'id' => $alvo['id']]);
ok(empty($r['ok']) || isset($r['erro']), 'não compra duas vezes');

// exclusivo não se compra
$r = chamar($jar, 'loja', 'comprar_visual', ['tipo' => 'avatar', 'id' => 'av-grao-mestre']);
ok(isset($r['erro']), 'exclusivo do ranqueado não se compra: ' . ($r['erro'] ?? ''));
$r = chamar($jar, 'loja', 'usar_visual', ['tipo' => 'avatar', 'id' => 'av-grao-mestre']);
ok(isset($r['erro']), 'nem se usa sem ganhar');

// carta da coleção como avatar
$minha = db()->query("SELECT carta_id FROM colecao WHERE usuario_id = $uid LIMIT 1")->fetchColumn();
$r = chamar($jar, 'loja', 'usar_visual', ['tipo' => 'avatar', 'id' => "carta:$minha"]);
ok(($r['avatar']['tipo'] ?? '') === 'carta' && ($r['avatar']['carta'] ?? '') === $minha, 'carta da coleção vira o avatar');
$naoTenho = db()->query("SELECT id FROM cartas WHERE ativa = 1 AND id NOT IN (SELECT carta_id FROM colecao WHERE usuario_id = $uid) LIMIT 1")->fetchColumn();
$r = chamar($jar, 'loja', 'usar_visual', ['tipo' => 'avatar', 'id' => "carta:$naoTenho"]);
ok(isset($r['erro']), 'carta que não tem é recusada');
$r = chamar($jar, 'loja', 'usar_visual', ['tipo' => 'avatar', 'id' => 'inicial']);
ok(($r['escolha']['avatar'] ?? '') === 'inicial', 'volta para as iniciais');

// chefe da História dá o avatar do anime
$animeH = null;
foreach (hist_animes() as $nome => $a) {
    if (visual_avatar_do_anime($nome) && $nome !== $alvo['anime']) {
        $animeH = $nome;
        break;
    }
}
$fases = hist_fases($animeH, $uid);
$chefe = count($fases);
$res = hist_vitoria($uid, ['anime' => $animeH, 'fase' => $chefe], 3);
ok(($res['avatar']['id'] ?? '') === visual_avatar_do_anime($animeH), "vencer o chefe de $animeH dá o avatar do anime");
ok(in_array(visual_avatar_do_anime($animeH), visual_meus($uid, 'avatar'), true), 'o avatar entra na coleção do jogador');

// missão de nível com avatar
db()->exec("INSERT INTO missoes_nivel (usuario_id, missao, progresso) VALUES ($uid, 'n10', 99) ON DUPLICATE KEY UPDATE progresso = 99, resgatada = 0");
$nm = array_values(array_filter(nm_lista($uid), fn($m) => $m['id'] === 'n10'))[0] ?? null;
ok(($nm['avatar']['id'] ?? '') === 'av-veterano', 'missão do nível 10 mostra o avatar de prêmio');
$res = nm_resgatar($uid, 'n10');
ok(($res['avatar'] ?? '') !== null && in_array('av-veterano', visual_meus($uid, 'avatar'), true), 'resgatar a missão dá o avatar');

// outros jogadores veem o avatar (ranking, amigos, partida)
db()->exec("UPDATE usuarios SET avatar = 'av-veterano' WHERE id = $uid");
$v = visual_avatares([$uid, 999999999]);
ok(($v[$uid]['id'] ?? '') === 'av-veterano', 'avatar de outro jogador (lista)');
ok(($v[999999999]['tipo'] ?? '') === 'inicial', 'jogador sem dados = iniciais');
db()->exec("UPDATE itens_visuais SET ativo = 0 WHERE tipo = 'avatar' AND id = 'av-veterano'");
$r = chamar($jar, 'conta', 'eu');
ok(($r['usuario']['avatar']['tipo'] ?? '') === 'inicial', 'avatar desativado no painel volta para as iniciais');
db()->exec("UPDATE itens_visuais SET ativo = 1 WHERE tipo = 'avatar' AND id = 'av-veterano'");

// prêmio final de evento com item visual
require_once __DIR__ . '/../lib/eventos_tema.php';
ok((et_item('avatar:av-lenda')['nome'] ?? '') === 'Lenda', 'prêmio de evento aceita um avatar');
ok(et_item('avatar:nao-existe') === null, 'item inexistente é recusado');

db()->exec("DELETE FROM usuarios WHERE id = $uid");
@unlink($jar);
echo $falhas ? "\n$falhas falha(s)\n" : "\nTudo certo!\n";
exit($falhas ? 1 : 0);
