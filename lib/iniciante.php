<?php
// Passe de Iniciante: trilha grátis para contas novas, do nível 1 ao nível final (config 'iniciante', padrão 10).
// Cada etapa libera no nível dela E só depois de todas as missões da etapa anterior estarem completas (in_travas). Resgatar uma missão dá moedas e XP; com todas
// as missões da etapa resgatadas, abre o baú da etapa. A formatura (última etapa) pede o nível final e todas as
// etapas anteriores: dá moedas, o avatar exclusivo e uma carta Lendária à escolha entre 3. Enquanto o passe está
// aberto e o jogador está abaixo do nível final, as partidas dão XP extra ('bonus_xp').
// Tabela iniciante: chave 'inicio' (entrou no passe; resgatada 1 = formado), 'e<N>' (baú da etapa) ou id da missão.
declare(strict_types=1);

require_once __DIR__ . '/nivel.php';

function in_cfg(): array
{
    return (config('iniciante') ?? []) + ['ate_nivel' => 10, 'bonus_xp' => 0, 'carta_final' => 'lendaria', 'opcoes_final' => 3, 'etapas' => [], 'avatar' => null];
}

/** Todas as missões, por id: [etapa, objetivo, meta, moedas, xp, texto, atalho]. */
function in_missoes(): array
{
    $r = [];
    foreach (in_cfg()['etapas'] as $n => $e) {
        foreach ($e['missoes'] ?? [] as $m) {
            $r[$m[0]] = ['etapa' => (int)$n, 'objetivo' => $m[1], 'meta' => (int)$m[2], 'moedas' => (int)$m[3], 'xp' => (int)$m[4],
                'texto' => $m[5], 'atalho' => $m[6] ?? null];
        }
    }
    return $r;
}

function in_linhas(int $uid): array
{
    $st = db()->prepare('SELECT chave, progresso, resgatada, opcoes FROM iniciante WHERE usuario_id = ?');
    $st->execute([$uid]);
    $r = [];
    foreach ($st as $l) {
        $r[$l['chave']] = $l;
    }
    return $r;
}

/** Põe a conta no passe se ela ainda está abaixo do nível final. Devolve a linha 'inicio' (ou null: fora do passe). */
function in_garantir(int $uid): ?array
{
    $st = db()->prepare("SELECT progresso, resgatada FROM iniciante WHERE usuario_id = ? AND chave = 'inicio'");
    $st->execute([$uid]);
    $l = $st->fetch() ?: null;
    if (!$l) {
        $xp = (int)db()->query('SELECT xp FROM usuarios WHERE id = ' . $uid)->fetchColumn();
        if (xp_nivel($xp)['nivel'] >= (int)in_cfg()['ate_nivel']) {
            return null; // já era veterano quando o passe chegou
        }
        db()->prepare("INSERT IGNORE INTO iniciante (usuario_id, chave) VALUES (?, 'inicio')")->execute([$uid]);
        $l = ['progresso' => 0, 'resgatada' => 0];
    }
    return $l;
}

/** O passe está aberto (entrou e ainda não se formou)? */
function in_ativo(int $uid): bool
{
    $l = in_garantir($uid);
    return $l !== null && (int)$l['resgatada'] === 0;
}

/** % de XP extra nas partidas: só com o passe aberto e abaixo do nível final. */
function in_bonus_xp(int $uid, int $nivel): int
{
    $c = in_cfg();
    return $nivel < (int)$c['ate_nivel'] && in_ativo($uid) ? (int)$c['bonus_xp'] : 0;
}

/** Conta progresso das missões de contador (chamado por missoes_registrar). */
function in_registrar(int $uid, string $objetivo, int $qtd = 1): void
{
    if ($qtd <= 0 || !in_ativo($uid)) {
        return;
    }
    $ids = array_keys(array_filter(in_missoes(), fn($m) => $m['objetivo'] === $objetivo));
    if (!$ids) {
        return;
    }
    $ins = db()->prepare('INSERT INTO iniciante (usuario_id, chave, progresso) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE progresso = IF(resgatada = 1, progresso, progresso + VALUES(progresso))');
    foreach ($ids as $id) {
        $ins->execute([$uid, $id, $qtd]);
    }
}

/** Progresso das missões que olham a conta (tutorial, Mestre, dias de login) em vez de contar. */
function in_estado(int $uid): array
{
    $st = db()->prepare('SELECT u.tutorial_feito, u.capita_ganha, COALESCE(l.total, 0) AS login
        FROM usuarios u LEFT JOIN login_diario l ON l.usuario_id = u.id WHERE u.id = ?');
    $st->execute([$uid]);
    $r = $st->fetch() ?: [];
    return ['tutorial' => (int)($r['tutorial_feito'] ?? 0), 'mestre' => (int)($r['capita_ganha'] ?? 0), 'login' => (int)($r['login'] ?? 0)];
}

/** Progresso de uma missão: olha a conta (in_estado) ou o contador da tabela. Missão resgatada conta como completa. */
function in_progresso(string $objetivo, ?array $linha, array $estado): int
{
    return array_key_exists($objetivo, $estado) ? $estado[$objetivo] : (int)($linha['progresso'] ?? 0);
}

/** O que tranca cada etapa: null = liberada; 'etapa' = falta completar missões de alguma etapa anterior; 'nivel' = falta nível.
 *  Vale para a tela e para os resgates (missão e baú). Etapa com o baú já aberto conta como completa. */
function in_travas(int $nivel, array $linhas, array $estado): array
{
    $r = [];
    $anteriores = true; // todas as etapas anteriores completas
    foreach (in_cfg()['etapas'] as $n => $e) {
        $n = (int)$n;
        $r[$n] = !$anteriores ? 'etapa' : ($nivel < $n ? 'nivel' : null);
        if ((int)($linhas['e' . $n]['resgatada'] ?? 0) === 1) {
            continue;
        }
        foreach ($e['missoes'] ?? [] as [$id, $obj, $meta]) {
            $l = $linhas[$id] ?? null;
            if ((int)($l['resgatada'] ?? 0) !== 1 && in_progresso($obj, $l, $estado) < (int)$meta) {
                $anteriores = false;
                break;
            }
        }
    }
    return $r;
}

/** Mensagem de erro para quem tenta resgatar algo de uma etapa trancada. */
function in_falhar_trava(string $trava, int $n): never
{
    falhar($trava === 'nivel' ? "Esta etapa libera no nível $n." : 'Complete todas as missões das etapas anteriores primeiro.');
}

/** Tela do passe: etapas, missões, baús e a escolha final. null = a conta não está no passe. */
function in_tela(int $uid): ?array
{
    $ini = in_garantir($uid);
    if (!$ini) {
        return null;
    }
    $c = in_cfg();
    $lin = in_linhas($uid);
    $est = in_estado($uid);
    $nv = xp_nivel((int)usuario($uid)['xp']);
    $nivel = $nv['nivel'];
    $final = (int)max(array_keys($c['etapas']) ?: [1]);
    $travas = in_travas($nivel, $lin, $est);
    $etapas = [];
    $prontos = 0;
    $todasAntes = true; // etapas anteriores à atual já resgatadas
    $atual = null;
    foreach ($c['etapas'] as $n => $e) {
        $n = (int)$n;
        $liberada = $travas[$n] === null;
        $ms = [];
        $todas = true;
        foreach ($e['missoes'] ?? [] as $m) {
            [$id, $obj, $meta, $moedas, $xp, $texto] = $m;
            $l = $lin[$id] ?? null;
            $prog = in_progresso($obj, $l, $est);
            $resg = $l && (int)$l['resgatada'] === 1;
            $feita = $resg || $prog >= $meta;
            $pronta = $liberada && $feita && !$resg;
            $prontos += $pronta ? 1 : 0;
            $todas = $todas && $resg;
            $ms[] = ['id' => $id, 'texto' => $texto, 'meta' => (int)$meta, 'progresso' => min((int)$meta, $resg ? (int)$meta : $prog),
                'moedas' => (int)$moedas, 'xp' => (int)$xp, 'atalho' => $m[6] ?? null, 'feita' => $feita, 'pronta' => $pronta, 'resgatada' => $resg];
        }
        $bau = $lin['e' . $n] ?? null;
        $bauResg = $bau && (int)$bau['resgatada'] === 1;
        $bauPronto = $liberada && !$bauResg && ($n === $final ? $todasAntes : $todas);
        $prontos += $bauPronto ? 1 : 0;
        $p = $e['premio'] ?? [];
        $item = [
            'etapa' => $n, 'nome' => $e['nome'], 'icone' => $e['icone'] ?? '⭐', 'liberada' => $liberada, 'trava' => $travas[$n], 'missoes' => $ms,
            'premio' => ['moedas' => (int)($p['moedas'] ?? 0), 'carta' => $p['carta'] ?? ($n === $final ? $c['carta_final'] : null),
                'avatar' => $p['avatar'] ?? null, 'escolha' => $n === $final],
            'bau_pronto' => $bauPronto, 'bau_resgatado' => $bauResg, 'completa' => $bauResg,
        ];
        if ($n === $final) {
            $item['opcoes'] = $bau && $bau['opcoes'] && (int)$bau['progresso'] === 0 ? json_decode((string)$bau['opcoes'], true) : null;
            if ($item['opcoes']) {
                $prontos++; // falta escolher a carta
            }
        }
        if (!$bauResg && $atual === null) {
            $atual = $n;
        }
        $todasAntes = $todasAntes && $bauResg;
        $etapas[] = $item;
    }
    if ($c['avatar']) {
        require_once __DIR__ . '/visual.php';
        $avs = visual_itens('avatar', true);
        $avatar = $avs[$c['avatar'][1]] ?? null;
    }
    return ['ativo' => (int)$ini['resgatada'] === 0, 'formado' => (int)$ini['resgatada'] === 1, 'nivel' => $nivel, 'nivel_info' => $nv,
        'ate_nivel' => (int)$c['ate_nivel'], 'bonus_xp' => in_bonus_xp($uid, $nivel), 'bonus_xp_cfg' => (int)$c['bonus_xp'],
        'etapa_atual' => $atual ?? $final, 'etapas_total' => count($etapas), 'etapas' => $etapas, 'prontos' => $prontos,
        'avatar' => isset($avatar) && $avatar ? ['tipo' => 'item'] + $avatar : null];
}

/** Resumo para a faixa "Hoje" do Início (null quando não está no passe ou já se formou). */
function in_resumo(int $uid): ?array
{
    if (!in_ativo($uid)) {
        return null;
    }
    $t = in_tela($uid);
    if (!$t) {
        return null;
    }
    $e = $t['etapas'][$t['etapa_atual'] - 1] ?? $t['etapas'][0];
    $prox = null;
    foreach ($e['missoes'] as $m) {
        if (!$m['feita']) {
            $prox = $m['texto'] . ($m['meta'] > 1 ? " ({$m['progresso']}/{$m['meta']})" : '');
            break;
        }
    }
    $feitas = count(array_filter($t['etapas'], fn($x) => $x['completa']));
    return ['etapa' => $e['etapa'], 'nome' => $e['nome'], 'icone' => $e['icone'], 'liberada' => $e['liberada'], 'trava' => $e['trava'], 'total' => $t['etapas_total'],
        'completas' => $feitas, 'prontos' => $t['prontos'], 'proxima' => $prox, 'nivel' => $t['nivel'], 'ate_nivel' => $t['ate_nivel'], 'bonus_xp' => $t['bonus_xp']];
}

/** Resgata uma missão: moedas + XP (o XP pode subir de nível, que paga o prêmio de nível normal). */
function in_resgatar_missao(int $uid, string $id): array
{
    $m = in_missoes()[$id] ?? null;
    if (!$m) {
        falhar('Missão desconhecida.');
    }
    return transacao(function ($pdo) use ($uid, $id, $m) {
        $st = $pdo->prepare('SELECT xp FROM usuarios WHERE id = ? FOR UPDATE');
        $st->execute([$uid]);
        $nivel = xp_nivel((int)$st->fetchColumn())['nivel'];
        if (!in_ativo($uid)) {
            falhar('O Passe de Iniciante não está aberto para esta conta.');
        }
        $st = $pdo->prepare('SELECT progresso, resgatada FROM iniciante WHERE usuario_id = ? AND chave = ? FOR UPDATE');
        $st->execute([$uid, $id]);
        $l = $st->fetch() ?: null;
        if ($l && (int)$l['resgatada'] === 1) {
            falhar('Prêmio já resgatado.');
        }
        $est = in_estado($uid);
        if ($trava = in_travas($nivel, in_linhas($uid), $est)[$m['etapa']]) {
            in_falhar_trava($trava, $m['etapa']);
        }
        $prog = in_progresso($m['objetivo'], $l, $est);
        if ($prog < $m['meta']) {
            falhar('Missão ainda não completa.');
        }
        $pdo->prepare('INSERT INTO iniciante (usuario_id, chave, progresso, resgatada) VALUES (?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE resgatada = 1, progresso = VALUES(progresso)')->execute([$uid, $id, $m['meta']]);
        $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$m['moedas'], $uid]);
        [$xp, $subiu, $moedasNivel] = xp_somar($uid, $m['xp']);
        return ['moedas' => $m['moedas'] + $moedasNivel, 'xp' => $xp, 'nivel_subiu' => $subiu, 'moedas_nivel' => $moedasNivel];
    });
}

/** Abre o baú de uma etapa. Na formatura, sorteia as cartas da escolha final (escolhida depois em in_escolher). */
function in_resgatar_etapa(int $uid, int $n): array
{
    return transacao(function ($pdo) use ($uid, $n) {
        $pdo->prepare('SELECT id FROM usuarios WHERE id = ? FOR UPDATE')->execute([$uid]);
        $t = in_tela($uid);
        if (!$t || !$t['ativo']) {
            falhar('O Passe de Iniciante não está aberto para esta conta.');
        }
        $e = null;
        foreach ($t['etapas'] as $x) {
            if ($x['etapa'] === $n) {
                $e = $x;
            }
        }
        if (!$e) {
            falhar('Etapa desconhecida.');
        }
        if ($e['bau_resgatado']) {
            falhar('Baú já aberto.');
        }
        if (!$e['liberada']) {
            in_falhar_trava($e['trava'], $n);
        }
        if (!$e['bau_pronto']) {
            falhar($e['premio']['escolha'] ? 'Termine as etapas anteriores primeiro.' : 'Resgate todas as missões da etapa primeiro.');
        }
        $c = in_cfg();
        $p = $e['premio'];
        $carta = null;
        $avatar = null;
        $opcoes = null;
        if ($p['escolha']) {
            $opcoes = in_sortear_opcoes($uid, (string)$c['carta_final'], (int)$c['opcoes_final']);
        } elseif ($p['carta']) {
            require_once __DIR__ . '/login_diario.php';
            $carta = ld_sortear_carta($uid, (string)$p['carta']);
        }
        if ($p['avatar']) {
            require_once __DIR__ . '/visual.php';
            $avatar = visual_dar($uid, 'avatar', (string)$p['avatar']) ? (string)$p['avatar'] : null;
        }
        $pdo->prepare('INSERT INTO iniciante (usuario_id, chave, progresso, resgatada, opcoes) VALUES (?, ?, 0, 1, ?)')
            ->execute([$uid, 'e' . $n, $opcoes ? json_encode($opcoes) : null]);
        if ($p['moedas']) {
            $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$p['moedas'], $uid]);
        }
        if ($p['escolha'] && !$opcoes) { // sem carta para escolher: forma direto
            $pdo->prepare("UPDATE iniciante SET resgatada = 1 WHERE usuario_id = ? AND chave = 'inicio'")->execute([$uid]);
        }
        return ['etapa' => $n, 'moedas' => $p['moedas'], 'carta' => $carta, 'avatar' => $avatar, 'opcoes' => $opcoes];
    });
}

/** Sorteia N cartas diferentes da raridade (de preferência que o jogador não tem; nunca carta Mestre). */
function in_sortear_opcoes(int $uid, string $raridade, int $n): array
{
    $col = colecao($uid);
    $op = array_values(array_filter(catalogo_sorteio(), fn($c) => $c['raridade'] === $raridade && !$c['mestra'])); // sem exclusivas de evento
    $novas = array_values(array_filter($op, fn($c) => empty($col[$c['id']])));
    $lista = count($novas) >= $n ? $novas : $op;
    shuffle($lista);
    return array_map(fn($c) => $c['id'], array_slice($lista, 0, $n));
}

/** Escolhe a carta da formatura entre as sorteadas e fecha o passe. */
function in_escolher(int $uid, string $carta): array
{
    $final = (int)max(array_keys(in_cfg()['etapas']) ?: [1]);
    return transacao(function ($pdo) use ($uid, $carta, $final) {
        $st = $pdo->prepare('SELECT progresso, opcoes FROM iniciante WHERE usuario_id = ? AND chave = ? FOR UPDATE');
        $st->execute([$uid, 'e' . $final]);
        $l = $st->fetch();
        if (!$l || !$l['opcoes']) {
            falhar('Abra o baú da formatura primeiro.');
        }
        if ((int)$l['progresso'] === 1) {
            falhar('Você já escolheu a sua carta.');
        }
        if (!in_array($carta, json_decode((string)$l['opcoes'], true) ?: [], true)) {
            falhar('Escolha uma das cartas sorteadas.');
        }
        dar_carta($uid, $carta);
        $pdo->prepare('UPDATE iniciante SET progresso = 1 WHERE usuario_id = ? AND chave = ?')->execute([$uid, 'e' . $final]);
        $pdo->prepare("UPDATE iniciante SET resgatada = 1 WHERE usuario_id = ? AND chave = 'inicio'")->execute([$uid]);
        return ['carta' => $carta];
    });
}
