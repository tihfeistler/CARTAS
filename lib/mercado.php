<?php
// Mercado e trocas entre jogadores. Só cartas REPETIDAS entram (o jogador sempre fica com 1 cópia).
// A cópia anunciada ou oferecida sai da coleção na hora ("fica guardada") e volta se o anúncio/troca for cancelado.
declare(strict_types=1);

require_once __DIR__ . '/cartas.php';
require_once __DIR__ . '/extras.php';
require_once __DIR__ . '/seguranca.php';

function mc_cfg(): array
{
    return (config('mercado') ?? []) + ['taxa' => 10, 'max_anuncios' => 10, 'max_trocas' => 10, 'preco_max_vezes' => 20, 'moedas_troca_max' => 5000];
}

/** Faixa de preço de uma carta: mínimo = preço de venda ao jogo; máximo = X vezes isso. */
function mc_faixa(string $cartaId): array
{
    $rar = (string)(catalogo()[$cartaId]['raridade'] ?? 'comum');
    $min = (int)(config('venda_repetida')[$rar] ?? 5);
    return ['min' => $min, 'max' => $min * (int)mc_cfg()['preco_max_vezes']];
}

/** Cartas repetidas do jogador: carta => quantas cópias podem sair (quantidade - 1). */
function mc_repetidas(int $uid): array
{
    $r = [];
    foreach (colecao($uid) as $id => $q) {
        if ($q > 1) {
            $r[$id] = $q - 1;
        }
    }
    return $r;
}

/** Tira 1 cópia repetida da coleção (falha se só sobrar a última). */
function mc_guardar_carta(PDO $pdo, int $uid, string $cartaId): void
{
    $st = $pdo->prepare('UPDATE colecao SET quantidade = quantidade - 1 WHERE usuario_id = ? AND carta_id = ? AND quantidade >= 2');
    $st->execute([$uid, $cartaId]);
    if ($st->rowCount() === 0) {
        falhar('Só dá para usar cartas repetidas: você precisa ficar com pelo menos 1 cópia.');
    }
}

function mc_nome_carta(string $id): string
{
    return (string)(catalogo()[$id]['nome'] ?? $id);
}

function mc_anunciar(int $uid, string $cartaId, int $preco): int
{
    seg_pode_negociar($uid); // nível mínimo (contas falsas novas não vendem)
    if (!isset(catalogo()[$cartaId])) {
        falhar('Carta não encontrada.');
    }
    $f = mc_faixa($cartaId);
    if ($preco < $f['min'] || $preco > $f['max']) {
        falhar("Preço desta carta: de {$f['min']} a {$f['max']} moedas.");
    }
    return transacao(function ($pdo) use ($uid, $cartaId, $preco) {
        $st = $pdo->prepare("SELECT COUNT(*) FROM mercado WHERE vendedor_id = ? AND status = 'aberto'");
        $st->execute([$uid]);
        $max = (int)mc_cfg()['max_anuncios'];
        if ((int)$st->fetchColumn() >= $max) {
            falhar("Você já tem $max anúncios abertos. Cancele um ou espere vender.");
        }
        mc_guardar_carta($pdo, $uid, $cartaId);
        $pdo->prepare('INSERT INTO mercado (vendedor_id, carta_id, preco) VALUES (?, ?, ?)')->execute([$uid, $cartaId, $preco]);
        return (int)$pdo->lastInsertId();
    });
}

function mc_cancelar(int $uid, int $id): void
{
    transacao(function ($pdo) use ($uid, $id) {
        $st = $pdo->prepare("SELECT * FROM mercado WHERE id = ? AND vendedor_id = ? AND status = 'aberto' FOR UPDATE");
        $st->execute([$id, $uid]);
        $a = $st->fetch();
        if (!$a) {
            falhar('Anúncio não encontrado.');
        }
        $pdo->prepare("UPDATE mercado SET status = 'cancelado', fechado_em = NOW() WHERE id = ?")->execute([$id]);
        dar_carta($uid, $a['carta_id']);
    });
}

/** Compra: a carta vai para o comprador e as moedas (menos a taxa) para o vendedor. */
function mc_comprar(int $uid, int $id): array
{
    seg_pode_negociar($uid);
    $st = db()->prepare('SELECT vendedor_id FROM mercado WHERE id = ?');
    $st->execute([$id]);
    if ($vend = $st->fetchColumn()) {
        seg_pode_negociar($uid, (int)$vend); // vendedor e comprador do mesmo dono: não
    }
    return transacao(function ($pdo) use ($uid, $id) {
        $st = $pdo->prepare("SELECT * FROM mercado WHERE id = ? AND status = 'aberto' FOR UPDATE");
        $st->execute([$id]);
        $a = $st->fetch();
        if (!$a) {
            falhar('Este anúncio não está mais à venda.');
        }
        if ((int)$a['vendedor_id'] === $uid) {
            falhar('Este anúncio é seu.');
        }
        $preco = (int)$a['preco'];
        $st = $pdo->prepare('SELECT moedas FROM usuarios WHERE id = ? FOR UPDATE');
        $st->execute([$uid]);
        if ((int)$st->fetchColumn() < $preco) {
            falhar('Moedas insuficientes.');
        }
        $recebe = $preco - (int)floor($preco * (int)mc_cfg()['taxa'] / 100);
        $pdo->prepare('UPDATE usuarios SET moedas = moedas - ? WHERE id = ?')->execute([$preco, $uid]);
        $pdo->prepare("UPDATE mercado SET status = 'vendido', comprador_id = ?, fechado_em = NOW() WHERE id = ?")->execute([$uid, $id]);
        dar_carta($uid, $a['carta_id']);
        $comprador = usuario($uid)['nome'];
        presente_enviar((int)$a['vendedor_id'], null, 0, $recebe,
            'Mercado: ' . $comprador . ' comprou sua ' . mc_nome_carta($a['carta_id']) . " por $preco moedas (você recebe $recebe após a taxa).");
        return ['carta' => $a['carta_id'], 'preco' => $preco];
    });
}

function mc_formatar(array $a): array
{
    return ['id' => (int)$a['id'], 'carta' => $a['carta_id'], 'preco' => (int)$a['preco'], 'status' => $a['status'],
        'vendedor' => $a['vendedor'] ?? null, 'comprador' => $a['comprador'] ?? null, 'criado_em' => $a['criado_em'], 'fechado_em' => $a['fechado_em']];
}

/** Anúncios abertos de outros jogadores, com filtros (anime, raridade, nome) e ordem. */
function mc_lista(int $uid, array $f): array
{
    $st = db()->prepare("SELECT m.*, u.nome AS vendedor FROM mercado m JOIN usuarios u ON u.id = m.vendedor_id
                         WHERE m.status = 'aberto' AND m.vendedor_id <> ? ORDER BY m.id DESC LIMIT 1000");
    $st->execute([$uid]);
    $cat = catalogo();
    $busca = mb_strtolower(trim((string)($f['busca'] ?? '')));
    $r = [];
    foreach ($st as $a) {
        $c = $cat[$a['carta_id']] ?? null;
        if (!$c || (!empty($f['anime']) && $c['titulo'] !== $f['anime']) || (!empty($f['raridade']) && $c['raridade'] !== $f['raridade'])
            || ($busca !== '' && !str_contains(mb_strtolower($c['nome'] . ' ' . $c['titulo']), $busca))) {
            continue;
        }
        $r[] = mc_formatar($a);
    }
    $ordem = (string)($f['ordem'] ?? 'recentes');
    if ($ordem === 'barato') {
        usort($r, fn($x, $y) => $x['preco'] <=> $y['preco']);
    } elseif ($ordem === 'caro') {
        usort($r, fn($x, $y) => $y['preco'] <=> $x['preco']);
    }
    return array_slice($r, 0, 200);
}

/** Meus anúncios abertos e as últimas vendas/compras. */
function mc_meus(int $uid): array
{
    $st = db()->prepare("SELECT m.*, c.nome AS comprador FROM mercado m LEFT JOIN usuarios c ON c.id = m.comprador_id
                         WHERE m.vendedor_id = ? AND (m.status = 'aberto' OR m.status = 'vendido') ORDER BY m.status = 'aberto' DESC, m.id DESC LIMIT 40");
    $st->execute([$uid]);
    $vendas = array_map('mc_formatar', $st->fetchAll());
    $st = db()->prepare("SELECT m.*, v.nome AS vendedor FROM mercado m JOIN usuarios v ON v.id = m.vendedor_id
                         WHERE m.comprador_id = ? ORDER BY m.id DESC LIMIT 20");
    $st->execute([$uid]);
    return ['anuncios' => array_values(array_filter($vendas, fn($a) => $a['status'] === 'aberto')),
        'vendidas' => array_values(array_filter($vendas, fn($a) => $a['status'] === 'vendido')),
        'compradas' => array_map('mc_formatar', $st->fetchAll())];
}

/** Menor preço anunciado de cada carta (para o vendedor ter uma ideia). */
function mc_menores_precos(): array
{
    $r = [];
    foreach (db()->query("SELECT carta_id, MIN(preco) p FROM mercado WHERE status = 'aberto' GROUP BY carta_id") as $l) {
        $r[$l['carta_id']] = (int)$l['p'];
    }
    return $r;
}

// ===== Trocas =====

function troca_usuario_por_nome(string $nome): array
{
    $st = db()->prepare('SELECT id, nome FROM usuarios WHERE nome = ?');
    $st->execute([trim($nome)]);
    $u = $st->fetch();
    if (!$u) {
        falhar('Jogador não encontrado.');
    }
    return ['id' => (int)$u['id'], 'nome' => $u['nome']];
}

/** Propõe: dou 1 cópia repetida (+ moedas opcionais) e quero 1 carta repetida do outro jogador. */
function troca_propor(int $uid, string $paraNome, string $dou, string $quero, int $moedas = 0): int
{
    $para = troca_usuario_por_nome($paraNome);
    if ($para['id'] === $uid) {
        falhar('Escolha outro jogador.');
    }
    seg_pode_negociar($uid, $para['id']);
    $cat = catalogo();
    if (!isset($cat[$dou]) || !isset($cat[$quero])) {
        falhar('Escolha a carta que você dá e a que você quer.');
    }
    $cfg = mc_cfg();
    if ($moedas < 0 || $moedas > (int)$cfg['moedas_troca_max']) {
        falhar('Moedas extras: de 0 a ' . $cfg['moedas_troca_max'] . '.');
    }
    if ((mc_repetidas($para['id'])[$quero] ?? 0) < 1) {
        falhar($para['nome'] . ' não tem essa carta repetida.');
    }
    $id = transacao(function ($pdo) use ($uid, $para, $dou, $quero, $moedas, $cfg) {
        $st = $pdo->prepare("SELECT COUNT(*) FROM trocas WHERE de_id = ? AND status = 'pendente'");
        $st->execute([$uid]);
        if ((int)$st->fetchColumn() >= (int)$cfg['max_trocas']) {
            falhar('Você já tem ' . $cfg['max_trocas'] . ' propostas esperando resposta.');
        }
        mc_guardar_carta($pdo, $uid, $dou);
        if ($moedas > 0) {
            $st = $pdo->prepare('UPDATE usuarios SET moedas = moedas - ? WHERE id = ? AND moedas >= ?');
            $st->execute([$moedas, $uid, $moedas]);
            if ($st->rowCount() === 0) {
                falhar('Moedas insuficientes.');
            }
        }
        $pdo->prepare('INSERT INTO trocas (de_id, para_id, carta_dou, carta_quero, moedas) VALUES (?, ?, ?, ?, ?)')
            ->execute([$uid, $para['id'], $dou, $quero, $moedas]);
        return (int)$pdo->lastInsertId();
    });
    presente_enviar($para['id'], null, 0, 0, 'Troca: ' . usuario($uid)['nome'] . ' quer sua ' . mc_nome_carta($quero)
        . ' e oferece ' . mc_nome_carta($dou) . ($moedas ? " + $moedas moedas" : '') . '. Veja em Mercado > Trocas.');
    return $id;
}

/** Aceitar, recusar (quem recebeu) ou cancelar (quem propôs). */
function troca_resolver(int $uid, int $id, string $acao): string
{
    if ($acao === 'aceitar') {
        $st = db()->prepare('SELECT de_id FROM trocas WHERE id = ? AND para_id = ?');
        $st->execute([$id, $uid]);
        if ($de = $st->fetchColumn()) {
            seg_pode_negociar($uid, (int)$de);
        }
    }
    return transacao(function ($pdo) use ($uid, $id, $acao) {
        $st = $pdo->prepare("SELECT * FROM trocas WHERE id = ? AND status = 'pendente' FOR UPDATE");
        $st->execute([$id]);
        $t = $st->fetch();
        if (!$t) {
            falhar('Esta proposta não está mais pendente.');
        }
        $de = (int)$t['de_id'];
        $para = (int)$t['para_id'];
        $moedas = (int)$t['moedas'];
        $devolver = function () use ($pdo, $de, $t, $moedas) {
            dar_carta($de, $t['carta_dou']);
            if ($moedas > 0) {
                $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$moedas, $de]);
            }
        };
        $nomeQuero = mc_nome_carta($t['carta_quero']);
        $nomeDou = mc_nome_carta($t['carta_dou']);
        if ($acao === 'cancelar') {
            if ($de !== $uid) {
                falhar('Só quem propôs pode cancelar.');
            }
            $devolver();
            $novo = 'cancelada';
        } elseif ($acao === 'recusar') {
            if ($para !== $uid) {
                falhar('Esta proposta não é para você.');
            }
            $devolver();
            $novo = 'recusada';
            presente_enviar($de, null, 0, 0, 'Troca recusada: ' . usuario($uid)['nome'] . " não quis trocar $nomeQuero. Sua $nomeDou voltou para a coleção.");
        } elseif ($acao === 'aceitar') {
            if ($para !== $uid) {
                falhar('Esta proposta não é para você.');
            }
            mc_guardar_carta($pdo, $uid, $t['carta_quero']);
            dar_carta($uid, $t['carta_dou']);
            if ($moedas > 0) {
                $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$moedas, $uid]);
            }
            dar_carta($de, $t['carta_quero']);
            $novo = 'aceita';
            presente_enviar($de, null, 0, 0, 'Troca aceita! ' . usuario($uid)['nome'] . " trocou $nomeQuero pela sua $nomeDou.");
        } else {
            falhar('Ação inválida.');
        }
        $pdo->prepare('UPDATE trocas SET status = ?, fechado_em = NOW() WHERE id = ?')->execute([$novo, $id]);
        return $novo;
    });
}

function trocas_do_jogador(int $uid): array
{
    $st = db()->prepare('SELECT t.*, a.nome AS de_nome, b.nome AS para_nome FROM trocas t
                         JOIN usuarios a ON a.id = t.de_id JOIN usuarios b ON b.id = t.para_id
                         WHERE t.de_id = ? OR t.para_id = ? ORDER BY t.status = \'pendente\' DESC, t.id DESC LIMIT 60');
    $st->execute([$uid, $uid]);
    $r = ['recebidas' => [], 'enviadas' => [], 'historico' => []];
    foreach ($st as $t) {
        $x = ['id' => (int)$t['id'], 'de' => $t['de_nome'], 'para' => $t['para_nome'], 'dou' => $t['carta_dou'], 'quero' => $t['carta_quero'],
            'moedas' => (int)$t['moedas'], 'status' => $t['status'], 'criado_em' => $t['criado_em'], 'minha' => (int)$t['de_id'] === $uid];
        if ($t['status'] !== 'pendente') {
            $r['historico'][] = $x;
        } elseif ($x['minha']) {
            $r['enviadas'][] = $x;
        } else {
            // dá para aceitar? (quem recebeu ainda tem a carta repetida)
            $x['posso'] = (mc_repetidas($uid)[$t['carta_quero']] ?? 0) >= 1;
            $r['recebidas'][] = $x;
        }
    }
    $r['historico'] = array_slice($r['historico'], 0, 15);
    return $r;
}

/** Repetidas de outro jogador (para escolher o que pedir numa troca). */
function troca_repetidas_de(string $nome): array
{
    $u = troca_usuario_por_nome($nome);
    return ['jogador' => $u['nome'], 'repetidas' => (object)mc_repetidas($u['id'])];
}

/** Quem tem cópia repetida desta carta (até 20 jogadores, os que entraram por último primeiro). */
function troca_quem_tem(int $uid, string $cartaId): array
{
    if (!isset(catalogo()[$cartaId])) {
        falhar('Carta não encontrada.');
    }
    $st = db()->prepare('SELECT u.nome, c.quantidade - 1 AS repetidas FROM colecao c JOIN usuarios u ON u.id = c.usuario_id
                         WHERE c.carta_id = ? AND c.quantidade > 1 AND c.usuario_id <> ? ORDER BY u.visto_em IS NULL, u.visto_em DESC LIMIT 20');
    $st->execute([$cartaId, $uid]);
    return array_map(fn($l) => ['nome' => $l['nome'], 'repetidas' => (int)$l['repetidas']], $st->fetchAll());
}
