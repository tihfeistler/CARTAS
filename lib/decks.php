<?php
// Vários decks: cada jogador tem 5 espaços com nome (pode comprar mais na Loja) e escolhe qual usar.
// O deck ativo também fica copiado na tabela decks, que é o que as partidas usam (deck()).
declare(strict_types=1);

require_once __DIR__ . '/cartas.php';

function dk_cfg(): array
{
    return (config('decks') ?? []) + ['espacos' => 5, 'max' => 10, 'preco' => 1000, 'preco_aumento' => 250];
}

/** [espaços que o jogador tem, deck ativo, extras comprados]. */
function dk_info(int $uid): array
{
    $st = db()->prepare('SELECT deck_ativo, deck_extras FROM usuarios WHERE id = ?');
    $st->execute([$uid]);
    $r = $st->fetch() ?: ['deck_ativo' => 1, 'deck_extras' => 0];
    $c = dk_cfg();
    $total = min((int)$c['max'], (int)$c['espacos'] + (int)$r['deck_extras']);
    return [$total, max(1, min($total, (int)$r['deck_ativo'])), (int)$r['deck_extras']];
}

/** Preço do próximo espaço (null se já está no máximo). */
function dk_preco_espaco(int $uid): ?int
{
    [$total, , $extras] = dk_info($uid);
    $c = dk_cfg();
    return $total >= (int)$c['max'] ? null : (int)$c['preco'] + (int)$c['preco_aumento'] * $extras;
}

/** Contas antigas: o deck de antes vira o espaço 1. */
function dk_migrar(int $uid): void
{
    $st = db()->prepare('SELECT 1 FROM decks_salvos WHERE usuario_id = ? LIMIT 1');
    $st->execute([$uid]);
    if ($st->fetchColumn()) {
        return;
    }
    db()->prepare('INSERT IGNORE INTO decks_salvos (usuario_id, slot, nome, cartas) VALUES (?, 1, ?, ?)')
        ->execute([$uid, 'Deck principal', json_encode(deck($uid))]);
}

/** Lista dos espaços (vazios também), com força e se dá para jogar. */
function dk_lista(int $uid): array
{
    dk_migrar($uid);
    [$total, $ativo] = dk_info($uid);
    $st = db()->prepare('SELECT slot, nome, cartas, verso, arena FROM decks_salvos WHERE usuario_id = ?');
    $st->execute([$uid]);
    $salvos = [];
    foreach ($st as $r) {
        $salvos[(int)$r['slot']] = $r;
    }
    $col = colecao($uid);
    $cat = catalogo();
    $lista = [];
    for ($i = 1; $i <= $total; $i++) {
        $ids = isset($salvos[$i]) ? json_decode($salvos[$i]['cartas'], true) : [];
        $erro = $ids ? validar_deck($ids, $col) : 'Vazio.';
        $poder = 0.0;
        $capa = null;
        foreach ($ids as $id) {
            if (isset($cat[$id])) {
                $poder += poder_carta($cat[$id]);
                if (!$capa || $cat[$id]['mestra'] || (!$cat[$capa]['mestra'] && poder_carta($cat[$id]) > poder_carta($cat[$capa]))) {
                    $capa = $id; // carta da capa: a carta Mestre, senão a mais forte
                }
            }
        }
        $lista[] = ['slot' => $i, 'nome' => $salvos[$i]['nome'] ?? "Deck $i", 'cartas' => $ids, 'vazio' => !$ids,
            'valido' => $erro === null, 'erro' => $erro, 'ativo' => $i === $ativo, 'capa' => $capa,
            'verso' => $salvos[$i]['verso'] ?? null, 'arena' => $salvos[$i]['arena'] ?? null,
            'forca' => $ids ? (int)round(100 * $poder / max(1, count($ids)) / count(atributos())) : 0];
    }
    return $lista;
}

function dk_resposta(int $uid): array
{
    [$total, $ativo] = dk_info($uid);
    return ['decks' => dk_lista($uid), 'ativo' => $ativo, 'espacos' => $total, 'max' => (int)dk_cfg()['max'],
        'preco_espaco' => dk_preco_espaco($uid), 'visual' => dk_visuais($uid)];
}

/** Versos e arenas que o jogador tem (para escolher por deck) e a escolha geral da Loja (o "padrão"). */
function dk_visuais(int $uid): array
{
    require_once __DIR__ . '/visual.php';
    $esc = visual_escolha($uid);
    $meus = fn($tipo) => array_values(array_intersect_key(visual_itens($tipo), array_flip(visual_meus($uid, $tipo))));
    return ['versos' => $meus('verso'), 'arenas' => $meus('arena'), 'padrao' => ['verso' => $esc['verso'], 'arena' => $esc['arena']]];
}

/** Verso e/ou arena de um deck. null ou '' = usar o da Loja; arena 'aleatoria' = uma das suas, sorteada por partida. */
function dk_visual(int $uid, int $slot, array $mudar): void
{
    require_once __DIR__ . '/visual.php';
    dk_migrar($uid);
    dk_slot_ok($uid, $slot);
    $sets = [];
    $vals = [];
    foreach (['verso', 'arena'] as $tipo) {
        if (!array_key_exists($tipo, $mudar)) {
            continue;
        }
        $id = $mudar[$tipo] === null ? '' : (string)$mudar[$tipo];
        if ($id !== '' && !($tipo === 'arena' && $id === 'aleatoria') && !in_array($id, visual_meus($uid, $tipo), true)) {
            falhar($tipo === 'verso' ? 'Você ainda não tem este verso.' : 'Você ainda não tem esta arena.');
        }
        $sets[] = "$tipo = ?";
        $vals[] = $id === '' ? null : $id;
    }
    if (!$sets) {
        return;
    }
    db()->prepare("INSERT IGNORE INTO decks_salvos (usuario_id, slot, nome, cartas) VALUES (?, ?, ?, '[]')")->execute([$uid, $slot, "Deck $slot"]);
    db()->prepare('UPDATE decks_salvos SET ' . implode(', ', $sets) . ' WHERE usuario_id = ? AND slot = ?')->execute([...$vals, $uid, $slot]);
}

function dk_slot_ok(int $uid, int $slot): void
{
    [$total] = dk_info($uid);
    if ($slot < 1 || $slot > $total) {
        falhar('Espaço de deck inválido.');
    }
}

function dk_nome_ok(string $nome, int $slot): string
{
    $nome = trim(preg_replace('/\s+/', ' ', $nome));
    return $nome === '' ? "Deck $slot" : mb_substr($nome, 0, 24);
}

/** Salva as cartas (e o nome) de um espaço. Se for o ativo, passa a valer nas partidas. */
function dk_salvar(int $uid, int $slot, array $ids, ?string $nome = null): void
{
    dk_migrar($uid);
    dk_slot_ok($uid, $slot);
    if ($erro = validar_deck($ids, colecao($uid))) {
        falhar($erro);
    }
    $nome = $nome === null ? null : dk_nome_ok($nome, $slot);
    db()->prepare('INSERT INTO decks_salvos (usuario_id, slot, nome, cartas) VALUES (?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE cartas = VALUES(cartas)' . ($nome === null ? '' : ', nome = VALUES(nome)'))
        ->execute([$uid, $slot, $nome ?? "Deck $slot", json_encode(array_values($ids))]);
    [, $ativo] = dk_info($uid);
    if ($slot === $ativo) {
        dk_copiar_ativo($uid, $ids);
    }
}

function dk_renomear(int $uid, int $slot, string $nome): void
{
    dk_migrar($uid);
    dk_slot_ok($uid, $slot);
    $nome = dk_nome_ok($nome, $slot);
    db()->prepare('INSERT INTO decks_salvos (usuario_id, slot, nome, cartas) VALUES (?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE nome = VALUES(nome)')->execute([$uid, $slot, $nome, '[]']);
}

/** Escolhe o deck que vai para as partidas (precisa estar completo e válido). */
function dk_ativar(int $uid, int $slot): void
{
    dk_migrar($uid);
    dk_slot_ok($uid, $slot);
    $st = db()->prepare('SELECT cartas FROM decks_salvos WHERE usuario_id = ? AND slot = ?');
    $st->execute([$uid, $slot]);
    $ids = json_decode((string)($st->fetchColumn() ?: '[]'), true);
    if (!$ids) {
        falhar('Este deck está vazio: monte ele antes.');
    }
    if ($erro = validar_deck($ids, colecao($uid))) {
        falhar("Este deck não está pronto: $erro");
    }
    db()->prepare('UPDATE usuarios SET deck_ativo = ? WHERE id = ?')->execute([$slot, $uid]);
    dk_copiar_ativo($uid, $ids);
}

function dk_copiar_ativo(int $uid, array $ids): void
{
    db()->prepare('INSERT INTO decks (usuario_id, cartas) VALUES (?, ?) ON DUPLICATE KEY UPDATE cartas = VALUES(cartas)')
        ->execute([$uid, json_encode(array_values($ids))]);
}

/** Compra mais um espaço de deck com moedas. */
function dk_comprar_espaco(int $uid): int
{
    return transacao(function ($pdo) use ($uid) {
        $st = $pdo->prepare('SELECT moedas FROM usuarios WHERE id = ? FOR UPDATE');
        $st->execute([$uid]);
        $moedas = (int)$st->fetchColumn();
        $preco = dk_preco_espaco($uid);
        if ($preco === null) {
            falhar('Você já tem o máximo de espaços de deck (' . dk_cfg()['max'] . ').');
        }
        if ($moedas < $preco) {
            falhar("Faltam moedas: o espaço custa $preco.");
        }
        $pdo->prepare('UPDATE usuarios SET moedas = moedas - ?, deck_extras = deck_extras + 1 WHERE id = ?')->execute([$preco, $uid]);
        return $preco;
    });
}

/** Cartas de um espaço de deck, prontas para jogar (precisa estar completo e válido). */
function dk_cartas_para_jogar(int $uid, int $slot): array
{
    dk_migrar($uid);
    dk_slot_ok($uid, $slot);
    $st = db()->prepare('SELECT cartas FROM decks_salvos WHERE usuario_id = ? AND slot = ?');
    $st->execute([$uid, $slot]);
    $ids = json_decode((string)($st->fetchColumn() ?: '[]'), true);
    if (!$ids) {
        falhar('Este deck está vazio: monte ele antes.');
    }
    if ($erro = validar_deck($ids, colecao($uid))) {
        falhar("Este deck não está pronto: $erro");
    }
    return $ids;
}

/**
 * Deck temático do Treino: as cartas mais fortes do anime (com a carta Mestre dele, no máximo 1 Divina).
 * Animes com menos de 12 cartas completam com cartas de outros animes de força parecida.
 */
function treino_deck(string $anime): array
{
    $cat = catalogo_sorteio();
    $doAnime = array_values(array_filter($cat, fn($c) => $c['titulo'] === $anime));
    if (!$doAnime) {
        falhar('Anime inválido.');
    }
    usort($doAnime, fn($x, $y) => poder_carta($y) <=> poder_carta($x));
    $tam = (int)config('tamanho_deck');
    $deck = [];
    $capita = false;
    $divina = false;
    foreach ($doAnime as $c) {
        if (count($deck) >= $tam || ($c['mestra'] && $capita) || ($c['raridade'] === 'divina' && $divina)) {
            continue;
        }
        $deck[] = $c['id'];
        $capita = $capita || $c['mestra'];
        $divina = $divina || $c['raridade'] === 'divina';
    }
    if (count($deck) < $tam) {
        $media = array_sum(array_map(fn($id) => poder_carta($cat[$id]), $deck)) / max(1, count($deck));
        $outras = array_values(array_filter($cat, fn($c) => $c['titulo'] !== $anime && !$c['mestra'] && $c['raridade'] !== 'divina'));
        usort($outras, fn($x, $y) => abs(poder_carta($x) - $media) <=> abs(poder_carta($y) - $media));
        $op = array_slice($outras, 0, 40);
        shuffle($op);
        foreach ($op as $c) {
            if (count($deck) >= $tam) {
                break;
            }
            $deck[] = $c['id'];
        }
    }
    shuffle($deck);
    return $deck;
}
