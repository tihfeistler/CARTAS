<?php
// Atualizações de balanceamento: o admin planeja ajustes de cartas com data para entrar em vigor, escreve as notas
// explicando e publica o aviso. Os jogadores veem o aviso no Início e as "Notas da atualização" antes da data.
// Na data, os ajustes são aplicados sozinhos (na primeira requisição depois do horário) e entram no histórico de ajustes.
declare(strict_types=1);

require_once __DIR__ . '/ajustes.php';

const ATU_STATUS = ['rascunho', 'agendada', 'aplicada', 'cancelada'];

function atu_carregar(int $id, bool $travar = false): array
{
    $st = db()->prepare('SELECT * FROM atualizacoes WHERE id = ?' . ($travar ? ' FOR UPDATE' : ''));
    $st->execute([$id]);
    $a = $st->fetch();
    if (!$a) {
        falhar('Atualização não encontrada.', 404);
    }
    return $a;
}

function atu_validar(string $titulo, string $notas, int $vigor): array
{
    $titulo = mb_substr(trim($titulo), 0, 80);
    $notas = mb_substr(trim($notas), 0, 5000);
    if ($titulo === '') {
        falhar('Dê um título para a atualização.');
    }
    if ($vigor < time() - 60) {
        falhar('A data para entrar em vigor já passou.');
    }
    return [$titulo, $notas];
}

/** Cria uma atualização (começa como rascunho: os jogadores ainda não veem). */
function atu_criar(int $admin, string $titulo, string $notas, int $vigor): int
{
    [$titulo, $notas] = atu_validar($titulo, $notas, $vigor);
    db()->prepare('INSERT INTO atualizacoes (titulo, notas, vigor, status, admin_id, criado) VALUES (?, ?, ?, \'rascunho\', ?, NOW())')
        ->execute([$titulo, $notas, $vigor, $admin]);
    return (int)db()->lastInsertId();
}

/** Muda título, notas e data. Depois de aplicada, só as notas (para corrigir o texto). */
function atu_editar(int $id, string $titulo, string $notas, int $vigor): void
{
    $a = atu_carregar($id);
    if ($a['status'] === 'cancelada') {
        falhar('Esta atualização foi cancelada.');
    }
    if ($a['status'] === 'aplicada') {
        db()->prepare('UPDATE atualizacoes SET notas = ? WHERE id = ?')->execute([mb_substr(trim($notas), 0, 5000), $id]);
        return;
    }
    [$titulo, $notas] = atu_validar($titulo, $notas, $vigor);
    db()->prepare('UPDATE atualizacoes SET titulo = ?, notas = ?, vigor = ? WHERE id = ?')->execute([$titulo, $notas, $vigor, $id]);
}

/** rascunho -> agendada (publica o aviso), agendada -> rascunho (esconde), qualquer aberta -> cancelada. */
function atu_status(int $id, string $novo): void
{
    $a = atu_carregar($id);
    if (!in_array($a['status'], ['rascunho', 'agendada'], true)) {
        falhar('Esta atualização já foi ' . ($a['status'] === 'aplicada' ? 'aplicada' : 'cancelada') . '.');
    }
    if (!in_array($novo, ['rascunho', 'agendada', 'cancelada'], true)) {
        falhar('Situação inválida.');
    }
    if ($novo === 'agendada') {
        if ((int)$a['vigor'] < time()) {
            falhar('A data já passou: mude a data ou use "Aplicar agora".');
        }
        if (!atu_itens($id)) {
            falhar('Coloque pelo menos uma mudança de carta antes de publicar.');
        }
        if (trim($a['notas']) === '') {
            falhar('Escreva as notas explicando as mudanças antes de publicar.');
        }
    }
    db()->prepare('UPDATE atualizacoes SET status = ? WHERE id = ?')->execute([$novo, $id]);
}

/** Coloca (ou troca) mudanças de uma carta numa atualização aberta. Valor igual ao atual tira a mudança. */
function atu_planejar(int $id, string $carta, array $novos, string $motivo): int
{
    $a = atu_carregar($id);
    if (!in_array($a['status'], ['rascunho', 'agendada'], true)) {
        falhar('Esta atualização já foi aplicada ou cancelada.');
    }
    $atual = aj_atual($carta);
    $motivo = mb_substr(trim($motivo), 0, 200);
    $n = 0;
    foreach ($novos as $campo => $valor) {
        $campo = (string)$campo;
        if (!array_key_exists($campo, $atual)) {
            falhar("Campo desconhecido: $campo.");
        }
        $valor = aj_num($campo, $valor);
        [$min, $max] = aj_limites($campo);
        if ($valor < $min || $valor > $max) {
            falhar("Valor fora do limite em $campo ($min a $max).");
        }
        if ($valor === $atual[$campo]) {
            db()->prepare('DELETE FROM atualizacao_itens WHERE atualizacao_id = ? AND carta_id = ? AND campo = ?')->execute([$id, $carta, $campo]);
            continue;
        }
        db()->prepare('INSERT INTO atualizacao_itens (atualizacao_id, carta_id, campo, antes, depois, motivo) VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE antes = VALUES(antes), depois = VALUES(depois), motivo = VALUES(motivo)')
            ->execute([$id, $carta, $campo, $atual[$campo], $valor, $motivo]);
        $n++;
    }
    if ($n === 0) {
        falhar('Nada mudou: os valores são iguais aos atuais.');
    }
    return $n;
}

function atu_tirar_item(int $item): void
{
    $st = db()->prepare('SELECT a.status FROM atualizacao_itens i JOIN atualizacoes a ON a.id = i.atualizacao_id WHERE i.id = ?');
    $st->execute([$item]);
    $s = $st->fetchColumn();
    if ($s === false) {
        falhar('Mudança não encontrada.');
    }
    if (!in_array($s, ['rascunho', 'agendada'], true)) {
        falhar('Esta atualização já foi aplicada ou cancelada.');
    }
    db()->prepare('DELETE FROM atualizacao_itens WHERE id = ?')->execute([$item]);
}

function atu_itens(int $id): array
{
    $st = db()->prepare('SELECT * FROM atualizacao_itens WHERE atualizacao_id = ? ORDER BY carta_id, id');
    $st->execute([$id]);
    return array_map(fn($i) => ['id' => (int)$i['id'], 'carta' => $i['carta_id'], 'campo' => $i['campo'], 'antes' => aj_num($i['campo'], $i['antes']),
        'depois' => aj_num($i['campo'], $i['depois']), 'motivo' => $i['motivo']], $st->fetchAll());
}

/** Aplica os ajustes de uma atualização (a data chegou ou o admin mandou aplicar agora). */
function atu_aplicar(int $id, ?int $admin = null): int
{
    return transacao(function () use ($id, $admin) {
        $a = atu_carregar($id, true);
        if (!in_array($a['status'], ['rascunho', 'agendada'], true)) {
            return 0; // outra requisição já aplicou
        }
        $agora = date('Y-m-d H:i:s');
        $n = 0;
        foreach (atu_itens($id) as $i) {
            try {
                $atual = aj_atual($i['carta']);
            } catch (ErroJogo $e) {
                continue; // carta apagada
            }
            if (!array_key_exists($i['campo'], $atual)) {
                continue;
            }
            $antes = $atual[$i['campo']];
            db()->prepare('UPDATE atualizacao_itens SET antes = ? WHERE id = ?')->execute([$antes, $i['id']]);
            if ($antes === $i['depois']) {
                continue;
            }
            db()->prepare('INSERT INTO carta_ajustes (carta_id, campo, antes, depois, motivo, admin_id, criado, atualizacao_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$i['carta'], $i['campo'], $antes, $i['depois'], mb_substr('Atualização "' . $a['titulo'] . '"' . ($i['motivo'] !== '' ? ': ' . $i['motivo'] : ''), 0, 200),
                    $admin ?? $a['admin_id'], $agora, $id]);
            aj_gravar($i['carta'], $i['campo'], $i['depois']);
            $n++;
        }
        db()->prepare('UPDATE atualizacoes SET status = \'aplicada\', aplicada = NOW(), vigor = LEAST(vigor, ?) WHERE id = ?')->execute([time(), $id]);
        return $n;
    });
}

/** Aplica as atualizações agendadas cuja hora chegou. Chamado no começo de cada requisição da API (consulta leve). */
function atu_aplicar_vencidas(): int
{
    $st = db()->prepare('SELECT id FROM atualizacoes WHERE status = \'agendada\' AND vigor <= ? ORDER BY vigor, id');
    $st->execute([time()]);
    $n = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $n += atu_aplicar((int)$id);
    }
    return $n;
}

function atu_formatar(array $a, bool $admin): array
{
    $r = ['id' => (int)$a['id'], 'titulo' => $a['titulo'], 'notas' => $a['notas'], 'vigor' => (int)$a['vigor'], 'status' => $a['status'],
        'segundos' => max(0, (int)$a['vigor'] - time()), 'itens' => atu_itens((int)$a['id'])];
    if ($admin) {
        $r['criado'] = $a['criado'];
        $r['aplicada'] = $a['aplicada'];
    }
    return $r;
}

/** Para os jogadores: as agendadas (já avisadas) e as últimas aplicadas. */
function atu_publicas(int $limite = 10): array
{
    $ag = db()->query('SELECT * FROM atualizacoes WHERE status = \'agendada\' ORDER BY vigor, id')->fetchAll();
    $ap = db()->query('SELECT * FROM atualizacoes WHERE status = \'aplicada\' ORDER BY vigor DESC, id DESC LIMIT ' . max(1, min(50, $limite)))->fetchAll();
    return ['proximas' => array_map(fn($a) => atu_formatar($a, false), $ag), 'aplicadas' => array_map(fn($a) => atu_formatar($a, false), $ap)];
}

/** Para o admin: todas, as abertas primeiro. */
function atu_admin(): array
{
    $todas = db()->query('SELECT * FROM atualizacoes ORDER BY FIELD(status, \'rascunho\', \'agendada\', \'aplicada\', \'cancelada\'), vigor DESC, id DESC LIMIT 60')->fetchAll();
    return array_map(fn($a) => atu_formatar($a, true), $todas);
}

/** Para o Início: a próxima agendada, senão a aplicada nos últimos dias. */
function atu_resumo(): ?array
{
    $a = db()->query('SELECT * FROM atualizacoes WHERE status = \'agendada\' ORDER BY vigor, id LIMIT 1')->fetch();
    if (!$a) {
        $st = db()->prepare('SELECT * FROM atualizacoes WHERE status = \'aplicada\' AND vigor >= ? ORDER BY vigor DESC, id DESC LIMIT 1');
        $st->execute([time() - 3 * 86400]);
        $a = $st->fetch();
    }
    if (!$a) {
        return null;
    }
    $cartas = count(array_unique(array_column(atu_itens((int)$a['id']), 'carta')));
    return ['id' => (int)$a['id'], 'titulo' => $a['titulo'], 'status' => $a['status'], 'vigor' => (int)$a['vigor'],
        'segundos' => max(0, (int)$a['vigor'] - time()), 'cartas' => $cartas];
}

/** Para o painel de uma carta: as atualizações abertas (para escolher onde planejar) e o que já está planejado para ela. */
function atu_da_carta(string $carta): array
{
    $abertas = db()->query("SELECT id, titulo, vigor, status FROM atualizacoes WHERE status IN ('rascunho', 'agendada') ORDER BY vigor, id")->fetchAll();
    $st = db()->prepare("SELECT i.id, i.campo, i.antes, i.depois, i.motivo, a.id atualizacao, a.titulo, a.vigor, a.status FROM atualizacao_itens i
        JOIN atualizacoes a ON a.id = i.atualizacao_id WHERE i.carta_id = ? AND a.status IN ('rascunho', 'agendada') ORDER BY a.vigor, i.id");
    $st->execute([$carta]);
    return ['abertas' => array_map(fn($a) => ['id' => (int)$a['id'], 'titulo' => $a['titulo'], 'vigor' => (int)$a['vigor'], 'status' => $a['status']], $abertas),
        'planejado' => array_map(fn($i) => ['id' => (int)$i['id'], 'campo' => $i['campo'], 'antes' => aj_num($i['campo'], $i['antes']), 'depois' => aj_num($i['campo'], $i['depois']),
            'motivo' => $i['motivo'], 'atualizacao' => (int)$i['atualizacao'], 'titulo' => $i['titulo'], 'vigor' => (int)$i['vigor'], 'status' => $i['status']], $st->fetchAll())];
}
