<?php
// Eventos temáticos que o admin programa: datas, um ou mais animes, pacote próprio na Loja, bônus de moedas,
// chance maior de cartas dos animes nos pacotes normais e missões próprias com prêmio final (completar todas).
// As missões ficam na tabela missoes (evento_id) com as datas do evento, então contam como as missões especiais.
declare(strict_types=1);

require_once __DIR__ . '/extras.php';
require_once __DIR__ . '/cartas.php';
require_once __DIR__ . '/destaque.php';
require_once __DIR__ . '/crossover.php'; // chefes, fichas e loja do evento

const ET_BONUS_MAX = 50;   // teto do bônus de moedas somando os eventos ativos (%)
const ET_CHANCE_MAX = 30;  // teto da chance nos pacotes normais (%)

function et_formatar(array $r): array
{
    return ['id' => (int)$r['id'], 'nome' => $r['nome'], 'descricao' => $r['descricao'], 'animes' => json_decode((string)($r['animes'] ?? '[]'), true) ?: [],
        'emblema' => $r['emblema'] ?: '🎪', 'cor' => $r['cor'] ?: '#8a5cff', 'inicio' => $r['inicio'], 'fim' => $r['fim'],
        'publicado' => (bool)$r['publicado'], 'aviso_dias' => (int)$r['aviso_dias'],
        'bonus_moedas' => (int)$r['bonus_moedas'], 'chance_pacotes' => (int)$r['chance_pacotes'],
        'pacote' => (bool)$r['pacote'], 'pacote_nome' => $r['pacote_nome'], 'pacote_preco' => (int)$r['pacote_preco'], 'pacote_qtd' => (int)$r['pacote_qtd'],
        'pacote_chance' => (int)$r['pacote_chance'], 'pacote_garantia' => $r['pacote_garantia'],
        'final_moedas' => (int)$r['final_moedas'], 'final_carta' => $r['final_carta'] ?: null, 'final_item' => et_item($r['final_item'] ?? null),
        'crossover' => !empty($r['crossover']), 'ficha' => cx_ficha($r), 'ficha_nome' => $r['ficha_nome'] ?? '', 'ficha_emblema' => $r['ficha_emblema'] ?? '',
        'segundos_inicio' => max(0, strtotime($r['inicio']) - time()), 'segundos_fim' => max(0, strtotime($r['fim']) - time())];
}

/** Item visual do prêmio final ("tipo:id") com nome e desenho para a tela; null se não há ou sumiu. */
function et_item(?string $ref): ?array
{
    if (!$ref || !str_contains($ref, ':')) {
        return null;
    }
    require_once __DIR__ . '/visual.php';
    [$tipo, $id] = explode(':', $ref, 2);
    $it = isset(VISUAL_TIPOS[$tipo]) ? (visual_itens($tipo, true)[$id] ?? null) : null;
    return $it ? $it + ['ref' => $ref] : null;
}

/** Eventos publicados que estão valendo agora. */
function et_ativos(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = array_map('et_formatar', db()->query('SELECT * FROM eventos_tema WHERE publicado = 1 AND inicio <= NOW() AND fim > NOW() ORDER BY fim')->fetchAll());
    }
    return $cache;
}

/** Eventos publicados que ainda vão começar e já estão no prazo de aviso. */
function et_proximos(): array
{
    return array_map('et_formatar', db()->query('SELECT * FROM eventos_tema WHERE publicado = 1 AND inicio > NOW() AND fim > NOW()
        AND inicio <= NOW() + INTERVAL aviso_dias DAY ORDER BY inicio')->fetchAll());
}

/** Animes com sinergia (3+ cartas) no deck daquele lado da partida. */
function et_animes_deck(array $estado, int $lado): array
{
    return array_keys((array)($estado['sinergia'][(string)$lado] ?? []));
}

/** O evento vale para este deck? Evento sem anime vale para todos. */
function et_vale(array $ev, array $animesDeck): bool
{
    return !$ev['animes'] || array_intersect($ev['animes'], $animesDeck);
}

/** Bônus (%) de moedas de quem venceu: soma dos eventos que valem para o deck, com teto. */
function et_bonus_partida(array $estado, int $lado): int
{
    $deck = et_animes_deck($estado, $lado);
    $b = 0;
    foreach (et_ativos() as $ev) {
        $b += et_vale($ev, $deck) ? $ev['bonus_moedas'] : 0;
    }
    return min(ET_BONUS_MAX, $b);
}

/** Missões "jogar/vencer com 3+ cartas do anime do evento". */
function et_registrar_partida(int $uid, array $estado, int $lado, bool $venceu): void
{
    $deck = et_animes_deck($estado, $lado);
    $ids = array_column(array_filter(et_ativos(), fn($ev) => $ev['animes'] && et_vale($ev, $deck)), 'id');
    if (!$ids) {
        return;
    }
    $objs = $venceu ? ['jogar_tema', 'vencer_tema'] : ['jogar_tema'];
    $in = implode(',', array_map('intval', $ids));
    $st = db()->prepare("INSERT INTO missoes_progresso (usuario_id, missao_id, progresso)
        SELECT ?, id, 1 FROM missoes WHERE ativa = 1 AND objetivo = ? AND evento_id IN ($in) AND inicio <= NOW() AND (fim IS NULL OR fim > NOW())
        ON DUPLICATE KEY UPDATE progresso = progresso + 1");
    foreach ($objs as $o) {
        $st->execute([$uid, $o]);
    }
}

// ---------- Pacotes ----------

const ET_GARANTIAS = ['rara', 'epica', 'lendaria', 'mitica'];

/** Pacotes do evento cadastrados no painel (aba Evento da Loja), por evento. */
function et_pacotes_evento(array $ids): array
{
    if (!$ids) {
        return [];
    }
    $r = [];
    foreach (db()->query('SELECT * FROM evento_pacotes WHERE evento_id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY ordem, id') as $l) {
        $r[(int)$l['evento_id']][] = ['id' => (int)$l['id'], 'nome' => $l['nome'], 'descricao' => $l['descricao'], 'preco' => (int)$l['preco'], 'qtd' => (int)$l['qtd'],
            'garantia' => $l['garantia'], 'chance' => (int)$l['chance'], 'animes' => json_decode((string)$l['animes'], true) ?: []];
    }
    return $r;
}

/** Arenas, versos e avatares à venda (com moedas) durante o evento, por evento. */
function et_visuais_evento(array $ids, int $uid = 0): array
{
    if (!$ids) {
        return [];
    }
    require_once __DIR__ . '/visual.php';
    $meus = [];
    if ($uid) {
        foreach (VISUAL_TIPOS as $t => $pl) {
            $meus[$t] = array_flip(visual_meus($uid, $t));
        }
    }
    $r = [];
    foreach (db()->query('SELECT * FROM evento_visuais WHERE evento_id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY ordem') as $l) {
        $it = isset(VISUAL_TIPOS[$l['tipo']]) ? (visual_itens($l['tipo'], true)[$l['item']] ?? null) : null;
        if ($it) {
            $r[(int)$l['evento_id']][] = $it + ['tipo' => $l['tipo'], 'ref' => $l['tipo'] . ':' . $l['item'], 'preco_evento' => (int)$l['preco'], 'tenho' => isset($meus[$l['tipo']][$l['item']])];
        }
    }
    return $r;
}

/** Os pacotes dos eventos ativos, no formato dos pacotes da Loja. */
function et_pacotes(): array
{
    $r = [];
    $rar = ['rara' => 'rara', 'epica' => 'épica', 'lendaria' => 'lendária', 'mitica' => 'mítica'];
    $ativos = et_ativos();
    $lista = et_pacotes_evento(array_column($ativos, 'id'));
    foreach ($ativos as $ev) {
        foreach ($lista[$ev['id']] ?? [] as $p) {
            $animes = $p['animes'] ?: $ev['animes'];
            if (!$animes) {
                continue;
            }
            $txt = implode(', ', $animes);
            $r[] = ['id' => 'evp-' . $p['id'], 'nome' => $p['nome'], 'preco' => $p['preco'], 'qtd_cartas' => $p['qtd'],
                'descricao' => ($p['descricao'] !== '' ? $p['descricao'] . ' ' : '') . $p['qtd'] . ' cartas com pelo menos 1 ' . ($rar[$p['garantia']] ?? $p['garantia']) . '. '
                    . ($p['chance'] >= 100 ? "Só cartas de $txt." : "Cada carta tem {$p['chance']}% de chance de ser de $txt.") . ' Só durante o evento!',
                'chances' => config('destaque')['pacote']['chances'], 'garantia' => $p['garantia'], 'animes' => $animes, 'chance_anime' => $p['chance'],
                'evento' => $ev['id'], 'evento_nome' => $ev['nome'], 'emblema' => $ev['emblema'], 'fim' => $ev['fim'], 'so_evento' => $p['chance'] >= 100];
        }
    }
    foreach ($ativos as $ev) { // pacote único dos eventos antigos (antes da lista de pacotes)
        if (!$ev['pacote'] || !$ev['animes']) {
            continue;
        }
        $lista = implode(', ', $ev['animes']);
        $r[] = ['id' => 'evento-' . $ev['id'], 'nome' => $ev['pacote_nome'] ?: 'Pacote ' . $ev['nome'], 'preco' => $ev['pacote_preco'], 'qtd_cartas' => $ev['pacote_qtd'],
            'descricao' => $ev['pacote_qtd'] . ' cartas com pelo menos 1 ' . ($rar[$ev['pacote_garantia']] ?? $ev['pacote_garantia']) . '. Cada carta tem '
                . $ev['pacote_chance'] . "% de chance de ser de $lista. Só durante o evento!",
            'chances' => config('destaque')['pacote']['chances'], 'garantia' => $ev['pacote_garantia'], 'animes' => $ev['animes'],
            'chance_anime' => $ev['pacote_chance'], 'evento' => $ev['id'], 'evento_nome' => $ev['nome'], 'emblema' => $ev['emblema'], 'fim' => $ev['fim']];
    }
    return $r;
}

/** Troca a carta por uma dos animes (mesma raridade), com a chance dada. */
function et_puxar(string $carta, array $animes, int $chance): string
{
    if ($chance <= 0 || !$animes || random_int(1, 100) > $chance) {
        return $carta;
    }
    $rar = catalogo()[$carta]['raridade'] ?? '';
    $ids = [];
    foreach (catalogo_sorteio() as $c) {
        if (in_array($c['titulo'], $animes, true) && $c['raridade'] === $rar) {
            $ids[] = $c['id'];
        }
    }
    return $ids ? $ids[random_int(0, count($ids) - 1)] : $carta;
}

/** Carta só dos animes, da raridade sorteada (sem carta dessa raridade nos animes: a mais perto, para baixo e depois para cima). */
function et_carta_dos_animes(string $raridade, array $animes): ?string
{
    $porRar = [];
    foreach (catalogo_sorteio() as $c) {
        if (in_array($c['titulo'], $animes, true) && !$c['mestra']) {
            $porRar[$c['raridade']][] = $c['id'];
        }
    }
    $i = (int)array_search($raridade, RARIDADES, true);
    $ordem = array_merge(array_reverse(array_slice(RARIDADES, 0, $i + 1)), array_slice(RARIDADES, $i + 1));
    foreach ($ordem as $r) {
        if (!empty($porRar[$r])) {
            return $porRar[$r][random_int(0, count($porRar[$r]) - 1)];
        }
    }
    return null;
}

/** Sorteio de qualquer pacote da Loja levando em conta o anime da semana e os eventos. */
function et_sortear_pacote(array $pacote): array
{
    if (!empty($pacote['evento']) && (int)$pacote['chance_anime'] >= 100) { // pacote só com cartas dos animes do evento
        return array_map(fn($id) => et_carta_dos_animes(catalogo()[$id]['raridade'], $pacote['animes']) ?? $id, sortear_pacote($pacote));
    }
    if (!empty($pacote['evento'])) {
        return array_map(fn($id) => et_puxar($id, $pacote['animes'], (int)$pacote['chance_anime']), sortear_pacote($pacote));
    }
    $ids = dq_sortear_pacote($pacote);
    $evs = array_filter(et_ativos(), fn($ev) => $ev['chance_pacotes'] > 0 && $ev['animes']);
    if (!$evs || !empty($pacote['destaque'])) {
        return $ids;
    }
    $animes = array_values(array_unique(array_merge(...array_column($evs, 'animes'))));
    $chance = min(ET_CHANCE_MAX, array_sum(array_column($evs, 'chance_pacotes')));
    return array_map(fn($id) => et_puxar($id, $animes, $chance), $ids);
}

// ---------- Tela do jogador ----------

function et_missoes(int $uid, int $eid): array
{
    $st = db()->prepare('SELECT m.*, COALESCE(p.progresso, 0) AS progresso, COALESCE(p.resgatada, 0) AS resgatada
        FROM missoes m LEFT JOIN missoes_progresso p ON p.missao_id = m.id AND p.usuario_id = ? WHERE m.evento_id = ? AND m.ativa = 1 ORDER BY m.id');
    $st->execute([$uid, $eid]);
    $r = [];
    foreach ($st as $m) {
        $r[] = formatar_missao($m) + ['progresso' => min((int)$m['progresso'], (int)$m['meta']), 'resgatada' => (bool)$m['resgatada']];
    }
    return $r;
}

/** Eventos ativos e anunciados, com as missões e o prêmio final de cada um. */
function et_tela(int $uid): array
{
    $pacotes = [];
    foreach (et_pacotes() as $p) {
        $pacotes[$p['evento']][] = $p;
    }
    $f = db()->prepare('SELECT 1 FROM evento_final WHERE usuario_id = ? AND evento_id = ?');
    $r = [];
    foreach (array_merge(et_ativos(), et_proximos()) as $ev) {
        $ms = et_missoes($uid, $ev['id']);
        $f->execute([$uid, $ev['id']]);
        $feitas = count(array_filter($ms, fn($m) => $m['progresso'] >= $m['meta']));
        $ev['ativo'] = $ev['segundos_inicio'] === 0;
        $ev['missoes'] = $ms;
        $ev['feitas'] = $feitas;
        $ev['final_pego'] = (bool)$f->fetchColumn();
        $ev['final_pronto'] = $ev['ativo'] && $ms && $feitas === count($ms) && !$ev['final_pego'] && ($ev['final_moedas'] || $ev['final_carta'] || $ev['final_item']);
        $ev['prontas'] = count(array_filter($ms, fn($m) => $m['progresso'] >= $m['meta'] && !$m['resgatada'])) + ($ev['final_pronto'] ? 1 : 0);
        $ev['pacotes_loja'] = $pacotes[$ev['id']] ?? [];
        $ev['pacote_loja'] = $ev['pacotes_loja'][0] ?? null;
        $ev['visuais_venda'] = count(et_visuais_evento([$ev['id']])[$ev['id']] ?? []);
        $ev['chefes'] = cx_chefes_jogador($uid, $ev, $ev['ativo']);
        $ev['loja'] = cx_loja($ev['id'], $uid);
        $ev['fichas'] = cx_saldo($uid, $ev['id']);
        $r[] = $ev;
    }
    return $r;
}

/** Resumo curto para a faixa "Hoje" do Início. */
function et_resumo(int $uid): array
{
    return array_map(fn($e) => ['id' => $e['id'], 'nome' => $e['nome'], 'emblema' => $e['emblema'], 'cor' => $e['cor'], 'ativo' => $e['ativo'],
        'animes' => $e['animes'], 'segundos_inicio' => $e['segundos_inicio'], 'segundos_fim' => $e['segundos_fim'], 'missoes' => count($e['missoes']),
        'feitas' => $e['feitas'], 'prontas' => $e['prontas'], 'pacote' => (bool)$e['pacote_loja'], 'pacotes' => count($e['pacotes_loja']), 'visuais_venda' => $e['visuais_venda'], 'bonus_moedas' => $e['bonus_moedas'],
        'crossover' => $e['crossover'], 'chefes' => count($e['chefes']), 'chefes_vencidos' => count(array_filter($e['chefes'], fn($c) => $c['vitorias'] > 0)),
        'loja' => count($e['loja']), 'fichas' => $e['fichas'], 'ficha' => $e['ficha']], et_tela($uid));
}

/** Prêmio final: completou todas as missões do evento (durante o evento). */
function et_resgatar_final(int $uid, int $eid): array
{
    return transacao(function ($pdo) use ($uid, $eid) {
        $pdo->prepare('SELECT id FROM usuarios WHERE id = ? FOR UPDATE')->execute([$uid]);
        $ev = null;
        foreach (et_tela($uid) as $e) {
            $ev = $e['id'] === $eid ? $e : $ev;
        }
        if (!$ev || !$ev['ativo']) {
            falhar('Evento não encontrado ou já acabou.');
        }
        if ($ev['final_pego']) {
            falhar('Você já pegou o prêmio final deste evento.');
        }
        if (!$ev['final_pronto']) {
            falhar('Complete todas as missões do evento primeiro.');
        }
        $pdo->prepare('INSERT INTO evento_final (usuario_id, evento_id) VALUES (?, ?)')->execute([$uid, $eid]);
        if ($ev['final_moedas']) {
            $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$ev['final_moedas'], $uid]);
        }
        if ($ev['final_carta']) {
            dar_carta($uid, $ev['final_carta']);
        }
        if ($ev['final_item']) {
            visual_dar($uid, $ev['final_item']['tipo'], $ev['final_item']['id']);
        }
        return ['moedas' => $ev['final_moedas'], 'carta' => $ev['final_carta'], 'item' => $ev['final_item']];
    });
}

// ---------- Admin ----------

function et_admin_lista(): array
{
    $r = [];
    foreach (db()->query('SELECT * FROM eventos_tema ORDER BY inicio DESC') as $row) {
        $e = et_formatar($row);
        $st = db()->prepare('SELECT m.*, (SELECT COUNT(*) FROM missoes_progresso p WHERE p.missao_id = m.id AND p.progresso >= m.meta) AS completas
            FROM missoes m WHERE m.evento_id = ? ORDER BY m.id');
        $st->execute([$e['id']]);
        $e['missoes'] = array_map(fn($m) => formatar_missao($m) + ['completas' => (int)$m['completas']], $st->fetchAll());
        $f = db()->prepare('SELECT COUNT(*) FROM evento_final WHERE evento_id = ?');
        $f->execute([$e['id']]);
        $e['finais'] = (int)$f->fetchColumn();
        $agora = time();
        $e['pacotes'] = et_pacotes_evento([$e['id']])[$e['id']] ?? [];
        $e['visuais_venda'] = array_map(fn($v) => ['ref' => $v['ref'], 'preco' => $v['preco_evento']], et_visuais_evento([$e['id']])[$e['id']] ?? []);
        $e['chefes'] = cx_chefes($e['id'], false);
        $e['loja'] = array_map('cx_formatar_loja', db()->query('SELECT * FROM evento_loja WHERE evento_id = ' . $e['id'] . ' ORDER BY ordem, id')->fetchAll());
        $e['numeros'] = cx_admin_numeros($e['id']);
        $e['situacao'] = !$e['publicado'] ? 'rascunho' : (strtotime($e['fim']) <= $agora ? 'encerrado' : (strtotime($e['inicio']) <= $agora ? 'ativo' : 'programado'));
        $r[] = $e;
    }
    return $r;
}

/**
 * Cria ou edita um evento com as missões. $dados já validados pelo api/admin.php (datas no formato do banco).
 * Missões: lista de ['id'?, 'titulo', 'objetivo', 'meta', 'premio_moedas', 'premio_carta'?, 'premio_fichas'?]. As que sumirem da lista são apagadas.
 * Chefes e loja do evento (crossover): já validados por cx_validar_chefes / cx_validar_loja; null = não mexe.
 */
function et_salvar(?int $id, array $d, array $missoes, ?array $chefes = null, ?array $loja = null, ?array $pacotes = null, ?array $visuais = null): int
{
    return transacao(function ($pdo) use ($id, $d, $missoes, $chefes, $loja, $pacotes, $visuais) {
        $d += ['crossover' => 0, 'ficha_nome' => '', 'ficha_emblema' => ''];
        $cols = ['nome', 'descricao', 'animes', 'emblema', 'cor', 'inicio', 'fim', 'publicado', 'aviso_dias', 'bonus_moedas', 'chance_pacotes',
            'pacote', 'pacote_nome', 'pacote_preco', 'pacote_qtd', 'pacote_chance', 'pacote_garantia', 'final_moedas', 'final_carta', 'final_item',
            'crossover', 'ficha_nome', 'ficha_emblema'];
        $vals = array_map(fn($c) => $d[$c], $cols);
        if ($id) {
            $st = $pdo->prepare('UPDATE eventos_tema SET ' . implode(', ', array_map(fn($c) => "$c = ?", $cols)) . ' WHERE id = ?');
            $st->execute([...$vals, $id]);
            if (!$pdo->query("SELECT 1 FROM eventos_tema WHERE id = $id")->fetchColumn()) {
                falhar('Evento não encontrado.');
            }
        } else {
            $pdo->prepare('INSERT INTO eventos_tema (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')->execute($vals);
            $id = (int)$pdo->lastInsertId();
        }
        $manter = [];
        foreach ($missoes as $m) {
            $linha = [$m['titulo'], '', $m['objetivo'], $m['meta'], $m['premio_moedas'], $m['premio_carta'], (int)($m['premio_fichas'] ?? 0), $d['inicio'], $d['fim'], $d['publicado']];
            $mid = (int)($m['id'] ?? 0);
            $existe = $mid ? $pdo->query("SELECT 1 FROM missoes WHERE id = $mid AND evento_id = $id")->fetchColumn() : false;
            if ($existe) {
                $pdo->prepare('UPDATE missoes SET titulo = ?, descricao = ?, objetivo = ?, meta = ?, premio_moedas = ?, premio_carta = ?, premio_fichas = ?, inicio = ?, fim = ?, ativa = ? WHERE id = ?')
                    ->execute([...$linha, $mid]);
            } else {
                $pdo->prepare('INSERT INTO missoes (titulo, descricao, objetivo, meta, premio_moedas, premio_carta, premio_fichas, inicio, fim, ativa, evento_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([...$linha, $id]);
                $mid = (int)$pdo->lastInsertId();
            }
            $manter[] = $mid;
        }
        $pdo->prepare('DELETE FROM missoes WHERE evento_id = ?' . ($manter ? ' AND id NOT IN (' . implode(',', $manter) . ')' : ''))->execute([$id]);
        if ($chefes !== null || $loja !== null) {
            cx_salvar($pdo, $id, $chefes ?? [], $loja ?? []);
        }
        if ($pacotes !== null) { // aba Evento da Loja: pacotes (as linhas que sumiram são apagadas)
            $manter = [];
            foreach ($pacotes as $ordem => $pc) {
                $vals = [$ordem, $pc['nome'], $pc['descricao'], $pc['preco'], $pc['qtd'], $pc['garantia'], $pc['chance'], json_encode($pc['animes'], JSON_UNESCAPED_UNICODE)];
                $existe = $pc['id'] ? $pdo->query("SELECT 1 FROM evento_pacotes WHERE id = {$pc['id']} AND evento_id = $id")->fetchColumn() : false;
                if ($existe) {
                    $pdo->prepare('UPDATE evento_pacotes SET ordem = ?, nome = ?, descricao = ?, preco = ?, qtd = ?, garantia = ?, chance = ?, animes = ? WHERE id = ?')->execute([...$vals, $pc['id']]);
                    $manter[] = $pc['id'];
                } else {
                    $pdo->prepare('INSERT INTO evento_pacotes (ordem, nome, descricao, preco, qtd, garantia, chance, animes, evento_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([...$vals, $id]);
                    $manter[] = (int)$pdo->lastInsertId();
                }
            }
            $pdo->prepare('DELETE FROM evento_pacotes WHERE evento_id = ?' . ($manter ? ' AND id NOT IN (' . implode(',', $manter) . ')' : ''))->execute([$id]);
            $pdo->prepare('UPDATE eventos_tema SET pacote = 0 WHERE id = ?')->execute([$id]); // a lista substitui o pacote único antigo
        }
        if ($visuais !== null) {
            $pdo->prepare('DELETE FROM evento_visuais WHERE evento_id = ?')->execute([$id]);
            $st = $pdo->prepare('INSERT INTO evento_visuais (evento_id, tipo, item, preco, ordem) VALUES (?, ?, ?, ?, ?)');
            foreach ($visuais as $ordem => $v) {
                $st->execute([$id, $v['tipo'], $v['id'], $v['preco'], $ordem]);
            }
        }
        return $id;
    });
}

function et_apagar(int $id): void
{
    transacao(function ($pdo) use ($id) {
        $pdo->prepare('DELETE FROM missoes WHERE evento_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM evento_final WHERE evento_id = ?')->execute([$id]);
        cx_apagar($pdo, $id);
        $pdo->prepare('DELETE FROM evento_pacotes WHERE evento_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM evento_visuais WHERE evento_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM eventos_tema WHERE id = ?')->execute([$id]);
    });
}

// ---------- Aba Evento da Loja ----------

/** Eventos ativos com algo à venda na aba Evento: pacotes (ids da Loja) e arenas/versos/avatares. */
function et_loja_evento(int $uid): array
{
    $ativos = et_ativos();
    $vis = et_visuais_evento(array_column($ativos, 'id'), $uid);
    $pacs = [];
    foreach (et_pacotes() as $p) {
        $pacs[$p['evento']][] = $p['id'];
    }
    $r = [];
    foreach ($ativos as $ev) {
        if (!empty($pacs[$ev['id']]) || !empty($vis[$ev['id']])) {
            $r[] = ['id' => $ev['id'], 'nome' => $ev['nome'], 'descricao' => $ev['descricao'], 'emblema' => $ev['emblema'], 'cor' => $ev['cor'],
                'crossover' => $ev['crossover'], 'fim' => $ev['fim'], 'segundos_fim' => $ev['segundos_fim'], 'animes' => $ev['animes'],
                'pacotes' => $pacs[$ev['id']] ?? [], 'visuais' => $vis[$ev['id']] ?? []];
        }
    }
    return $r;
}

/** Compra (com moedas) de uma arena, verso ou avatar à venda no evento; já passa a usar. */
function et_comprar_visual(int $uid, int $eid, string $tipo, string $id): void
{
    $ativo = in_array($eid, array_column(et_ativos(), 'id'), true);
    $st = db()->prepare('SELECT preco FROM evento_visuais WHERE evento_id = ? AND tipo = ? AND item = ?');
    $st->execute([$eid, $tipo, $id]);
    $preco = $st->fetchColumn();
    if (!$ativo || $preco === false) {
        falhar('Este item não está à venda (o evento acabou?).');
    }
    if (in_array($id, visual_meus($uid, $tipo), true)) {
        falhar('Você já tem este item.');
    }
    transacao(function ($pdo) use ($uid, $tipo, $id, $preco) {
        $st = $pdo->prepare('SELECT moedas FROM usuarios WHERE id = ? FOR UPDATE');
        $st->execute([$uid]);
        if ((int)$st->fetchColumn() < (int)$preco) {
            falhar('Moedas insuficientes.');
        }
        $pdo->prepare('UPDATE usuarios SET moedas = moedas - ? WHERE id = ?')->execute([(int)$preco, $uid]);
        if (!visual_dar($uid, $tipo, $id)) {
            falhar('Você já tem este item.');
        }
    });
}
