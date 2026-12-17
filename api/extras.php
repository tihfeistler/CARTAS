<?php
// Lado do jogador: eventos ativos, presentes recebidos, missões e campeonatos.
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';
require __DIR__ . '/../lib/extras.php';
require __DIR__ . '/../lib/destaque.php';
require __DIR__ . '/../lib/perfil.php';
require_once __DIR__ . '/../lib/ranqueado.php';
require_once __DIR__ . '/../lib/decks.php';
require_once __DIR__ . '/../lib/visual.php';
require_once __DIR__ . '/../lib/login_diario.php';
require_once __DIR__ . '/../lib/eventos_tema.php';
require_once __DIR__ . '/../lib/animes.php';
require_once __DIR__ . '/../lib/iniciante.php';

api(function (string $acao, array $in, string $metodo) {
    $uid = usuario_id();
    switch ($acao) {
        case 'novidades': // para o início: eventos, presentes não vistos e missões prontas para resgatar
            $pronta = fn($m) => $m['progresso'] >= $m['meta'] && !$m['resgatada'];
            $prontas = count(array_filter(missoes_do_jogador($uid), $pronta)) + count(array_filter(diarias_do_jogador($uid), $pronta))
                + count(array_filter(semanais_do_jogador($uid), $pronta)) + count(array_filter(nm_lista($uid), $pronta));
            $diarias = diarias_do_jogador($uid);
            return ['eventos' => eventos_ativos(), 'presentes' => presentes_novos($uid), 'missoes_prontas' => $prontas, 'destaque' => dq_atual(), 'conquistas_prontas' => pf_prontas($uid),
                // para o lobby: divisão, decks, arena do fundo e missões do dia
                'divisao' => rq_divisao((int)usuario($uid)['pontos']), 'decks' => dk_resposta($uid),
                'arena' => visual_arena_partida($uid, (int)date('Ymd'), 0),
                'passe' => (function () use ($uid) {
                    require_once __DIR__ . '/../lib/passe.php';
                    $ps = ps_tela($uid);
                    return ['nivel' => $ps['nivel'], 'max' => $ps['max'], 'prontos' => $ps['prontos'], 'premium' => $ps['premium'],
                        'progresso' => (int)round(100 * $ps['no_nivel'] / max(1, $ps['pontos_nivel']))];
                })(),
                'torneio' => (function () use ($uid) {
                    require_once __DIR__ . '/../lib/torneio.php';
                    return tn_resumo($uid);
                })(),
                'semanal' => (function () use ($uid) { // campeonato semanal: vitrine para todos
                    require_once __DIR__ . '/../lib/semanal.php';
                    return cs_vitrine($uid);
                })(),
                'atualizacao' => (function () {
                    require_once __DIR__ . '/../lib/atualizacoes.php';
                    return atu_resumo();
                })(),
                'login' => ld_estado($uid),
                'iniciante' => in_resumo($uid), // Passe de Iniciante (null quando a conta já se formou ou não entrou)
                'eventos_tema' => et_resumo($uid),
                'partes' => an_novidades(), // partes (animes) lançadas há pouco ou chegando
                'diarias' => ['feitas' => count(array_filter($diarias, fn($m) => $m['progresso'] >= $m['meta'])), 'total' => count($diarias)]];

        case 'atualizacoes': // notas da atualização: as próximas (já avisadas) e as últimas aplicadas
            require_once __DIR__ . '/../lib/atualizacoes.php';
            return atu_publicas();

        case 'eventos_tema': // tela dos eventos temáticos: ativos e anunciados, com missões
            return ['eventos' => et_tela($uid)];

        case 'evento_loja': // compra na loja do evento com as fichas
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            return cx_comprar($uid, (int)($in['id'] ?? 0)) + ['usuario' => usuario($uid), 'eventos' => et_tela($uid)];

        case 'evento_final':
            return et_resgatar_final($uid, (int)($in['id'] ?? 0)) + ['usuario' => usuario($uid), 'eventos' => et_tela($uid)];

        case 'login_diario': // sequência de 7 dias do prêmio de login
            return ld_estado($uid);

        case 'login_resgatar':
            return ld_resgatar($uid) + ['usuario' => usuario($uid), 'login' => ld_estado($uid)];

        case 'login_recuperar': // faltou só 1 dia: paga moedas e mantém a sequência
            return ld_recuperar($uid) + ['usuario' => usuario($uid), 'login' => ld_estado($uid)];

        case 'iniciante': // Passe de Iniciante: etapas, missões de primeiros passos e baús
            return ['iniciante' => in_tela($uid)];

        case 'iniciante_missao':
            return ['premio' => in_resgatar_missao($uid, (string)($in['id'] ?? '')), 'usuario' => usuario($uid), 'iniciante' => in_tela($uid)];

        case 'iniciante_etapa':
            return ['premio' => in_resgatar_etapa($uid, (int)($in['etapa'] ?? 0)), 'usuario' => usuario($uid), 'iniciante' => in_tela($uid)];

        case 'iniciante_escolher': // formatura: a carta escolhida entre as sorteadas
            return ['premio' => in_escolher($uid, (string)($in['carta'] ?? '')), 'usuario' => usuario($uid), 'iniciante' => in_tela($uid)];

        case 'presentes_vistos':
            db()->prepare('UPDATE presentes SET visto = 1 WHERE usuario_id = ?')->execute([$uid]);
            return [];

        case 'missoes':
            require_once __DIR__ . '/../lib/nivel.php';
            return ['missoes' => missoes_do_jogador($uid), 'diarias' => diarias_do_jogador($uid), 'semanais' => semanais_do_jogador($uid),
                'nivel' => nm_lista($uid), 'meu_nivel' => xp_nivel((int)usuario($uid)['xp'])['nivel'], 'nivel_max' => (int)xp_cfg()['max']];

        case 'resgatar_nivel': // missão de nível
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            $r = nm_resgatar($uid, (string)($in['id'] ?? ''));
            return ['premio' => $r, 'usuario' => usuario($uid)];

        case 'resgatar_diaria':
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            $m = diaria_resgatar($uid, (int)($in['idx'] ?? -1));
            return ['moedas' => $m, 'diarias' => diarias_do_jogador($uid), 'usuario' => usuario($uid)];

        case 'resgatar':
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            $r = missao_resgatar($uid, (int)($in['id'] ?? 0));
            return ['premio' => $r, 'usuario' => usuario($uid)];

        case 'campeonatos': // com o campeonato semanal ligado, os de pontos corridos do painel ficam de fora
            require_once __DIR__ . '/../lib/semanal.php';
            return ['campeonatos' => empty(cs_cfg()['substitui_campeonatos']) ? campeonatos_lista($uid) : []];

        case 'inscrever':
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            $st = db()->prepare("SELECT 1 FROM campeonatos WHERE id = ? AND status = 'aberto' AND fim > NOW()");
            $st->execute([(int)($in['id'] ?? 0)]);
            if (!$st->fetchColumn()) {
                falhar('Este campeonato não aceita mais inscrições.');
            }
            db()->prepare('INSERT IGNORE INTO campeonato_jogadores (campeonato_id, usuario_id) VALUES (?, ?)')->execute([(int)$in['id'], $uid]);
            return ['campeonatos' => campeonatos_lista($uid)];
    }
    falhar('Ação desconhecida.', 404);
}, ['novidades', 'atualizacoes', 'missoes', 'campeonatos', 'login_diario', 'eventos_tema', 'iniciante']);
