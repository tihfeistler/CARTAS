<?php
// Passe da temporada: tela, compra da trilha premium e resgate dos prêmios.
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/passe.php';

api(function (string $acao, array $in, string $metodo) {
    $uid = usuario_id();
    if (!in_array($acao, ['tela', 'verificar'], true) && $metodo !== 'POST') {
        falhar('Use POST.', 405);
    }
    switch ($acao) {
        case 'tela':
            return ['passe' => ps_tela($uid)];
        case 'pagar': // cria o pedido no Mercado Pago e devolve o link (Pix ou cartão)
            return ['compra' => ps_pagar($uid)];
        case 'verificar': // pergunta ao Mercado Pago se o pagamento caiu
            $v = ps_verificar($uid);
            return ['verificacao' => $v, 'passe' => ps_tela($uid)];
        case 'resgatar': // sem nível: resgata tudo o que estiver pronto
            $r = ps_resgatar($uid, isset($in['nivel']) ? (int)$in['nivel'] : null, isset($in['trilha']) ? (string)$in['trilha'] : null);
            return ['ganhos' => $r, 'passe' => ps_tela($uid), 'usuario' => usuario($uid)];
    }
    falhar('Ação desconhecida.', 404);
}, ['tela', 'verificar']);
