<?php
// Funções comuns da API: banco, JSON, sessão e login.
declare(strict_types=1);

function config(?string $chave = null)
{
    static $c = null;
    if ($c === null) {
        $c = require __DIR__ . '/../config.php';
    }
    if ($chave === null) {
        return $c;
    }
    // Números do dia a dia mudados no painel (aba ⚙️ Configurações) valem por cima do config.php.
    static $aplicado = [];
    if (!isset($aplicado[$chave]) && in_array($chave, ['recompensas', 'xp', 'mercado', 'venda_repetida', 'login_diario', 'login_diario_extra',
            'diarias', 'pacotes_moedas', 'pagamento', 'ranqueado', 'passe', 'semanal', 'deck_pontos'], true)) {
        $aplicado[$chave] = true;
        require_once __DIR__ . '/config_jogo.php';
        $c[$chave] = cj_aplicar($chave, $c[$chave] ?? null);
    }
    return $c[$chave] ?? null;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = config();
        $dsn = "mysql:host={$c['db_host']};port={$c['db_port']};dbname={$c['db_nome']};charset=utf8mb4";
        $pdo = new PDO($dsn, $c['db_usuario'], $c['db_senha'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

class ErroJogo extends RuntimeException {}

function responder(array $dados, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    if (str_ends_with((string)config('db_nome'), '_teste')) {
        header('X-Cartas-Teste: 1'); // servidor de teste (tests/guarda.php confere antes de rodar)
    }
    $json = (string)json_encode($dados, JSON_UNESCAPED_UNICODE);
    // Compactado (gzip): o catálogo de cartas cai de ~900 KB para ~120 KB, o que pesa muito no celular.
    if (strlen($json) > 2048 && function_exists('gzencode') && !ini_get('zlib.output_compression') && !headers_sent()
        && stripos((string)($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''), 'gzip') !== false) {
        header('Content-Encoding: gzip');
        header('Vary: Accept-Encoding');
        $json = (string)gzencode($json, 5);
    }
    echo $json;
    exit;
}

function falhar(string $msg, int $status = 400): void
{
    throw new ErroJogo($msg, $status);
}

// Roda a ação de um endpoint, transformando erros em JSON.
// $leitura = ações que só leem e podem vir por GET; todas as outras exigem POST com o cabeçalho X-Cartas
// (assim outro site não consegue disparar uma ação pela conta do jogador com um link ou imagem).
function api(callable $acoes, array $leitura = []): void
{
    try {
        iniciar_sessao();
        require_once __DIR__ . '/seguranca.php';
        seg_limite(isset($_SESSION['uid']) ? (int)$_SESSION['uid'] : null); // robô clicando sem parar recebe 429
        $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $entrada = [];
        if ($metodo === 'POST') {
            // Cabeçalho próprio: navegadores não o enviam de outro site sem CORS (proteção CSRF).
            if (($_SERVER['HTTP_X_CARTAS'] ?? '') !== '1') {
                falhar('Requisição recusada.', 403);
            }
            $entrada = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
        }
        $acao = (string)($_GET['acao'] ?? $entrada['acao'] ?? '');
        if ($metodo !== 'POST' && !in_array($acao, $leitura, true)) {
            falhar('Use POST.', 405);
        }
        atualizacoes_vencidas();
        $res = $acoes($acao, $entrada, $metodo);
        responder(['ok' => true] + ($res ?? []));
    } catch (ErroJogo $e) {
        $s = $e->getCode();
        responder(['ok' => false, 'erro' => $e->getMessage()], $s >= 400 && $s < 600 ? $s : 400);
    } catch (PDOException $e) {
        error_log('[cartas] ' . $e->getMessage());
        if (in_array((int)($e->errorInfo[1] ?? 0), [1213, 1205], true)) {
            responder(['ok' => false, 'erro' => 'O servidor está muito ocupado agora. Tente de novo.'], 503);
        }
        responder(['ok' => false, 'erro' => 'Erro no banco de dados. Rodou o instalar.php?'], 500);
    }
}

/** Atualizações de balanceamento agendadas cuja hora chegou entram em vigor (lib/atualizacoes.php). Consulta leve. */
function atualizacoes_vencidas(): void
{
    static $feito = false;
    if ($feito) {
        return;
    }
    $feito = true;
    try {
        $st = db()->prepare("SELECT 1 FROM atualizacoes WHERE status = 'agendada' AND vigor <= ? LIMIT 1");
        $st->execute([time()]);
        if (!$st->fetchColumn()) {
            return;
        }
    } catch (PDOException $e) {
        return; // instalação antiga, sem a tabela (rodar o instalar.php)
    }
    require_once __DIR__ . '/atualizacoes.php';
    atu_aplicar_vencidas();
}

function iniciar_sessao(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('cartas_sessao');
    ini_set('session.use_strict_mode', '1'); // não aceita um id de sessão inventado por outra pessoa
    $https = ($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off';
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/', 'secure' => $https]);
    session_start();
}

function usuario_id(): int
{
    $id = (int)($_SESSION['uid'] ?? 0);
    if ($id <= 0) {
        falhar('Faça login para continuar.', 401);
    }
    static $conferido = [];
    if (!isset($conferido[$id])) { // conta bloqueada pelo admin: sai na hora (lib/jogadores_admin.php)
        $st = db()->prepare('SELECT bloqueado_ate, bloqueio_motivo FROM usuarios WHERE id = ?');
        $st->execute([$id]);
        $b = $st->fetch();
        if ($b && $b['bloqueado_ate'] !== null && strtotime($b['bloqueado_ate']) > time()) {
            require_once __DIR__ . '/jogadores_admin.php';
            $_SESSION = [];
            session_destroy();
            falhar(ja_bloqueio_msg($b['bloqueado_ate'], $b['bloqueio_motivo']), 401);
        }
        $conferido[$id] = true;
    }
    // Libera a sessão para não travar requisições paralelas (polling).
    session_write_close();
    // Último sinal (amigos veem quem está online). Só grava se passou meio minuto.
    $st = db()->prepare('UPDATE usuarios SET visto_em = NOW() WHERE id = ? AND (visto_em IS NULL OR visto_em < NOW() - INTERVAL 30 SECOND)');
    $st->execute([$id]);
    if ($st->rowCount() === 1) { // e o endereço de onde joga (contas do mesmo dono: lib/seguranca.php)
        require_once __DIR__ . '/seguranca.php';
        seg_registrar_ip($id);
    }
    return $id;
}

function usuario(int $id): array
{
    $st = db()->prepare('SELECT id, nome, moedas, vitorias, derrotas, empates, pontos, admin, xp FROM usuarios WHERE id = ?');
    $st->execute([$id]);
    $u = $st->fetch();
    if (!$u) {
        falhar('Conta não encontrada.', 401);
    }
    foreach (['id', 'moedas', 'vitorias', 'derrotas', 'empates', 'pontos', 'xp'] as $k) {
        $u[$k] = (int)$u[$k];
    }
    require_once __DIR__ . '/nivel.php';
    $u['nivel'] = xp_nivel($u['xp']);
    $u['admin'] = (bool)$u['admin'];
    require_once __DIR__ . '/visual.php';
    $u['avatar'] = visual_avatar($id);
    return $u;
}

/** Só deixa passar a conta de administrador. */
function exigir_admin(): int
{
    $uid = usuario_id();
    if (!usuario($uid)['admin']) {
        falhar('Só o administrador pode fazer isso.', 403);
    }
    return $uid;
}

function transacao(callable $f)
{
    $pdo = db();
    if ($pdo->inTransaction()) { // já dentro de outra: faz parte dela
        return $f($pdo);
    }
    // Com muita gente ao mesmo tempo, o MySQL às vezes desfaz uma transação para destravar duas que se esperavam
    // (deadlock, erro 1213) ou cansa de esperar (1205). Nada foi gravado: tenta de novo, até 4 vezes.
    for ($tentativa = 1; ; $tentativa++) {
        $pdo->beginTransaction();
        try {
            $r = $f($pdo);
            $pdo->commit();
            return $r;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $cod = $e instanceof PDOException ? (int)($e->errorInfo[1] ?? 0) : 0;
            if (!in_array($cod, [1213, 1205], true) || $tentativa >= 4) {
                throw $e;
            }
            usleep(random_int(20000, 80000) * $tentativa);
        }
    }
}
