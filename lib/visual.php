<?php
// Itens visuais (não mudam o jogo): arenas (fundo da partida), versos (costas das cartas) e avatares (a bolinha do perfil).
// Itens com preço 0 são de todos; os outros o jogador compra na Loja. Imagem opcional em img/arenas, img/versos e img/avatares (<id>.*);
// sem imagem, a tela usa o desenho em CSS.
declare(strict_types=1);

const VISUAL_TIPOS = ['arena' => 'arenas', 'verso' => 'versos', 'avatar' => 'avatares'];

/** Id do avatar temático de um anime (criado sozinho para cada anime, à venda na Loja; vencer o chefe da História dá de graça). */
function visual_id_anime(string $anime): string
{
    $s = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $anime) ?: $anime), '-')) ?: 'anime';
    return strlen($s) <= 27 ? "an-$s" : 'an-' . substr($s, 0, 22) . '-' . substr(md5($anime), 0, 4);
}

/** Cria o avatar temático dos animes que ainda não têm (emblema + cores do anime; a imagem vem depois, pelo painel). */
function visual_avatares_animes(): int
{
    require_once __DIR__ . '/animes.php';
    $preco = (int)(config('avatar_anime_preco') ?? 250);
    $tem = db()->query("SELECT anime FROM itens_visuais WHERE tipo = 'avatar' AND id LIKE 'an-%' AND anime IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
    $tem = array_flip($tem);
    $ins = db()->prepare("INSERT IGNORE INTO itens_visuais (tipo, id, nome, anime, icone, preco, cor1, cor2, ordem) VALUES ('avatar', ?, ?, ?, ?, ?, ?, ?, 500)");
    $n = 0;
    foreach (an_lista() as $a) {
        if ($a['cartas'] < 1 || isset($tem[$a['nome']])) {
            continue;
        }
        $cor = fn($c, $pad) => preg_match('/^#[0-9a-fA-F]{6}$/', (string)$c) ? strtolower($c) : $pad;
        $ins->execute([visual_id_anime($a['nome']), $a['nome'], $a['nome'], mb_substr($a['emblema'] ?: '⭐', 0, 8), $preco,
            $cor($a['cor1'], '#7c3aed'), $cor($a['cor2'], '#0f172a')]);
        $n += $ins->rowCount();
    }
    return $n;
}

/** Avatar temático de um anime (id), se existir e estiver ativo. */
function visual_avatar_do_anime(string $anime): ?string
{
    $st = db()->prepare("SELECT id FROM itens_visuais WHERE tipo = 'avatar' AND anime = ? AND ativo = 1 ORDER BY (id LIKE 'an-%') DESC, id LIMIT 1");
    $st->execute([$anime]);
    return $st->fetchColumn() ?: null;
}

/** Dá um item visual (sem cobrar). Devolve true se o jogador ainda não tinha. */
function visual_dar(int $uid, string $tipo, string $id): bool
{
    $st = db()->prepare('INSERT IGNORE INTO visuais (usuario_id, tipo, item) VALUES (?, ?, ?)');
    $st->execute([$uid, $tipo, $id]);
    return $st->rowCount() > 0;
}

function visual_imagem(string $tipo, string $id): ?string
{
    if (!isset(VISUAL_TIPOS[$tipo]) || !preg_match('/^[a-z0-9-]+$/', $id)) {
        return null;
    }
    foreach (['webp', 'jpg', 'jpeg', 'png'] as $ext) {
        $f = __DIR__ . '/../img/' . VISUAL_TIPOS[$tipo] . '/' . $id . '.' . $ext;
        if (is_file($f)) {
            return 'img/' . VISUAL_TIPOS[$tipo] . '/' . $id . '.' . $ext . '?v=' . filemtime($f);
        }
    }
    return null;
}

/** Ids que têm desenho pronto em public/css/visuais.css (gerado por scripts/gerar_visuais.py). */
function visual_desenhos(): array
{
    static $d = null;
    if ($d === null) {
        $css = (string)@file_get_contents(__DIR__ . '/../public/css/visuais.css');
        preg_match_all('/\.v-([a-z0-9-]+) \{/', $css, $v);
        preg_match_all('/data-arena="([a-z0-9-]+)"/', $css, $a);
        $d = ['verso' => array_flip($v[1]), 'arena' => array_flip($a[1]), 'avatar' => []];
    }
    return $d;
}

function visual_formatar(array $r): array
{
    return ['id' => $r['id'], 'tipo' => $r['tipo'], 'nome' => $r['nome'], 'anime' => $r['anime'], 'icone' => $r['icone'],
        'preco' => (int)$r['preco'], 'cor1' => $r['cor1'], 'cor2' => $r['cor2'], 'ordem' => (int)$r['ordem'], 'ativo' => (bool)$r['ativo'],
        'criado_admin' => (bool)$r['criado_admin'], 'desenho' => isset(visual_desenhos()[$r['tipo']][$r['id']]),
        'imagem' => visual_imagem($r['tipo'], $r['id'])];
}

/** Itens de um tipo, indexados por id (só os ativos, a não ser que $todos). */
function visual_itens(string $tipo, bool $todos = false): array
{
    static $cache = [];
    $k = $tipo . ($todos ? '+' : '');
    if (!isset($cache[$k])) {
        $st = db()->prepare('SELECT * FROM itens_visuais WHERE tipo = ?' . ($todos ? '' : ' AND ativo = 1') . ' ORDER BY ordem, preco, nome');
        $st->execute([$tipo]);
        $cache[$k] = [];
        foreach ($st->fetchAll() as $r) {
            $cache[$k][$r['id']] = visual_formatar($r);
        }
    }
    return $cache[$k];
}

/** Guarda a imagem de um item em img/arenas, img/versos ou img/avatares (troca a anterior). $bytes null = só apaga. */
function visual_guardar_imagem(string $tipo, string $id, ?string $bytes, string $mime = ''): ?string
{
    if (!isset(VISUAL_TIPOS[$tipo]) || !preg_match('/^[a-z0-9-]+$/', $id)) {
        falhar('Item inválido.');
    }
    $ext = null;
    if ($bytes !== null) {
        if (strlen($bytes) > 10 * 1024 * 1024) {
            falhar('Imagem grande demais (máximo 10 MB).');
        }
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][strtolower(trim(explode(';', $mime)[0]))] ?? null;
        if (!$ext || @getimagesizefromstring($bytes) === false) {
            falhar('Use uma imagem PNG, JPG ou WEBP.');
        }
    }
    $dir = __DIR__ . '/../img/' . VISUAL_TIPOS[$tipo] . '/';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    foreach (['webp', 'jpg', 'jpeg', 'png'] as $e) {
        if (is_file($dir . $id . '.' . $e)) {
            unlink($dir . $id . '.' . $e);
        }
    }
    if ($bytes === null) {
        return null;
    }
    file_put_contents($dir . $id . '.' . $ext, $bytes);
    return visual_imagem($tipo, $id);
}

/** Ids que o jogador tem de um tipo (os gratuitos + os comprados). */
function visual_meus(int $uid, string $tipo): array
{
    $st = db()->prepare('SELECT item FROM visuais WHERE usuario_id = ? AND tipo = ?');
    $st->execute([$uid, $tipo]);
    $comprados = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
    $itens = visual_itens($tipo);
    return array_values(array_filter(array_keys($itens), fn($id) => $itens[$id]['preco'] === 0 || isset($comprados[$id])));
}

/** Escolha atual do jogador: ['arena' => id|'aleatoria', 'verso' => id, 'avatar' => 'inicial'|id|'carta:<id>']. */
function visual_escolha(int $uid): array
{
    $st = db()->prepare('SELECT arena, verso, avatar FROM usuarios WHERE id = ?');
    $st->execute([$uid]);
    $r = $st->fetch() ?: [];
    $arena = $r['arena'] ?? 'aleatoria';
    $verso = $r['verso'] ?? 'kame';
    if ($arena !== 'aleatoria' && !in_array($arena, visual_meus($uid, 'arena'), true)) {
        $arena = 'aleatoria';
    }
    if (!in_array($verso, visual_meus($uid, 'verso'), true)) {
        $verso = visual_meus($uid, 'verso')[0] ?? 'kame';
    }
    $avatar = $r['avatar'] ?? 'inicial';
    if (str_starts_with($avatar, 'carta:') ? !visual_tem_carta($uid, substr($avatar, 6)) : ($avatar !== 'inicial' && !in_array($avatar, visual_meus($uid, 'avatar'), true))) {
        $avatar = 'inicial';
    }
    return ['arena' => $arena, 'verso' => $verso, 'avatar' => $avatar];
}

/**
 * Escolha que vale nas partidas: a do deck em uso (cada deck pode ter verso e arena próprios, escolhidos na montagem)
 * e, onde o deck não escolheu (NULL = "o da Loja"), a escolha geral da Loja.
 */
function visual_escolha_jogo(int $uid): array
{
    $esc = visual_escolha($uid);
    $st = db()->prepare('SELECT d.verso, d.arena FROM decks_salvos d JOIN usuarios u ON u.id = d.usuario_id AND u.deck_ativo = d.slot WHERE d.usuario_id = ?');
    $st->execute([$uid]);
    $d = $st->fetch() ?: [];
    if (($d['verso'] ?? null) !== null && in_array($d['verso'], visual_meus($uid, 'verso'), true)) {
        $esc['verso'] = $d['verso'];
    }
    $a = $d['arena'] ?? null;
    if ($a !== null && ($a === 'aleatoria' || in_array($a, visual_meus($uid, 'arena'), true))) {
        $esc['arena'] = $a;
    }
    return $esc;
}

function visual_tem_carta(int $uid, string $carta): bool
{
    $st = db()->prepare('SELECT 1 FROM colecao c JOIN cartas k ON k.id = c.carta_id AND k.ativa = 1 WHERE c.usuario_id = ? AND c.carta_id = ? AND c.quantidade > 0');
    $st->execute([$uid, $carta]);
    return (bool)$st->fetchColumn();
}

/**
 * Avatar para a tela: ['tipo' => 'inicial'] (as iniciais do nome), ['tipo' => 'carta', 'carta' => id] (arte da carta
 * em círculo) ou ['tipo' => 'item', id, nome, icone, cor1, cor2, imagem...] (item da Loja; sem imagem, emblema + cores).
 * Vários jogadores de uma vez (ranking, amigos, partida): $uids => [uid => avatar].
 */
function visual_avatares(array $uids): array
{
    $uids = array_values(array_unique(array_map('intval', $uids)));
    $r = array_fill_keys($uids, ['tipo' => 'inicial']);
    if (!$uids) {
        return $r;
    }
    $in = implode(',', $uids);
    $esc = db()->query("SELECT id, avatar FROM usuarios WHERE id IN ($in)")->fetchAll(PDO::FETCH_KEY_PAIR);
    $donos = [];
    foreach (db()->query("SELECT usuario_id, item FROM visuais WHERE tipo = 'avatar' AND usuario_id IN ($in)") as $l) {
        $donos[(int)$l['usuario_id']][$l['item']] = true;
    }
    $itens = visual_itens('avatar');
    foreach ($esc as $uid => $av) {
        $av = (string)$av;
        if (str_starts_with($av, 'carta:')) {
            $r[(int)$uid] = ['tipo' => 'carta', 'carta' => substr($av, 6)];
        } elseif (isset($itens[$av]) && ($itens[$av]['preco'] === 0 || isset($donos[(int)$uid][$av]))) {
            $r[(int)$uid] = ['tipo' => 'item'] + $itens[$av];
        }
    }
    return $r;
}

function visual_avatar(?int $uid): array
{
    return $uid === null ? ['tipo' => 'item', 'id' => 'ia', 'nome' => 'Computador', 'icone' => '🤖', 'cor1' => '#64748b', 'cor2' => '#0f172a', 'imagem' => null, 'desenho' => false]
        : visual_avatares([$uid])[$uid];
}

/** Tudo para a tela da Loja: itens, o que tem e o que está usando. */
function visual_tudo(int $uid): array
{
    $esc = visual_escolha($uid);
    $r = [];
    foreach (VISUAL_TIPOS as $tipo => $plural) {
        $meus = array_flip(visual_meus($uid, $tipo));
        $r[$plural] = array_values(array_map(fn($i) => $i + ['tenho' => isset($meus[$i['id']]), 'usando' => $esc[$tipo] === $i['id']], visual_itens($tipo)));
    }
    return $r + ['escolha' => $esc, 'avatar' => visual_avatar($uid)];
}

function visual_comprar(int $uid, string $tipo, string $id): void
{
    if (!isset(VISUAL_TIPOS[$tipo])) {
        falhar('Tipo inválido.');
    }
    $item = visual_itens($tipo)[$id] ?? null;
    if (!$item) {
        falhar('Item não encontrado.');
    }
    if (in_array($id, visual_meus($uid, $tipo), true)) {
        falhar('Você já tem este item.');
    }
    if ($item['preco'] < 0) {
        falhar('Item exclusivo: só se ganha como prêmio.');
    }
    transacao(function ($pdo) use ($uid, $tipo, $id, $item) {
        $st = $pdo->prepare('SELECT moedas FROM usuarios WHERE id = ? FOR UPDATE');
        $st->execute([$uid]);
        if ((int)$st->fetchColumn() < $item['preco']) {
            falhar('Moedas insuficientes.');
        }
        $pdo->prepare('UPDATE usuarios SET moedas = moedas - ? WHERE id = ?')->execute([$item['preco'], $uid]);
        $pdo->prepare('INSERT INTO visuais (usuario_id, tipo, item) VALUES (?, ?, ?)')->execute([$uid, $tipo, $id]);
    });
}

function visual_escolher(int $uid, string $tipo, string $id): void
{
    if (!isset(VISUAL_TIPOS[$tipo])) {
        falhar('Tipo inválido.');
    }
    if ($tipo === 'avatar' && str_starts_with($id, 'carta:')) {
        if (!visual_tem_carta($uid, substr($id, 6))) {
            falhar('Você não tem esta carta.');
        }
    } elseif (!($tipo === 'arena' && $id === 'aleatoria') && !($tipo === 'avatar' && $id === 'inicial') && !in_array($id, visual_meus($uid, $tipo), true)) {
        falhar('Você ainda não tem este item.');
    }
    db()->prepare("UPDATE usuarios SET $tipo = ? WHERE id = ?")->execute([$id, $uid]);
}

/**
 * Arena de um jogador na partida (na "Aleatória", uma das que ele tem, sorteada por partida).
 * $uid null = computador: sorteia entre todas as arenas, fixo por partida.
 */
function visual_arena_partida(?int $uid, int $partidaId, int $rodada): ?array
{
    $esc = $uid === null ? 'aleatoria' : visual_escolha_jogo($uid)['arena'];
    $itens = visual_itens('arena');
    if ($esc === 'aleatoria') {
        $meus = $uid === null ? array_keys($itens) : visual_meus($uid, 'arena');
        if (!$meus) {
            return null;
        }
        // sorteada uma vez por partida (não troca no meio; o fundo só alterna entre a sua e a do rival)
        $esc = $meus[crc32((string)$partidaId) % count($meus)];
    }
    return $itens[$esc] ?? null;
}

function visual_verso(?int $uid): array
{
    if ($uid === null) { // computador
        return ['id' => 'ia', 'nome' => 'Computador', 'icone' => '🤖', 'desenho' => true, 'imagem' => visual_imagem('verso', 'ia')];
    }
    $id = visual_escolha_jogo($uid)['verso'];
    return visual_itens('verso')[$id] ?? ['id' => 'kame', 'nome' => 'Kame', 'icone' => '🐢', 'desenho' => true, 'imagem' => null];
}
