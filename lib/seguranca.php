<?php
// Proteções da conta: limita tentativas de senha errada (por conta e por endereço) e contas novas por endereço.
// Números em config.php ('seguranca'). O próprio computador (localhost) não tem limite de contas novas.
declare(strict_types=1);

function seg_cfg(): array
{
    return (config('seguranca') ?? []) + ['falhas_conta' => 5, 'falhas_ip' => 20, 'janela_min' => 15, 'cadastros_ip_hora' => 3,
        'proxies' => [], 'limite_seg' => 10, 'limite_conta' => 120, 'limite_ip' => 300];
}

/**
 * Endereço do jogador. Atrás de um proxy (Cloudflare, nginx), o Apache vê o endereço do proxy: liste-o em
 * 'proxies' (config 'seguranca') e o endereço real vem do cabeçalho X-Forwarded-For (ou CF-Connecting-IP).
 * Sem proxy listado, o cabeçalho é ignorado (qualquer um poderia inventá-lo).
 */
function seg_ip(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if ($ip !== '' && in_array($ip, (array)seg_cfg()['proxies'], true)) {
        $cf = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
        $xff = array_map('trim', explode(',', (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')));
        $real = $cf !== '' ? $cf : (string)end($xff); // o último da lista é o que o proxy viu
        if (filter_var($real, FILTER_VALIDATE_IP)) {
            $ip = $real;
        }
    }
    return substr($ip, 0, 45);
}

/** Pedido feito no próprio computador (XAMPP). Num pedido que passou por proxy, nunca. */
function seg_local(): bool
{
    return in_array(seg_ip(), ['127.0.0.1', '::1'], true)
        && !isset($_SERVER['HTTP_X_FORWARDED_FOR']) && !isset($_SERVER['HTTP_CF_CONNECTING_IP']);
}

/**
 * Limite de requisições: cada conta (ou endereço, sem login) pode fazer no máximo N pedidos à API a cada
 * 'limite_seg' segundos. O jogo normal fica bem abaixo (a partida consulta 1 vez por segundo); um robô
 * clicando sem parar recebe "espere um pouco" (429). O próprio computador (localhost) não tem limite.
 */
function seg_limite(?int $uid): void
{
    if (seg_local()) { // no próprio computador (XAMPP, testes) não há limite
        return;
    }
    $c = seg_cfg();
    $seg = max(1, (int)$c['limite_seg']);
    $janela = intdiv(time(), $seg);
    $chaves = [];
    if ($uid && (int)$c['limite_conta'] > 0) {
        $chaves['u' . $uid] = (int)$c['limite_conta'];
    }
    if ((int)$c['limite_ip'] > 0) {
        $chaves['i' . seg_ip()] = (int)$c['limite_ip'];
    }
    if (!$chaves) {
        return;
    }
    try {
        $st = db()->prepare('INSERT INTO limites (chave, janela, n) VALUES (?, ?, 1)
            ON DUPLICATE KEY UPDATE n = IF(janela = VALUES(janela), n + 1, 1), janela = VALUES(janela)');
        $le = db()->prepare('SELECT n FROM limites WHERE chave = ?');
        foreach ($chaves as $k => $max) {
            $st->execute([$k, $janela]);
            $le->execute([$k]);
            if ((int)$le->fetchColumn() > $max) {
                falhar('Muitos pedidos seguidos. Espere alguns segundos e tente de novo.', 429);
            }
        }
        if (random_int(1, 500) === 1) { // limpeza de vez em quando
            db()->prepare('DELETE FROM limites WHERE janela < ?')->execute([$janela - 1]);
        }
    } catch (PDOException $e) {
        // instalação antiga sem a tabela: segue sem limite (rodar o instalar.php)
    }
}

/** Guarda os endereços de cada conta (para achar contas do mesmo dono no mercado, nas trocas e no Online). */
function seg_registrar_ip(int $uid): void
{
    if (seg_local()) {
        return;
    }
    try {
        db()->prepare('INSERT INTO usuario_ips (usuario_id, ip, visto) VALUES (?, ?, CURDATE()) ON DUPLICATE KEY UPDATE visto = CURDATE()')
            ->execute([$uid, seg_ip()]);
    } catch (PDOException $e) {
    }
}

/**
 * Duas contas parecem do mesmo dono: usaram o mesmo endereço nos últimos 'dias_ligadas' dias.
 * Usado para barrar moedas e cartas passando de uma conta falsa para a principal.
 */
function seg_ligadas(int $a, int $b): bool
{
    $dias = (int)(config('antitrapaca')['dias_ligadas'] ?? 30);
    if ($dias <= 0 || $a === $b) {
        return false;
    }
    $st = db()->prepare('SELECT 1 FROM usuario_ips x JOIN usuario_ips y ON y.ip = x.ip AND y.usuario_id = ?
        WHERE x.usuario_id = ? AND x.visto >= CURDATE() - INTERVAL ? DAY AND y.visto >= CURDATE() - INTERVAL ? DAY LIMIT 1');
    $st->execute([$b, $a, $dias, $dias]);
    return (bool)$st->fetchColumn();
}

/** Recusa negociação entre contas do mesmo endereço e de quem ainda está abaixo do nível mínimo. */
function seg_pode_negociar(int $uid, ?int $outro = null): void
{
    $cfg = config('antitrapaca') ?? [];
    $min = (int)($cfg['nivel_mercado'] ?? 0);
    if ($min > 1) {
        require_once __DIR__ . '/nivel.php';
        $st = db()->prepare('SELECT xp FROM usuarios WHERE id = ?');
        $st->execute([$uid]);
        if (xp_nivel((int)$st->fetchColumn())['nivel'] < $min) {
            falhar("O mercado e as trocas abrem no nível $min. Jogue algumas partidas para liberar.");
        }
    }
    if ($outro !== null && seg_ligadas($uid, $outro)) {
        seg_anotar('negociacao', $uid, $outro);
        falhar('Esta negociação não é permitida: as duas contas usam a mesma conexão. Isso evita passar moedas e cartas entre contas do mesmo dono.');
    }
}

/** Anota uma tentativa suspeita (o admin vê na lista de suspeitas). */
function seg_anotar(string $tipo, int $uid, ?int $outro = null, string $obs = ''): void
{
    try {
        db()->prepare('INSERT INTO suspeitas (tipo, usuario_id, outro_id, obs, criado) VALUES (?, ?, ?, ?, ?)')
            ->execute([$tipo, $uid, $outro, mb_substr($obs, 0, 255), time()]);
    } catch (PDOException $e) {
    }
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
