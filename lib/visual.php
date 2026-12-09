<?php
// Itens visuais (não mudam o jogo): arenas (fundo da partida) e versos (costas das cartas).
// Itens com preço 0 são de todos; os outros o jogador compra na Loja. Imagem opcional em img/arenas/<id>.* e img/versos/<id>.*;
// sem imagem, a tela usa o desenho em CSS.
declare(strict_types=1);

const VISUAL_TIPOS = ['arena' => 'arenas', 'verso' => 'versos'];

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
        $d = ['verso' => array_flip($v[1]), 'arena' => array_flip($a[1])];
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

/** Guarda a imagem de um item em img/arenas ou img/versos (troca a anterior). $bytes null = só apaga. */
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

/** Escolha atual do jogador: ['arena' => id|'aleatoria', 'verso' => id]. */
function visual_escolha(int $uid): array
{
    $st = db()->prepare('SELECT arena, verso FROM usuarios WHERE id = ?');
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
    return ['arena' => $arena, 'verso' => $verso];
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
    return $r + ['escolha' => $esc];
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
        falhar('Item exclusivo: só se ganha como prêmio de temporada.');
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
    if (!($tipo === 'arena' && $id === 'aleatoria') && !in_array($id, visual_meus($uid, $tipo), true)) {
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
    $esc = $uid === null ? 'aleatoria' : visual_escolha($uid)['arena'];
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
    $id = visual_escolha($uid)['verso'];
    return visual_itens('verso')[$id] ?? ['id' => 'kame', 'nome' => 'Kame', 'icone' => '🐢', 'desenho' => true, 'imagem' => null];
}
