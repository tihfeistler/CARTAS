<?php
// Painel do admin, aba Jogadores: busca com páginas, ficha do jogador (coleção, partidas, compras, contas da mesma
// conexão, mercado), bloqueio (com prazo e motivo), código de recuperação de senha e tornar/tirar admin.
// "Esqueci a senha": o jogo não manda e-mail; o admin gera um código (vale 24 h, uma vez) e passa para o jogador,
// que troca a senha na tela de login (api conta.php recuperar).
declare(strict_types=1);

require_once __DIR__ . '/cartas.php';

const JA_POR_PAGINA = 50;

/** Lista com busca (nome ou e-mail), ordem e página. */
function ja_lista(string $q, string $ordem, int $pagina, string $filtro = ''): array
{
    $ordens = ['nome' => 'u.nome', 'recentes' => 'u.id DESC', 'visto' => 'u.visto_em IS NULL, u.visto_em DESC', 'moedas' => 'u.moedas DESC', 'pontos' => 'u.pontos DESC'];
    $where = [];
    $args = [];
    if ($q !== '') {
        $where[] = '(u.nome LIKE ? OR u.email LIKE ?)';
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $args[] = $like;
        $args[] = $like;
    }
    if ($filtro === 'bloqueados') {
        $where[] = 'u.bloqueado_ate > NOW()';
    } elseif ($filtro === 'admins') {
        $where[] = 'u.admin = 1';
    }
    $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $st = db()->prepare("SELECT COUNT(*) FROM usuarios u $w");
    $st->execute($args);
    $total = (int)$st->fetchColumn();
    $pagina = max(1, min($pagina, max(1, (int)ceil($total / JA_POR_PAGINA))));
    $off = ($pagina - 1) * JA_POR_PAGINA;
    $st = db()->prepare("SELECT u.id, u.nome, u.email, u.moedas, u.pontos, u.vitorias, u.derrotas, u.admin, u.criado_em, u.visto_em, u.bloqueado_ate, u.bloqueio_motivo,
        (SELECT COALESCE(SUM(quantidade), 0) FROM colecao c WHERE c.usuario_id = u.id) AS cartas
        FROM usuarios u $w ORDER BY " . ($ordens[$ordem] ?? 'u.nome') . ' LIMIT ' . JA_POR_PAGINA . " OFFSET $off");
    $st->execute($args);
    return ['jogadores' => array_map('ja_formatar', $st->fetchAll()), 'total' => $total, 'pagina' => $pagina, 'paginas' => max(1, (int)ceil($total / JA_POR_PAGINA))];
}

function ja_formatar(array $u): array
{
    foreach (['id', 'moedas', 'pontos', 'vitorias', 'derrotas', 'cartas'] as $c) {
        if (isset($u[$c])) {
            $u[$c] = (int)$u[$c];
        }
    }
    $u['admin'] = (bool)$u['admin'];
    $u['bloqueado'] = $u['bloqueado_ate'] !== null && strtotime($u['bloqueado_ate']) > time();
    $u['permanente'] = $u['bloqueado'] && (int)substr((string)$u['bloqueado_ate'], 0, 4) >= 2099;
    return $u;
}

/** Ficha completa de um jogador. */
function ja_ficha(int $id): array
{
    require_once __DIR__ . '/perfil.php';
    require_once __DIR__ . '/nivel.php';
    $st = db()->prepare('SELECT u.*, (SELECT COALESCE(SUM(quantidade), 0) FROM colecao c WHERE c.usuario_id = u.id) AS cartas,
        (SELECT COUNT(*) FROM colecao c WHERE c.usuario_id = u.id AND c.quantidade > 0) AS distintas FROM usuarios u WHERE u.id = ?');
    $st->execute([$id]);
    $u = $st->fetch();
    if (!$u) {
        falhar('Jogador não encontrado.', 404);
    }
    unset($u['senha_hash']);
    $u = ja_formatar($u);
    $u['nivel'] = xp_nivel((int)$u['xp'])['nivel'];
    $u['distintas'] = (int)$u['distintas'];
    // cartas mais raras da coleção
    $cat = catalogo();
    $ordemR = array_flip(RARIDADES);
    $col = [];
    foreach (colecao($id) as $cid => $q) {
        if ($q > 0 && isset($cat[$cid])) {
            $col[] = ['id' => $cid, 'qtd' => (int)$q, 'r' => $ordemR[$cat[$cid]['raridade']] ?? 0];
        }
    }
    usort($col, fn($a, $b) => $b['r'] <=> $a['r'] ?: $b['qtd'] <=> $a['qtd']);
    $porRar = [];
    foreach ($col as $c) {
        $porRar[$cat[$c['id']]['raridade']] = ($porRar[$cat[$c['id']]['raridade']] ?? 0) + 1;
    }
    $q = fn(string $sql, ?array $a = null) => (function () use ($sql, $a, $id) {
        $s = db()->prepare($sql);
        $s->execute($a ?? [$id]);
        return $s->fetchAll();
    })();
    $compras = $q('SELECT id, produto, valor, status, obs, criado FROM compras WHERE usuario_id = ? ORDER BY id DESC LIMIT 20');
    $mesmos = $q('SELECT DISTINCT o.id, o.nome, o.bloqueado_ate FROM usuario_ips a JOIN usuario_ips b ON b.ip = a.ip AND b.usuario_id <> a.usuario_id
        JOIN usuarios o ON o.id = b.usuario_id WHERE a.usuario_id = ? ORDER BY o.nome LIMIT 30');
    $suspeitas = $q('SELECT s.tipo, s.obs, s.criado, o.nome AS outra FROM suspeitas s LEFT JOIN usuarios o ON o.id = s.outro_id
        WHERE s.usuario_id = ? OR s.outro_id = ? ORDER BY s.id DESC LIMIT 20', [$id, $id]);
    $anuncios = $q("SELECT id, carta_id, preco, criado_em FROM mercado WHERE vendedor_id = ? AND status = 'aberto' ORDER BY id DESC");
    $presentes = $q('SELECT carta_id, quantidade, moedas, mensagem, criado_em FROM presentes WHERE usuario_id = ? ORDER BY id DESC LIMIT 15');
    $cod = $q('SELECT expira FROM senha_codigos WHERE usuario_id = ? AND expira > NOW()');
    return ['jogador' => $u, 'raras' => array_slice(array_map(fn($c) => ['id' => $c['id'], 'qtd' => $c['qtd']], $col), 0, 12), 'por_raridade' => $porRar,
        'partidas' => pf_historico($id, 15), 'compras' => $compras, 'mesma_conexao' => array_map(fn($o) => ['id' => (int)$o['id'], 'nome' => $o['nome'],
            'bloqueado' => $o['bloqueado_ate'] !== null && strtotime($o['bloqueado_ate']) > time()], $mesmos),
        'suspeitas' => $suspeitas, 'anuncios' => $anuncios, 'presentes' => $presentes, 'codigo_expira' => $cod[0]['expira'] ?? null];
}

/** Bloqueia por N dias (0 = para sempre). Tira da fila do Online e cancela os anúncios do Mercado (as cartas voltam). */
function ja_bloquear(int $admin, int $id, int $dias, string $motivo): void
{
    if ($id === $admin) {
        falhar('Você não pode bloquear a própria conta.');
    }
    $st = db()->prepare('SELECT admin FROM usuarios WHERE id = ?');
    $st->execute([$id]);
    $a = $st->fetchColumn();
    if ($a === false) {
        falhar('Jogador não encontrado.', 404);
    }
    if ((int)$a === 1) {
        falhar('Tire o admin da conta antes de bloquear.');
    }
    $motivo = mb_substr(trim($motivo), 0, 255);
    if ($motivo === '') {
        falhar('Escreva o motivo (o jogador vê ao tentar entrar).');
    }
    $ate = $dias <= 0 ? '2099-12-31 23:59:59' : date('Y-m-d H:i:s', time() + min($dias, 3650) * 86400);
    db()->prepare('UPDATE usuarios SET bloqueado_ate = ?, bloqueio_motivo = ? WHERE id = ?')->execute([$ate, $motivo, $id]);
    db()->prepare('DELETE FROM fila WHERE usuario_id = ?')->execute([$id]);
    require_once __DIR__ . '/mercado.php';
    foreach (db()->query("SELECT id FROM mercado WHERE vendedor_id = $id AND status = 'aberto'")->fetchAll(PDO::FETCH_COLUMN) as $an) {
        mc_cancelar($id, (int)$an);
    }
}

function ja_desbloquear(int $id): void
{
    db()->prepare('UPDATE usuarios SET bloqueado_ate = NULL, bloqueio_motivo = NULL WHERE id = ?')->execute([$id]);
}

/** Gera o código de recuperação de senha (vale 24 h, uma vez). Devolve o código para o admin passar ao jogador. */
function ja_codigo_senha(int $admin, int $id): string
{
    if (!db()->query('SELECT 1 FROM usuarios WHERE id = ' . $id)->fetchColumn()) {
        falhar('Jogador não encontrado.', 404);
    }
    $letras = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // sem 0/O e 1/I para não confundir
    $cod = '';
    for ($i = 0; $i < 8; $i++) {
        $cod .= $letras[random_int(0, strlen($letras) - 1)];
    }
    db()->prepare('REPLACE INTO senha_codigos (usuario_id, codigo_hash, expira, criado_por) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR), ?)')
        ->execute([$id, password_hash($cod, PASSWORD_DEFAULT), $admin]);
    return substr($cod, 0, 4) . '-' . substr($cod, 4);
}

/** Troca a senha com o código (tela de login). Erros contam como senha errada (limite de tentativas). */
function ja_recuperar(string $login, string $codigo, string $senha): int
{
    require_once __DIR__ . '/seguranca.php';
    seg_antes_login($login);
    if (mb_strlen($senha) < 6 || mb_strlen($senha) > 200) {
        falhar('A senha nova precisa ter de 6 a 200 caracteres.');
    }
    $st = db()->prepare('SELECT u.id, c.codigo_hash FROM usuarios u JOIN senha_codigos c ON c.usuario_id = u.id AND c.expira > NOW() WHERE u.email = ? OR u.nome = ?');
    $st->execute([strtolower($login), $login]);
    $r = $st->fetch();
    $cod = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $codigo));
    if (!$r || !password_verify($cod, $r['codigo_hash'])) {
        seg_falhou($login);
        falhar('Código inválido ou vencido. Peça um código novo ao administrador.', 400);
    }
    seg_acertou($login);
    db()->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?')->execute([password_hash($senha, PASSWORD_DEFAULT), $r['id']]);
    db()->prepare('DELETE FROM senha_codigos WHERE usuario_id = ?')->execute([$r['id']]);
    return (int)$r['id'];
}

function ja_definir_admin(int $admin, int $id, bool $sim): void
{
    if ($id === $admin && !$sim) {
        falhar('Você não pode tirar o admin da própria conta.');
    }
    db()->prepare('UPDATE usuarios SET admin = ? WHERE id = ?')->execute([$sim ? 1 : 0, $id]);
    if ($sim) {
        ja_desbloquear($id);
    }
}

/** Mensagem para a conta bloqueada (null = liberada). */
function ja_bloqueio_msg(?string $ate, ?string $motivo): ?string
{
    if ($ate === null || strtotime($ate) <= time()) {
        return null;
    }
    $quando = (int)substr($ate, 0, 4) >= 2099 ? 'sem data para acabar' : 'até ' . date('d/m/Y H:i', strtotime($ate));
    return "Sua conta está bloqueada ($quando)." . ($motivo ? " Motivo: $motivo" : '');
}
