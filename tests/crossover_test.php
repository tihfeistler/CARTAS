<?php
// Crossover: carta exclusiva de evento, chefes com regras e regra de entrada, tentativas por dia, chefes em ordem,
// prêmios da 1ª vitória e fichas, missões de chefe, loja do evento e apagar tudo junto.
// Uso: php -S 127.0.0.1:8099 (na raiz) e depois: php tests/crossover_test.php http://127.0.0.1:8099
// Precisa rodar no computador do banco (força o fim das partidas e mexe nas datas direto no banco).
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
$q1 = fn(string $sql) => db()->query($sql)->fetchColumn();
$moedas = fn(int $uid) => (int)db()->query("SELECT moedas FROM usuarios WHERE id = $uid")->fetchColumn();
$tem = fn(int $uid, string $c) => (int)db()->query("SELECT COALESCE(SUM(quantidade), 0) FROM colecao WHERE usuario_id = $uid AND carta_id = " . db()->quote($c))->fetchColumn();
$data = fn(int $seg) => date('Y-m-d\TH:i', time() + $seg);
/** Termina a partida com o resultado dado e paga os prêmios (como no fim de verdade). */
$terminar = function (int $pid, int $vencedor, int $rodadas = 20) {
    return transacao(function () use ($pid, $vencedor, $rodadas) {
        $p = partida_carregar($pid, true);
        $p['estado']['stats']['1']['rodadas'] = $vencedor === 1 ? $rodadas : 2;
        $p['estado']['stats']['2']['rodadas'] = $vencedor === 1 ? 2 : $rodadas;
        $p['estado']['fim'] = ['vencedor' => $vencedor, 'motivo' => 'cartas'];
        partida_premiar($p);
        $p['status'] = 'fim';
        partida_salvar($p);
        return $p['estado']['premios']['1'] ?? [];
    });
};

$s = substr((string)(int)(microtime(true) * 10), -7);
$adm = tempnam(sys_get_temp_dir(), 'adm');
$aid = (int)chamar($adm, 'conta', 'cadastro', ['nome' => "Xa$s", 'email' => "xa$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];
db()->exec("UPDATE usuarios SET admin = 1 WHERE id = $aid");
$jar = tempnam(sys_get_temp_dir(), 'jar');
$uid = (int)chamar($jar, 'conta', 'cadastro', ['nome' => "Xj$s", 'email' => "xj$s@teste.com", 'senha' => 'segredo1'])['usuario']['id'];
ok($uid > 0, 'jogador criado');

// ---------- Carta exclusiva de evento ----------
// (criada antes do 1º catalogo() deste processo, que guarda o catálogo na memória)
$val = array_fill_keys(array_column(atributos(), 'id'), 70);
$titulos = db()->query('SELECT DISTINCT titulo FROM cartas WHERE ativa = 1')->fetchAll(PDO::FETCH_COLUMN);
$desenhos = array_values(array_intersect(config('desenhos'), $titulos));
$cartaEx = chamar($adm, 'admin', 'criar_carta', ['nome' => "Herói Multiverso $s", 'titulo' => $desenhos[0], 'raridade' => 'lendaria', 'grupo' => 'B',
    'elemento' => 'raio', 'mestra' => true, 'exclusiva' => true, 'valores' => $val, 'habilidade' => ['nome' => 'Ponte Dimensional', 'efeito' => 'bonus', 'valor' => 5, 'custo' => 2]]);
$ex = (string)($cartaEx['id'] ?? '');
ok($ex !== '' && (int)$q1("SELECT exclusiva FROM cartas WHERE id = " . db()->quote($ex)) === 1, 'admin cria carta exclusiva de evento');
ok((int)$q1("SELECT mestra FROM cartas WHERE id = " . db()->quote($ex)) === 0, 'carta exclusiva não pode ser Mestre');
ok(!empty(catalogo()[$ex]['exclusiva']) && !isset(catalogo_sorteio()[$ex]), 'catálogo marca a exclusiva e o sorteio deixa ela de fora');
// fora do sorteio: 400 cartas lendárias sorteadas e nenhuma é a exclusiva (o pacote nunca tira)
$saiu = false;
for ($i = 0; $i < 400 && !$saiu; $i++) {
    $saiu = sortear_carta('lendaria') === $ex;
}
ok(!$saiu, 'carta exclusiva não sai no sorteio dos pacotes');
ok(!in_array($ex, array_merge(...array_values(array_map(fn($a) => $a['cartas'], hist_animes()))), true), 'carta exclusiva fora do Modo História');

// ---------- Evento crossover ----------
$animes = array_slice($desenhos, 0, 12);
$dkTam = (int)config('tamanho_deck');
$chefe1 = ['nome' => 'Rei dos Desenhos', 'lider' => (string)$q1("SELECT id FROM cartas WHERE ativa = 1 AND titulo = " . db()->quote($desenhos[0]) . " ORDER BY id LIMIT 1"),
    'nivel' => 'facil', 'estrelas' => 3, 'tentativas_dia' => 2, 'intro' => 'Só desenhos entram aqui!', 'derrota' => 'Fui apagado...',
    'regras' => [['tipo' => 'forte', 'valor' => 2.4, 'nome' => 'Fúria Animada'], ['tipo' => 'bloqueio', 'atributo' => 'forca', 'nome' => 'Sem músculos']],
    'entrada' => ['animes' => $desenhos, 'minimo' => 0], 'premio_moedas' => 300, 'premio_carta' => $ex, 'premio_fichas' => 30, 'fichas_vitoria' => 10];
$chefe2 = ['nome' => 'Chefe Final', 'lider' => (string)$q1("SELECT id FROM cartas WHERE ativa = 1 AND exclusiva = 0 AND raridade = 'epica' ORDER BY id LIMIT 1"),
    'nivel' => 'dificil', 'em_ordem' => true, 'regras' => [], 'entrada' => [], 'premio_moedas' => 100];
$ev = ['nome' => "Crossover $s", 'descricao' => 'Teste', 'emblema' => '⚔️', 'cor' => '#ef4444', 'animes' => array_merge($animes, ['Dragon Ball']),
    'inicio' => $data(3600), 'fim' => $data(86400 * 3), 'aviso_dias' => 2, 'bonus_moedas' => 0, 'chance_pacotes' => 0, 'pacote' => false,
    'final_moedas' => 0, 'publicado' => true, 'ficha_nome' => 'Fragmentos', 'ficha_emblema' => '💠',
    'missoes' => [['titulo' => 'Vença um chefe', 'objetivo' => 'vencer_chefe', 'meta' => 1, 'premio_moedas' => 0, 'premio_fichas' => 15]],
    'chefes' => [$chefe1, $chefe2],
    'loja' => [['tipo' => 'carta', 'ref' => $ex, 'qtd' => 1, 'preco' => 40, 'limite' => 1], ['tipo' => 'moedas', 'qtd' => 500, 'preco' => 5, 'limite' => 0]]];
$ev['animes'] = array_slice(array_values(array_unique(array_merge($animes, $titulos))), 0, 13); // 13 universos (desde 12/12 os desenhos são só 5 estúdios)
ok(!chamar($adm, 'admin', 'salvar_evento_tema', $ev)['ok'], '13 animes sem marcar crossover é recusado');
$ev['crossover'] = true;
$r = chamar($adm, 'admin', 'salvar_evento_tema', $ev);
ok(!$r['ok'], 'crossover com 13 animes é recusado (máximo 12)');
$ev['animes'] = $animes;
ok(!chamar($adm, 'admin', 'salvar_evento_tema', ['chefes' => [['entrada' => ['animes' => [$desenhos[0]], 'raridade_max' => 'comum', 'elementos' => ['raio']]] + $chefe1]] + $ev)['ok'],
    'regra de entrada impossível (poucas cartas no jogo) é recusada');
ok(!chamar($adm, 'admin', 'salvar_evento_tema', ['chefes' => [['regras' => [['tipo' => 'bonus', 'valor' => 5]]] + $chefe1]] + $ev)['ok'], 'regra de bônus sem atributo é recusada');
$r = chamar($adm, 'admin', 'salvar_evento_tema', $ev);
$eid = (int)($r['id'] ?? 0);
ok($r['ok'] && $eid > 0, 'crossover com 12 desenhos, 2 chefes e loja salvo: ' . ($r['erro'] ?? ''));
$adme = array_values(array_filter($r['eventos'] ?? [], fn($e) => $e['id'] === $eid))[0] ?? [];
ok(($adme['crossover'] ?? false) && count($adme['chefes'] ?? []) === 2 && count($adme['loja'] ?? []) === 2, 'painel mostra crossover, chefes e loja');
ok(($adme['chefes'][0]['regras'][0]['texto'] ?? '') === 'O chefe tem +2,4% em todos os atributos.', 'texto da regra "forte" (quebrado: 2,4%)');

// antes de começar: chefe não abre
$r = chamar($jar, 'partida', 'nova_chefe', ['chefe' => $adme['chefes'][0]['id']]);
ok(!$r['ok'], 'chefe não abre antes do evento começar');
db()->exec("UPDATE eventos_tema SET inicio = NOW() - INTERVAL 1 MINUTE WHERE id = $eid");
db()->exec("UPDATE missoes SET inicio = NOW() - INTERVAL 1 MINUTE WHERE evento_id = $eid");
$tela = fn() => array_values(array_filter(chamar($jar, 'extras', 'eventos_tema')['eventos'] ?? [], fn($x) => $x['id'] === $eid))[0] ?? null;
$v = $tela();
[$c1, $c2] = $v['chefes'];
ok($v['crossover'] && $v['ficha']['nome'] === 'Fragmentos' && $v['fichas'] === 0, 'tela do jogador: crossover com fichas próprias');
ok($c2['bloqueado'] && !$c1['bloqueado'], 'chefe 2 bloqueado até vencer o chefe 1');
ok($c1['decks'] && $c1['decks'][0]['erro'] !== null, 'deck inicial (de animes) não cumpre a regra "só desenhos"');

// deck inicial falha na entrada
$r = chamar($jar, 'partida', 'nova_chefe', ['chefe' => $c1['id']]);
ok(!$r['ok'] && str_contains($r['erro'] ?? '', 'Regra de entrada'), 'chefe recusa deck fora da regra: ' . ($r['erro'] ?? ''));
$r = chamar($jar, 'partida', 'nova_chefe', ['chefe' => $c2['id']]);
ok(!$r['ok'] && str_contains($r['erro'] ?? '', 'anterior'), 'chefe em ordem recusa antes de vencer o anterior');

// monta um deck só de desenhos no espaço 2
$ids = db()->query("SELECT id FROM cartas WHERE ativa = 1 AND exclusiva = 0 AND mestra = 0 AND raridade IN ('comum','incomum','rara') AND titulo IN ("
    . implode(',', array_map(fn($a) => db()->quote($a), $desenhos)) . ") ORDER BY id LIMIT $dkTam")->fetchAll(PDO::FETCH_COLUMN);
foreach ($ids as $id) {
    dar_carta($uid, $id);
}
$sd = chamar($jar, 'colecao', 'salvar_deck', ['slot' => 2, 'cartas' => $ids, 'nome' => 'Desenhos']);
ok($sd['ok'] ?? false, 'deck de desenhos salvo no espaço 2: ' . ($sd['erro'] ?? ''));
$v = $tela();
$ok2 = array_values(array_filter($v['chefes'][0]['decks'], fn($d) => $d['slot'] === 2))[0] ?? null;
ok($ok2 && $ok2['erro'] === null, 'tela mostra que o deck de desenhos vale para o chefe');

// 1ª tentativa: derrota
$r = chamar($jar, 'partida', 'nova_chefe', ['chefe' => $c1['id'], 'slot' => 2]);
$pid = (int)($r['partida']['id'] ?? 0);
ok($pid > 0 && !empty($r['partida']['historia']['crossover']), 'partida contra o chefe começou: ' . ($r['erro'] ?? ''));
$p = partida_carregar($pid);
$e = $p['estado'];
ok(count($e['montes']['2']) === $dkTam && in_array($c1['lider'], $e['decks']['2'], true), 'deck do chefe completo com a carta líder');
$tits = array_map(fn($id) => catalogo()[$id]['titulo'], $e['decks']['2']);
ok(!array_diff($tits, $desenhos), 'o resto do deck do chefe segue a regra de entrada (só desenhos)');
ok(array_unique(array_values($e['estrelas']['2'])) === [3], 'cartas do chefe com as estrelas do painel');
ok(count($e['historia']['regras']) === 2 && $e['historia']['nome'] === '⚔️ Rei dos Desenhos', 'regras e nome do chefe na partida');
// regra de bloqueio vale no motor
$p['estado']['vez'] = 1;
$p['estado']['parimpar']['resultado'] = ['vez' => 1];
$erroBloq = '';
try {
    $pp = $p;
    partida_jogar($pp, 1, 'forca');
} catch (Throwable $t) {
    $erroBloq = $t->getMessage();
}
ok(str_contains($erroBloq, 'não pode ser escolhido'), 'regra de bloqueio do chefe vale na partida');
// regra "forte": bônus do chefe em qualquer atributo
$x = regras_extras($e, 2, $e['montes']['2'][0], catalogo(), 'velocidade', 1, regras_dados());
ok(($x['regra'] ?? 0) === 2.4, 'regra "forte": chefe com +2,4% em todos os atributos');
$m0 = $moedas($uid);
$pr = $terminar($pid, 2);
$v = $tela();
ok($v['chefes'][0]['derrotas'] === 1 && $v['chefes'][0]['restam'] === 1, 'derrota conta e sobra 1 tentativa hoje');
ok(empty($pr['chefe']['fichas']) && $v['fichas'] === 0, 'derrota não dá fichas');

// 2ª tentativa: vitória
$r = chamar($jar, 'partida', 'nova_chefe', ['chefe' => $c1['id'], 'slot' => 2]);
$pid = (int)($r['partida']['id'] ?? 0);
$antesEx = $tem($uid, $ex);
$m0 = $moedas($uid);
$pr = $terminar($pid, 1, 30);
$ch = $pr['chefe'] ?? [];
ok(($ch['primeira'] ?? false) && $ch['moedas'] === 300 && $ch['carta'] === $ex && $ch['fichas'] === 30, '1ª vitória: 300 moedas, carta exclusiva e 30 fichas');
ok($tem($uid, $ex) === $antesEx + 1, 'carta exclusiva entrou na coleção');
ok($moedas($uid) >= $m0 + 300, 'moedas do chefe pagas');
$v = $tela();
ok($v['fichas'] === 30 && $v['chefes'][0]['vitorias'] === 1 && $v['chefes'][0]['melhor'] === 3, 'tela: 30 fichas, chefe vencido com 3 estrelas');
ok(!$v['chefes'][1]['bloqueado'], 'chefe 2 liberado');
ok($v['chefes'][0]['restam'] === 0, 'acabaram as tentativas de hoje');
$r = chamar($jar, 'partida', 'nova_chefe', ['chefe' => $c1['id'], 'slot' => 2]);
ok(!$r['ok'] && str_contains($r['erro'] ?? '', 'tentativas'), 'sem tentativas: recusa a 3ª partida no dia');

// missão de chefe paga fichas
$mis = $v['missoes'][0];
ok($mis['progresso'] === 1, 'missão "vencer chefes" contou');
$r = chamar($jar, 'extras', 'resgatar', ['id' => $mis['id']]);
ok(($r['premio']['fichas'] ?? 0) === 15 && $tela()['fichas'] === 45, 'missão do evento pagou 15 fichas');

// dia seguinte: tentativas voltam; vitória repetida dá só as fichas por vitória
db()->exec("UPDATE evento_chefe_prog SET dia = '2000-01-01' WHERE usuario_id = $uid");
$r = chamar($jar, 'partida', 'nova_chefe', ['chefe' => $c1['id'], 'slot' => 2]);
ok($r['ok'] ?? false, 'outro dia: tentativas voltaram');
$pr = $terminar((int)$r['partida']['id'], 1, 30);
ok(!($pr['chefe']['primeira'] ?? true) && $pr['chefe']['fichas'] === 10 && $pr['chefe']['carta'] === null, 'vitória repetida: só 10 fichas');
ok($tela()['fichas'] === 55, 'saldo 55 fichas');

// ---------- Loja do evento ----------
$lj = $tela()['loja'];
$itCarta = array_values(array_filter($lj, fn($i) => $i['tipo'] === 'carta'))[0];
$itMoedas = array_values(array_filter($lj, fn($i) => $i['tipo'] === 'moedas'))[0];
$antesEx = $tem($uid, $ex);
$r = chamar($jar, 'extras', 'evento_loja', ['id' => $itCarta['id']]);
ok(($r['ok'] ?? false) && $r['saldo'] === 15 && $tem($uid, $ex) === $antesEx + 1, 'loja: comprou a carta exclusiva por 40 fichas');
$r = chamar($jar, 'extras', 'evento_loja', ['id' => $itCarta['id']]);
ok(!$r['ok'] && str_contains($r['erro'] ?? '', 'máximo'), 'loja: limite de 1 por jogador');
$m0 = $moedas($uid);
chamar($jar, 'extras', 'evento_loja', ['id' => $itMoedas['id']]);
chamar($jar, 'extras', 'evento_loja', ['id' => $itMoedas['id']]);
chamar($jar, 'extras', 'evento_loja', ['id' => $itMoedas['id']]);
$r = chamar($jar, 'extras', 'evento_loja', ['id' => $itMoedas['id']]);
ok($moedas($uid) === $m0 + 1500 && !$r['ok'] && str_contains($r['erro'] ?? '', 'insuficientes'), 'loja: 3 compras de moedas e a 4ª sem fichas');
$adme = array_values(array_filter(chamar($adm, 'admin', 'eventos_tema')['eventos'] ?? [], fn($e) => $e['id'] === $eid))[0];
ok(($adme['numeros']['chefes'][$c1['id']]['venceram'] ?? 0) === 1 && ($adme['numeros']['fichas'] ?? 0) === 55, 'painel: quem venceu e fichas distribuídas');

// editar: tirar o chefe 2 e mudar o 1 mantém o progresso dele
$ev['id'] = $eid;
$ev['chefes'] = [['id' => $c1['id'], 'nome' => 'Rei dos Desenhos II'] + $chefe1];
$ev['loja'] = $adme['loja'];
$r = chamar($adm, 'admin', 'salvar_evento_tema', $ev);
$v = $tela();
ok($r['ok'] && count($v['chefes']) === 1 && $v['chefes'][0]['nome'] === 'Rei dos Desenhos II' && $v['chefes'][0]['vitorias'] === 2, 'editar: chefe tirado some, o outro guarda o progresso');
// editar sem mandar chefes/loja (formulário antigo) não apaga nada
unset($ev['chefes'], $ev['loja']);
chamar($adm, 'admin', 'salvar_evento_tema', $ev);
ok(count($tela()['chefes']) === 1 && count($tela()['loja']) === 2, 'salvar sem as listas não apaga chefes nem loja');

// ---------- Aba Evento da Loja (moedas): pacotes do evento e visuais à venda ----------
$avEx = (string)$q1("SELECT id FROM itens_visuais WHERE tipo = 'avatar' AND preco < 0 AND ativo = 1 ORDER BY id LIMIT 1");
$ev['pacotes'] = [['nome' => 'Pacote Só Desenhos', 'preco' => 300, 'qtd' => 5, 'garantia' => 'rara', 'so_evento' => true, 'animes' => [$desenhos[0]]],
    ['nome' => 'Pacote Mistura', 'preco' => 200, 'qtd' => 4, 'garantia' => 'rara', 'chance' => 50]];
$ev['visuais_venda'] = [['ref' => "avatar:$avEx", 'preco' => 700]];
ok(!chamar($adm, 'admin', 'salvar_evento_tema', ['visuais_venda' => [['ref' => 'avatar:nao-existe', 'preco' => 1]]] + $ev)['ok'], 'item à venda inexistente é recusado');
$r = chamar($adm, 'admin', 'salvar_evento_tema', $ev);
$adme = array_values(array_filter($r['eventos'] ?? [], fn($e) => $e['id'] === $eid))[0] ?? [];
ok($r['ok'] && count($adme['pacotes'] ?? []) === 2 && ($adme['pacotes'][0]['chance'] ?? 0) === 100 && count($adme['visuais_venda'] ?? []) === 1, 'painel: 2 pacotes (1 só do anime) e 1 avatar à venda: ' . ($r['erro'] ?? ''));
db()->exec("UPDATE eventos_tema SET inicio = NOW() - INTERVAL 1 MINUTE WHERE id = $eid"); // salvar de novo pôs o início no futuro
$lj = chamar($jar, 'loja', 'pacotes');
$evl = array_values(array_filter($lj['eventos_loja'] ?? [], fn($e) => $e['id'] === $eid))[0] ?? null;
ok($evl && count($evl['pacotes']) === 2 && count($evl['visuais']) === 1 && !$evl['visuais'][0]['tenho'], 'Loja: aba Evento com os 2 pacotes e o avatar');
$pSo = array_values(array_filter($lj['pacotes'], fn($p) => $p['id'] === $evl['pacotes'][0]))[0];
db()->exec("UPDATE usuarios SET moedas = moedas + 5000 WHERE id = $uid");
$tit = [];
for ($i = 0; $i < 3; $i++) {
    $ab = chamar($jar, 'loja', 'abrir', ['pacote' => $pSo['id']]);
    foreach ($ab['cartas'] ?? [] as $id) {
        $tit[] = catalogo()[$id]['titulo'];
    }
}
ok(count($tit) === 15 && array_unique($tit) === [$desenhos[0]], 'pacote "só do anime": as 15 cartas são de ' . $desenhos[0] . ' (' . implode(', ', array_unique($tit)) . ')');
$m0 = $moedas($uid);
$r = chamar($jar, 'loja', 'comprar_visual_evento', ['evento' => $eid, 'tipo' => 'avatar', 'id' => $avEx]);
ok(($r['ok'] ?? false) && $moedas($uid) === $m0 - 700 && (int)$q1("SELECT COUNT(*) FROM visuais WHERE usuario_id = $uid AND tipo = 'avatar' AND item = " . db()->quote($avEx)) === 1, 'comprou o avatar exclusivo do evento por 700 moedas: ' . ($r['erro'] ?? ''));
ok(!chamar($jar, 'loja', 'comprar_visual_evento', ['evento' => $eid, 'tipo' => 'avatar', 'id' => $avEx])['ok'], 'não compra o mesmo avatar duas vezes');

// fim do evento: loja fecha
db()->exec("UPDATE eventos_tema SET fim = NOW() - INTERVAL 1 MINUTE WHERE id = $eid");
$r = chamar($jar, 'extras', 'evento_loja', ['id' => $itMoedas['id']]);
ok(!$r['ok'] && str_contains($r['erro'] ?? '', 'fechada'), 'evento acabou: loja fechada');
$r = chamar($jar, 'partida', 'nova_chefe', ['chefe' => $c1['id'], 'slot' => 2]);
ok(!$r['ok'], 'evento acabou: chefe fechado');
$lj = chamar($jar, 'loja', 'pacotes');
ok(!array_filter($lj['eventos_loja'] ?? [], fn($e) => $e['id'] === $eid) && !array_filter($lj['pacotes'], fn($p) => ($p['evento'] ?? 0) === $eid), 'evento acabou: aba Evento e pacotes somem da Loja');
ok(!chamar($jar, 'loja', 'abrir', ['pacote' => $pSo['id']])['ok'], 'evento acabou: pacote do evento não abre');

// apagar leva tudo
$r = chamar($adm, 'admin', 'apagar_evento_tema', ['id' => $eid]);
ok($r['ok'] && !(int)$q1("SELECT COUNT(*) FROM evento_chefes WHERE evento_id = $eid") && !(int)$q1("SELECT COUNT(*) FROM evento_loja WHERE evento_id = $eid")
    && !(int)$q1("SELECT COUNT(*) FROM evento_fichas WHERE evento_id = $eid"), 'apagar o evento leva chefes, loja e fichas');
db()->exec('DELETE FROM colecao WHERE carta_id = ' . db()->quote($ex));
db()->exec('DELETE FROM cartas WHERE id = ' . db()->quote($ex));

echo $falhas ? "\n$falhas falha(s).\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
