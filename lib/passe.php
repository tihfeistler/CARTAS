<?php
// Passe da temporada: 100 níveis com trilha grátis e premium, com um tema por temporada (animes em destaque e itens
// exclusivos). O premium é pago em dinheiro pelo Mercado Pago (lib/pagamento.php) ou liberado pelo admin.
// Acompanha a temporada do ranqueado.
declare(strict_types=1);

require_once __DIR__ . '/cartas.php';
require_once __DIR__ . '/ranqueado.php';
require_once __DIR__ . '/visual.php';
require_once __DIR__ . '/pagamento.php';

function ps_cfg(): array
{
    return (config('passe') ?? []) + ['niveis' => 100, 'pontos_nivel' => 50, 'ganho' => [],
        'moedas_gratis' => 20, 'moedas_premium' => 40, 'gratis' => [], 'premium' => [], 'temas' => []];
}

/** Tema da temporada: o escolhido no painel (temporadas.tema) ou, sem ele, o rodízio da lista do config.
 *  Nome, ícone, cores, animes em destaque e itens exclusivos ([tipo, id, nome, ícone, cor1, cor2]; a posição na lista é o
 *  'item' N dos prêmios do passe; posição vazia = null, e o prêmio vira moedas). */
function ps_tema(int $tid): array
{
    static $cache = [];
    if (isset($cache[$tid])) {
        return $cache[$tid];
    }
    $t = ps_cfg()['temas'];
    require_once __DIR__ . '/animes.php';
    $tema = $t ? $t[($tid - 1) % count($t)] : [];
    $st = db()->prepare('SELECT tema FROM temporadas WHERE id = ?');
    $st->execute([$tid]);
    $salvo = json_decode((string)$st->fetchColumn(), true);
    if (is_array($salvo) && !empty($salvo['nome'])) {
        $itens = [];
        foreach (array_slice((array)($salvo['itens'] ?? []), 0, 4) as $ref) {
            [$tipo, $id] = str_contains((string)$ref, ':') ? explode(':', (string)$ref, 2) : ['', ''];
            $it = $tipo !== '' ? (visual_itens($tipo, true)[$id] ?? null) : null;
            $itens[] = $it ? [$tipo, $id, $it['nome'], $it['icone'], $it['cor1'], $it['cor2']] : null;
        }
        $tema = ['nome' => (string)$salvo['nome'], 'icone' => (string)($salvo['icone'] ?? '🎟️'), 'cor1' => (string)($salvo['cor1'] ?? '#a78bfa'),
            'cor2' => (string)($salvo['cor2'] ?? '#140a1f'), 'animes' => array_values((array)($salvo['animes'] ?? [])), 'itens' => $itens, 'painel' => true];
    }
    if (isset($tema['animes'])) {
        $tema['animes'] = array_map('an_atual', $tema['animes']); // animes renomeados no painel (partes)
    }
    return $cache[$tid] = $tema + ['nome' => 'Temporada', 'icone' => '🎟️', 'cor1' => '#a78bfa', 'cor2' => '#140a1f', 'animes' => [], 'itens' => []];
}

/** Itens exclusivos desta temporada. */
function ps_colecao(int $tid): array
{
    return ps_tema($tid)['itens'];
}

/** Prêmios por nível da temporada: os do painel (temporadas.trilhas) ou, sem eles, os do config.
 *  ['g' => [nível => [tipo, valor]], 'p' => [...]]; tipo: moedas (quantidade), carta (raridade) ou item (0-3 do tema). */
function ps_trilhas(int $tid): array
{
    static $cache = [];
    if (!isset($cache[$tid])) {
        $c = ps_cfg();
        $st = db()->prepare('SELECT trilhas FROM temporadas WHERE id = ?');
        $st->execute([$tid]);
        $salvo = json_decode((string)$st->fetchColumn(), true);
        $cache[$tid] = is_array($salvo) && isset($salvo['g'], $salvo['p'])
            ? ['g' => (array)$salvo['g'], 'p' => (array)$salvo['p'], 'painel' => true]
            : ['g' => $c['gratis'], 'p' => $c['premium'], 'painel' => false];
    }
    return $cache[$tid];
}

/** Prêmio de um nível numa trilha ('g' grátis, 'p' premium), já com nome e ícone para a tela. */
function ps_premio(string $trilha, int $nivel, int $tid): array
{
    $c = ps_cfg();
    $def = ps_trilhas($tid)[$trilha === 'p' ? 'p' : 'g'][$nivel] ?? ['moedas', (int)($trilha === 'p' ? $c['moedas_premium'] : $c['moedas_gratis'])];
    $nomesR = ['rara' => 'Rara', 'epica' => 'Épica', 'lendaria' => 'Lendária', 'mitica' => 'Mítica', 'divina' => 'Divina', 'comum' => 'Comum', 'incomum' => 'Incomum'];
    if ($def[0] === 'carta') {
        return ['tipo' => 'carta', 'raridade' => $def[1], 'nome' => 'Carta ' . ($nomesR[$def[1]] ?? $def[1]), 'icone' => '🃏'];
    }
    if ($def[0] === 'item') {
        $it = ps_colecao($tid)[$def[1]] ?? null;
        if ($it) {
            return ['tipo' => 'item', 'item_tipo' => $it[0], 'item' => $it[1], 'nome' => (['arena' => 'Arena ', 'avatar' => 'Avatar '][$it[0]] ?? 'Verso ') . $it[2],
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
    $tid = (int)db()->query('SELECT id FROM temporadas WHERE encerrada = 0 AND planejada = 0 ORDER BY id DESC LIMIT 1')->fetchColumn();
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
    $tema = ps_tema($t['id']);
    $aberta = $l['premium'] ? null : pg_compra_aberta($uid, 'passe', $t['id']);
    return ['temporada' => $t, 'pontos' => $l['pontos'], 'nivel' => $nivel, 'max' => (int)$c['niveis'], 'pontos_nivel' => $pn,
        'no_nivel' => $nivel >= (int)$c['niveis'] ? $pn : $l['pontos'] % $pn, 'premium' => $l['premium'],
        'preco' => (float)pg_cfg()['preco_passe'], 'pagamento' => pg_configurado(), 'compra' => $aberta ? ['id' => (int)$aberta['id'], 'link' => $aberta['mp_link']] : null,
        'tema' => ['nome' => $tema['nome'], 'icone' => $tema['icone'], 'cor1' => $tema['cor1'], 'cor2' => $tema['cor2'], 'animes' => $tema['animes']],
        'ganho' => $c['ganho'], 'prontos' => $prontos, 'niveis' => $niveis];
}

/** Começa a compra do Passe premium: devolve o link do Mercado Pago (Pix ou cartão). */
function ps_pagar(int $uid): array
{
    $t = rq_temporada();
    if (ps_linha($uid, $t['id'])['premium']) {
        falhar('Você já tem o Passe premium desta temporada.');
    }
    $tema = ps_tema($t['id']);
    $c = pg_criar($uid, 'passe', $t['id'], 'Passe premium - ' . $t['nome'] . ' (' . $tema['nome'] . ')', (float)pg_cfg()['preco_passe']);
    return ['id' => (int)$c['id'], 'link' => $c['mp_link']];
}

/** Confere no Mercado Pago a compra aberta do jogador; se foi aprovada, libera o premium. */
function ps_verificar(int $uid): array
{
    $t = rq_temporada();
    $st = db()->prepare("SELECT * FROM compras WHERE usuario_id = ? AND produto = 'passe' AND temporada_id = ? ORDER BY id DESC LIMIT 1");
    $st->execute([$uid, $t['id']]);
    $c = $st->fetch();
    if (!$c) {
        return ['status' => 'sem_compra', 'premium' => ps_linha($uid, $t['id'])['premium']];
    }
    $c = pg_verificar($c, $aprovou);
    if ($c['status'] === 'aprovado') {
        db()->prepare('INSERT IGNORE INTO passe (usuario_id, temporada_id) VALUES (?, ?)')->execute([$uid, (int)$c['temporada_id']]);
        db()->prepare('UPDATE passe SET premium = 1 WHERE usuario_id = ? AND temporada_id = ?')->execute([$uid, (int)$c['temporada_id']]);
    }
    return ['status' => $c['status'], 'aprovou' => $aprovou, 'premium' => ps_linha($uid, $t['id'])['premium']];
}

/** Admin: libera (ou tira) o Passe premium de um jogador na temporada atual, sem pagamento pelo jogo. Fica registrado. */
function ps_liberar(int $admin, string $nome, bool $dar, string $obs = ''): array
{
    $st = db()->prepare('SELECT id, nome FROM usuarios WHERE nome = ? OR email = ?');
    $st->execute([$nome, $nome]);
    $u = $st->fetch() ?: falhar('Jogador não encontrado.');
    $tid = rq_temporada()['id'];
    return transacao(function ($pdo) use ($admin, $u, $tid, $dar, $obs) {
        $l = ps_linha((int)$u['id'], $tid, true);
        if ($l['premium'] === $dar) {
            falhar($dar ? 'Esse jogador já tem o premium.' : 'Esse jogador não tem o premium.');
        }
        $pdo->prepare('UPDATE passe SET premium = ? WHERE usuario_id = ? AND temporada_id = ?')->execute([$dar ? 1 : 0, $u['id'], $tid]);
        $agora = time();
        $pdo->prepare("INSERT INTO compras (usuario_id, produto, temporada_id, valor, status, referencia, liberado_por, obs, criado, atualizado)
            VALUES (?, 'passe', ?, 0, ?, ?, ?, ?, ?, ?)")
            ->execute([$u['id'], $tid, $dar ? 'liberado' : 'retirado', 'admin-' . $tid . '-' . $u['id'] . '-' . bin2hex(random_bytes(4)), $admin,
                mb_substr(trim($obs), 0, 200), $agora, $agora]);
        return ['jogador' => $u['nome'], 'premium' => $dar];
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
                $animes = ps_tema($tid)['animes'];
                $todas = array_values(array_filter(catalogo_sorteio(), fn($c) => $c['raridade'] === $pr['raridade'] && !$c['mestra']));
                $op = array_values(array_filter($todas, fn($c) => in_array($c['titulo'], $animes, true))) ?: $todas; // do tema, se houver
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
