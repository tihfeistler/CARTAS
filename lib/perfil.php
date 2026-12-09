<?php
// Perfil do jogador: números por modo, cartas favoritas, histórico de partidas e conquistas com prêmio.
declare(strict_types=1);

require_once __DIR__ . '/cartas.php';
require_once __DIR__ . '/ranqueado.php';

/** Conquistas: cada uma tem níveis [meta, moedas]; o prêmio de cada nível é resgatado uma vez. */
function pf_conquistas_def(): array
{
    $rq = [];
    foreach (array_slice(rq_divisoes(), 1) as $i => $d) {
        $rq[] = [(int)$d['min'], [100, 200, 300, 500, 1000][$i] ?? 500, $d['icone'] . ' ' . $d['nome']];
    }
    return [
        'vitorias' => ['🏆', 'Vencedor', 'Vença partidas (qualquer modo)', [[1, 50], [10, 100], [50, 250], [200, 600]]],
        'sequencia' => ['🔥', 'Imparável', 'Vença partidas seguidas', [[3, 100], [5, 200], [10, 500]]],
        'golpes' => ['⚡', 'Mestre dos golpes', 'Use golpes nas partidas', [[10, 50], [100, 200], [500, 500]]],
        'rodadas' => ['🎯', 'Rodada a rodada', 'Vença rodadas', [[100, 50], [1000, 200], [5000, 500]]],
        'colecao' => ['📚', 'Colecionador', 'Tenha cartas diferentes', [[50, 100], [150, 250], [300, 500], [600, 1000]]],
        'albuns' => ['📖', 'Álbum completo', 'Complete álbuns de anime (resgate o prêmio na Coleção)', [[1, 100], [5, 300], [20, 800]]],
        'chefes' => ['👑', 'Caçador de chefes', 'Vença chefes do Modo História', [[1, 100], [10, 300], [30, 800]]],
        'lendas' => ['💎', 'Lendas', 'Tenha cartas Lendárias, Míticas ou Divinas diferentes', [[1, 100], [5, 300], [15, 800]]],
        'fusao' => ['⭐', 'Forjador', 'Funda uma carta até ter estrelas', [[1, 50], [3, 150], [5, 500]]],
        'ranqueado' => ['🏅', 'Escalada', 'Chegue a uma divisão do ranqueado', $rq],
        'mercado' => ['💰', 'Comerciante', 'Venda cartas no Mercado', [[1, 50], [10, 150], [50, 400]]],
        'trocas' => ['🔁', 'Bom de troca', 'Faça trocas (aceitas)', [[1, 50], [10, 200]]],
    ];
}

/** Números acumulados do jogador (criados na primeira vez). */
function pf_stats(int $uid): array
{
    db()->prepare('INSERT IGNORE INTO perfil_stats (usuario_id) VALUES (?)')->execute([$uid]);
    $st = db()->prepare('SELECT * FROM perfil_stats WHERE usuario_id = ?');
    $st->execute([$uid]);
    return array_map('intval', $st->fetch());
}

/** Fim de partida: soma golpes, rodadas, sequência de vitórias, maior pontuação e uso de cada carta. */
function pf_registrar(int $uid, array $estado, int $lado, string $res, int $pontosAgora = 0): void
{
    pf_stats($uid);
    $l = (string)$lado;
    $s = $estado['stats'][$l] ?? [];
    $venceu = $res === 'vitorias' ? 1 : 0;
    db()->prepare('UPDATE perfil_stats SET partidas = partidas + 1, golpes = golpes + ?, rodadas = rodadas + ?,
                   sequencia = IF(?, sequencia + 1, 0), melhor_sequencia = GREATEST(melhor_sequencia, IF(?, sequencia, 0)),
                   max_pontos = GREATEST(max_pontos, ?) WHERE usuario_id = ?')
        ->execute([(int)($s['golpes'] ?? 0), (int)($s['rodadas'] ?? 0), $venceu, $venceu, $pontosAgora, $uid]);
    // MariaDB/MySQL aplicam as atribuições do SET em ordem: melhor_sequencia já vê a sequência nova.
    $deck = $estado['decks'][$l] ?? [];
    $ganhas = $s['cartas'] ?? [];
    $up = db()->prepare('INSERT INTO perfil_cartas (usuario_id, carta_id, partidas, rodadas) VALUES (?, ?, 1, ?)
                         ON DUPLICATE KEY UPDATE partidas = partidas + 1, rodadas = rodadas + VALUES(rodadas)');
    foreach (array_unique($deck) as $id) {
        $up->execute([$uid, $id, (int)($ganhas[$id] ?? 0)]);
    }
}

/** Valor atual de cada conquista. */
function pf_metricas(int $uid): array
{
    $st = pf_stats($uid);
    $u = usuario($uid);
    $q = function (string $sql) use ($uid) {
        $x = db()->prepare($sql);
        $x->execute([$uid]);
        return (int)$x->fetchColumn();
    };
    $cat = catalogo();
    $col = colecao($uid);
    $lendas = count(array_filter(array_keys($col), fn($id) => in_array($cat[$id]['raridade'] ?? '', ['lendaria', 'mitica', 'divina'], true)));
    $maxEst = 0;
    foreach (estrelas($uid) as $n) {
        $maxEst = max($maxEst, $n - 1);
    }
    $maxPontos = max($st['max_pontos'], $u['pontos'], $q('SELECT COALESCE(MAX(pontos), 0) FROM temporada_resultados WHERE usuario_id = ?'));
    return [
        'vitorias' => $u['vitorias'],
        'sequencia' => $st['melhor_sequencia'],
        'golpes' => $st['golpes'],
        'rodadas' => $st['rodadas'],
        'colecao' => count(array_filter($col)),
        'albuns' => $q('SELECT COUNT(*) FROM albuns_resgatados WHERE usuario_id = ?'),
        'chefes' => $q('SELECT COUNT(*) FROM historia_progresso WHERE usuario_id = ? AND fase = ' . count(config('historia')['fases'] ?? [1, 2, 3, 4])),
        'lendas' => $lendas,
        'fusao' => $maxEst,
        'ranqueado' => $maxPontos,
        'mercado' => $q("SELECT COUNT(*) FROM mercado WHERE vendedor_id = ? AND status = 'vendido'"),
        'trocas' => $q("SELECT COUNT(*) FROM trocas WHERE status = 'aceita' AND de_id = ?") + $q("SELECT COUNT(*) FROM trocas WHERE status = 'aceita' AND para_id = ?"),
    ];
}

/** Conquistas com progresso, níveis alcançados e prêmios já resgatados. */
function pf_conquistas(int $uid): array
{
    $m = pf_metricas($uid);
    $st = db()->prepare('SELECT conquista, nivel FROM conquistas WHERE usuario_id = ?');
    $st->execute([$uid]);
    $feitos = [];
    foreach ($st as $l) {
        $feitos[$l['conquista']][(int)$l['nivel']] = true;
    }
    $r = [];
    foreach (pf_conquistas_def() as $id => [$icone, $nome, $desc, $niveis]) {
        $v = $m[$id] ?? 0;
        $lv = [];
        foreach ($niveis as $i => $n) {
            $lv[] = ['nivel' => $i + 1, 'meta' => $n[0], 'moedas' => $n[1], 'rotulo' => $n[2] ?? null,
                'alcancado' => $v >= $n[0], 'resgatado' => !empty($feitos[$id][$i + 1])];
        }
        $alc = count(array_filter($lv, fn($x) => $x['alcancado']));
        $prox = $lv[$alc] ?? null;
        $r[] = ['id' => $id, 'icone' => $icone, 'nome' => $nome, 'descricao' => $desc, 'valor' => $v, 'niveis' => $lv,
            'alcancados' => $alc, 'total' => count($lv), 'proxima' => $prox,
            'para_resgatar' => count(array_filter($lv, fn($x) => $x['alcancado'] && !$x['resgatado']))];
    }
    return $r;
}

function pf_prontas(int $uid): int
{
    return array_sum(array_column(pf_conquistas($uid), 'para_resgatar'));
}

/** Resgata todos os prêmios alcançados de uma conquista (ou de todas, com $id vazio). */
function pf_resgatar(int $uid, string $id = ''): int
{
    return transacao(function ($pdo) use ($uid, $id) {
        $total = 0;
        $ins = $pdo->prepare('INSERT IGNORE INTO conquistas (usuario_id, conquista, nivel) VALUES (?, ?, ?)');
        foreach (pf_conquistas($uid) as $c) {
            if ($id !== '' && $c['id'] !== $id) {
                continue;
            }
            foreach ($c['niveis'] as $n) {
                if ($n['alcancado'] && !$n['resgatado']) {
                    $ins->execute([$uid, $c['id'], $n['nivel']]);
                    if ($ins->rowCount()) {
                        $total += $n['moedas'];
                    }
                }
            }
        }
        if ($total === 0) {
            falhar('Nenhum prêmio para resgatar.');
        }
        $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$total, $uid]);
        return $total;
    });
}

/** Partidas por modo (história à parte), com vitórias/derrotas/empates. */
function pf_por_modo(int $uid): array
{
    $st = db()->prepare("SELECT CASE WHEN modo = 'ia' AND JSON_EXTRACT(estado, '$.treino') IS NOT NULL THEN 'treino'
                                     WHEN modo = 'ia' AND JSON_EXTRACT(estado, '$.historia') IS NOT NULL THEN 'historia'
                                     WHEN modo = 'online' AND JSON_EXTRACT(estado, '$.casual') IS NOT NULL THEN 'casual'
                                     WHEN modo = 'ia' THEN CONCAT('ia_', nivel_ia) ELSE modo END AS m,
                                SUM(vencedor = IF(j1 = ?, 1, 2)) v, SUM(vencedor = IF(j1 = ?, 2, 1)) d, SUM(vencedor = 0) e
                         FROM partidas WHERE status = 'fim' AND (j1 = ? OR j2 = ?) AND vencedor IS NOT NULL GROUP BY m");
    $st->execute([$uid, $uid, $uid, $uid]);
    $nomes = ['ia_facil' => '🤖 Batalha fácil', 'ia_normal' => '🤖 Batalha normal', 'ia_dificil' => '🤖 Batalha difícil',
        'historia' => '📖 Modo História', 'online' => '⚔️ Online ranqueado', 'casual' => '🎮 Online casual', 'treino' => '🏋️ Treino', 'sala' => '🤝 Sala com amigo'];
    $r = [];
    foreach ($st as $l) {
        $r[$l['m']] = ['modo' => $l['m'], 'nome' => $nomes[$l['m']] ?? $l['m'], 'v' => (int)$l['v'], 'd' => (int)$l['d'], 'e' => (int)$l['e']];
    }
    return array_values(array_filter(array_map(fn($k) => $r[$k] ?? null, array_keys($nomes))));
}

/** Últimas partidas terminadas. */
function pf_historico(int $uid, int $n = 20): array
{
    $st = db()->prepare("SELECT p.id, p.modo, p.nivel_ia, p.j1, p.j2, p.vencedor, p.estado, p.atualizado_em, a.nome n1, b.nome n2
                         FROM partidas p JOIN usuarios a ON a.id = p.j1 LEFT JOIN usuarios b ON b.id = p.j2
                         WHERE p.status = 'fim' AND (p.j1 = ? OR p.j2 = ?) ORDER BY p.id DESC LIMIT $n");
    $st->execute([$uid, $uid]);
    $niveis = ['facil' => 'fácil', 'normal' => 'normal', 'dificil' => 'difícil'];
    $r = [];
    foreach ($st as $p) {
        $lado = (int)$p['j1'] === $uid ? 1 : 2;
        $e = json_decode((string)$p['estado'], true) ?: [];
        $fim = $e['fim'] ?? null;
        if (!$fim || ($fim['motivo'] ?? '') === 'cancelada') {
            continue;
        }
        $v = (int)$p['vencedor'];
        $h = $e['historia'] ?? null;
        $op = $p['modo'] === 'ia' ? ($h ? $h['nome'] : 'Computador (' . ($niveis[$p['nivel_ia']] ?? '') . ')') : ($lado === 1 ? ($p['n2'] ?? $e['bot']['nome'] ?? '?') : $p['n1']);
        if (!empty($e['tutorial'])) {
            $op = '🎓 Treinador';
        }
        $modo = !empty($e['tutorial']) ? '🎓 Tutorial' : ($h ? '📖 ' . $h['anime'] . ' · fase ' . $h['fase']
            : (!empty($e['treino']) ? '🏋️ Treino · ' . $e['treino']['anime'] : (!empty($e['casual']) ? '🎮 Online casual'
            : (['ia' => '🤖 Batalha', 'online' => '⚔️ Ranqueado', 'sala' => '🤝 Sala'][$p['modo']] ?? $p['modo']))));
        if (!empty($e['treino'])) {
            $op = '🏋️ Deck de ' . $e['treino']['anime'];
        }
        $pr = $e['premios'][(string)$lado] ?? [];
        $r[] = ['id' => (int)$p['id'], 'quando' => $p['atualizado_em'], 'modo' => $modo, 'oponente' => $op ?? '?',
            'resultado' => $v === 0 ? 'empate' : ($v === $lado ? 'vitoria' : 'derrota'), 'motivo' => $fim['motivo'] ?? '',
            'rodadas' => (int)($e['stats'][(string)$lado]['rodadas'] ?? 0), 'rodadas_dele' => (int)($e['stats'][(string)(3 - $lado)]['rodadas'] ?? 0),
            'moedas' => (int)($pr['moedas'] ?? 0), 'pontos' => (int)($pr['pontos'] ?? 0)];
    }
    return $r;
}

/** Cartas mais usadas e que mais vencem rodadas. */
function pf_cartas(int $uid): array
{
    $q = function (string $ordem) use ($uid) {
        $st = db()->prepare("SELECT carta_id, partidas, rodadas FROM perfil_cartas WHERE usuario_id = ? ORDER BY $ordem LIMIT 5");
        $st->execute([$uid]);
        return array_values(array_filter(array_map(fn($l) => ['carta' => $l['carta_id'], 'partidas' => (int)$l['partidas'], 'rodadas' => (int)$l['rodadas']],
            $st->fetchAll()), fn($x) => isset(catalogo()[$x['carta']])));
    };
    return ['mais_usadas' => $q('partidas DESC, rodadas DESC'), 'mais_vencem' => array_values(array_filter($q('rodadas DESC, partidas DESC'), fn($x) => $x['rodadas'] > 0))];
}

/** Perfil completo (o próprio) ou público (de outro jogador: sem histórico e sem resgate). */
function pf_perfil(int $uid, bool $proprio): array
{
    $u = usuario($uid);
    $st = db()->prepare('SELECT criado_em FROM usuarios WHERE id = ?');
    $st->execute([$uid]);
    $stats = pf_stats($uid);
    $jogos = $u['vitorias'] + $u['derrotas'] + $u['empates'];
    $cq = pf_conquistas($uid);
    $r = ['nome' => $u['nome'], 'avatar' => $u['avatar'], 'desde' => $st->fetchColumn(), 'proprio' => $proprio,
        'numeros' => ['vitorias' => $u['vitorias'], 'derrotas' => $u['derrotas'], 'empates' => $u['empates'], 'jogos' => $jogos,
            'aproveitamento' => $jogos ? (int)round(100 * $u['vitorias'] / $jogos) : 0, 'sequencia' => $stats['sequencia'],
            'melhor_sequencia' => $stats['melhor_sequencia'], 'golpes' => $stats['golpes'], 'rodadas' => $stats['rodadas'],
            'pontos' => $u['pontos'], 'divisao' => rq_divisao($u['pontos'])],
        'colecao' => ['tenho' => count(array_filter(colecao($uid))), 'total' => count(catalogo())],
        'por_modo' => pf_por_modo($uid), 'cartas' => pf_cartas($uid),
        'conquistas' => $cq, 'conquistas_feitas' => array_sum(array_column($cq, 'alcancados')), 'conquistas_total' => array_sum(array_column($cq, 'total'))];
    if ($proprio) {
        $r['historico'] = pf_historico($uid);
    }
    return $r;
}
