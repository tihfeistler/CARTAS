<?php
// Campeonato semanal: vitrine (todos), tela (só quem participa), jogar a partida da chave e (admin) adiantar.
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/semanal.php';

api(function (string $acao, array $in, string $metodo) {
    $uid = usuario_id();
    if (!in_array($acao, ['vitrine', 'tela'], true) && $metodo !== 'POST') {
        falhar('Use POST.', 405);
    }
    switch ($acao) {
        case 'vitrine': // o que aparece no Início e em Campeonatos para todo mundo
            return ['vitrine' => cs_vitrine($uid)];
        case 'tela':    // tela do campeonato: só para quem está participando
            return cs_tela($uid);
        case 'lobby':   // estou no lobby do campeonato: a tela chama a cada poucos segundos (presença, contagem, partida)
            return cs_lobby($uid);
        case 'adiantar': // admin: fecha a tabela agora ou encerra a fase atual (para testar sem esperar o fim de semana)
            if (!usuario($uid)['admin']) {
                falhar('Só o administrador.', 403);
            }
            $s = cs_atual();
            cs_avancar($s['semana'], true);
            return cs_tela($uid);
    }
    falhar('Ação desconhecida.', 404);
}, ['vitrine', 'tela']);
