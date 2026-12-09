<?php
// Proteções da conta: limita tentativas de senha errada (por conta e por endereço) e contas novas por endereço.
// Números em config.php ('seguranca'). O próprio computador (localhost) não tem limite de contas novas.
declare(strict_types=1);

function seg_cfg(): array
{
    return (config('seguranca') ?? []) + ['falhas_conta' => 5, 'falhas_ip' => 20, 'janela_min' => 15, 'cadastros_ip_hora' => 3];
}

function seg_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function seg_local(): bool
{
    return in_array(seg_ip(), ['127.0.0.1', '::1'], true);
}

function seg_contar(string $tipo, string $campo, string $valor, int $desde): int
{
    $st = db()->prepare("SELECT COUNT(*) FROM tentativas WHERE tipo = ? AND $campo = ? AND criado >= ?");
    $st->execute([$tipo, $valor, $desde]);
    return (int)$st->fetchColumn();
}

/** Antes de conferir a senha: recusa se a conta ou o endereço erraram demais na janela. */
function seg_antes_login(string $login): void
{
    $c = seg_cfg();
    $desde = time() - (int)$c['janela_min'] * 60;
    db()->prepare('DELETE FROM tentativas WHERE criado < ?')->execute([time() - 86400]);
    $login = mb_strtolower(mb_substr(trim($login), 0, 100));
    if (seg_contar('falha', 'login', $login, $desde) >= (int)$c['falhas_conta'] || seg_contar('falha', 'ip', seg_ip(), $desde) >= (int)$c['falhas_ip']) {
        falhar("Muitas tentativas com a senha errada. Espere {$c['janela_min']} minutos e tente de novo.", 429);
    }
}

function seg_falhou(string $login): void
{
    db()->prepare('INSERT INTO tentativas (tipo, ip, login, criado) VALUES (\'falha\', ?, ?, ?)')
        ->execute([seg_ip(), mb_strtolower(mb_substr(trim($login), 0, 100)), time()]);
}

/** Login certo: zera os erros daquela conta. */
function seg_acertou(string $login): void
{
    db()->prepare('DELETE FROM tentativas WHERE tipo = \'falha\' AND login = ?')->execute([mb_strtolower(mb_substr(trim($login), 0, 100))]);
}

/** Contas novas: no máximo N por endereço por hora (evita criar contas em massa para juntar prêmios). */
function seg_antes_cadastro(): void
{
    if (seg_local()) {
        return;
    }
    $max = (int)seg_cfg()['cadastros_ip_hora'];
    if ($max > 0 && seg_contar('cadastro', 'ip', seg_ip(), time() - 3600) >= $max) {
        falhar('Muitas contas criadas a partir desta conexão. Tente de novo mais tarde.', 429);
    }
}

function seg_cadastrou(): void
{
    db()->prepare('INSERT INTO tentativas (tipo, ip, criado) VALUES (\'cadastro\', ?, ?)')->execute([seg_ip(), time()]);
}
