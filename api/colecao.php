<?php
// Catálogo de cartas, coleção do jogador, deck e venda de repetidas.
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';
require __DIR__ . '/../lib/extras.php';

api(function (string $acao, array $in, string $metodo) {
    $uid = usuario_id();
    switch ($acao) {
        case 'catalogo':
            $d = regras_dados();
            return ['atributos' => atributos(), 'cartas' => array_values(catalogo()),
                'elementos' => array_values($d['elementos']), 'bonus_elemento' => $d['bonus_elemento'],
                'efeitos' => array_values($d['efeitos']), 'energia' => $d['energia'], 'tamanho_deck' => (int)config('tamanho_deck'), 'deck_pontos_max' => (int)config('deck_pontos_max'), 'deck_custo' => config('deck_custo'), 'deck_max_divinas' => (int)config('deck_max_divinas'), 'deck_custo_capita' => (int)config('deck_custo_capita'),
                'venda_repetida' => config('venda_repetida'), 'sinergia' => config('sinergia'), 'bonus_estrela' => $d['bonus_estrela'], 'golpe_max' => $d['golpe_max'],
                'custo_estrela' => config('custo_estrela'), 'custo_estrela_2em2' => config('custo_estrela_2em2'), 'fusao_2em2' => config('fusao_2em2'), 'premio_album_por_carta' => (int)config('premio_album_por_carta'),
                'max_rodadas' => (int)config('max_rodadas'), 'energia_cada' => (int)config('energia_cada'), 'energia_sequencia' => (int)config('energia_sequencia')];

        case 'minha':
            return ['colecao' => colecao($uid), 'estrelas' => (object)estrelas($uid), 'deck' => deck($uid)];

        case 'evoluir': // gasta repetidas para subir uma estrela
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            $n = evoluir_carta($uid, (string)($in['id'] ?? ''));
            missoes_registrar($uid, 'evoluir');
            return ['estrelas' => $n, 'colecao' => colecao($uid), 'todas_estrelas' => (object)estrelas($uid)];

        case 'albuns':
            return ['albuns' => albuns($uid)];

        case 'resgatar_album':
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            $m = album_resgatar($uid, (string)($in['anime'] ?? ''));
            missoes_registrar($uid, 'album');
            return ['moedas' => $m, 'usuario' => usuario($uid)];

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
