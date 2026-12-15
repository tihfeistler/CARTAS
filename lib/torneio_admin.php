<?php
// Painel do admin, aba "Torneios": os dois torneios da semana (sábado e domingo) com inscritos e fase, e "começar agora".
// Os horários, as vagas e os preços ficam na aba Configurações (torneio.*). Torneios continuam sendo criados sozinhos
// (tn_atual); aqui o admin só acompanha e pode começar um torneio antes da hora. Lógica do torneio: lib/torneio.php.
declare(strict_types=1);

require_once __DIR__ . '/torneio.php';

/** Os dois torneios desta semana no formato do painel (cria os que faltam, como o torneio já faz ao abrir a tela). */
function ta2_tela(): array
{
    $r = [];
    foreach (['sab', 'dom'] as $qual) {
        $t = tn_atual($qual);
        $r[] = [
            'id' => $t['id'], 'qual' => $qual, 'dia' => tn_cfg()['dias'][$qual] ?? $qual, 'data' => $t['sabado'], 'status' => $t['status'],
            'rodada' => $t['rodada'], 'fase' => $t['rodada'] ? tn_nome_fase($t['rodada']) : null, 'inicio' => $t['inicio'],
            'inscritos' => tn_reais($t['id']), 'vagas' => (int)tn_cfg()['vagas'], 'agora' => time(),
        ];
    }
    return ['torneios' => $r, 'inscricao' => (int)tn_cfg()['inscricao'], 'garantia' => (int)tn_cfg()['garantia'], 'premio_pct' => (int)tn_cfg()['premio_pct']];
}

/** Começa o torneio agora (sem esperar a hora), se ainda não acabou. */
function ta2_comecar(int $id): void
{
    $t = tn_carregar($id);
    if (!in_array($t['status'], ['inscricoes', 'andamento'], true)) {
        falhar('Esse torneio já acabou ou foi cancelado.');
    }
    tn_avancar($id, true);
}
