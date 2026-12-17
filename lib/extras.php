<?php
// Eventos, missões, campeonatos e presentes (usados pelo jogo e pelo painel do administrador).
declare(strict_types=1);

const OBJETIVOS = [
    'jogar' => 'Jogar partidas',
    'vencer' => 'Vencer partidas (qualquer modo)',
    'vencer_ia' => 'Vencer o computador',
    'vencer_online' => 'Vencer no online',
    'abrir_pacote' => 'Abrir pacotes',
    'vencer_dificil' => 'Vencer o computador no difícil',
    'rodadas' => 'Vencer rodadas',
    'usar_golpe' => 'Usar golpes',
    'sinergia' => 'Vencer rodadas com bônus de sinergia',
    'evoluir' => 'Evoluir cartas',
    'album' => 'Completar álbuns',
    'vencer_ranqueado' => 'Vencer no ranqueado',
    'vencer_historia' => 'Vencer fases do Modo História',
    // só em missões de evento temático (contam quando o deck tem 3+ cartas de um anime do evento)
    'jogar_tema' => 'Jogar com 3+ cartas do anime do evento',
    'vencer_tema' => 'Vencer com 3+ cartas do anime do evento',
    'enfrentar_chefe' => 'Enfrentar chefes do evento',
    'vencer_chefe' => 'Vencer chefes do evento',
];

// As missões da semana ficam na tabela diarias com dia = segunda-feira da semana e idx de 10 em diante
// (10 = baú da semana). As do dia usam idx 0 (baú) a 9.
const SEM_IDX = 10;

/** Segunda-feira da semana atual no fuso do jogo. */
function semana_inicio(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone((string)(config('fuso') ?: 'America/Sao_Paulo'))))->modify('monday this week')->format('Y-m-d');
}

/** Dia atual no fuso do jogo (as diárias viram à meia-noite). */
function hoje(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone((string)(config('fuso') ?: 'America/Sao_Paulo'))))->format('Y-m-d');
}

/** Cria as missões diárias de hoje do jogador, se ainda não existem. */
function diarias_garantir(int $uid): void
{
    $dia = hoje();
    $st = db()->prepare('SELECT COUNT(*) FROM diarias WHERE usuario_id = ? AND dia = ? AND idx < ' . SEM_IDX);
    $st->execute([$uid, $dia]);
    if ((int)$st->fetchColumn() > 0) {
        return;
    }
    $pool = config('diarias') ?? [];
    shuffle($pool);
    $ins = db()->prepare('INSERT IGNORE INTO diarias (usuario_id, dia, idx, objetivo, texto, meta, premio) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $n = min((int)config('diarias_qtd'), count($pool));
    foreach (array_slice($pool, 0, $n) as $i => [$obj, $meta, $premio, $texto]) {
        $ins->execute([$uid, $dia, $i + 1, $obj, $texto, $meta, $premio]);
    }
    if ($n > 0) {
        $ins->execute([$uid, $dia, 0, 'bau', 'Complete as ' . $n . ' missões do dia', $n, (int)config('diarias_bau')]);
    }
}

function diarias_do_jogador(int $uid): array
{
    diarias_garantir($uid);
    $st = db()->prepare('SELECT idx, objetivo, texto, meta, premio, progresso, resgatada FROM diarias WHERE usuario_id = ? AND dia = ? AND idx < ' . SEM_IDX . ' ORDER BY idx = 0, idx');
    $st->execute([$uid, hoje()]);
    return array_map(fn($d) => ['idx' => (int)$d['idx'], 'objetivo' => $d['objetivo'], 'texto' => $d['texto'], 'meta' => (int)$d['meta'],
        'premio' => (int)$d['premio'], 'progresso' => min((int)$d['progresso'], (int)$d['meta']), 'resgatada' => (bool)$d['resgatada'],
        'bau' => (int)$d['idx'] === 0], $st->fetchAll());
}

/** Cria as missões da semana do jogador, se ainda não existem. */
function semanais_garantir(int $uid): void
{
    $dia = semana_inicio();
    $st = db()->prepare('SELECT COUNT(*) FROM diarias WHERE usuario_id = ? AND dia = ? AND idx >= ' . SEM_IDX);
    $st->execute([$uid, $dia]);
    if ((int)$st->fetchColumn() > 0) {
        return;
    }
    $pool = config('semanais') ?? [];
    shuffle($pool);
    $ins = db()->prepare('INSERT IGNORE INTO diarias (usuario_id, dia, idx, objetivo, texto, meta, premio) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $n = min((int)(config('semanais_qtd') ?? 4), count($pool));
    foreach (array_slice($pool, 0, $n) as $i => [$obj, $meta, $premio, $texto]) {
        $ins->execute([$uid, $dia, SEM_IDX + 1 + $i, $obj, $texto, $meta, $premio]);
    }
    if ($n > 0) {
        $ins->execute([$uid, $dia, SEM_IDX, 'bau', 'Complete as ' . $n . ' missões da semana', $n, (int)(config('semanais_bau') ?? 300)]);
    }
}

function semanais_do_jogador(int $uid): array
{
    semanais_garantir($uid);
    $st = db()->prepare('SELECT idx, objetivo, texto, meta, premio, progresso, resgatada FROM diarias WHERE usuario_id = ? AND dia = ? AND idx >= ' . SEM_IDX . ' ORDER BY idx = ' . SEM_IDX . ', idx');
    $st->execute([$uid, semana_inicio()]);
    return array_map(fn($d) => ['idx' => (int)$d['idx'], 'objetivo' => $d['objetivo'], 'texto' => $d['texto'], 'meta' => (int)$d['meta'],
        'premio' => (int)$d['premio'], 'progresso' => min((int)$d['progresso'], (int)$d['meta']), 'resgatada' => (bool)$d['resgatada'],
        'bau' => (int)$d['idx'] === SEM_IDX], $st->fetchAll());
}

/** Resgata uma missão do dia (idx 0..9) ou da semana (idx 10..). */
function diaria_resgatar(int $uid, int $idx): int
{
    return transacao(function ($pdo) use ($uid, $idx) {
        $semana = $idx >= SEM_IDX;
        $bauIdx = $semana ? SEM_IDX : 0;
        $dia = $semana ? semana_inicio() : hoje();
        $st = $pdo->prepare('SELECT meta, premio, progresso, resgatada FROM diarias WHERE usuario_id = ? AND dia = ? AND idx = ? FOR UPDATE');
        $st->execute([$uid, $dia, $idx]);
        $d = $st->fetch();
        if (!$d || (int)$d['progresso'] < (int)$d['meta']) {
            falhar('Missão do dia ainda não completa.');
        }
        if ((int)$d['resgatada'] === 1) {
            falhar('Prêmio já resgatado.');
        }
        $pdo->prepare('UPDATE diarias SET resgatada = 1 WHERE usuario_id = ? AND dia = ? AND idx = ?')->execute([$uid, $dia, $idx]);
        $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([(int)$d['premio'], $uid]);
        if ($idx !== $bauIdx) { // conta para o baú do dia / da semana
            $pdo->prepare('UPDATE diarias SET progresso = progresso + 1 WHERE usuario_id = ? AND dia = ? AND idx = ?')->execute([$uid, $dia, $bauIdx]);
        }
        return (int)$d['premio'];
    });
}

/** Eventos valendo agora. */
function eventos_ativos(): array
{
    return db()->query('SELECT id, nome, descricao, tipo, valor, inicio, fim FROM eventos WHERE inicio <= NOW() AND fim > NOW() ORDER BY fim')->fetchAll();
}

/** Soma dos % dos eventos ativos de um tipo (moedas ou desconto). */
function evento_bonus(string $tipo): int
{
    $st = db()->prepare('SELECT COALESCE(SUM(valor), 0) FROM eventos WHERE tipo = ? AND inicio <= NOW() AND fim > NOW()');
    $st->execute([$tipo]);
    return (int)$st->fetchColumn();
}

/** Soma progresso nas missões ativas daquele objetivo. */
function missoes_registrar(int $uid, string $objetivo, int $qtd = 1): void
{
    if ($qtd <= 0) {
        return;
    }
    diarias_garantir($uid);
    semanais_garantir($uid);
    db()->prepare('UPDATE diarias SET progresso = LEAST(meta, progresso + ?) WHERE usuario_id = ? AND objetivo = ?
                   AND ((dia = ? AND idx > 0 AND idx < ' . SEM_IDX . ') OR (dia = ? AND idx > ' . SEM_IDX . '))')
        ->execute([$qtd, $uid, $objetivo, hoje(), semana_inicio()]);
    // missões de nível liberadas
    nm_garantir($uid);
    $ids = array_column(array_filter(config('missoes_nivel') ?? [], fn($m) => $m[2] === $objetivo), 0);
    if ($ids) {
        db()->prepare('UPDATE missoes_nivel SET progresso = progresso + ? WHERE usuario_id = ? AND resgatada = 0 AND missao IN (' . implode(',', array_fill(0, count($ids), '?')) . ')')
            ->execute(array_merge([$qtd, $uid], $ids));
    }
    db()->prepare('INSERT INTO missoes_progresso (usuario_id, missao_id, progresso)
        SELECT ?, id, ? FROM missoes WHERE ativa = 1 AND objetivo = ? AND inicio <= NOW() AND (fim IS NULL OR fim > NOW())
        ON DUPLICATE KEY UPDATE progresso = progresso + VALUES(progresso)')->execute([$uid, $qtd, $objetivo]);
    require_once __DIR__ . '/iniciante.php';
    in_registrar($uid, $objetivo, $qtd); // Passe de Iniciante
}

function missoes_do_jogador(int $uid): array
{
    $st = db()->prepare('SELECT m.*, COALESCE(p.progresso, 0) AS progresso, COALESCE(p.resgatada, 0) AS resgatada
        FROM missoes m LEFT JOIN missoes_progresso p ON p.missao_id = m.id AND p.usuario_id = ?
        WHERE m.ativa = 1 AND m.inicio <= NOW() AND (m.fim IS NULL OR m.fim > NOW() OR (p.progresso >= m.meta AND p.resgatada = 0))
        ORDER BY m.fim IS NULL, m.fim, m.id');
    $st->execute([$uid]);
    $r = [];
    foreach ($st as $m) {
        $r[] = formatar_missao($m) + ['progresso' => min((int)$m['progresso'], (int)$m['meta']), 'resgatada' => (bool)$m['resgatada']];
    }
    return $r;
}

function formatar_missao(array $m): array
{
    return ['id' => (int)$m['id'], 'titulo' => $m['titulo'], 'descricao' => $m['descricao'], 'objetivo' => $m['objetivo'],
        'objetivo_nome' => OBJETIVOS[$m['objetivo']] ?? $m['objetivo'], 'meta' => (int)$m['meta'],
        'premio_moedas' => (int)$m['premio_moedas'], 'premio_carta' => $m['premio_carta'], 'premio_fichas' => (int)($m['premio_fichas'] ?? 0), 'inicio' => $m['inicio'],
        'fim' => $m['fim'], 'ativa' => (bool)$m['ativa'], 'evento_id' => isset($m['evento_id']) ? (int)$m['evento_id'] ?: null : null];
}

/** Resgata o prêmio de uma missão completa. */
function missao_resgatar(int $uid, int $mid): array
{
    return transacao(function ($pdo) use ($uid, $mid) {
        $st = $pdo->prepare('SELECT m.meta, m.premio_moedas, m.premio_carta, m.premio_fichas, m.evento_id, p.progresso, p.resgatada FROM missoes m
            JOIN missoes_progresso p ON p.missao_id = m.id AND p.usuario_id = ? WHERE m.id = ? FOR UPDATE');
        $st->execute([$uid, $mid]);
        $m = $st->fetch();
        if (!$m || (int)$m['progresso'] < (int)$m['meta']) {
            falhar('Missão ainda não completa.');
        }
        if ((int)$m['resgatada'] === 1) {
            falhar('Prêmio já resgatado.');
        }
        $pdo->prepare('UPDATE missoes_progresso SET resgatada = 1 WHERE usuario_id = ? AND missao_id = ?')->execute([$uid, $mid]);
        $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([(int)$m['premio_moedas'], $uid]);
        if ($m['premio_carta']) {
            dar_carta($uid, $m['premio_carta']);
        }
        $fichas = $m['evento_id'] ? (int)$m['premio_fichas'] : 0; // fichas da loja do evento
        if ($fichas > 0) {
            require_once __DIR__ . '/crossover.php';
            cx_dar_fichas($uid, (int)$m['evento_id'], $fichas);
        }
        return ['moedas' => (int)$m['premio_moedas'], 'carta' => $m['premio_carta']] + ($fichas ? ['fichas' => $fichas] : []);
    });
}

/** Dá cartas/moedas e deixa o aviso para o jogador. */
function presente_enviar(int $uid, ?string $carta, int $qtd, int $moedas, string $msg): void
{
    if ($carta && $qtd > 0) {
        dar_carta($uid, $carta, $qtd);
    }
    if ($moedas !== 0) {
        db()->prepare('UPDATE usuarios SET moedas = GREATEST(0, moedas + ?) WHERE id = ?')->execute([$moedas, $uid]);
    }
    db()->prepare('INSERT INTO presentes (usuario_id, carta_id, quantidade, moedas, mensagem) VALUES (?, ?, ?, ?, ?)')
        ->execute([$uid, $carta && $qtd > 0 ? $carta : null, max(0, $qtd), $moedas, mb_substr($msg, 0, 255)]);
}

function presentes_novos(int $uid): array
{
    $st = db()->prepare('SELECT id, carta_id, quantidade, moedas, mensagem, criado_em FROM presentes WHERE usuario_id = ? AND visto = 0 ORDER BY id');
    $st->execute([$uid]);
    return array_map(fn($p) => ['id' => (int)$p['id'], 'carta' => $p['carta_id'], 'quantidade' => (int)$p['quantidade'],
        'moedas' => (int)$p['moedas'], 'mensagem' => $p['mensagem'], 'criado_em' => $p['criado_em']], $st->fetchAll());
}

/** Partida online/sala entre dois inscritos de um campeonato aberto conta pontos (até 5 por dia contra o mesmo rival: lib/partida.php). */
function campeonato_registrar(int $j1, int $j2, int $vencedor): void
{
    $st = db()->prepare('SELECT c.id FROM campeonatos c
        JOIN campeonato_jogadores a ON a.campeonato_id = c.id AND a.usuario_id = ?
        JOIN campeonato_jogadores b ON b.campeonato_id = c.id AND b.usuario_id = ?
        WHERE c.status = \'aberto\' AND c.inicio <= NOW() AND c.fim > NOW()');
    $st->execute([$j1, $j2]);
    $up = db()->prepare('UPDATE campeonato_jogadores SET pontos = pontos + ?, vitorias = vitorias + ?, empates = empates + ?, derrotas = derrotas + ?
        WHERE campeonato_id = ? AND usuario_id = ?');
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $cid) {
        foreach ([1 => $j1, 2 => $j2] as $lado => $uid) {
            $v = $vencedor === $lado ? 1 : 0;
            $e = $vencedor === 0 ? 1 : 0;
            $up->execute([$v * 3 + $e, $v, $e, (int)($vencedor !== 0 && !$v), $cid, $uid]);
        }
    }
}

function campeonato_tabela(int $cid): array
{
    $st = db()->prepare('SELECT u.id, u.nome, j.pontos, j.vitorias, j.empates, j.derrotas FROM campeonato_jogadores j
        JOIN usuarios u ON u.id = j.usuario_id WHERE j.campeonato_id = ? ORDER BY j.pontos DESC, j.vitorias DESC, j.derrotas, u.nome');
    $st->execute([$cid]);
    return array_map(fn($r) => ['id' => (int)$r['id'], 'nome' => $r['nome'], 'pontos' => (int)$r['pontos'], 'vitorias' => (int)$r['vitorias'],
        'empates' => (int)$r['empates'], 'derrotas' => (int)$r['derrotas']], $st->fetchAll());
}

function campeonatos_lista(?int $uid = null): array
{
    $r = [];
    foreach (db()->query('SELECT * FROM campeonatos ORDER BY status = \'encerrado\', fim DESC') as $c) {
        $tab = campeonato_tabela((int)$c['id']);
        $r[] = ['id' => (int)$c['id'], 'nome' => $c['nome'], 'descricao' => $c['descricao'], 'inicio' => $c['inicio'], 'fim' => $c['fim'],
            'premios' => json_decode($c['premios'], true) ?: [], 'status' => $c['status'], 'tabela' => $tab,
            'inscrito' => $uid !== null && in_array($uid, array_column($tab, 'id'), true)];
    }
    return $r;
}

/** Encerra e paga os prêmios por colocação (como presente). */
function campeonato_encerrar(int $cid): array
{
    return transacao(function ($pdo) use ($cid) {
        $st = $pdo->prepare('SELECT * FROM campeonatos WHERE id = ? FOR UPDATE');
        $st->execute([$cid]);
        $c = $st->fetch();
        if (!$c) {
            falhar('Campeonato não encontrado.', 404);
        }
        if ($c['status'] === 'encerrado') {
            falhar('Este campeonato já foi encerrado.');
        }
        $pdo->prepare("UPDATE campeonatos SET status = 'encerrado' WHERE id = ?")->execute([$cid]);
        $pagos = [];
        foreach (array_values(json_decode($c['premios'], true) ?: []) as $i => $pr) {
            $j = campeonato_tabela($cid)[$i] ?? null;
            if (!$j) {
                break;
            }
            presente_enviar($j['id'], $pr['carta'] ?? null, !empty($pr['carta']) ? 1 : 0, (int)($pr['moedas'] ?? 0),
                ($i + 1) . 'º lugar no campeonato ' . $c['nome']);
            $pagos[] = ['posicao' => $i + 1, 'nome' => $j['nome']];
        }
        return $pagos;
    });
}

// ---------- Missões de nível ----------
/** Libera (cria a linha) das missões de nível que o jogador já alcançou. */
function nm_garantir(int $uid): void
{
    require_once __DIR__ . '/nivel.php';
    $nivel = xp_nivel((int)usuario($uid)['xp'])['nivel'];
    $ins = db()->prepare('INSERT IGNORE INTO missoes_nivel (usuario_id, missao) VALUES (?, ?)');
    foreach (config('missoes_nivel') ?? [] as [$id, $nv]) {
        if ($nivel >= $nv) {
            $ins->execute([$uid, $id]);
        }
    }
}

function nm_lista(int $uid): array
{
    nm_garantir($uid);
    $st = db()->prepare('SELECT missao, progresso, resgatada FROM missoes_nivel WHERE usuario_id = ?');
    $st->execute([$uid]);
    $meus = [];
    foreach ($st as $r) {
        $meus[$r['missao']] = $r;
    }
    $r = [];
    require_once __DIR__ . '/visual.php';
    $avs = visual_itens('avatar', true);
    foreach (config('missoes_nivel') ?? [] as $def) {
        [$id, $nv, $obj, $meta, $moedas, $rar, $texto] = $def;
        $av = isset($def[7], $avs[$def[7]]) ? $avs[$def[7]] : null;
        $m = $meus[$id] ?? null;
        $r[] = ['id' => $id, 'nivel' => $nv, 'objetivo' => $obj, 'meta' => $meta, 'premio' => $moedas, 'carta_raridade' => $rar, 'texto' => $texto,
            'avatar' => $av ? ['tipo' => 'item'] + $av : null,
            'liberada' => $m !== null, 'progresso' => $m ? min((int)$m['progresso'], $meta) : 0, 'resgatada' => $m && (int)$m['resgatada'] === 1];
    }
    return $r;
}

/** Resgata uma missão de nível: moedas e, em algumas, uma carta da raridade (de preferência uma que o jogador não tem). */
function nm_resgatar(int $uid, string $id): array
{
    $def = null;
    foreach (config('missoes_nivel') ?? [] as $m) {
        if ($m[0] === $id) {
            $def = $m;
        }
    }
    if (!$def) {
        falhar('Missão desconhecida.');
    }
    [, , , $meta, $moedas, $rar] = $def;
    $avatar = $def[7] ?? null;
    return transacao(function ($pdo) use ($uid, $id, $meta, $moedas, $rar, $avatar) {
        $st = $pdo->prepare('SELECT progresso, resgatada FROM missoes_nivel WHERE usuario_id = ? AND missao = ? FOR UPDATE');
        $st->execute([$uid, $id]);
        $m = $st->fetch();
        if (!$m || (int)$m['progresso'] < $meta) {
            falhar('Missão ainda não completa.');
        }
        if ((int)$m['resgatada'] === 1) {
            falhar('Prêmio já resgatado.');
        }
        $pdo->prepare('UPDATE missoes_nivel SET resgatada = 1 WHERE usuario_id = ? AND missao = ?')->execute([$uid, $id]);
        $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$moedas, $uid]);
        $carta = null;
        if ($rar) {
            $col = colecao($uid);
            $op = array_values(array_filter(catalogo_sorteio(), fn($c) => $c['raridade'] === $rar && !$c['mestra']));
            $novas = array_values(array_filter($op, fn($c) => empty($col[$c['id']])));
            $lista = $novas ?: $op;
            if ($lista) {
                $carta = $lista[random_int(0, count($lista) - 1)]['id'];
                dar_carta($uid, $carta);
            }
        }
        $av = null;
        if ($avatar) {
            require_once __DIR__ . '/visual.php';
            if ($item = visual_itens('avatar', true)[$avatar] ?? null) {
                visual_dar($uid, 'avatar', $avatar);
                $av = $item['nome'];
            }
        }
        return ['moedas' => $moedas, 'carta' => $carta, 'avatar' => $av];
    });
}
