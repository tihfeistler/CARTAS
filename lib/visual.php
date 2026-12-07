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

/** Itens de um tipo, indexados por id, com a imagem (se houver). */
function visual_itens(string $tipo): array
{
    $r = [];
    foreach (config(VISUAL_TIPOS[$tipo]) ?? [] as $i) {
        $r[$i['id']] = $i + ['preco' => 0, 'imagem' => visual_imagem($tipo, $i['id'])];
    }
    return $r;
}

/** Ids que o jogador tem de um tipo (os gratuitos + os comprados). */
function visual_meus(int $uid, string $tipo): array
{
    $st = db()->prepare('SELECT item FROM visuais WHERE usuario_id = ? AND tipo = ?');
    $st->execute([$uid, $tipo]);
    $comprados = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
    return array_values(array_filter(array_keys(visual_itens($tipo)), fn($id) => visual_itens($tipo)[$id]['preco'] <= 0 || isset($comprados[$id])));
}

/** Escolha atual do jogador: ['arena' => id|'aleatoria', 'verso' => id]. */
function visual_escolha(int $uid): array
{
    $st = db()->prepare('SELECT arena, verso FROM usuarios WHERE id = ?');
    $st->execute([$uid]);
    $r = $st->fetch() ?: [];
    $arena = $r['arena'] ?? 'aleatoria';
    $verso = $r['verso'] ?? 'classico';
    if ($arena !== 'aleatoria' && !in_array($arena, visual_meus($uid, 'arena'), true)) {
        $arena = 'aleatoria';
    }
    if (!in_array($verso, visual_meus($uid, 'verso'), true)) {
        $verso = visual_meus($uid, 'verso')[0] ?? 'classico';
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

/** Arena que este jogador vê na partida (na "Aleatória", troca a cada N rodadas entre as que ele tem). */
function visual_arena_partida(int $uid, int $partidaId, int $rodada): ?array
{
    $esc = visual_escolha($uid)['arena'];
    $itens = visual_itens('arena');
    if ($esc === 'aleatoria') {
        $meus = visual_meus($uid, 'arena');
        if (!$meus) {
            return null;
        }
        $troca = max(1, (int)(config('arena_troca') ?? 10));
        $esc = $meus[(crc32((string)$partidaId) + intdiv(max(0, $rodada - 1), $troca)) % count($meus)];
    }
    return $itens[$esc] ?? null;
}

function visual_verso(?int $uid): array
{
    if ($uid === null) { // computador
        return ['id' => 'ia', 'nome' => 'Computador', 'icone' => '🤖', 'imagem' => visual_imagem('verso', 'ia')];
    }
    $id = visual_escolha($uid)['verso'];
    return visual_itens('verso')[$id] ?? ['id' => 'classico', 'nome' => 'Clássico', 'icone' => '🎴', 'imagem' => null];
}
