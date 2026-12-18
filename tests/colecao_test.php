<?php
// Teste de estrelas (evoluir repetidas), álbuns por anime, missões diárias, sinergia, arenas/versos (visuais) e 6º atributo por anime.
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
$jar = tempnam(sys_get_temp_dir(), 'jar');
$r = chamar($jar, 'conta', 'cadastro', ['nome' => "Col$s", 'email' => "col$s@teste.com", 'senha' => 'segredo1']);
ok($r['ok'], 'cadastro');
$uid = $r['usuario']['id'];
$moedas0 = $r['usuario']['moedas'];
// ----- Capitã de boas-vindas: 3 sorteadas, o jogador escolhe 1 -----
$eu = chamar($jar, 'conta', 'eu');
$ops = $eu['capita_escolha'] ?? [];
$catC = catalogo();
ok(count($ops) === 3 && count(array_unique($ops)) === 3 && !array_filter($ops, fn($id) => empty($catC[$id]['mestra']) || $catC[$id]['raridade'] === 'divina'),
    'conta nova recebe 3 Capitãs diferentes para escolher (sem Divina): ' . implode(', ', $ops));
ok((chamar($jar, 'conta', 'eu')['capita_escolha'] ?? []) === $ops, 'recarregar não sorteia de novo');
$outra = current(array_filter(array_keys($catC), fn($id) => $catC[$id]['mestra'] && !in_array($id, $ops, true)));
ok(!chamar($jar, 'conta', 'escolher_capita', ['id' => $outra])['ok'], 'não dá para escolher Capitã fora das 3');
$r = chamar($jar, 'conta', 'escolher_capita', ['id' => $ops[1]]);
ok($r['ok'] && ($r['colecao'][$ops[1]] ?? 0) === 1, 'escolhe a 2ª e ela entra na coleção');
ok((chamar($jar, 'conta', 'eu')['capita_escolha'] ?? null) === [], 'depois de escolher, não pergunta mais');
ok(!chamar($jar, 'conta', 'escolher_capita', ['id' => $ops[0]])['ok'], 'não ganha uma segunda');
// pesos por raridade: em 300 sorteios, comuns saem mais que épicas
$cont = ['comum' => 0, 'epica' => 0];
for ($i = 0; $i < 300; $i++) {
    db()->prepare('UPDATE usuarios SET capita_ganha = 0, capita_opcoes = NULL WHERE id = ?')->execute([$uid]);
    $rar = $catC[capita_opcoes($uid)[0]]['raridade'];
    $cont[$rar] = ($cont[$rar] ?? 0) + 1;
}
db()->prepare('UPDATE usuarios SET capita_ganha = 1, capita_opcoes = NULL WHERE id = ?')->execute([$uid]);
ok($cont['comum'] > $cont['epica'] * 2, 'raridade pesa no sorteio: ' . json_encode($cont));

$m = chamar($jar, 'colecao', 'minha');
$deck = $m['deck'];

// ----- Estrelas -----
$alvo = $deck[0];
dar_carta($uid, $alvo, 8); // 9 cópias
$r = chamar($jar, 'colecao', 'evoluir', ['id' => $alvo]);
ok($r['ok'] && $r['estrelas'] === 2 && $r['colecao'][$alvo] === 7, 'fusão: 3 iguais viram 1 de 1★ (gasta 2 repetidas)');
$r = chamar($jar, 'colecao', 'evoluir', ['id' => $alvo]);
ok($r['ok'] && $r['estrelas'] === 3 && $r['colecao'][$alvo] === 1, 'fusão: 3 de 1★ viram 1 de 2★ (9 cópias no total)');
$r = chamar($jar, 'colecao', 'evoluir', ['id' => $alvo]);
ok(!$r['ok'] && str_contains($r['erro'], 'repetida'), 'sem repetidas suficientes não evolui');
ok(chamar($jar, 'colecao', 'minha')['estrelas'][$alvo] === 3, 'coleção mostra as estrelas');
dar_carta($uid, 'shanks', 4); // lendária: 2 em 2 (4 cópias = 2★)
$r = chamar($jar, 'colecao', 'evoluir', ['id' => 'shanks']);
ok($r['ok'] && $r['estrelas'] === 2 && $r['colecao']['shanks'] === 3, 'lendária: 2 iguais viram 1 de 1★');
$r = chamar($jar, 'colecao', 'evoluir', ['id' => 'shanks']);
ok($r['ok'] && $r['estrelas'] === 3 && $r['colecao']['shanks'] === 1, 'lendária: 2 de 1★ viram 1 de 2★ (4 cópias)');
$r = chamar($jar, 'colecao', 'vender_repetidas', []);
ok($r['ok'] && chamar($jar, 'colecao', 'minha')['estrelas'][$alvo] === 3, 'vender repetidas não tira estrelas');

// ----- Álbum -----
$al = chamar($jar, 'colecao', 'albuns')['albuns'];
$al = array_values(array_filter($al, fn($a) => $a["tipo"] === "anime"));
usort($al, fn($a, $b) => $a["total"] <=> $b["total"]);
$menor = $al[0];
ok(count($al) >= 60 && !$menor['completo'] && $menor['premio'] === $menor['total'] * 60, "álbuns por anime ({$menor['anime']}: {$menor['total']} cartas, prêmio {$menor['premio']})");
$todosAl = chamar($jar, 'colecao', 'albuns')['albuns'];
$aka = array_values(array_filter($todosAl, fn($a) => $a['anime'] === 'grupo:Akatsuki'))[0] ?? null;
ok($aka && $aka['tipo'] === 'grupo' && $aka['total'] >= 10 && $aka['premio'] === $aka['total'] * 20 && count($aka['animes']) >= 1, 'álbum do grupo Akatsuki: ' . ($aka['total'] ?? 0) . ' cartas, 20 moedas por carta');
ok(!chamar($jar, 'colecao', 'resgatar_album', ['anime' => 'grupo:Akatsuki'])['ok'], 'álbum de grupo incompleto não paga');
$r = chamar($jar, 'colecao', 'resgatar_album', ['anime' => $menor['anime']]);
ok(!$r['ok'], 'álbum incompleto não paga');
foreach ($menor['faltam'] as $id) {
    dar_carta($uid, $id);
}
$antes = chamar($jar, 'conta', 'eu')['usuario']['moedas'];
$r = chamar($jar, 'colecao', 'resgatar_album', ['anime' => $menor['anime']]);
ok($r['ok'] && $r['usuario']['moedas'] === $antes + $menor['premio'], 'álbum completo paga o prêmio');
ok(!chamar($jar, 'colecao', 'resgatar_album', ['anime' => $menor['anime']])['ok'], 'prêmio do álbum só uma vez');

// ----- Missões diárias -----
$d = chamar($jar, 'extras', 'missoes')['diarias'];
ok(count($d) === 4 && count(array_filter($d, fn($x) => $x['bau'])) === 1, 'missões diárias: 3 do dia + baú');
ok(count($d) === count(chamar($jar, 'extras', 'missoes')['diarias']), 'diárias não são sorteadas de novo no mesmo dia');
// Força uma diária conhecida para testar o progresso.
db()->prepare("UPDATE diarias SET objetivo = 'jogar', meta = 1, progresso = 0, resgatada = 0 WHERE usuario_id = ? AND idx = 1")->execute([$uid]);
db()->prepare("UPDATE diarias SET objetivo = 'rodadas', meta = 3, progresso = 0, resgatada = 0 WHERE usuario_id = ? AND idx = 2")->execute([$uid]);
ok(!chamar($jar, 'extras', 'resgatar_diaria', ['idx' => 1])['ok'], 'diária incompleta não paga');

// ----- Partida com arena, sinergia e estrelas -----
$cat = catalogo();
$col = colecao($uid);
// Deck com 4 cartas do mesmo anime (sinergia) + a carta evoluída.
$anime = $cat[$alvo]['titulo'];
$mesmo = array_values(array_filter(array_keys($cat), fn($id) => $cat[$id]['titulo'] === $anime && $id !== $alvo && !$cat[$id]['mestra']));
foreach (array_slice($mesmo, 0, 3) as $id) {
    dar_carta($uid, $id);
}
$novo = array_merge([$alvo], array_slice($mesmo, 0, 3));
// Completa com outras cartas da coleção.
$resto = array_values(array_filter(array_keys($col), fn($id) => isset($cat[$id]) && !in_array($id, $novo, true) && $cat[$id]['titulo'] !== $anime && !$cat[$id]['mestra']));
foreach ($resto as $id) {
    if (count($novo) < 12) {
        $novo[] = $id;
    }
}
// Capitã: no máximo 1 por deck e custa pontos a mais.
$caps = array_slice(array_values(array_filter(array_keys($cat), fn($id) => $cat[$id]['mestra'] && $cat[$id]['raridade'] === 'comum')), 0, 2);
foreach ($caps as $id) {
    dar_carta($uid, $id);
}
$r = chamar($jar, 'colecao', 'salvar_deck', ['cartas' => array_merge($caps, array_slice($novo, 2))]);
ok(!$r['ok'] && str_contains($r['erro'] ?? '', 'Mestre'), 'deck com 2 Capitãs é recusado: ' . ($r['erro'] ?? ''));
$r = chamar($jar, 'colecao', 'salvar_deck', ['cartas' => $novo]);
ok($r['ok'], 'salva deck com 4 cartas de ' . $anime . ' ' . ($r['erro'] ?? ''));
// Pontos do deck (teto 50): 12 épicas custam 60 e são recusadas.
$caras = array_slice(array_values(array_filter(array_keys($cat), fn($id) => $cat[$id]['raridade'] === 'epica' && !$cat[$id]['mestra'])), 0, 12);
foreach ($caras as $id) {
    dar_carta($uid, $id);
}
$r = chamar($jar, 'colecao', 'salvar_deck', ['cartas' => $caras]);
ok(!$r['ok'] && str_contains($r['erro'] ?? '', 'pontos'), 'deck com 12 épicas (60 pontos) é recusado: ' . ($r['erro'] ?? ''));
// A conta ganha as cartas mais fortes do jogo (como o admin com todas as cartas).
$topo = array_values(array_filter(array_keys($cat), fn($id) => in_array($cat[$id]['raridade'], ['lendaria', 'mitica', 'divina'], true)));
foreach ($topo as $id) {
    dar_carta($uid, $id);
}
$auto = chamar($jar, 'colecao', 'deck_automatico', null, [])['deck'] ?? [];
$capsAuto = count(array_filter($auto, fn($id) => $cat[$id]['mestra']));
$ptsAuto = deck_pontos($auto);
ok(count($auto) === 12 && $capsAuto <= 1, 'Montar o mais forte preenche as 12 cartas (' . count($auto) . ', Capitãs: ' . $capsAuto . ')');
ok($ptsAuto <= deck_pontos_max() && $ptsAuto >= deck_pontos_max() - 2, "Montar o mais forte usa quase todos os pontos sem passar ($ptsAuto/" . deck_pontos_max() . ')');
$cem = count(array_filter($auto, fn($id) => max($cat[$id]['valores']) >= 99));
ok($cem <= 6, "o deck mais forte não tem mais 12 cartas com atributo 99 ($cem)");
ok(chamar($jar, 'colecao', 'salvar_deck', ['cartas' => $auto])['ok'], 'o deck montado automaticamente pode ser salvo');
$r = chamar($jar, 'colecao', 'salvar_deck', ['cartas' => $novo]);
$r = chamar($jar, 'partida', 'nova_ia', ['nivel' => 'normal']);
$r = chamar($jar, 'partida', 'parimpar', ['id' => $r['partida']['id'], 'escolha' => 'par', 'numero' => 1]);
$p = $r['partida'];
$g = $p['jogo'];
ok(!isset($g['arena']) && !empty($g['visual']['arena']['nome']), 'arena é só visual: ' . ($g['visual']['arena']['icone'] ?? '') . ' ' . ($g['visual']['arena']['nome'] ?? ''));
ok(in_array($g['visual']['arena_minha']['id'], ['budokai', 'konoha', 'shibuya'], true), 'na "Aleatória" só aparecem arenas que o jogador tem');
ok(($g['visual']['arena_dono'] === 'eu') === $g['minha_vez'] && $g['visual']['arena']['id'] === ($g['minha_vez'] ? $g['visual']['arena_minha'] : $g['visual']['arena_dele'])['id'],
    'o fundo é a arena de quem escolhe (' . $g['visual']['arena_dono'] . ')');
ok($g['visual']['verso_meu']['id'] === 'kame' && $g['visual']['verso_dele']['id'] === 'ia', 'versos: kame (meu) e do computador');
ok(!empty($g['carta']['visual']['sexto']), '6º atributo com nome do anime na carta: ' . ($g['carta']['visual']['sexto'] ?? '?'));
ok(($g['sinergia'][$anime] ?? 0) === 1, "sinergia de $anime com 4 cartas: +1% (3 a 5 cartas)");
$est = json_decode((string)db()->query('SELECT estado FROM partidas WHERE id = ' . (int)$p['id'])->fetchColumn(), true);
ok(($est['estrelas']['1'][$alvo] ?? 0) === 3, 'a carta fundida entra na partida com 2★ (nível 3)');
// Garante que o jogador escolhe a 1ª rodada (se o computador ganhar todas, ele nunca escolheria).
$est['vez'] = 1;
db()->prepare('UPDATE partidas SET estado = ? WHERE id = ?')->execute([json_encode($est), (int)$p['id']]);
$p = chamar($jar, 'partida', 'estado', null, ['id' => $p['id']])['partida'];
$viuEnergia = false;
for ($i = 0; $i < 400 && !$p['jogo']['fim']; $i++) {
    if ($p['jogo']['minha_vez']) {
        $vals = $p['jogo']['carta']['valores'];
        arsort($vals);
        $r = chamar($jar, 'partida', 'jogar', ['id' => $p['id'], 'atributo' => 'espirito']);
        if (!$r['ok']) {
            ok(false, 'jogada recusada: ' . $r['erro']);
            break;
        }
        $p = $r['partida'];
        $u = $p['jogo']['ultima'] ?? null;
        $viuEnergia = $viuEnergia || ($u && $u['atributo'] === 'espirito' && !empty($u['minha']['visual']['sexto']) && !empty($u['dele']['visual']['sexto'])
            && !isset($u['extras_meu']['arena']));
    } else {
        $p = chamar($jar, 'partida', 'estado', null, ['id' => $p['id']])['partida'];
    }
}
ok((bool)$p['jogo']['fim'], 'partida termina');
ok($viuEnergia, 'rodada no 6º atributo compara a energia dos dois animes, sem bônus de arena');
$d = chamar($jar, 'extras', 'missoes')['diarias'];
$porIdx = array_column($d, null, 'idx');
ok($porIdx[1]['progresso'] === 1, 'diária "jogar" avança com a partida');
$r = chamar($jar, 'extras', 'resgatar_diaria', ['idx' => 1]);
ok($r['ok'] && $r['moedas'] > 0, 'resgata a diária');
ok(!chamar($jar, 'extras', 'resgatar_diaria', ['idx' => 1])['ok'], 'diária só paga uma vez');
$porIdx = array_column($r['diarias'], null, 'idx');
ok($porIdx[0]['progresso'] === 1 && !chamar($jar, 'extras', 'resgatar_diaria', ['idx' => 0])['ok'], 'baú conta 1 de 3 e ainda não abre');
ok(chamar($jar, 'extras', 'novidades')['ok'], 'novidades do início funcionam com as diárias');

// ----- Raridades: 7 níveis e Pacote Lendário -----
$cat2 = array_column(chamar($jar, 'colecao', 'catalogo')['cartas'], null, 'id');
$porRar = array_count_values(array_column($cat2, 'raridade'));
ok(($porRar['divina'] ?? 0) >= 5 && ($porRar['divina'] ?? 0) < ($porRar['mitica'] ?? 0) && ($porRar['mitica'] ?? 0) < ($porRar['lendaria'] ?? 0),
    'Divina < Mítica < Lendária em quantidade de cartas (' . ($porRar['divina'] ?? 0) . '/' . ($porRar['mitica'] ?? 0) . '/' . ($porRar['lendaria'] ?? 0) . ')');
ok($cat2['goku-instinto-superior']['raridade'] === 'divina' && $cat2['bills']['raridade'] === 'mitica', 'Goku Instinto Superior é Divina e Bills é Mítica');
db()->prepare('UPDATE usuarios SET moedas = 3000 WHERE id = ?')->execute([$uid]);
$r = chamar($jar, 'loja', 'abrir', ['pacote' => 'lendario']);
$rs = array_map(fn($id) => $cat2[$id]['raridade'], $r['cartas'] ?? []);
ok($r['ok'] && count($rs) === 5 && array_intersect($rs, ['lendaria', 'mitica', 'divina']), 'Pacote Lendário garante uma lendária ou melhor: ' . implode(', ', $rs));

// ----- Arenas e versos (Loja) -----
$v = chamar($jar, 'loja', 'visuais');
$arenas = array_column($v['arenas'], null, 'id');
$versos = array_column($v['versos'], null, 'id');
ok($arenas['budokai']['tenho'] && !$arenas['muralha']['tenho'] && $v['escolha']['arena'] === 'aleatoria', 'arenas grátis já vêm, as outras ficam na Loja');
ok($versos['kame']['usando'] && $versos['akatsuki']['tenho'] && !$versos['esferas']['tenho'], 'versos: kame em uso, akatsuki grátis, esferas bloqueado');
ok(!chamar($jar, 'loja', 'usar_visual', ['tipo' => 'arena', 'id' => 'muralha'])['ok'], 'não usa arena que não comprou');
db()->prepare('UPDATE usuarios SET moedas = 10 WHERE id = ?')->execute([$uid]);
$r = chamar($jar, 'loja', 'comprar_visual', ['tipo' => 'arena', 'id' => 'muralha']);
ok(!$r['ok'] && str_contains($r['erro'], 'insuficientes'), 'sem moedas não compra');
db()->prepare('UPDATE usuarios SET moedas = 2000 WHERE id = ?')->execute([$uid]);
$r = chamar($jar, 'loja', 'comprar_visual', ['tipo' => 'arena', 'id' => 'muralha']);
ok($r['ok'] && $r['escolha']['arena'] === 'muralha' && $r['usuario']['moedas'] === 2000 - $arenas['muralha']['preco'], 'compra a arena e já usa');
ok(!chamar($jar, 'loja', 'comprar_visual', ['tipo' => 'arena', 'id' => 'muralha'])['ok'], 'não compra duas vezes');
$r = chamar($jar, 'loja', 'comprar_visual', ['tipo' => 'verso', 'id' => 'esferas']);
ok($r['ok'] && $r['escolha']['verso'] === 'esferas', 'compra o verso esferas');
ok(chamar($jar, 'loja', 'usar_visual', ['tipo' => 'verso', 'id' => 'akatsuki'])['ok'], 'troca para o verso akatsuki (grátis)');
$r = chamar($jar, 'partida', 'nova_ia', ['nivel' => 'facil']);
$g = $r['partida']['jogo'];
ok($g['visual']['arena_minha']['id'] === 'muralha' && $g['visual']['verso_meu']['id'] === 'akatsuki', 'a partida usa a arena e o verso escolhidos');
chamar($jar, 'partida', 'desistir', ['id' => $r['partida']['id']]);

echo $falhas ? "\n$falhas teste(s) falharam.\n" : "\nTodos os testes passaram.\n";
exit($falhas ? 1 : 0);
