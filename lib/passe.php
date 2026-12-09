<?php
// Passe da temporada: 30 níveis com trilha grátis e premium (comprada com moedas). Acompanha a temporada do ranqueado.
declare(strict_types=1);

require_once __DIR__ . '/cartas.php';
require_once __DIR__ . '/ranqueado.php';
require_once __DIR__ . '/visual.php';

function ps_cfg(): array
{
    return (config('passe') ?? []) + ['niveis' => 30, 'pontos_nivel' => 100, 'preco' => 1200, 'ganho' => [],
        'moedas_gratis' => 30, 'moedas_premium' => 60, 'gratis' => [], 'premium' => [], 'colecoes' => []];
}

/** Itens exclusivos desta temporada (rodízio das coleções do config). */
function ps_colecao(int $tid): array
{
    $cols = ps_cfg()['colecoes'];
    return $cols ? $cols[($tid - 1) % count($cols)] : [];
}

/** Prêmio de um nível numa trilha ('g' grátis, 'p' premium), já com nome e ícone para a tela. */
function ps_premio(string $trilha, int $nivel, int $tid): array
{
    $c = ps_cfg();
    $def = ($trilha === 'p' ? $c['premium'] : $c['gratis'])[$nivel] ?? ['moedas', (int)($trilha === 'p' ? $c['moedas_premium'] : $c['moedas_gratis'])];
    $nomesR = ['rara' => 'Rara', 'epica' => 'Épica', 'lendaria' => 'Lendária', 'mitica' => 'Mítica', 'divina' => 'Divina', 'comum' => 'Comum', 'incomum' => 'Incomum'];
    if ($def[0] === 'carta') {
        return ['tipo' => 'carta', 'raridade' => $def[1], 'nome' => 'Carta ' . ($nomesR[$def[1]] ?? $def[1]), 'icone' => '🃏'];
    }
    if ($def[0] === 'item') {
        $it = ps_colecao($tid)[$def[1]] ?? null;
        if ($it) {
            return ['tipo' => 'item', 'item_tipo' => $it[0], 'item' => $it[1], 'nome' => ($it[0] === 'arena' ? 'Arena ' : 'Verso ') . $it[2],
                'icone' => $it[3], 'cor1' => $it[4], 'cor2' => $it[5]];
        }
        $def = ['moedas', 300];
    }
    return ['tipo' => 'moedas', 'moedas' => (int)$def[1], 'nome' => $def[1] . ' moedas', 'icone' => '🪙'];
}

/** A linha do passe do jogador na temporada atual (cria se ainda não existe). */
function ps_linha(int $uid, ?int $tid = null, bool $travar = false): array
{
    $tid ??= rq_temporada()['id'];
    db()->prepare('INSERT IGNORE INTO passe (usuario_id, temporada_id) VALUES (?, ?)')->execute([$uid, $tid]);
    $st = db()->prepare('SELECT pontos, premium, resgatados FROM passe WHERE usuario_id = ? AND temporada_id = ?' . ($travar ? ' FOR UPDATE' : ''));
    $st->execute([$uid, $tid]);
    $r = $st->fetch();
    return ['temporada' => $tid, 'pontos' => (int)$r['pontos'], 'premium' => (bool)$r['premium'],
        'resgatados' => json_decode((string)($r['resgatados'] ?? '[]'), true) ?: []];
}

function ps_nivel(int $pontos): int
{
    $c = ps_cfg();
    return min((int)$c['niveis'], intdiv($pontos, max(1, (int)$c['pontos_nivel'])));
}

/** Pontos do passe por partida. Devolve os pontos ganhos e se subiu de nível. */
function ps_ganhar(int $uid, string $res): array
{
    $c = ps_cfg();
    $ganho = (int)($c['ganho'][$res] ?? 0);
    // temporada aberta, sem virar a temporada aqui (isto roda no meio do fim da partida)
    $tid = (int)db()->query('SELECT id FROM temporadas WHERE encerrada = 0 ORDER BY id DESC LIMIT 1')->fetchColumn();
    if (!$tid || !$ganho) {
        return ['pontos' => 0, 'subiu' => false, 'nivel' => 0];
    }
    $l = ps_linha($uid, $tid);
    $teto = (int)$c['niveis'] * (int)$c['pontos_nivel'];
    $novo = max($l['pontos'], min($teto, $l['pontos'] + $ganho));
    if ($novo === $l['pontos']) {
        return ['pontos' => 0, 'subiu' => false, 'nivel' => ps_nivel($novo)];
    }
    db()->prepare('UPDATE passe SET pontos = ? WHERE usuario_id = ? AND temporada_id = ?')->execute([$novo, $uid, $l['temporada']]);
    return ['pontos' => $novo - $l['pontos'], 'subiu' => ps_nivel($novo) > ps_nivel($l['pontos']), 'nivel' => ps_nivel($novo)];
}

/** Tudo para a tela do passe. */
function ps_tela(int $uid): array
{
    $c = ps_cfg();
    $t = rq_temporada();
    $l = ps_linha($uid, $t['id']);
    $nivel = ps_nivel($l['pontos']);
    $niveis = [];
    $prontos = 0;
    for ($n = 1; $n <= (int)$c['niveis']; $n++) {
        $linha = ['nivel' => $n, 'liberado' => $n <= $nivel];
        foreach (['g', 'p'] as $tr) {
            $pr = ps_premio($tr, $n, $t['id']);
            $pr['resgatado'] = in_array("$tr$n", $l['resgatados'], true);
            $pr['pronto'] = $n <= $nivel && !$pr['resgatado'] && ($tr === 'g' || $l['premium']);
            $prontos += $pr['pronto'] ? 1 : 0;
            $linha[$tr] = $pr;
        }
        $niveis[] = $linha;
    }
    $pn = (int)$c['pontos_nivel'];
    return ['temporada' => $t, 'pontos' => $l['pontos'], 'nivel' => $nivel, 'max' => (int)$c['niveis'], 'pontos_nivel' => $pn,
        'no_nivel' => $nivel >= (int)$c['niveis'] ? $pn : $l['pontos'] % $pn, 'premium' => $l['premium'], 'preco' => (int)$c['preco'],
        'ganho' => $c['ganho'], 'prontos' => $prontos, 'niveis' => $niveis];
}

/** Compra a trilha premium da temporada atual com moedas. */
function ps_comprar(int $uid): void
{
    $preco = (int)ps_cfg()['preco'];
    $tid = rq_temporada()['id'];
    transacao(function ($pdo) use ($uid, $preco, $tid) {
        $l = ps_linha($uid, $tid, true);
        if ($l['premium']) {
            falhar('Você já tem o Passe premium desta temporada.');
        }
        $st = $pdo->prepare('UPDATE usuarios SET moedas = moedas - ? WHERE id = ? AND moedas >= ?');
        $st->execute([$preco, $uid, $preco]);
        if ($st->rowCount() === 0) {
            falhar("Moedas insuficientes: o Passe premium custa $preco.");
        }
        $pdo->prepare('UPDATE passe SET premium = 1 WHERE usuario_id = ? AND temporada_id = ?')->execute([$uid, $tid]);
    });
}

/** Resgata um prêmio (nível e trilha) ou, sem nível, todos os prontos. Devolve o que ganhou. */
function ps_resgatar(int $uid, ?int $nivel = null, ?string $trilha = null): array
{
    $tid = rq_temporada()['id'];
    return transacao(function ($pdo) use ($uid, $nivel, $trilha, $tid) {
        $l = ps_linha($uid, $tid, true);
        $max = ps_nivel($l['pontos']);
        $alvos = [];
        if ($nivel !== null) {
            if (!in_array($trilha, ['g', 'p'], true) || $nivel < 1 || $nivel > $max) {
                falhar('Esse nível ainda não foi alcançado.');
            }
            if ($trilha === 'p' && !$l['premium']) {
                falhar('Esse prêmio é do Passe premium.');
            }
            if (in_array("$trilha$nivel", $l['resgatados'], true)) {
                falhar('Prêmio já resgatado.');
            }
            $alvos[] = [$trilha, $nivel];
        } else {
            for ($n = 1; $n <= $max; $n++) {
                foreach ($l['premium'] ? ['g', 'p'] : ['g'] as $tr) {
                    if (!in_array("$tr$n", $l['resgatados'], true)) {
                        $alvos[] = [$tr, $n];
                    }
                }
            }
        }
        $ganhos = ['moedas' => 0, 'cartas' => [], 'itens' => []];
        $col = colecao($uid);
        foreach ($alvos as [$tr, $n]) {
            $pr = ps_premio($tr, $n, $tid);
            if ($pr['tipo'] === 'moedas') {
                $ganhos['moedas'] += $pr['moedas'];
            } elseif ($pr['tipo'] === 'carta') {
                $op = array_values(array_filter(catalogo(), fn($c) => $c['raridade'] === $pr['raridade'] && !$c['mestra']));
                $novas = array_values(array_filter($op, fn($c) => empty($col[$c['id']])));
                $lista = $novas ?: $op;
                if ($lista) {
                    $id = $lista[random_int(0, count($lista) - 1)]['id'];
                    dar_carta($uid, $id);
                    $col[$id] = ($col[$id] ?? 0) ?: 1;
                    $ganhos['cartas'][] = $id;
                }
            } else {
                $pdo->prepare('INSERT IGNORE INTO visuais (usuario_id, tipo, item) VALUES (?, ?, ?)')->execute([$uid, $pr['item_tipo'], $pr['item']]);
                $ganhos['itens'][] = $pr['nome'];
            }
            $l['resgatados'][] = "$tr$n";
        }
        if ($ganhos['moedas']) {
            $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$ganhos['moedas'], $uid]);
        }
        $pdo->prepare('UPDATE passe SET resgatados = ? WHERE usuario_id = ? AND temporada_id = ?')
            ->execute([json_encode(array_values(array_unique($l['resgatados']))), $uid, $tid]);
        return $ganhos + ['total' => count($alvos)];
    });
}
