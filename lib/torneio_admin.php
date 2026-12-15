<?php
// Painel do admin, aba "Torneios": os dois torneios da semana (sábado e domingo) com inscritos e fase, e "começar agora".
// Os horários, as vagas e os preços ficam na aba Configurações (torneio.*). Torneios continuam sendo criados sozinhos
// (tn_atual); aqui o admin só acompanha e pode começar um torneio antes da hora. Lógica do torneio: lib/torneio.php.
declare(strict_types=1);

require_once __DIR__ . '/torneio.php';
require_once __DIR__ . '/extras.php';

/** Um torneio no formato do painel. */
function ta2_formatar(array $t, string $nome, bool $especial): array
{
    return [
        'id' => (int)$t['id'], 'especial' => $especial, 'dia' => $nome, 'data' => $t['sabado'], 'status' => $t['status'],
        'rodada' => (int)$t['rodada'], 'fase' => $t['rodada'] ? tn_nome_fase((int)$t['rodada']) : null, 'inicio' => (int)$t['inicio'],
        'inscritos' => tn_reais((int)$t['id']), 'vagas' => (int)tn_cfg()['vagas'], 'inscricao' => (int)($t['inscricao'] ?? tn_cfg()['inscricao']),
    ];
}

/** Os dois torneios da semana (sábado e domingo; cria os que faltam, como o torneio já faz ao abrir a tela) e os especiais que não acabaram. */
function ta2_tela(): array
{
    $r = [];
    foreach (['sab', 'dom'] as $qual) {
        $t = tn_atual($qual);
        $r[] = ta2_formatar($t, tn_cfg()['dias'][$qual] ?? $qual, false);
    }
    $esp = [];
    foreach (db()->query("SELECT * FROM torneios WHERE especial = 1 AND status IN ('inscricoes', 'andamento') ORDER BY inicio LIMIT 20")->fetchAll() as $t) {
        $esp[] = ta2_formatar($t + ['rodada' => $t['rodada']], (string)$t['nome'], true);
    }
    return ['torneios' => $r, 'especiais' => $esp, 'garantia' => (int)tn_cfg()['garantia'], 'premio_pct' => (int)tn_cfg()['premio_pct'],
        'inscricao' => (int)tn_cfg()['inscricao'],
        'hora' => (int)tn_cfg()['inicio_hora']];
}

/** Cria um torneio especial numa data própria (que não seja sábado nem domingo, para não misturar com o fim de semana). */
function ta2_criar_especial(string $nome, string $dia, int $hora, ?int $inscricao): int
{
    $nome = trim($nome);
    if (mb_strlen($nome) < 3 || mb_strlen($nome) > 60) {
        falhar('O nome do torneio precisa de 3 a 60 letras.');
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $dia, tn_fuso());
    if (!$d || $d->format('Y-m-d') !== $dia) {
        falhar('Data inválida.');
    }
    $hoje = new DateTimeImmutable('today', tn_fuso());
    $dias = (int)$hoje->diff($d)->format('%r%a');
    if ($dias < 1 || $dias > 60) {
        falhar('A data do torneio precisa ser de amanhã até 60 dias.');
    }
    if (in_array((int)$d->format('N'), [6, 7], true)) {
        falhar('Escolha um dia de semana: sábado e domingo já têm os torneios automáticos.');
    }
    if ($hora < 0 || $hora > 23) {
        falhar('A hora de início vai de 0 a 23.');
    }
    if ($inscricao !== null && ($inscricao < 0 || $inscricao > 100000)) {
        falhar('A inscrição vai de 0 a 100000 moedas.');
    }
    $ja = db()->prepare('SELECT COUNT(*) FROM torneios WHERE sabado = ?');
    $ja->execute([$dia]);
    if ((int)$ja->fetchColumn()) {
        falhar('Já existe torneio nessa data.');
    }
    $inicio = tn_hora($dia, $hora);
    db()->prepare('INSERT INTO torneios (sabado, inicio, nome, inscricao, especial) VALUES (?, ?, ?, ?, 1)')
        ->execute([$dia, $inicio, $nome, $inscricao]);
    return (int)db()->lastInsertId();
}

/** Cancela um torneio que ainda está nas inscrições e devolve a inscrição a todos (com aviso). */
function ta2_cancelar(int $id): int
{
    $t = tn_carregar($id);
    if ($t['status'] !== 'inscricoes') {
        falhar('Só dá para cancelar torneio com inscrições abertas.');
    }
    $n = 0;
    transacao(function ($pdo) use ($t, &$n) {
        $n = 0; // a transação pode ser refeita
        $pdo->prepare("UPDATE torneios SET status = 'cancelado' WHERE id = ? AND status = 'inscricoes'")->execute([$t['id']]);
        $st = $pdo->prepare('SELECT usuario_id, pago FROM torneio_inscritos WHERE torneio_id = ? FOR UPDATE');
        $st->execute([$t['id']]);
        $taxa = (int)($t['inscricao'] ?? tn_cfg()['inscricao']);
        $quem = $t['nome'] ?: 'de ' . date('d/m', strtotime($t['sabado']));
        $msg = "O torneio $quem foi cancelado. Sua inscrição foi devolvida.";
        foreach ($st->fetchAll() as $i) {
            $moedas = $i['pago'] !== null ? (int)$i['pago'] : $taxa;
            presente_enviar((int)$i['usuario_id'], null, 0, $moedas, $msg);
            $n++;
        }
    });
    return $n;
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
