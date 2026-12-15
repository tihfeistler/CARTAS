<?php
// Anime da semana: toda segunda-feira (horário de Brasília) um anime fica em destaque. Ele ganha um pacote
// temático na Loja, mais chance de sair nos pacotes normais e um bônus de moedas para quem vence com
// 3 ou mais cartas dele no deck. O sorteio evita repetir animes recentes; o admin pode trocar.
declare(strict_types=1);

require_once __DIR__ . '/cartas.php';

function dq_cfg(): array
{
    return (config('destaque') ?? []) + ['chance_pacotes' => 20, 'bonus_moedas' => 10, 'cartas_bonus' => 3, 'sem_repetir' => 10,
        'pacote' => ['preco' => 400, 'qtd_cartas' => 5, 'chance_anime' => 70, 'garantia' => 'rara',
            'chances' => ['comum' => 40, 'incomum' => 36, 'rara' => 18, 'epica' => 5, 'lendaria' => 0.85, 'mitica' => 0.13, 'divina' => 0.02]]];
}

function dq_fuso(): DateTimeZone
{
    return new DateTimeZone((string)(config('fuso') ?: 'America/Sao_Paulo'));
}

/** Semana atual (segunda a domingo): chave "2026-W50", início e fim. */
function dq_semana(?DateTimeImmutable $agora = null): array
{
    $agora ??= new DateTimeImmutable('now', dq_fuso());
    $ini = $agora->modify('monday this week')->setTime(0, 0);
    return ['chave' => $ini->format('o-\WW'), 'inicio' => $ini, 'fim' => $ini->modify('+7 days')];
}

function dq_animes(): array
{
    $r = [];
    foreach (catalogo_sorteio() as $c) {
        $r[$c['titulo']] ??= ['anime' => $c['titulo'], 'emblema' => $c['visual']['emblema'] ?? '', 'cartas' => 0];
        $r[$c['titulo']]['cartas']++;
    }
    ksort($r, SORT_NATURAL | SORT_FLAG_CASE);
    return $r;
}

/** Anime em destaque nesta semana (sorteia na primeira vez que alguém abre o jogo na semana). */
function dq_atual(): array
{
    $s = dq_semana();
    $st = db()->prepare('SELECT anime FROM destaques WHERE semana = ?');
    $st->execute([$s['chave']]);
    $anime = $st->fetchColumn();
    $existe = $anime !== false;
    $animes = dq_animes();
    if (!$existe || !isset($animes[$anime])) {
        $recentes = db()->query('SELECT anime FROM destaques ORDER BY semana DESC LIMIT ' . (int)dq_cfg()['sem_repetir'])->fetchAll(PDO::FETCH_COLUMN);
        $op = array_values(array_diff(array_keys($animes), $recentes)) ?: array_keys($animes);
        $anime = $op[random_int(0, count($op) - 1)];
        if ($existe) { // o anime gravado saiu do catálogo: troca
            db()->prepare('UPDATE destaques SET anime = ? WHERE semana = ?')->execute([$anime, $s['chave']]);
        } else { // INSERT IGNORE: se duas pessoas abrirem ao mesmo tempo, vale o primeiro sorteio
            db()->prepare('INSERT IGNORE INTO destaques (semana, anime) VALUES (?, ?)')->execute([$s['chave'], $anime]);
        }
        $st->execute([$s['chave']]);
        $anime = $st->fetchColumn();
    }
    $a = $animes[$anime];
    $capita = null;
    foreach (catalogo() as $c) {
        if ($c['titulo'] === $anime && $c['mestra']) {
            $capita = $c['id'];
        }
    }
    $cfg = dq_cfg();
    return $a + ['semana' => $s['chave'], 'inicio' => $s['inicio']->format('Y-m-d'), 'fim' => $s['fim']->format(DATE_ATOM),
        'segundos_restantes' => max(0, $s['fim']->getTimestamp() - time()), 'capita' => $capita,
        'chance_pacotes' => (int)$cfg['chance_pacotes'], 'bonus_moedas' => (int)$cfg['bonus_moedas'], 'cartas_bonus' => (int)$cfg['cartas_bonus']];
}

/** Admin: troca o anime da semana. */
function dq_definir(string $anime): array
{
    if (!isset(dq_animes()[$anime])) {
        falhar('Anime não encontrado.');
    }
    db()->prepare('INSERT INTO destaques (semana, anime) VALUES (?, ?) ON DUPLICATE KEY UPDATE anime = VALUES(anime)')
        ->execute([dq_semana()['chave'], $anime]);
    return dq_atual();
}

/** O pacote temático da semana, no mesmo formato dos pacotes da Loja. */
function dq_pacote(array $d): array
{
    $p = dq_cfg()['pacote'];
    return ['id' => 'destaque', 'nome' => 'Pacote ' . $d['anime'], 'preco' => (int)$p['preco'], 'qtd_cartas' => (int)$p['qtd_cartas'],
        'descricao' => $p['qtd_cartas'] . ' cartas com pelo menos 1 ' . (['rara' => 'rara', 'epica' => 'épica', 'lendaria' => 'lendária'][$p['garantia']] ?? $p['garantia'])
            . '. Cada carta tem ' . $p['chance_anime'] . '% de chance de ser de ' . $d['anime'] . '. Só nesta semana!',
        'chances' => $p['chances'], 'garantia' => $p['garantia'], 'anime' => $d['anime'], 'chance_anime' => (int)$p['chance_anime'], 'destaque' => true];
}

/** Troca a carta sorteada por uma do anime (mesma raridade), com a chance dada. Sem carta dessa raridade no anime, fica a original. */
function dq_puxar(string $carta, string $anime, int $chance): string
{
    if ($chance <= 0 || random_int(1, 100) > $chance) {
        return $carta;
    }
    $rar = catalogo()[$carta]['raridade'] ?? '';
    $ids = [];
    foreach (catalogo_sorteio() as $c) {
        if ($c['titulo'] === $anime && $c['raridade'] === $rar) {
            $ids[] = $c['id'];
        }
    }
    return $ids ? $ids[random_int(0, count($ids) - 1)] : $carta;
}

/** Sorteio de pacote com o anime da semana: no pacote temático a chance é alta; nos outros, um pouco maior. */
function dq_sortear_pacote(array $pacote): array
{
    $d = dq_atual();
    $chance = !empty($pacote['destaque']) ? (int)$pacote['chance_anime'] : (int)$d['chance_pacotes'];
    return array_map(fn($id) => dq_puxar($id, $d['anime'], $chance), sortear_pacote($pacote));
}

/** Bônus (%) de moedas para quem venceu com 3+ cartas do anime da semana (a sinergia guardada na partida diz isso). */
function dq_bonus_partida(array $estado, int $lado): int
{
    $d = dq_atual();
    return isset(($estado['sinergia'][(string)$lado] ?? [])[$d['anime']]) ? $d['bonus_moedas'] : 0;
}
