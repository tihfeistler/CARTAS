<?php
// Pacotes de moedas pagos em dinheiro (Loja › Moedas), pelo mesmo Checkout do Mercado Pago do Passe premium.
// Cada pacote é uma compra (produto "moedas-<id>"). As moedas entram uma vez só, quando o pagamento é aprovado
// (o jogo confere na API pela referência, como no Passe). Preços e quantidades em config.php ('pacotes_moedas').
declare(strict_types=1);
require_once __DIR__ . '/pagamento.php';

function mp_pacotes(): array
{
    $r = [];
    foreach (config('pacotes_moedas') ?? [] as $p) {
        $r[$p['id']] = ['id' => $p['id'], 'nome' => $p['nome'] ?? '', 'moedas' => (int)$p['moedas'], 'bonus' => (int)($p['bonus'] ?? 0),
            'preco' => (float)$p['preco'], 'icone' => $p['icone'] ?? '🪙', 'destaque' => !empty($p['destaque'])];
    }
    return $r;
}

/** Cria o pedido de um pacote e devolve o link do Mercado Pago. */
function mp_pagar(int $uid, string $id): array
{
    $p = mp_pacotes()[$id] ?? falhar('Pacote de moedas não encontrado.');
    $total = $p['moedas'] + $p['bonus'];
    $c = pg_criar($uid, 'moedas-' . $id, 0, number_format($total, 0, ',', '.') . ' moedas - Duelo de Cartas', $p['preco']);
    return ['id' => (int)$c['id'], 'link' => $c['mp_link']];
}

/** Credita as moedas de uma compra aprovada (uma vez só: a coluna obs marca que já entrou). */
function mp_creditar(array $c): int
{
    $id = substr((string)$c['produto'], 7);
    $p = mp_pacotes()[$id] ?? null;
    if (!$p || $c['status'] !== 'aprovado') {
        return 0;
    }
    $total = $p['moedas'] + $p['bonus'];
    return transacao(function ($pdo) use ($c, $total) {
        $st = $pdo->prepare("UPDATE compras SET obs = 'moedas creditadas' WHERE id = ? AND (obs IS NULL OR obs <> 'moedas creditadas')");
        $st->execute([(int)$c['id']]);
        if ($st->rowCount() !== 1) {
            return 0;
        }
        $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$total, (int)$c['usuario_id']]);
        return $total;
    });
}

/** Confere as compras de moedas do jogador (pendentes e aprovadas sem crédito) e credita o que caiu. */
function mp_verificar(int $uid): array
{
    $st = db()->prepare("SELECT * FROM compras WHERE usuario_id = ? AND produto LIKE 'moedas-%'
        AND (status = 'pendente' OR (status = 'aprovado' AND (obs IS NULL OR obs <> 'moedas creditadas'))) ORDER BY id");
    $st->execute([$uid]);
    $ganhou = 0;
    $pendentes = 0;
    foreach ($st->fetchAll() as $c) {
        $c = pg_verificar($c);
        $ganhou += mp_creditar($c);
        $pendentes += $c['status'] === 'pendente' ? 1 : 0;
    }
    return ['creditadas' => $ganhou, 'pendentes' => $pendentes];
}

function mp_tela(int $uid): array
{
    return ['pacotes' => array_values(mp_pacotes()), 'pagamento' => pg_configurado()] + mp_verificar($uid);
}
