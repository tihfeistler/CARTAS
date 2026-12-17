<?php
// Eventos temáticos: o admin programa (rascunho, publicado, anúncio antes), pacote próprio, bônus de moedas,
// missões "com cartas do anime" e prêmio final.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/eventos_tema_test.php http://127.0.0.1:8099 [admin] [senha]
// Precisa rodar no computador do banco (força o fim de uma partida e mexe nas datas direto no banco).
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
function moedas(int $uid): int
{
    return (int)db()->query("SELECT moedas FROM usuarios WHERE id = $uid")->fetchColumn();
}
$data = fn(int $seg) => date('Y-m-d\TH:i', time() + $seg);

// admin (cria um se não houver um informado)
$s = substr((string)(int)(microtime(true) * 10), -7);
$adm = tempnam(sys_get_temp_dir(), 'adm');
if (isset($argv[2])) {
    chamar($adm, 'conta', 'login', ['login' => $argv[2], 'senha' => $argv[3] ?? '']);
} else {
    $aid = (int)chamar($adm, 'conta', 'cadastro', ['nome' => "Ea$s", 'email' => "ea$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];
    db()->exec("UPDATE usuarios SET admin = 1 WHERE id = $aid");
}
$jar = tempnam(sys_get_temp_dir(), 'jar');
$uid = (int)chamar($jar, 'conta', 'cadastro', ['nome' => "Ej$s", 'email' => "ej$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];
ok($uid > 0, 'jogador criado');

// dois animes com cartas épicas (os nomes mudam quando o admin divide um anime em partes)
[$an1, $an2] = db()->query("SELECT titulo FROM cartas WHERE ativa = 1 AND raridade = 'epica' GROUP BY titulo HAVING COUNT(*) >= 2 ORDER BY COUNT(*) DESC LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
$carta = db()->query("SELECT id FROM cartas WHERE titulo = " . db()->quote($an1) . " AND raridade = 'epica' LIMIT 1")->fetchColumn();
$ev = ['nome' => "Festival $s", 'descricao' => 'Teste', 'emblema' => '🍥', 'cor' => '#ff8800', 'animes' => [$an1, $an2],
    'inicio' => $data(3600), 'fim' => $data(86400 * 3), 'aviso_dias' => 2, 'bonus_moedas' => 20, 'chance_pacotes' => 10,
    'pacote' => true, 'pacote_nome' => "Pacote Festival $s", 'pacote_preco' => 300, 'pacote_qtd' => 5, 'pacote_chance' => 100, 'pacote_garantia' => 'rara',
    'final_moedas' => 500, 'final_carta' => $carta, 'publicado' => false,
    'missoes' => [['titulo' => 'Jogue com o time', 'objetivo' => 'jogar_tema', 'meta' => 1, 'premio_moedas' => 100],
        ['titulo' => 'Vença com o time', 'objetivo' => 'vencer_tema', 'meta' => 1, 'premio_moedas' => 150],
        ['titulo' => 'Abra um pacote', 'objetivo' => 'abrir_pacote', 'meta' => 1, 'premio_moedas' => 50]]];

// Validações do admin
ok(!chamar($jar, 'admin', 'salvar_evento_tema', $ev)['ok'], 'jogador comum não cria evento');
ok(!chamar($adm, 'admin', 'salvar_evento_tema', ['animes' => ['Anime Que Não Existe']] + $ev)['ok'], 'anime inexistente é recusado');
ok(!chamar($adm, 'admin', 'salvar_evento_tema', ['fim' => $data(60)] + $ev)['ok'], 'fim antes do início é recusado');
ok(!chamar($adm, 'admin', 'salvar_evento_tema', ['animes' => []] + $ev)['ok'], 'pacote ou missão de anime sem anime é recusado');
$r = chamar($adm, 'admin', 'salvar_evento_tema', ['bonus_moedas' => 999] + $ev);
$eid = (int)($r['id'] ?? 0);
$e = array_values(array_filter($r['eventos'] ?? [], fn($x) => $x['id'] === $eid))[0] ?? null;
ok($r['ok'] && $e && $e['situacao'] === 'rascunho' && count($e['missoes']) === 3, 'rascunho salvo com 3 missões');
ok($e && $e['bonus_moedas'] === ET_BONUS_MAX, 'bônus de moedas fica no teto (' . ET_BONUS_MAX . '%)');

$meus = fn() => array_values(array_filter(chamar($jar, 'extras', 'eventos_tema')['eventos'] ?? [], fn($x) => $x['id'] === $eid));
ok(!$meus(), 'rascunho: jogador não vê');
ok(!array_filter(chamar($jar, 'extras', 'missoes')['missoes'] ?? [], fn($m) => $m['evento_id'] === $eid), 'rascunho: missões escondidas');

// Publica: anunciado (começa em 1h, aviso de 2 dias)
$ev['publicado'] = true;
$ev['id'] = $eid;
$ev['missoes'] = array_map(fn($m, $x) => ['id' => $x['id']] + $m, $ev['missoes'], $e['missoes']);
$r = chamar($adm, 'admin', 'salvar_evento_tema', $ev);
$v = $meus();
ok($r['ok'] && $v && !$v[0]['ativo'] && $v[0]['segundos_inicio'] > 0, 'publicado: aparece como "em breve" antes de começar');
$nov = chamar($jar, 'extras', 'novidades');
ok(count(array_filter($nov['eventos_tema'] ?? [], fn($x) => $x['id'] === $eid)) === 1, 'aparece na faixa Hoje do Início');
$pac = array_filter(chamar($jar, 'loja', 'pacotes')['pacotes'] ?? [], fn($p) => ($p['evento'] ?? 0) === $eid);
ok(!$pac, 'antes de começar o pacote não está na Loja');

// Começa agora
db()->exec("UPDATE eventos_tema SET inicio = NOW() - INTERVAL 1 MINUTE WHERE id = $eid");
db()->exec("UPDATE missoes SET inicio = NOW() - INTERVAL 1 MINUTE WHERE evento_id = $eid");
$v = $meus();
ok($v && $v[0]['ativo'] && count($v[0]['missoes']) === 3 && $v[0]['pacote_loja'], 'começou: ativo, com missões e pacote');
$pac = array_values(array_filter(chamar($jar, 'loja', 'pacotes')['pacotes'] ?? [], fn($p) => ($p['evento'] ?? 0) === $eid));
ok(count($pac) === 1 && $pac[0]['preco'] <= 300, 'pacote do evento na Loja');

// Abrir o pacote (100% do anime): todas as cartas de Naruto ou One Piece
db()->exec("UPDATE usuarios SET moedas = moedas + 1000 WHERE id = $uid");
$ab = chamar($jar, 'loja', 'abrir', ['pacote' => 'evento-' . $eid]);
$tit = array_map(fn($id) => catalogo()[$id]['titulo'], $ab['cartas'] ?? []);
ok($ab['ok'] && count($tit) === 5 && !array_diff($tit, [$an1, $an2]), 'pacote do evento: as 5 cartas são dos animes (' . implode(', ', array_unique($tit)) . ')');

// Partida vencida com 3+ cartas de Naruto: bônus e missões "com o time"
$p = chamar($jar, 'partida', 'nova_ia', ['nivel' => 'facil']);
$pid = (int)($p['partida']['id'] ?? 0);
$pr = transacao(function () use ($pid, $an1) {
    $p = partida_carregar($pid, true);
    $p['estado']['sinergia']['1'] = [$an1 => 2];
    $p['estado']['sinergia']['2'] = [];
    $p['estado']['fim'] = ['vencedor' => 1, 'motivo' => 'cartas'];
    partida_premiar($p);
    $p['status'] = 'fim';
    partida_salvar($p);
    return $p['estado']['premios']['1'] ?? [];
});
ok(($pr['evento_tema'] ?? 0) === 20, 'vitória com o time do evento: +' . ($pr['evento_tema'] ?? 0) . '% de moedas');
$v = $meus()[0];
$prog = array_column($v['missoes'], 'progresso', 'objetivo');
ok($prog['jogar_tema'] === 1 && $prog['vencer_tema'] === 1 && $prog['abrir_pacote'] === 1, 'as 3 missões do evento completaram');
ok($v['final_pronto'] && $v['prontas'] === 4, 'tudo completo: 3 missões + prêmio final para coletar');

// Coletar as missões e o prêmio final
$m0 = moedas($uid);
foreach ($v['missoes'] as $m) {
    chamar($jar, 'extras', 'resgatar', ['id' => $m['id']]);
}
ok(moedas($uid) === $m0 + 300, 'missões do evento pagas (100 + 150 + 50)');
$m0 = moedas($uid);
$q = fn() => (int)db()->query("SELECT COALESCE(SUM(quantidade), 0) FROM colecao WHERE usuario_id = $uid AND carta_id = " . db()->quote($carta))->fetchColumn();
$c0 = $q();
$f = chamar($jar, 'extras', 'evento_final', ['id' => $eid]);
ok($f['ok'] && moedas($uid) === $m0 + 500 && $q() === $c0 + 1, 'prêmio final: 500 moedas + carta');
$f2 = chamar($jar, 'extras', 'evento_final', ['id' => $eid]);
ok(!$f2['ok'] && moedas($uid) === $m0 + 500, 'prêmio final não paga duas vezes');

// Outro jogador, sem cartas do anime: sem bônus e sem progresso nas missões do time
$jar2 = tempnam(sys_get_temp_dir(), 'jar');
$uid2 = (int)chamar($jar2, 'conta', 'cadastro', ['nome' => "Ek$s", 'email' => "ek$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];
$p = chamar($jar2, 'partida', 'nova_ia', ['nivel' => 'facil']);
$pid = (int)($p['partida']['id'] ?? 0);
$pr = transacao(function () use ($pid) {
    $p = partida_carregar($pid, true);
    $p['estado']['sinergia']['1'] = ['Bleach' => 2];
    $p['estado']['fim'] = ['vencedor' => 1, 'motivo' => 'cartas'];
    partida_premiar($p);
    $p['status'] = 'fim';
    partida_salvar($p);
    return $p['estado']['premios']['1'] ?? [];
});
$v2 = array_values(array_filter(chamar($jar2, 'extras', 'eventos_tema')['eventos'], fn($x) => $x['id'] === $eid))[0];
$prog = array_column($v2['missoes'], 'progresso', 'objetivo');
ok(empty($pr['evento_tema']) && $prog['jogar_tema'] === 0 && $prog['vencer_tema'] === 0, 'deck sem o anime: sem bônus e sem progresso nas missões do time');
ok(!chamar($jar2, 'extras', 'evento_final', ['id' => $eid])['ok'], 'prêmio final recusado sem completar');

// A aba comum de missões não mexe nas missões do evento
$mid = $v['missoes'][0]['id'];
chamar($adm, 'admin', 'salvar_missao', ['id' => $mid, 'titulo' => 'Mexida', 'objetivo' => 'jogar', 'meta' => 9]);
chamar($adm, 'admin', 'apagar_missao', ['id' => $mid]);
ok((string)db()->query("SELECT titulo FROM missoes WHERE id = $mid")->fetchColumn() === 'Jogue com o time', 'missão do evento não muda pela aba Missões');
ok(!array_filter(chamar($adm, 'admin', 'missoes')['missoes'] ?? [], fn($m) => $m['evento_id'] === $eid), 'aba Missões não lista as do evento');

// Editar: tirar uma missão apaga ela
$ev['missoes'] = array_slice($ev['missoes'], 0, 2);
chamar($adm, 'admin', 'salvar_evento_tema', $ev);
ok((int)db()->query("SELECT COUNT(*) FROM missoes WHERE evento_id = $eid")->fetchColumn() === 2, 'editar: a missão tirada da lista some');

// Acabou: some da tela e da Loja
db()->exec("UPDATE eventos_tema SET fim = NOW() - INTERVAL 1 MINUTE WHERE id = $eid");
ok(!$meus(), 'evento encerrado some da tela dos eventos');
ok(!array_filter(chamar($jar, 'loja', 'pacotes')['pacotes'] ?? [], fn($p) => ($p['evento'] ?? 0) === $eid), 'evento encerrado: pacote sai da Loja');
$ab = chamar($jar, 'loja', 'abrir', ['pacote' => 'evento-' . $eid]);
ok(!$ab['ok'], 'não dá para abrir o pacote depois do fim');

// Apagar
$r = chamar($adm, 'admin', 'apagar_evento_tema', ['id' => $eid]);
ok($r['ok'] && !(int)db()->query("SELECT COUNT(*) FROM missoes WHERE evento_id = $eid")->fetchColumn()
    && !db()->query("SELECT 1 FROM eventos_tema WHERE id = $eid")->fetchColumn(), 'apagar leva junto as missões');

echo $falhas ? "\n$falhas falha(s)\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
