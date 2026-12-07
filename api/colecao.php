<?php
// Catálogo de cartas, coleção do jogador, deck e venda de repetidas.
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';

api(function (string $acao, array $in, string $metodo) {
    $uid = usuario_id();
    switch ($acao) {
        case 'catalogo':
            $d = regras_dados();
            return ['atributos' => atributos(), 'cartas' => array_values(catalogo()),
                'elementos' => array_values($d['elementos']), 'bonus_elemento' => $d['bonus_elemento'],
                'habilidades' => array_values($d['habilidades']), 'energia' => $d['energia'], 'tamanho_deck' => (int)config('tamanho_deck'),
                'venda_repetida' => config('venda_repetida')];

        case 'minha':
            return ['colecao' => colecao($uid), 'deck' => deck($uid)];

        case 'salvar_deck':
            $ids = array_values(array_map('strval', (array)($in['cartas'] ?? [])));
            if ($erro = validar_deck($ids, colecao($uid))) {
                falhar($erro);
            }
            db()->prepare('INSERT INTO decks (usuario_id, cartas) VALUES (?, ?) ON DUPLICATE KEY UPDATE cartas = VALUES(cartas)')
                ->execute([$uid, json_encode($ids)]);
            return ['deck' => $ids];

        case 'deck_automatico':
            $ids = deck_automatico(colecao($uid));
            return ['deck' => $ids];

        case 'vender_repetidas':
            // Vende as cópias extras (deixa sempre 1 de cada carta).
            $total = transacao(function ($pdo) use ($uid) {
                $st = $pdo->prepare('SELECT carta_id, quantidade FROM colecao WHERE usuario_id = ? AND quantidade > 1 FOR UPDATE');
                $st->execute([$uid]);
                $total = 0;
                $precos = config('venda_repetida');
                foreach ($st->fetchAll() as $r) {
                    $c = catalogo()[$r['carta_id']] ?? null;
                    if ($c) {
                        $total += ((int)$r['quantidade'] - 1) * (int)$precos[$c['raridade']];
                    }
                }
                $pdo->prepare('UPDATE colecao SET quantidade = 1 WHERE usuario_id = ? AND quantidade > 1')->execute([$uid]);
                $pdo->prepare('UPDATE usuarios SET moedas = moedas + ? WHERE id = ?')->execute([$total, $uid]);
                return $total;
            });
            return ['ganhou' => $total, 'usuario' => usuario($uid), 'colecao' => colecao($uid)];
    }
    falhar('Ação desconhecida.', 404);
});
