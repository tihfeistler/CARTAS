<?php
// Crossover: o que um evento temático pode ter além do pacote e das missões, tudo criado no painel.
// - Chefes do evento: partida contra o computador com regras próprias (as do Modo História + "forte"), deck do chefe
//   escolhido pelo admin (o resto completa sozinho), regra de entrada para o deck do jogador (só cartas de tais
//   animes/desenhos, de tais classes, até tal raridade, de tais elementos), tentativas por dia e prêmios.
// - Fichas do evento: moeda que só vale durante o evento (vem dos chefes e das missões do evento).
// - Loja do evento: cartas (inclusive as exclusivas de evento), arenas/versos/avatares e moedas, pagos com fichas.
// A partida do chefe usa o estado 'historia' (mesmo motor de regras, falas e tela) com 'crossover' => [evento, chefe].
declare(strict_types=1);

require_once __DIR__ . '/cartas.php';
require_once __DIR__ . '/historia.php';
require_once __DIR__ . '/decks.php';
require_once __DIR__ . '/eventos_tema.php';

const CX_TIPOS_REGRA = ['bonus', 'forte', 'bloqueio', 'invertido', 'casa', 'elemento', 'energia', 'sem_capita', 'sem_golpe'];
const CX_REGRA_ATRIB = ['bonus', 'bloqueio', 'invertido']; // regras que precisam de um atributo
const CX_LOJA_TIPOS = ['carta', 'item', 'moedas'];
const CX_MAX_CHEFES = 8;
const CX_MAX_LOJA = 16;

/** Nome e emblema das fichas de um evento. */
function cx_ficha(array $ev): array
{
    return ['nome' => ($ev['ficha_nome'] ?? '') ?: 'Fichas', 'emblema' => ($ev['ficha_emblema'] ?? '') ?: '🎟️'];
}

function cx_json($v): array
{
    return is_array($v) ? $v : (json_decode((string)$v, true) ?: []);
}

/** Regras do chefe com o texto explicando (o nome do 6º atributo vem do 1º anime do evento). */
function cx_regras(array $regras, string $anime): array
{
    return array_map(fn($r) => $r + ['texto' => hist_regra_texto($r, $anime)], array_values(array_filter($regras, fn($r) => isset($r['tipo']))));
}

function cx_formatar_chefe(array $r, string $anime = ''): array
{
    $ent = cx_json($r['entrada'] ?? null) + ['animes' => [], 'classes' => [], 'raridade_max' => '', 'elementos' => [], 'minimo' => 0];
    return ['id' => (int)$r['id'], 'evento_id' => (int)$r['evento_id'], 'ordem' => (int)$r['ordem'], 'nome' => $r['nome'], 'lider' => $r['lider'],
        'intro' => $r['intro'], 'derrota' => $r['derrota'], 'nivel' => $r['nivel'], 'estrelas' => (int)$r['estrelas'],
        'deck' => array_values(cx_json($r['deck'] ?? null)), 'regras' => cx_regras(cx_json($r['regras'] ?? null), $anime), 'entrada' => $ent,
        'entrada_texto' => cx_entrada_texto($ent), 'tentativas_dia' => (int)$r['tentativas_dia'], 'em_ordem' => (bool)$r['em_ordem'],
        'premio_moedas' => (int)$r['premio_moedas'], 'premio_carta' => $r['premio_carta'] ?: null, 'premio_item' => et_item($r['premio_item'] ?? null),
        'premio_fichas' => (int)$r['premio_fichas'], 'fichas_vitoria' => (int)$r['fichas_vitoria'], 'ativo' => (bool)$r['ativo']];
}

/** Chefes de um evento, na ordem. */
function cx_chefes(int $eid, bool $soAtivos = true): array
{
    $st = db()->prepare('SELECT c.*, e.animes ev_animes FROM evento_chefes c JOIN eventos_tema e ON e.id = c.evento_id
        WHERE c.evento_id = ?' . ($soAtivos ? ' AND c.ativo = 1' : '') . ' ORDER BY c.ordem, c.id');
    $st->execute([$eid]);
    return array_map(fn($r) => cx_formatar_chefe($r, (string)(cx_json($r['ev_animes'])[0] ?? '')), $st->fetchAll());
}

// ---------- Regra de entrada (que deck o jogador pode usar) ----------

/** A carta cumpre a regra de entrada? Cada filtro preenchido precisa valer. */
function cx_carta_cabe(array $c, array $ent): bool
{
    if ($ent['animes'] && !in_array($c['titulo'], $ent['animes'], true)) {
        return false;
    }
    if ($ent['classes'] && !array_intersect($c['tags'], $ent['classes'])) {
        return false;
    }
    if ($ent['raridade_max'] !== '' && array_search($c['raridade'], RARIDADES, true) > array_search($ent['raridade_max'], RARIDADES, true)) {
        return false;
    }
    if ($ent['elementos'] && !in_array($c['elemento'], $ent['elementos'], true)) {
        return false;
    }
    return true;
}

function cx_tem_entrada(array $ent): bool
{
    return $ent['animes'] || $ent['classes'] || $ent['raridade_max'] !== '' || $ent['elementos'];
}

/** Quantas cartas do deck precisam cumprir a regra (0 = todas). */
function cx_minimo(array $ent): int
{
    $tam = (int)config('tamanho_deck');
    return (int)$ent['minimo'] > 0 ? min($tam, (int)$ent['minimo']) : $tam;
}

function cx_entrada_texto(array $ent): string
{
    if (!cx_tem_entrada($ent)) {
        return '';
    }
    $rar = ['comum' => 'Comum', 'incomum' => 'Incomum', 'rara' => 'Rara', 'epica' => 'Épica', 'lendaria' => 'Lendária', 'mitica' => 'Mítica', 'divina' => 'Divina'];
    $p = [];
    $desenhos = config('desenhos') ?? [];
    if ($ent['animes'] && $desenhos && !array_diff($ent['animes'], $desenhos) && !array_diff($desenhos, $ent['animes'])) { // exatamente todos os estúdios
        $p[] = 'de desenhos animados';
    } elseif ($ent['animes']) {
        $p[] = 'de ' . (count($ent['animes']) > 4 ? count($ent['animes']) . ' coleções (' . implode(', ', array_slice($ent['animes'], 0, 3)) . '...)' : implode(', ', $ent['animes']));
    }
    if ($ent['classes']) {
        $p[] = 'da classe ' . implode(' ou ', $ent['classes']);
    }
    if ($ent['elementos']) {
        $p[] = 'de ' . implode(' ou ', $ent['elementos']);
    }
    if ($ent['raridade_max'] !== '') {
        $p[] = 'até ' . ($rar[$ent['raridade_max']] ?? $ent['raridade_max']);
    }
    $tam = (int)config('tamanho_deck');
    $min = cx_minimo($ent);
    return ($min >= $tam ? 'Deck só com cartas ' : "Pelo menos $min das $tam cartas do deck ") . implode(', ', $p) . '.';
}

/** Mensagem de erro se o deck não vale para o chefe (null = pode jogar). */
function cx_entrada_erro(array $deck, array $ent): ?string
{
    if (!cx_tem_entrada($ent)) {
        return null;
    }
    $cat = catalogo();
    $ok = count(array_filter($deck, fn($id) => isset($cat[$id]) && cx_carta_cabe($cat[$id], $ent)));
    $min = cx_minimo($ent);
    return $ok >= $min ? null : cx_entrada_texto($ent) . " Seu deck tem $ok que valem (precisa de $min).";
}

// ---------- Deck do chefe ----------

/**
 * Deck do chefe: a carta líder, as cartas escolhidas no painel e o resto completado sozinho com cartas que cumprem a
 * regra de entrada (o chefe joga com o mesmo tema), senão dos animes do evento, na faixa de força do nível.
 */
function cx_deck_chefe(array $ch, array $animesEvento): array
{
    $cat = catalogo();
    $tam = (int)config('tamanho_deck');
    $deck = [];
    $mestres = 0;
    foreach (array_merge([$ch['lider']], $ch['deck']) as $id) {
        if (count($deck) < $tam && isset($cat[$id]) && !in_array($id, $deck, true)) {
            $deck[] = $id;
            $mestres += $cat[$id]['mestra'] ? 1 : 0;
        }
    }
    $ent = $ch['entrada'];
    $sorteio = array_values(array_filter(catalogo_sorteio(), fn($c) => !$c['mestra'] && !in_array($c['id'], $deck, true)));
    $temas = [
        cx_tem_entrada($ent) ? array_values(array_filter($sorteio, fn($c) => cx_carta_cabe($c, $ent))) : [],
        $animesEvento ? array_values(array_filter($sorteio, fn($c) => in_array($c['titulo'], $animesEvento, true))) : [],
        $sorteio,
    ];
    foreach ($temas as $pool) {
        if (count($deck) >= $tam) {
            break;
        }
        $pool = array_values(array_filter($pool, fn($c) => !in_array($c['id'], $deck, true)));
        usort($pool, fn($x, $y) => poder_carta($x) <=> poder_carta($y));
        $n = count($pool);
        $falta = $tam - count($deck);
        if ($n > $falta * 2) { // dá para escolher pela força do nível
            $pool = match ($ch['nivel']) {
                'facil' => array_slice($pool, 0, max($falta, intdiv($n, 2))),
                'dificil' => array_slice($pool, -max($falta, intdiv($n, 2))),
                default => array_slice($pool, intdiv($n, 4), max($falta, intdiv($n, 2))),
            };
        }
        shuffle($pool);
        foreach (array_slice($pool, 0, $falta) as $c) {
            $deck[] = $c['id'];
        }
    }
    shuffle($deck);
    return $deck;
}

// ---------- Progresso do jogador ----------

/** Progresso do jogador nos chefes: chefe_id => linha (tentativas zeradas se o dia virou). */
function cx_progresso(int $uid, array $ids): array
{
    if (!$ids) {
        return [];
    }
    $st = db()->prepare('SELECT * FROM evento_chefe_prog WHERE usuario_id = ? AND chefe_id IN (' . implode(',', array_map('intval', $ids)) . ')');
    $st->execute([$uid]);
    $r = [];
    $hoje = hoje();
    foreach ($st as $l) {
        $l['tentativas_hoje'] = $l['dia'] === $hoje ? (int)$l['tentativas'] : 0;
        $r[(int)$l['chefe_id']] = $l;
    }
    return $r;
}

function cx_saldo(int $uid, int $eid): int
{
    $st = db()->prepare('SELECT saldo FROM evento_fichas WHERE usuario_id = ? AND evento_id = ?');
    $st->execute([$uid, $eid]);
    return (int)$st->fetchColumn();
}

function cx_dar_fichas(int $uid, int $eid, int $n): void
{
    if ($n > 0) {
        db()->prepare('INSERT INTO evento_fichas (usuario_id, evento_id, saldo, ganhas) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE saldo = saldo + VALUES(saldo), ganhas = ganhas + VALUES(ganhas)')->execute([$uid, $eid, $n, $n]);
    }
}

/** Os chefes de um evento para a tela do jogador: situação, tentativas e se cada deck dele vale. */
function cx_chefes_jogador(int $uid, array $ev, bool $ativo): array
{
    $chefes = cx_chefes($ev['id']);
    $prog = cx_progresso($uid, array_column($chefes, 'id'));
    $decks = $ativo && $chefes ? array_values(array_filter(dk_lista($uid), fn($d) => $d['valido'])) : [];
    $r = [];
    $anteriorVencido = true;
    foreach ($chefes as $ch) {
        $p = $prog[$ch['id']] ?? null;
        $venc = (int)($p['vitorias'] ?? 0);
        $ch['vitorias'] = $venc;
        $ch['derrotas'] = (int)($p['derrotas'] ?? 0);
        $ch['melhor'] = (int)($p['estrelas'] ?? 0);
        $ch['tentativas_hoje'] = (int)($p['tentativas_hoje'] ?? 0);
        $ch['restam'] = $ch['tentativas_dia'] ? max(0, $ch['tentativas_dia'] - $ch['tentativas_hoje']) : null;
        $ch['bloqueado'] = $ch['em_ordem'] && !$anteriorVencido;
        $ch['decks'] = array_map(fn($d) => ['slot' => $d['slot'], 'nome' => $d['nome'], 'forca' => $d['forca'], 'ativo' => $d['ativo'],
            'erro' => cx_entrada_erro($d['cartas'], $ch['entrada'])], $decks);
        $anteriorVencido = $venc > 0;
        $r[] = $ch;
    }
    return $r;
}

/** Confere tudo, conta a tentativa e devolve [deck do jogador, deck do chefe, nível, extras da partida]. */
function cx_preparar(int $uid, int $chefeId, int $slot): array
{
    $st = db()->prepare('SELECT * FROM evento_chefes WHERE id = ? AND ativo = 1');
    $st->execute([$chefeId]);
    $row = $st->fetch();
    $ev = null;
    foreach ($row ? et_ativos() : [] as $e) {
        $ev = $e['id'] === (int)$row['evento_id'] ? $e : $ev;
    }
    if (!$row || !$ev) {
        falhar('Este chefe não está disponível (o evento acabou ou ainda não começou).');
    }
    $lista = cx_chefes_jogador($uid, $ev, true);
    $ch = array_values(array_filter($lista, fn($c) => $c['id'] === $chefeId))[0] ?? null;
    if (!$ch) {
        falhar('Chefe não encontrado.');
    }
    if ($ch['bloqueado']) {
        falhar('Vença o chefe anterior primeiro.');
    }
    if ($ch['restam'] === 0) {
        falhar('Você já usou as ' . $ch['tentativas_dia'] . ' tentativas de hoje contra este chefe. Volte amanhã!');
    }
    if ($slot <= 0) {
        [, $slot] = dk_info($uid);
    }
    $meu = dk_cartas_para_jogar($uid, $slot);
    if ($erro = cx_entrada_erro($meu, $ch['entrada'])) {
        falhar("Regra de entrada do chefe: $erro");
    }
    $hoje = hoje();
    db()->prepare('INSERT INTO evento_chefe_prog (usuario_id, chefe_id, dia, tentativas) VALUES (?, ?, ?, 1)
        ON DUPLICATE KEY UPDATE tentativas = IF(dia = VALUES(dia), tentativas + 1, 1), dia = VALUES(dia)')->execute([$uid, $chefeId, $hoje]);
    $deckChefe = cx_deck_chefe($ch, $ev['animes']);
    $anime = (string)($ev['animes'][0] ?? '');
    $nomeLider = catalogo()[$ch['lider']]['nome'] ?? $ch['nome'];
    $extra = ['historia' => ['anime' => $anime, 'fase' => 1, 'total' => 1, 'chefe' => true, 'lider' => $ch['lider'],
        'nome' => '⚔️ ' . $ch['nome'], 'regras' => $ch['regras'], 'fala' => $ch['intro'] ?: "$nomeLider espera por você.",
        'fala_derrota' => $ch['derrota'], 'crossover' => ['evento' => $ev['id'], 'chefe' => $ch['id'], 'evento_nome' => $ev['nome'], 'emblema' => $ev['emblema']]]];
    foreach ($ch['regras'] as $rg) {
        if ($rg['tipo'] === 'energia') { // o chefe começa com a energia cheia
            $en = regras_dados()['energia'] ?? [];
            $extra['energia'] = ['1' => (int)($en['inicial'] ?? 1), '2' => (int)($en['maximo'] ?? 5)];
        }
    }
    if ($ch['estrelas'] > 1) { // as cartas do chefe com estrelas (as suas continuam com as suas)
        $est = estrelas($uid);
        $extra['estrelas'] = ['1' => array_filter(array_intersect_key($est, array_flip($meu)), fn($n) => $n > 1), '2' => array_fill_keys($deckChefe, $ch['estrelas'])];
    }
    return [$meu, $deckChefe, $ch['nivel'], $extra];
}

/** Fim da partida contra o chefe (lado 1). 1ª vitória: os prêmios do chefe; depois, as fichas por vitória. */
function cx_resultado(int $uid, array $h, bool $venceu, int $estrelas): array
{
    $cid = (int)$h['crossover']['chefe'];
    $eid = (int)$h['crossover']['evento'];
    $st = db()->prepare('SELECT * FROM evento_chefes WHERE id = ?');
    $st->execute([$cid]);
    $row = $st->fetch();
    if (!$row) {
        return ['venceu' => $venceu];
    }
    $ch = cx_formatar_chefe($row);
    $st = db()->prepare('SELECT vitorias, estrelas FROM evento_chefe_prog WHERE usuario_id = ? AND chefe_id = ? FOR UPDATE');
    $st->execute([$uid, $cid]);
    $p = $st->fetch() ?: ['vitorias' => 0, 'estrelas' => 0];
    if (!$venceu) {
        db()->prepare('INSERT INTO evento_chefe_prog (usuario_id, chefe_id, derrotas) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE derrotas = derrotas + 1')->execute([$uid, $cid]);
        return ['venceu' => false];
    }
    $primeira = (int)$p['vitorias'] === 0;
    db()->prepare('INSERT INTO evento_chefe_prog (usuario_id, chefe_id, vitorias, estrelas, primeira) VALUES (?, ?, 1, ?, NOW())
        ON DUPLICATE KEY UPDATE vitorias = vitorias + 1, estrelas = GREATEST(estrelas, VALUES(estrelas)), primeira = COALESCE(primeira, NOW())')
        ->execute([$uid, $cid, $estrelas]);
    $r = ['venceu' => true, 'primeira' => $primeira, 'estrelas' => $estrelas, 'melhor' => max($estrelas, (int)$p['estrelas']),
        'moedas' => 0, 'carta' => null, 'item' => null, 'fichas' => 0];
    if ($primeira) {
        $r['moedas'] = $ch['premio_moedas'];
        if ($ch['premio_carta'] && isset(catalogo()[$ch['premio_carta']])) {
            dar_carta($uid, $ch['premio_carta']);
            $r['carta'] = $ch['premio_carta'];
        }
        if ($ch['premio_item'] && visual_dar($uid, $ch['premio_item']['tipo'], $ch['premio_item']['id'])) {
            $r['item'] = $ch['premio_item'];
        }
        $r['fichas'] = $ch['premio_fichas'];
    } else {
        $r['fichas'] = $ch['fichas_vitoria'];
    }
    cx_dar_fichas($uid, $eid, $r['fichas']);
    $ev = db()->query('SELECT * FROM eventos_tema WHERE id = ' . $eid)->fetch();
    $r['ficha'] = $ev ? cx_ficha($ev) : cx_ficha([]);
    $r['saldo'] = cx_saldo($uid, $eid);
    return $r;
}

/** Missões do evento "enfrentar/vencer chefes" (só as do evento do chefe). */
function cx_registrar_missoes(int $uid, int $eid, bool $venceu): void
{
    $st = db()->prepare("INSERT INTO missoes_progresso (usuario_id, missao_id, progresso)
        SELECT ?, id, 1 FROM missoes WHERE ativa = 1 AND objetivo = ? AND evento_id = ? AND inicio <= NOW() AND (fim IS NULL OR fim > NOW())
        ON DUPLICATE KEY UPDATE progresso = progresso + 1");
    foreach ($venceu ? ['enfrentar_chefe', 'vencer_chefe'] : ['enfrentar_chefe'] as $o) {
        $st->execute([$uid, $o, $eid]);
    }
}

// ---------- Loja do evento ----------

function cx_formatar_loja(array $r): array
{
    $it = ['id' => (int)$r['id'], 'evento_id' => (int)$r['evento_id'], 'ordem' => (int)$r['ordem'], 'tipo' => $r['tipo'], 'ref' => $r['ref'],
        'qtd' => (int)$r['qtd'], 'preco' => (int)$r['preco'], 'limite' => (int)$r['limite']];
    if ($r['tipo'] === 'item') {
        $it['item'] = et_item($r['ref']);
    }
    return $it;
}

function cx_loja(int $eid, int $uid = 0): array
{
    $st = db()->prepare('SELECT l.*, COALESCE(c.qtd, 0) compradas FROM evento_loja l LEFT JOIN evento_loja_compras c ON c.item_id = l.id AND c.usuario_id = ?
        WHERE l.evento_id = ? ORDER BY l.ordem, l.id');
    $st->execute([$uid, $eid]);
    $r = [];
    foreach ($st as $l) {
        $it = cx_formatar_loja($l);
        if ($it['tipo'] === 'item' && !$it['item']) {
            continue; // item apagado do painel
        }
        $it['compradas'] = (int)$l['compradas'];
        $it['esgotado'] = $it['limite'] > 0 && $it['compradas'] >= $it['limite'];
        $r[] = $it;
    }
    return $r;
}

/** Compra na loja do evento com fichas (só enquanto o evento está ativo). */
function cx_comprar(int $uid, int $itemId): array
{
    return transacao(function ($pdo) use ($uid, $itemId) {
        $st = $pdo->prepare('SELECT * FROM evento_loja WHERE id = ?');
        $st->execute([$itemId]);
        $l = $st->fetch();
        $ev = null;
        foreach ($l ? et_ativos() : [] as $e) {
            $ev = $e['id'] === (int)$l['evento_id'] ? $e : $ev;
        }
        if (!$l || !$ev) {
            falhar('A loja deste evento está fechada.');
        }
        $it = cx_formatar_loja($l);
        $pdo->prepare('INSERT IGNORE INTO evento_fichas (usuario_id, evento_id) VALUES (?, ?)')->execute([$uid, $ev['id']]);
        $st = $pdo->prepare('SELECT saldo FROM evento_fichas WHERE usuario_id = ? AND evento_id = ? FOR UPDATE');
        $st->execute([$uid, $ev['id']]);
        $saldo = (int)$st->fetchColumn();
        $st = $pdo->prepare('SELECT qtd FROM evento_loja_compras WHERE usuario_id = ? AND item_id = ? FOR UPDATE');
        $st->execute([$uid, $itemId]);
        $ja = (int)$st->fetchColumn();
        $f = cx_ficha($ev);
        if ($it['limite'] > 0 && $ja >= $it['limite']) {
            falhar('Você já comprou o máximo deste item.');
        }
        if ($saldo < $it['preco']) {
            falhar("{$f['nome']} insuficientes: precisa de {$it['preco']}, você tem $saldo.");
        }
        $ganhou = ['tipo' => $it['tipo'], 'qtd' => $it['qtd']];
        if ($it['tipo'] === 'carta') {
            if (!isset(catalogo()[$it['ref']])) {
                falhar('Carta indisponível.');
            }
            dar_carta($uid, $it['ref'], max(1, $it['qtd']));
            $ganhou['carta'] = $it['ref'];
        } elseif ($it['tipo'] === 'item') {
            if (!$it['item']) {
                falhar('Item indisponível.');
            }
            if (!visual_dar($uid, $it['item']['tipo'], $it['item']['id'])) {
                falhar('Você já tem este item.');
            }
            $ganhou['item'] = $it['item'];
        } else {
            $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$it['qtd'], $uid]);
        }
        $pdo->prepare('UPDATE evento_fichas SET saldo = saldo - ? WHERE usuario_id = ? AND evento_id = ?')->execute([$it['preco'], $uid, $ev['id']]);
        $pdo->prepare('INSERT INTO evento_loja_compras (usuario_id, item_id, qtd) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE qtd = qtd + 1')->execute([$uid, $itemId]);
        return ['ganhou' => $ganhou, 'saldo' => $saldo - $it['preco']];
    });
}

// ---------- Admin ----------

/** Valida a lista de chefes do formulário do evento. $animes = animes do evento. */
function cx_validar_chefes(array $lista, array $animes): array
{
    $cat = catalogo();
    $atribs = array_column(atributos(), 'id');
    $titulos = array_unique(array_column($cat, 'titulo'));
    require_once __DIR__ . '/grupos.php';
    $classes = array_keys(gr_lista());
    $elementos = array_keys(regras_dados()['elementos']);
    $tam = (int)config('tamanho_deck');
    $r = [];
    foreach (array_slice($lista, 0, CX_MAX_CHEFES) as $i => $c) {
        $nome = trim((string)($c['nome'] ?? ''));
        $n = $i + 1;
        if ($nome === '') {
            falhar("Chefe $n: preencha o nome.");
        }
        $lider = (string)($c['lider'] ?? '');
        if (!isset($cat[$lider])) {
            falhar("Chefe \"$nome\": escolha a carta do chefe.");
        }
        $deck = array_values(array_unique(array_filter(array_map('strval', (array)($c['deck'] ?? [])), fn($id) => $id !== $lider)));
        foreach ($deck as $id) {
            if (!isset($cat[$id])) {
                falhar("Chefe \"$nome\": carta do deck não encontrada ($id).");
            }
        }
        if (count($deck) > $tam - 1) {
            falhar("Chefe \"$nome\": o deck tem no máximo $tam cartas (com a do chefe).");
        }
        $nivel = (string)($c['nivel'] ?? 'normal');
        if (!in_array($nivel, ['facil', 'normal', 'dificil'], true)) {
            falhar("Chefe \"$nome\": nível inválido.");
        }
        $regras = [];
        foreach (array_slice((array)($c['regras'] ?? []), 0, 4) as $rg) {
            $tipo = (string)($rg['tipo'] ?? '');
            if (!in_array($tipo, CX_TIPOS_REGRA, true)) {
                falhar("Chefe \"$nome\": tipo de regra inválido.");
            }
            $at = (string)($rg['atributo'] ?? '');
            if (in_array($tipo, CX_REGRA_ATRIB, true) && !in_array($at, $atribs, true)) {
                falhar("Chefe \"$nome\": escolha o atributo da regra.");
            }
            $an = trim((string)($rg['anime'] ?? ''));
            if ($tipo === 'casa' && $an === '' && !$animes) {
                falhar("Chefe \"$nome\": a regra \"Casa\" precisa de um anime.");
            }
            if ($an !== '' && !in_array($an, $titulos, true)) {
                falhar("Chefe \"$nome\": anime da regra não encontrado ($an).");
            }
            $valor = in_array($tipo, ['bonus', 'forte', 'casa', 'elemento'], true) ? max(1, min(50, (int)($rg['valor'] ?? 10))) : 0;
            $regras[] = ['tipo' => $tipo, 'atributo' => in_array($tipo, CX_REGRA_ATRIB, true) ? $at : null, 'valor' => $valor,
                'nome' => mb_substr(trim((string)($rg['nome'] ?? '')), 0, 40) ?: 'Regra do chefe'] + ($tipo === 'casa' && $an !== '' ? ['anime' => $an] : []);
        }
        $e = (array)($c['entrada'] ?? []);
        $entAnimes = array_values(array_unique(array_filter(array_map(fn($a) => trim((string)$a), (array)($e['animes'] ?? [])))));
        foreach ($entAnimes as $a) {
            if (!in_array($a, $titulos, true)) {
                falhar("Chefe \"$nome\": anime da regra de entrada não encontrado ($a).");
            }
        }
        $entClasses = array_values(array_unique(array_filter(array_map(fn($a) => trim((string)$a), (array)($e['classes'] ?? [])))));
        foreach ($entClasses as $a) {
            if (!in_array($a, $classes, true)) {
                falhar("Chefe \"$nome\": classe não encontrada ($a).");
            }
        }
        $entEl = array_values(array_intersect($elementos, (array)($e['elementos'] ?? [])));
        $rmax = (string)($e['raridade_max'] ?? '');
        if ($rmax !== '' && !in_array($rmax, RARIDADES, true)) {
            falhar("Chefe \"$nome\": raridade inválida.");
        }
        $ent = ['animes' => $entAnimes, 'classes' => $entClasses, 'raridade_max' => $rmax, 'elementos' => $entEl, 'minimo' => max(0, min($tam, (int)($e['minimo'] ?? 0)))];
        if (cx_tem_entrada($ent)) { // tem cartas suficientes no jogo para alguém montar o deck?
            $cabem = count(array_filter($cat, fn($k) => cx_carta_cabe($k, $ent)));
            if ($cabem < cx_minimo($ent)) {
                falhar("Chefe \"$nome\": só existem $cabem cartas que cumprem a regra de entrada (precisa de " . cx_minimo($ent) . '). Diminua o mínimo ou abra mais a regra.');
            }
        }
        $carta = trim((string)($c['premio_carta'] ?? '')) ?: null;
        if ($carta !== null && !isset($cat[$carta])) {
            falhar("Chefe \"$nome\": carta do prêmio não encontrada.");
        }
        $item = trim((string)($c['premio_item'] ?? '')) ?: null;
        if ($item !== null && !et_item($item)) {
            falhar("Chefe \"$nome\": item do prêmio não encontrado.");
        }
        $num = fn($k, $max) => max(0, min($max, (int)($c[$k] ?? 0)));
        $r[] = ['id' => (int)($c['id'] ?? 0), 'nome' => mb_substr($nome, 0, 80), 'lider' => $lider, 'intro' => mb_substr(trim((string)($c['intro'] ?? '')), 0, 255),
            'derrota' => mb_substr(trim((string)($c['derrota'] ?? '')), 0, 255), 'nivel' => $nivel, 'estrelas' => max(1, min(6, (int)($c['estrelas'] ?? 1))),
            'deck' => json_encode($deck), 'regras' => json_encode($regras, JSON_UNESCAPED_UNICODE), 'entrada' => json_encode($ent, JSON_UNESCAPED_UNICODE),
            'tentativas_dia' => $num('tentativas_dia', 100), 'em_ordem' => !empty($c['em_ordem']) ? 1 : 0,
            'premio_moedas' => $num('premio_moedas', 100000), 'premio_carta' => $carta, 'premio_item' => $item,
            'premio_fichas' => $num('premio_fichas', 100000), 'fichas_vitoria' => $num('fichas_vitoria', 10000), 'ativo' => array_key_exists('ativo', $c) && !$c['ativo'] ? 0 : 1];
    }
    return $r;
}

function cx_validar_loja(array $lista): array
{
    $r = [];
    foreach (array_slice($lista, 0, CX_MAX_LOJA) as $i => $l) {
        $tipo = (string)($l['tipo'] ?? '');
        $n = $i + 1;
        if (!in_array($tipo, CX_LOJA_TIPOS, true)) {
            falhar("Loja do evento, item $n: tipo inválido.");
        }
        $ref = trim((string)($l['ref'] ?? ''));
        if ($tipo === 'carta' && !isset(catalogo()[$ref])) {
            falhar("Loja do evento, item $n: escolha a carta.");
        }
        if ($tipo === 'item' && !et_item($ref)) {
            falhar("Loja do evento, item $n: escolha o avatar, verso ou arena.");
        }
        $preco = (int)($l['preco'] ?? 0);
        if ($preco < 1) {
            falhar("Loja do evento, item $n: o preço precisa ser 1 ou mais.");
        }
        $r[] = ['id' => (int)($l['id'] ?? 0), 'tipo' => $tipo, 'ref' => $tipo === 'moedas' ? null : $ref,
            'qtd' => max(1, min($tipo === 'moedas' ? 100000 : 50, (int)($l['qtd'] ?? 1))), 'preco' => min(1000000, $preco),
            'limite' => $tipo === 'item' ? 1 : max(0, min(1000, (int)($l['limite'] ?? 1)))];
    }
    return $r;
}

/** Grava chefes e loja do evento (as linhas que sumiram da lista são apagadas). Roda dentro da transação do et_salvar. */
function cx_salvar($pdo, int $eid, array $chefes, array $loja): void
{
    $cols = ['nome', 'lider', 'intro', 'derrota', 'nivel', 'estrelas', 'deck', 'regras', 'entrada', 'tentativas_dia', 'em_ordem',
        'premio_moedas', 'premio_carta', 'premio_item', 'premio_fichas', 'fichas_vitoria', 'ativo'];
    $manter = [];
    foreach ($chefes as $ordem => $c) {
        $vals = array_map(fn($k) => $c[$k], $cols);
        $existe = $c['id'] ? $pdo->query("SELECT 1 FROM evento_chefes WHERE id = {$c['id']} AND evento_id = $eid")->fetchColumn() : false;
        if ($existe) {
            $pdo->prepare('UPDATE evento_chefes SET ordem = ?, ' . implode(', ', array_map(fn($k) => "$k = ?", $cols)) . ' WHERE id = ?')->execute([$ordem, ...$vals, $c['id']]);
            $manter[] = $c['id'];
        } else {
            $pdo->prepare('INSERT INTO evento_chefes (evento_id, ordem, ' . implode(', ', $cols) . ') VALUES (?, ?' . str_repeat(', ?', count($cols)) . ')')
                ->execute([$eid, $ordem, ...$vals]);
            $manter[] = (int)$pdo->lastInsertId();
        }
    }
    $pdo->prepare('DELETE FROM evento_chefes WHERE evento_id = ?' . ($manter ? ' AND id NOT IN (' . implode(',', $manter) . ')' : ''))->execute([$eid]);
    $pdo->exec('DELETE FROM evento_chefe_prog WHERE chefe_id NOT IN (SELECT id FROM evento_chefes)');
    $manter = [];
    foreach ($loja as $ordem => $l) {
        $existe = $l['id'] ? $pdo->query("SELECT 1 FROM evento_loja WHERE id = {$l['id']} AND evento_id = $eid")->fetchColumn() : false;
        if ($existe) {
            $pdo->prepare('UPDATE evento_loja SET ordem = ?, tipo = ?, ref = ?, qtd = ?, preco = ?, limite = ? WHERE id = ?')
                ->execute([$ordem, $l['tipo'], $l['ref'], $l['qtd'], $l['preco'], $l['limite'], $l['id']]);
            $manter[] = $l['id'];
        } else {
            $pdo->prepare('INSERT INTO evento_loja (evento_id, ordem, tipo, ref, qtd, preco, limite) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$eid, $ordem, $l['tipo'], $l['ref'], $l['qtd'], $l['preco'], $l['limite']]);
            $manter[] = (int)$pdo->lastInsertId();
        }
    }
    $pdo->prepare('DELETE FROM evento_loja WHERE evento_id = ?' . ($manter ? ' AND id NOT IN (' . implode(',', $manter) . ')' : ''))->execute([$eid]);
    $pdo->exec('DELETE FROM evento_loja_compras WHERE item_id NOT IN (SELECT id FROM evento_loja)');
}

/** Números do painel: quantos enfrentaram e venceram cada chefe, compras na loja e fichas distribuídas. */
function cx_admin_numeros(int $eid): array
{
    $ch = [];
    $st = db()->prepare('SELECT p.chefe_id, COUNT(*) jogadores, SUM(p.vitorias > 0) venceram, SUM(p.vitorias) vitorias, SUM(p.derrotas) derrotas
        FROM evento_chefe_prog p JOIN evento_chefes c ON c.id = p.chefe_id WHERE c.evento_id = ? GROUP BY p.chefe_id');
    $st->execute([$eid]);
    foreach ($st as $l) {
        $ch[(int)$l['chefe_id']] = ['jogadores' => (int)$l['jogadores'], 'venceram' => (int)$l['venceram'], 'vitorias' => (int)$l['vitorias'], 'derrotas' => (int)$l['derrotas']];
    }
    $lj = [];
    $st = db()->prepare('SELECT c.item_id, SUM(c.qtd) n FROM evento_loja_compras c JOIN evento_loja l ON l.id = c.item_id WHERE l.evento_id = ? GROUP BY c.item_id');
    $st->execute([$eid]);
    foreach ($st as $l) {
        $lj[(int)$l['item_id']] = (int)$l['n'];
    }
    $st = db()->prepare('SELECT COALESCE(SUM(ganhas), 0) FROM evento_fichas WHERE evento_id = ?');
    $st->execute([$eid]);
    return ['chefes' => $ch, 'loja' => $lj, 'fichas' => (int)$st->fetchColumn()];
}

function cx_apagar($pdo, int $eid): void
{
    $pdo->prepare('DELETE p FROM evento_chefe_prog p JOIN evento_chefes c ON c.id = p.chefe_id WHERE c.evento_id = ?')->execute([$eid]);
    $pdo->prepare('DELETE FROM evento_chefes WHERE evento_id = ?')->execute([$eid]);
    $pdo->prepare('DELETE c FROM evento_loja_compras c JOIN evento_loja l ON l.id = c.item_id WHERE l.evento_id = ?')->execute([$eid]);
    $pdo->prepare('DELETE FROM evento_loja WHERE evento_id = ?')->execute([$eid]);
    $pdo->prepare('DELETE FROM evento_fichas WHERE evento_id = ?')->execute([$eid]);
}
