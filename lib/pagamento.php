<?php
// Pagamentos em dinheiro pelo Mercado Pago (Checkout Pro: Pix e cartão na página do Mercado Pago).
// O jogo roda no PC (localhost), então o aviso automático do Mercado Pago não chega nele: o jogo pergunta à API
// se o pagamento da compra foi aprovado (pela referência da compra). O admin também pode liberar à mão.
declare(strict_types=1);

function pg_cfg(): array
{
    // $GLOBALS['pagamento_teste']: só os testes usam (apontam para um Mercado Pago falso)
    return ($GLOBALS['pagamento_teste'] ?? []) + (config('pagamento') ?? []) + ['access_token' => '', 'api' => 'https://api.mercadopago.com', 'preco_passe' => 9.90,
        'moeda' => 'BRL', 'validade_min' => 60];
}

function pg_configurado(): bool
{
    return trim((string)pg_cfg()['access_token']) !== '';
}

/** Chamada à API do Mercado Pago. Devolve [código HTTP, resposta em array]. */
function pg_http(string $metodo, string $caminho, ?array $corpo = null): array
{
    $c = pg_cfg();
    $ch = curl_init(rtrim($c['api'], '/') . $caminho);
    $h = ['Authorization: Bearer ' . $c['access_token'], 'Content-Type: application/json'];
    if ($metodo === 'POST') {
        $h[] = 'X-Idempotency-Key: ' . bin2hex(random_bytes(16));
    }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_HTTPHEADER => $h]);
    if ($corpo !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corpo, JSON_UNESCAPED_UNICODE));
    }
    $txt = curl_exec($ch);
    $cod = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $erro = curl_error($ch);
    unset($ch);
    if ($txt === false) {
        falhar('Não foi possível falar com o Mercado Pago: ' . $erro, 502);
    }
    return [$cod, json_decode((string)$txt, true) ?: []];
}

/** Compra aberta (pendente e dentro da validade) de um produto, se houver. */
function pg_compra_aberta(int $uid, string $produto, int $tid): ?array
{
    $st = db()->prepare("SELECT * FROM compras WHERE usuario_id = ? AND produto = ? AND temporada_id = ? AND status = 'pendente' AND criado > ? ORDER BY id DESC LIMIT 1");
    $st->execute([$uid, $produto, $tid, time() - 60 * (int)pg_cfg()['validade_min']]);
    return $st->fetch() ?: null;
}

/** Cria (ou reaproveita) o pedido de pagamento e devolve o link do Checkout do Mercado Pago. */
function pg_criar(int $uid, string $produto, int $tid, string $titulo, float $valor): array
{
    if (!pg_configurado()) {
        falhar('O pagamento ainda não foi configurado neste jogo. Peça ao administrador para liberar.');
    }
    if ($c = pg_compra_aberta($uid, $produto, $tid)) {
        return $c;
    }
    $ref = "$produto-$tid-$uid-" . bin2hex(random_bytes(6));
    $u = usuario($uid);
    $corpo = [
        'items' => [['id' => "$produto-$tid", 'title' => $titulo, 'quantity' => 1, 'unit_price' => round($valor, 2), 'currency_id' => pg_cfg()['moeda']]],
        'external_reference' => $ref,
        'expires' => true,
        'expiration_date_to' => date('c', time() + 60 * (int)pg_cfg()['validade_min']),
        'statement_descriptor' => 'DUELO CARTAS',
    ];
    if (!empty($u['email']) && filter_var($u['email'], FILTER_VALIDATE_EMAIL)) {
        $corpo['payer'] = ['email' => $u['email']];
    }
    [$cod, $r] = pg_http('POST', '/checkout/preferences', $corpo);
    if ($cod >= 300 || empty($r['init_point'])) {
        falhar('O Mercado Pago recusou o pedido (' . $cod . '): ' . ($r['message'] ?? 'confira o access_token no config.local.php'), 502);
    }
    $agora = time();
    db()->prepare('INSERT INTO compras (usuario_id, produto, temporada_id, valor, referencia, mp_preferencia, mp_link, criado, atualizado) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$uid, $produto, $tid, round($valor, 2), $ref, (string)($r['id'] ?? ''), (string)$r['init_point'], $agora, $agora]);
    return pg_compra((int)db()->lastInsertId());
}

function pg_compra(int $id): array
{
    $st = db()->prepare('SELECT * FROM compras WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: falhar('Compra não encontrada.', 404);
}

/**
 * Pergunta ao Mercado Pago como está o pagamento da compra. Aprovado (com o valor certo) = 'aprovado'.
 * Devolve a compra atualizada; $aprovou diz se ela acabou de ser aprovada agora.
 */
function pg_verificar(array $c, ?bool &$aprovou = null): array
{
    $aprovou = false;
    if ($c['status'] !== 'pendente' || !pg_configurado()) {
        return $c;
    }
    [$cod, $r] = pg_http('GET', '/v1/payments/search?' . http_build_query(['external_reference' => $c['referencia'], 'sort' => 'date_created', 'criteria' => 'desc']));
    if ($cod >= 300) {
        return $c;
    }
    $novo = null;
    $pag = null;
    foreach ($r['results'] ?? [] as $p) {
        if (($p['external_reference'] ?? '') !== $c['referencia']) {
            continue;
        }
        if (($p['status'] ?? '') === 'approved' && round((float)($p['transaction_amount'] ?? 0), 2) >= round((float)$c['valor'], 2)) {
            [$novo, $pag] = ['aprovado', $p];
            break;
        }
        if (in_array($p['status'] ?? '', ['rejected', 'cancelled', 'refunded', 'charged_back'], true) && $novo === null) {
            [$novo, $pag] = ['recusado', $p];
        }
    }
    if ($novo === null && (int)$c['criado'] < time() - 60 * (int)pg_cfg()['validade_min']) {
        $novo = 'expirado';
    }
    if ($novo === null) {
        return $c;
    }
    $st = db()->prepare("UPDATE compras SET status = ?, mp_pagamento = ?, atualizado = ? WHERE id = ? AND status = 'pendente'");
    $st->execute([$novo, $pag ? (string)($pag['id'] ?? '') : null, time(), $c['id']]);
    $aprovou = $novo === 'aprovado' && $st->rowCount() === 1;
    return pg_compra((int)$c['id']);
}

/**
 * Estornos: um pagamento aprovado pode ser devolvido depois (reembolso ou contestação no cartão). Sem conferir,
 * alguém compraria moedas, gastaria e pediria o dinheiro de volta. Confere as compras aprovadas dos últimos
 * 'dias_estorno' dias; a que foi estornada vira 'estornado', perde as moedas do pacote (até zerar) ou o Passe premium,
 * e fica anotada nas suspeitas. Chamada pelo painel admin (botão "Conferir estornos") e pelo scripts/backup.php.
 */
function pg_conferir_estornos(int $max = 60): array
{
    if (!pg_configurado()) {
        return [];
    }
    $dias = (int)(pg_cfg()['dias_estorno'] ?? 120);
    $st = db()->prepare("SELECT * FROM compras WHERE status = 'aprovado' AND liberado_por IS NULL AND criado > ? ORDER BY id DESC LIMIT " . max(1, min(500, $max)));
    $st->execute([time() - 86400 * $dias]);
    $achados = [];
    foreach ($st->fetchAll() as $c) {
        [$cod, $r] = pg_http('GET', '/v1/payments/search?' . http_build_query(['external_reference' => $c['referencia'], 'sort' => 'date_created', 'criteria' => 'desc']));
        if ($cod >= 300) {
            continue;
        }
        $aprovado = false;
        $estorno = null;
        foreach ($r['results'] ?? [] as $p) {
            if (($p['external_reference'] ?? '') !== $c['referencia']) {
                continue;
            }
            $s = (string)($p['status'] ?? '');
            $aprovado = $aprovado || $s === 'approved';
            if (in_array($s, ['refunded', 'charged_back'], true)) {
                $estorno = $p;
            }
        }
        if (!$estorno || $aprovado) { // ainda há um pagamento aprovado valendo
            continue;
        }
        $feito = transacao(function ($pdo) use ($c, $estorno) {
            $up = $pdo->prepare("UPDATE compras SET status = 'estornado', obs = LEFT(CONCAT(COALESCE(obs, ''), ' | estornado: ', ?), 200), atualizado = ? WHERE id = ? AND status = 'aprovado'");
            $up->execute([(string)($estorno['status'] ?? ''), time(), $c['id']]);
            if ($up->rowCount() !== 1) {
                return null;
            }
            $tirou = 0;
            if (str_starts_with((string)$c['produto'], 'moedas-')) {
                require_once __DIR__ . '/moedas_pagas.php';
                $pac = mp_pacotes()[substr((string)$c['produto'], 7)] ?? null;
                if ($pac && str_contains((string)$c['obs'], 'moedas creditadas')) {
                    $tirou = $pac['moedas'] + $pac['bonus'];
                    $pdo->prepare('UPDATE usuarios SET moedas = GREATEST(0, moedas - ?) WHERE id = ?')->execute([$tirou, (int)$c['usuario_id']]);
                }
            } elseif ($c['produto'] === 'passe') {
                $pdo->prepare('UPDATE passe SET premium = 0 WHERE usuario_id = ? AND temporada_id = ?')->execute([(int)$c['usuario_id'], (int)$c['temporada_id']]);
            }
            require_once __DIR__ . '/seguranca.php';
            seg_anotar('estorno', (int)$c['usuario_id'], null, "compra {$c['id']} ({$c['produto']}) estornada no Mercado Pago" . ($tirou ? ", -$tirou moedas" : ''));
            return ['id' => (int)$c['id'], 'produto' => $c['produto'], 'moedas_tiradas' => $tirou];
        });
        if ($feito) {
            $achados[] = $feito;
        }
    }
    return $achados;
}

/** Compras para o painel admin (mais novas primeiro), com o nome do jogador. */
function pg_lista(int $limite = 100): array
{
    $st = db()->query('SELECT c.*, u.nome, a.nome admin FROM compras c JOIN usuarios u ON u.id = c.usuario_id LEFT JOIN usuarios a ON a.id = c.liberado_por
        ORDER BY c.id DESC LIMIT ' . max(1, min(500, $limite)));
    return array_map(fn($c) => ['id' => (int)$c['id'], 'jogador' => $c['nome'], 'produto' => $c['produto'], 'temporada' => (int)$c['temporada_id'],
        'valor' => (float)$c['valor'], 'status' => $c['status'], 'pagamento' => $c['mp_pagamento'], 'admin' => $c['admin'], 'obs' => $c['obs'],
        'criado' => (int)$c['criado'], 'atualizado' => (int)$c['atualizado']], $st->fetchAll());
}
