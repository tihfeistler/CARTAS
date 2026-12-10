<?php
// Mercado (comprar/vender cartas repetidas) e trocas entre jogadores.
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/mercado.php';

api(function (string $acao, array $in, string $metodo) {
    $uid = usuario_id();
    $post = function () use ($metodo) {
        if ($metodo !== 'POST') {
            falhar('Use POST.', 405);
        }
    };
    switch ($acao) {
        case 'lista':
            return ['anuncios' => mc_lista($uid, $in + $_GET)];

        case 'meus':
            $faixas = [];
            foreach (array_keys(mc_repetidas($uid)) as $id) {
                $faixas[$id] = mc_faixa($id);
            }
            return mc_meus($uid) + ['repetidas' => (object)mc_repetidas($uid), 'faixas' => (object)$faixas,
                'menor_preco' => (object)mc_menores_precos(), 'regras' => mc_cfg()];

        case 'anunciar':
            $post();
            mc_anunciar($uid, (string)($in['carta'] ?? ''), (int)($in['preco'] ?? 0));
            return [];

        case 'cancelar':
            $post();
            mc_cancelar($uid, (int)($in['id'] ?? 0));
            return [];

        case 'comprar':
            $post();
            $r = mc_comprar($uid, (int)($in['id'] ?? 0));
            return $r + ['usuario' => usuario($uid)];

        case 'trocas':
            return trocas_do_jogador($uid) + ['repetidas' => (object)mc_repetidas($uid)];

        case 'repetidas_de':
            return troca_repetidas_de((string)($in['nome'] ?? $_GET['nome'] ?? ''));

        case 'quem_tem': // jogadores com cópia repetida de uma carta (para propor troca)
            return ['carta' => (string)($in['carta'] ?? $_GET['carta'] ?? ''), 'jogadores' => troca_quem_tem($uid, (string)($in['carta'] ?? $_GET['carta'] ?? ''))];

        case 'propor':
            $post();
            troca_propor($uid, (string)($in['para'] ?? ''), (string)($in['dou'] ?? ''), (string)($in['quero'] ?? ''), (int)($in['moedas'] ?? 0));
            return ['usuario' => usuario($uid)];

        case 'responder':
            $post();
            $s = troca_resolver($uid, (int)($in['id'] ?? 0), (string)($in['resposta'] ?? ''));
            return ['status' => $s, 'usuario' => usuario($uid)];
    }
    falhar('Ação desconhecida.', 404);
}, ['lista', 'meus', 'trocas', 'repetidas_de', 'quem_tem']);
