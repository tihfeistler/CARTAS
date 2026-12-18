<?php
// Perfil do jogador: números por modo, cartas favoritas, histórico de partidas e conquistas com prêmio.
declare(strict_types=1);

require_once __DIR__ . '/cartas.php';
require_once __DIR__ . '/ranqueado.php';

/** Categorias das conquistas (abas no perfil). */
const PF_CATEGORIAS = ['partidas' => '⚔️ Partidas', 'colecao' => '📚 Coleção', 'modos' => '🗺️ Modos e eventos', 'social' => '🤝 Social'];

/** Medalha de cada nível (o 1º é bronze, depois prata, ouro, platina e diamante) e os pontos de conquista dele. */
const PF_MEDALHAS = [['bronze', '🥉', 10], ['prata', '🥈', 25], ['ouro', '🥇', 50], ['platina', '💠', 100], ['diamante', '💎', 200]];

/** Conquistas: cada uma tem níveis [meta, moedas(, rótulo)]; o prêmio de cada nível é resgatado uma vez. */
function pf_conquistas_def(): array
{
    $rq = [];
    foreach (array_slice(rq_divisoes(), 1) as $i => $d) {
        $rq[] = [(int)$d['min'], [100, 200, 300, 500, 1000][$i] ?? 500, $d['icone'] . ' ' . $d['nome']];
    }
    // [ícone, nome, descrição, níveis, categoria, dica de onde conseguir]
    return [
        'vitorias' => ['🏆', 'Vencedor', 'Vença partidas (qualquer modo)', [[1, 50], [10, 100], [50, 250], [200, 600], [500, 1200]], 'partidas', 'Toda vitória conta: Online, Batalha, História e Treino. A Sala (partida com amigo) não conta.'],
        'sequencia' => ['🔥', 'Imparável', 'Vença partidas seguidas', [[3, 100], [5, 200], [10, 500]], 'partidas', 'Uma derrota zera a sequência. Empate também.'],
        'perfeito' => ['💯', 'Vitória perfeita', 'Vença uma partida sem perder nenhuma rodada', [[1, 100], [5, 250], [20, 600]], 'partidas', 'Não vale Tutorial nem Treino. Empates não estragam.'],
        'dificil' => ['🤖', 'Desafiante', 'Vença o computador no nível Difícil', [[1, 100], [10, 300], [50, 800]], 'partidas', 'Modo Batalha, nível Difícil.'],
        'online' => ['⚔️', 'Duelista', 'Vença partidas Online (ranqueado ou casual)', [[1, 50], [25, 250], [100, 600], [300, 1500]], 'partidas', 'Fila do Online, ranqueada ou casual.'],
        'golpes' => ['⚡', 'Mestre dos golpes', 'Use golpes nas partidas', [[10, 50], [100, 200], [500, 500]], 'partidas', 'Cada carta tem um golpe que custa energia.'],
        'rodadas' => ['🎯', 'Rodada a rodada', 'Vença rodadas', [[100, 50], [1000, 200], [5000, 500]], 'partidas', 'Cada rodada vencida em qualquer partida.'],
        'colecao' => ['📚', 'Colecionador', 'Tenha cartas diferentes', [[50, 100], [150, 250], [300, 500], [600, 1000]], 'colecao', 'Pacotes da Loja, História, Mercado e trocas.'],
        'lendas' => ['💎', 'Lendas', 'Tenha cartas Lendárias, Míticas ou Divinas diferentes', [[1, 100], [5, 300], [15, 800]], 'colecao', 'O Pacote Lendário garante uma.'],
        'fusao' => ['⭐', 'Forjador', 'Funda uma carta até ter estrelas', [[1, 50], [3, 150], [5, 500]], 'colecao', 'Junte repetidas e funda na Coleção (♻️ Repetidas).'],
        'albuns' => ['📖', 'Álbum completo', 'Complete álbuns e resgate o prêmio', [[1, 100], [5, 300], [20, 800]], 'colecao', 'Álbuns de anime, de grupo e de arco contam.'],
        'pacotes' => ['🎴', 'Abridor de pacotes', 'Abra pacotes de cartas', [[10, 50], [50, 200], [200, 600]], 'colecao', 'Qualquer pacote da Loja.'],
        'chefes' => ['👑', 'Caçador de chefes', 'Vença chefes do Modo História', [[1, 100], [10, 300], [30, 800]], 'modos', 'O chefe é a 12ª fase de cada anime.'],
        'estrelas_hist' => ['✨', 'Estrelas da História', 'Junte estrelas nas fases do Modo História', [[12, 100], [60, 300], [200, 800]], 'modos', '3★ vencendo 75% das rodadas da fase.'],
        'ranqueado' => ['🏅', 'Escalada', 'Chegue a uma divisão do ranqueado', $rq, 'modos', 'Conta o maior número de pontos que você já teve.'],
        'torneio' => ['🏟️', 'Campeão da semana', 'Ganhe o campeonato semanal', [[1, 300], [3, 600], [10, 1500]], 'modos', 'Pontos de seg a sex (19h-22h) e mata-mata no fim de semana (Campeonatos).'],
        'missoes' => ['📋', 'Dedicado', 'Complete missões do dia', [[10, 50], [50, 200], [200, 600]], 'modos', 'Missões diárias resgatadas.'],
        'fiel' => ['📆', 'Presença', 'Pegue o prêmio de login em dias diferentes', [[7, 50], [30, 200], [100, 500], [365, 1500]], 'modos', 'Não precisa ser seguido: conta o total de dias.'],
        'mercado' => ['💰', 'Comerciante', 'Venda cartas no Mercado', [[1, 50], [10, 150], [50, 400]], 'social', 'Anuncie suas repetidas no Mercado.'],
        'trocas' => ['🔁', 'Bom de troca', 'Faça trocas (aceitas)', [[1, 50], [10, 200], [30, 500]], 'social', 'Mercado › Trocas.'],
        'amigos' => ['🤝', 'Popular', 'Tenha amigos no jogo', [[1, 50], [5, 150], [15, 400]], 'social', 'Peça amizade pelo nome ou pelo perfil.'],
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
    // vitória perfeita: o rival não venceu nenhuma rodada (Tutorial e Treino não contam)
    $perfeita = $venceu && empty($estado['tutorial']) && empty($estado['treino']) && (int)($s['rodadas'] ?? 0) > 0
        && (int)($estado['stats'][(string)(3 - $lado)]['rodadas'] ?? 0) === 0 ? 1 : 0;
    db()->prepare('UPDATE perfil_stats SET partidas = partidas + 1, golpes = golpes + ?, rodadas = rodadas + ?,
                   sequencia = IF(?, sequencia + 1, 0), melhor_sequencia = GREATEST(melhor_sequencia, IF(?, sequencia, 0)),
                   max_pontos = GREATEST(max_pontos, ?), perfeitas = perfeitas + ? WHERE usuario_id = ?')
        ->execute([(int)($s['golpes'] ?? 0), (int)($s['rodadas'] ?? 0), $venceu, $venceu, $pontosAgora, $perfeita, $uid]);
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
    $q2 = function (string $sql) use ($uid) {
        $x = db()->prepare($sql);
        $x->execute([$uid, $uid]);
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
        'perfeito' => $st['perfeitas'] ?? 0,
        'dificil' => $q("SELECT COUNT(*) FROM partidas WHERE j1 = ? AND modo = 'ia' AND nivel_ia = 'dificil' AND status = 'fim' AND vencedor = 1
                         AND JSON_EXTRACT(estado, '$.historia') IS NULL AND JSON_EXTRACT(estado, '$.treino') IS NULL AND JSON_EXTRACT(estado, '$.tutorial') IS NULL"),
        'online' => $q2("SELECT COUNT(*) FROM partidas WHERE modo = 'online' AND status = 'fim' AND ((j1 = ? AND vencedor = 1) OR (j2 = ? AND vencedor = 2))"),
        'pacotes' => $q('SELECT COUNT(*) FROM aberturas WHERE usuario_id = ?'),
        'estrelas_hist' => $q('SELECT COALESCE(SUM(estrelas), 0) FROM historia_progresso WHERE usuario_id = ?'),
        'torneio' => $q("SELECT COUNT(*) FROM semanal WHERE campeao = ? AND status = 'fim'"),
        'missoes' => $q('SELECT COUNT(*) FROM diarias WHERE usuario_id = ? AND resgatada = 1 AND idx < ' . (defined('SEM_IDX') ? SEM_IDX : 10)),
        'fiel' => $q('SELECT COALESCE(MAX(total), 0) FROM login_diario WHERE usuario_id = ?'),
        'amigos' => $q2("SELECT COUNT(*) FROM amigos WHERE status = 'aceito' AND (de = ? OR para = ?)"),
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
    foreach (pf_conquistas_def() as $id => $d) {
        [$icone, $nome, $desc, $niveis] = $d;
        $v = $m[$id] ?? 0;
        $lv = [];
        foreach ($niveis as $i => $n) {
            $med = PF_MEDALHAS[min($i, 4)]; // bronze, prata, ouro, platina, diamante
            $lv[] = ['nivel' => $i + 1, 'meta' => $n[0], 'moedas' => $n[1], 'rotulo' => $n[2] ?? null, 'medalha' => $med[0], 'medalha_icone' => $med[1], 'pontos' => $med[2],
                'alcancado' => $v >= $n[0], 'resgatado' => !empty($feitos[$id][$i + 1])];
        }
        $alc = count(array_filter($lv, fn($x) => $x['alcancado']));
        $prox = $lv[$alc] ?? null;
        $antes = $alc ? $lv[$alc - 1]['meta'] : 0;
        $r[] = ['id' => $id, 'icone' => $icone, 'nome' => $nome, 'descricao' => $desc, 'categoria' => $d[4] ?? 'partidas', 'dica' => $d[5] ?? '',
            'valor' => $v, 'niveis' => $lv, 'alcancados' => $alc, 'total' => count($lv), 'proxima' => $prox,
            // quanto falta para o próximo nível (0 a 100), contando a partir do nível anterior
            'progresso' => $prox ? (int)min(99, floor(100 * max(0, $v - $antes) / max(1, $prox['meta'] - $antes))) : 100,
            'medalha' => $alc ? $lv[$alc - 1]['medalha'] : null, 'medalha_icone' => $alc ? $lv[$alc - 1]['medalha_icone'] : null,
            'pontos' => array_sum(array_map(fn($x) => $x['alcancado'] ? $x['pontos'] : 0, $lv)),
            'para_resgatar' => count(array_filter($lv, fn($x) => $x['alcancado'] && !$x['resgatado'])),
            'moedas_resgatar' => array_sum(array_map(fn($x) => $x['alcancado'] && !$x['resgatado'] ? $x['moedas'] : 0, $lv))];
    }
    return $r;
}

/** Quantas medalhas de cada tipo o jogador tem (para a vitrine do perfil). */
function pf_medalhas(array $cq): array
{
    $r = [];
    foreach (PF_MEDALHAS as [$id, $icone]) {
        $r[$id] = ['icone' => $icone, 'qtd' => 0];
    }
    foreach ($cq as $c) {
        foreach ($c['niveis'] as $l) {
            if ($l['alcancado']) {
                $r[$l['medalha']]['qtd']++;
            }
        }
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
        $modo = !empty($e['tutorial']) ? '🎓 Tutorial' : ($h ? (!empty($h['crossover']) ? '⚔️ Chefe · ' . $h['crossover']['evento_nome'] : '📖 ' . $h['anime'] . ' · fase ' . $h['fase'])
            : (!empty($e['treino']) ? '🏋️ Treino · ' . $e['treino']['anime'] : (!empty($e['casual']) ? '🎮 Online casual'
            : (['ia' => '🤖 Batalha', 'online' => '⚔️ Ranqueado', 'sala' => '🤝 Sala'][$p['modo']] ?? $p['modo']))));
        if (!empty($e['treino'])) {
            $op = '🏋️ Deck de ' . $e['treino']['anime'];
        }
        $pr = $e['premios'][(string)$lado] ?? [];
        $r[] = ['id' => (int)$p['id'], 'quando' => $p['atualizado_em'], 'modo' => $modo, 'oponente' => $op ?? '?',
            'resultado' => $v === 0 ? 'empate' : ($v === $lado ? 'vitoria' : 'derrota'), 'motivo' => $fim['motivo'] ?? '',
            'rodadas' => (int)($e['stats'][(string)$lado]['rodadas'] ?? 0), 'rodadas_dele' => (int)($e['stats'][(string)(3 - $lado)]['rodadas'] ?? 0),
            'moedas' => (int)($pr['moedas'] ?? 0), 'pontos' => (int)($pr['pontos'] ?? 0), 'replay' => !empty($e['log'])];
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
        'conquistas' => $cq, 'conquistas_feitas' => array_sum(array_column($cq, 'alcancados')), 'conquistas_total' => array_sum(array_column($cq, 'total')),
        'conquistas_pontos' => array_sum(array_column($cq, 'pontos')), 'conquistas_categorias' => PF_CATEGORIAS,
        'medalhas' => pf_medalhas($cq), 'vitrine' => pf_vitrine($uid)];
    if ($proprio) {
        $r['historico'] = pf_historico($uid);
    }
    return $r;
}

/**
 * "Minha vitrine" = o herói da tela Jogar (arena de fundo + 3 cartas em leque), que também é o topo do perfil.
 * Guardado: vitrine_arena (id ou NULL) e vitrine_cartas (JSON [esquerda, centro, direita], null = vaga livre).
 * O que não foi escolhido (ou que o jogador não tem mais) cai no padrão de antes: arena do deck/Loja e
 * cartas do deck ativo (a capa no centro e as duas mais fortes dos lados).
 */
function pf_vitrine_escolha(int $uid): array
{
    require_once __DIR__ . '/visual.php';
    $st = db()->prepare('SELECT vitrine_arena, vitrine_cartas FROM usuarios WHERE id = ?');
    $st->execute([$uid]);
    $l = $st->fetch() ?: [];
    $a = (string)($l['vitrine_arena'] ?? '');
    $arena = $a !== '' && in_array($a, visual_meus($uid, 'arena'), true) ? $a : null;
    $col = colecao($uid);
    $salvas = json_decode((string)($l['vitrine_cartas'] ?? ''), true);
    $cartas = [];
    for ($i = 0; $i < 3; $i++) {
        $id = is_array($salvas) ? ($salvas[$i] ?? null) : null;
        $cartas[] = is_string($id) && isset(catalogo()[$id]) && ($col[$id] ?? 0) > 0 ? $id : null;
    }
    return ['arena' => $arena, 'cartas' => $cartas];
}

/** Vitrine pronta para mostrar (perfil): arena (item) e as 3 cartas [esq, centro, dir], já com o padrão nas vagas livres. */
function pf_vitrine(int $uid): array
{
    require_once __DIR__ . '/visual.php';
    require_once __DIR__ . '/decks.php';
    $esc = pf_vitrine_escolha($uid);
    $arena = $esc['arena'] !== null ? (visual_itens('arena')[$esc['arena']] ?? null) : visual_arena_partida($uid, (int)date('Ymd'), 0);
    $cat = catalogo();
    $ativo = null;
    foreach (dk_lista($uid) as $d) {
        if ($d['ativo']) {
            $ativo = $d;
        }
    }
    $ids = array_values(array_filter($ativo['cartas'] ?? [], fn($id) => isset($cat[$id])));
    $capa = $ativo['capa'] ?? null;
    $outras = array_values(array_filter($ids, fn($id) => $id !== $capa));
    usort($outras, fn($x, $y) => poder_carta($cat[$y]) <=> poder_carta($cat[$x]));
    $padrao = [$outras[0] ?? null, $capa, $outras[1] ?? null];
    $usadas = array_filter($esc['cartas']);
    $sobra = array_values(array_filter([$capa, ...$outras], fn($id) => !in_array($id, $usadas, true)));
    $tres = [];
    foreach ($esc['cartas'] as $i => $id) {
        if ($id === null) { // vaga livre: a do padrão, sem repetir uma carta escolhida
            $id = $padrao[$i] !== null && !in_array($padrao[$i], $usadas, true) ? $padrao[$i] : array_shift($sobra);
            $usadas[] = $id;
            $sobra = array_values(array_filter($sobra, fn($x) => $x !== $id));
        }
        $tres[] = $id;
    }
    return ['arena' => $arena, 'cartas' => $tres, 'escolha' => $esc];
}

/** O que o dono pode pôr na vitrine: as arenas que tem e as cartas da coleção. */
function pf_vitrine_opcoes(int $uid): array
{
    require_once __DIR__ . '/visual.php';
    $arenas = array_values(array_intersect_key(visual_itens('arena'), array_flip(visual_meus($uid, 'arena'))));
    $cartas = array_keys(array_filter(colecao($uid), fn($q, $id) => $q > 0 && isset(catalogo()[$id]), ARRAY_FILTER_USE_BOTH));
    return ['arenas' => $arenas, 'cartas' => array_map('strval', $cartas)];
}

/** Salva a vitrine. $arena '' = a de sempre (deck/Loja); $cartas: [esq, centro, dir], '' ou null = a do deck. */
function pf_salvar_vitrine(int $uid, string $arena, array $cartas): array
{
    require_once __DIR__ . '/visual.php';
    if ($arena !== '' && !in_array($arena, visual_meus($uid, 'arena'), true)) {
        falhar('Você não tem essa arena.');
    }
    $col = colecao($uid);
    $tres = [];
    for ($i = 0; $i < 3; $i++) {
        $id = $cartas[$i] ?? null;
        $id = $id === null || $id === '' ? null : (string)$id;
        if ($id !== null && (!isset(catalogo()[$id]) || ($col[$id] ?? 0) < 1)) {
            falhar('Só dá para expor cartas que estão na sua coleção.');
        }
        if ($id !== null && in_array($id, $tres, true)) {
            falhar('Escolha cartas diferentes para cada lugar.');
        }
        $tres[] = $id;
    }
    db()->prepare('UPDATE usuarios SET vitrine_arena = ?, vitrine_cartas = ? WHERE id = ?')
        ->execute([$arena === '' ? null : $arena, array_filter($tres) ? json_encode($tres) : null, $uid]);
    return pf_vitrine($uid);
}
