<?php
// Amigos: lista, pedidos, convite para a Sala e chat rápido da partida.
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/amigos.php';

api(function (string $acao, array $in, string $metodo) {
    $uid = usuario_id();
    if ($metodo !== 'POST' && !in_array($acao, ['lista', 'pulso'], true)) {
        falhar('Use POST.', 405);
    }
    switch ($acao) {
        case 'lista':
            return am_lista($uid);
        case 'pulso': // chamado de tempos em tempos pelo jogo
            return am_pulso($uid);
        case 'pedir':
            return am_pedir($uid, (string)($in['nome'] ?? ''));
        case 'responder':
            am_responder($uid, (int)($in['id'] ?? 0), !empty($in['aceitar']));
            return am_lista($uid);
        case 'remover':
            am_remover($uid, (int)($in['id'] ?? 0));
            return am_lista($uid);
        case 'convidar':
            return ['partida' => am_convidar($uid, (int)($in['id'] ?? 0))];
        case 'aceitar_convite':
            return ['partida' => am_aceitar_convite($uid, (int)($in['id'] ?? 0))];
        case 'recusar_convite':
            am_recusar_convite($uid, (int)($in['id'] ?? 0));
            return [];
        case 'chat':
            chat_enviar($uid, (int)($in['partida'] ?? 0), (int)($in['msg'] ?? -1));
            return ['partida' => partida_visao(partida_carregar((int)$in['partida']), $uid)];
    }
    falhar('Ação desconhecida.', 404);
}, ['lista', 'pulso']);
