<?php
// Animes e partes (arcos). Cada parte é um anime separado no jogo (sinergia, Capitã, História, álbum...),
// e a série só agrupa as partes no painel e na coleção (ex.: série Naruto = Naruto Clássico + Naruto Shippuden).
// O nome do anime é o campo titulo das cartas. Renomear no painel troca o nome em todo lugar e fica guardado em
// anime_renomes, para o instalar.php aplicar de novo por cima do cartas.json. Uma parte com data de lançamento
// no futuro fica escondida dos jogadores até a data.
declare(strict_types=1);

require_once __DIR__ . '/cartas.php';

/** Dados guardados no painel, por nome. */
function an_dados(bool $recarregar = false): array
{
    static $r = null;
    if ($r === null || $recarregar) {
        $r = [];
        foreach (db()->query('SELECT * FROM animes') as $a) {
            $r[$a['nome']] = $a;
        }
    }
    return $r;
}

/** Nomes de anime que ainda não foram lançados (o catálogo esconde as cartas deles). */
function an_nao_lancados(): array
{
    return db()->query('SELECT nome FROM animes WHERE lancamento IS NOT NULL AND lancamento > NOW()')->fetchAll(PDO::FETCH_COLUMN);
}

/** Nome original (do cartas.json / data/historia.json / config) de um anime que foi renomeado. */
function an_original(string $nome): string
{
    static $volta = null;
    if ($volta === null) {
        $volta = [];
        foreach (db()->query('SELECT antigo, novo FROM anime_renomes') as $r) {
            $volta[$r['novo']] ??= $r['antigo'];
        }
    }
    $visto = [];
    while (isset($volta[$nome]) && !isset($visto[$nome])) {
        $visto[$nome] = true;
        $nome = $volta[$nome];
    }
    return $nome;
}

/** Nome atual de um anime que pode ter sido renomeado (para listas do config, como os temas do Passe). */
function an_atual(string $nome): string
{
    static $ida = null;
    if ($ida === null) {
        $ida = db()->query('SELECT antigo, novo FROM anime_renomes')->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    $visto = [];
    while (isset($ida[$nome]) && !isset($visto[$nome])) {
        $visto[$nome] = true;
        $nome = $ida[$nome];
    }
    return $nome;
}

/** Visual para uma carta nova do anime: o do painel, senão o de uma carta que já existe. */
function an_visual(string $nome): array
{
    $vis = null;
    $st = db()->prepare('SELECT visual FROM cartas WHERE titulo = ? AND visual IS NOT NULL AND visual <> \'null\' ORDER BY criada_admin, id LIMIT 1');
    $st->execute([$nome]);
    $vis = json_decode((string)$st->fetchColumn(), true) ?: ['cor1' => '#7c3aed', 'cor2' => '#f59e0b', 'emblema' => '⭐'];
    $a = an_dados()[$nome] ?? null;
    if ($a) {
        foreach (['cor1', 'cor2', 'emblema', 'sexto'] as $k) {
            if ($a[$k] !== '') {
                $vis[$k] = $a[$k];
            }
        }
        if ($a['sexto'] !== '') {
            $vis['sexto_curto'] = mb_strtoupper(mb_substr($a['sexto'], 0, 3));
        }
    }
    return $vis;
}

/** Lista para o painel: todos os animes (com cartas ou só criados), agrupados pela série. */
function an_lista(): array
{
    $tamDeck = (int)config('tamanho_deck');
    $r = [];
    foreach (db()->query('SELECT titulo, COUNT(*) n, SUM(mestra) capitas, MAX(CASE WHEN mestra = 1 THEN nome END) capita, SUM(criada_admin) criadas,
        MIN(visual) visual FROM cartas WHERE ativa = 1 GROUP BY titulo') as $l) {
        $v = json_decode((string)$l['visual'], true) ?: [];
        $r[$l['titulo']] = ['nome' => $l['titulo'], 'cartas' => (int)$l['n'], 'capita' => $l['capita'], 'capitas' => (int)$l['capitas'], 'criadas' => (int)$l['criadas'],
            'emblema' => $v['emblema'] ?? '', 'cor1' => $v['cor1'] ?? '', 'cor2' => $v['cor2'] ?? '', 'sexto' => $v['sexto'] ?? ''];
    }
    foreach (an_dados() as $nome => $a) {
        $r[$nome] ??= ['nome' => $nome, 'cartas' => 0, 'capita' => null, 'capitas' => 0, 'criadas' => 0, 'emblema' => '', 'cor1' => '', 'cor2' => '', 'sexto' => ''];
        foreach (['emblema', 'cor1', 'cor2', 'sexto'] as $k) {
            if ($a[$k] !== '') {
                $r[$nome][$k] = $a[$k];
            }
        }
    }
    $agora = time();
    foreach ($r as $nome => &$x) {
        $a = an_dados()[$nome] ?? null;
        $x['serie'] = $a && $a['serie'] !== '' ? $a['serie'] : $nome;
        $x['parte'] = $a['parte'] ?? '';
        $x['lancamento'] = $a['lancamento'] ?? null;
        $x['lancado'] = !$x['lancamento'] || strtotime($x['lancamento']) <= $agora;
        $x['nome_original'] = an_original($nome) !== $nome ? an_original($nome) : null;
        $x['pronto'] = $x['cartas'] >= $tamDeck && $x['capitas'] === 1; // deck temático e História completos
        $x['falta'] = array_values(array_filter([$x['cartas'] < $tamDeck ? 'faltam ' . ($tamDeck - $x['cartas']) . " carta(s) para $tamDeck" : '',
            $x['capitas'] === 0 ? 'sem Capitã' : '']));
    }
    unset($x);
    uasort($r, fn($p, $q) => [mb_strtolower($p['serie']), $p['lancamento'] ?? '', mb_strtolower($p['nome'])] <=> [mb_strtolower($q['serie']), $q['lancamento'] ?? '', mb_strtolower($q['nome'])]);
    return array_values($r);
}

/** Cria ou edita os dados de uma parte/anime no painel (sem mexer no nome: para isso, an_renomear). */
function an_salvar(array $d): void
{
    db()->prepare('INSERT INTO animes (nome, serie, parte, emblema, cor1, cor2, sexto, lancamento) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE serie = VALUES(serie), parte = VALUES(parte), emblema = VALUES(emblema), cor1 = VALUES(cor1), cor2 = VALUES(cor2),
        sexto = VALUES(sexto), lancamento = VALUES(lancamento)')
        ->execute([$d['nome'], $d['serie'], $d['parte'], $d['emblema'], $d['cor1'], $d['cor2'], $d['sexto'], $d['lancamento']]);
    an_dados(true);
    // as cartas criadas no painel seguem o visual da parte
    $vis = null;
    $st = db()->prepare('SELECT id, visual FROM cartas WHERE titulo = ? AND criada_admin = 1');
    $st->execute([$d['nome']]);
    $up = db()->prepare('UPDATE cartas SET visual = ? WHERE id = ?');
    foreach ($st->fetchAll() as $c) {
        $v = json_decode((string)$c['visual'], true) ?: [];
        foreach (['cor1', 'cor2', 'emblema', 'sexto'] as $k) {
            if ($d[$k] !== '') {
                $v[$k] = $d[$k];
            }
        }
        if ($d['sexto'] !== '') {
            $v['sexto_curto'] = mb_strtoupper(mb_substr($d['sexto'], 0, 3));
        }
        $up->execute([json_encode($v, JSON_UNESCAPED_UNICODE), $c['id']]);
    }
}

/** Troca o nome de um anime em todo lugar (cartas, progresso da História, álbuns, destaques, eventos, itens). */
function an_renomear(string $antigo, string $novo): void
{
    $novo = trim($novo);
    if ($novo === '' || mb_strlen($novo) > 80) {
        falhar('Nome novo inválido.');
    }
    if ($novo === $antigo) {
        return;
    }
    transacao(function ($pdo) use ($antigo, $novo) {
        $existe = fn($n) => $pdo->query('SELECT 1 FROM cartas WHERE titulo = ' . $pdo->quote($n) . ' UNION SELECT 1 FROM animes WHERE nome = ' . $pdo->quote($n))->fetchColumn();
        if (!$existe($antigo)) {
            falhar('Anime não encontrado.');
        }
        if ($existe($novo)) {
            falhar("Já existe um anime chamado $novo.");
        }
        foreach (['UPDATE cartas SET titulo = ? WHERE titulo = ?', 'UPDATE animes SET nome = ? WHERE nome = ?',
            'UPDATE historia_progresso SET anime = ? WHERE anime = ?', 'UPDATE albuns_resgatados SET anime = ? WHERE anime = ?',
            'UPDATE destaques SET anime = ? WHERE anime = ?', 'UPDATE itens_visuais SET anime = ? WHERE anime = ?'] as $sql) {
            $pdo->prepare($sql)->execute([$novo, $antigo]);
        }
        $st = $pdo->query('SELECT id, animes FROM eventos_tema');
        $up = $pdo->prepare('UPDATE eventos_tema SET animes = ? WHERE id = ?');
        foreach ($st->fetchAll() as $e) {
            $l = json_decode((string)$e['animes'], true) ?: [];
            if (in_array($antigo, $l, true)) {
                $up->execute([json_encode(array_map(fn($a) => $a === $antigo ? $novo : $a, $l), JSON_UNESCAPED_UNICODE), $e['id']]);
            }
        }
        // guarda para o instalar.php (renomes em sequência apontam direto para o nome final)
        $pdo->prepare('UPDATE anime_renomes SET novo = ? WHERE novo = ?')->execute([$novo, $antigo]);
        $pdo->prepare('INSERT INTO anime_renomes (antigo, novo) VALUES (?, ?) ON DUPLICATE KEY UPDATE novo = VALUES(novo)')->execute([$antigo, $novo]);
        $pdo->exec('DELETE FROM anime_renomes WHERE antigo = novo');
    });
    an_dados(true);
}

/** Apaga uma parte criada no painel que ainda não tem cartas. */
function an_apagar(string $nome): void
{
    $st = db()->prepare('SELECT COUNT(*) FROM cartas WHERE titulo = ?');
    $st->execute([$nome]);
    if ((int)$st->fetchColumn() > 0) {
        falhar('Este anime tem cartas. Desative as cartas antes (ou mantenha a parte).');
    }
    db()->prepare('DELETE FROM animes WHERE nome = ?')->execute([$nome]);
    an_dados(true);
}

/** Partes lançadas nos últimos dias e as que vão sair logo (para a faixa "Hoje"). */
function an_novidades(int $dias = 7): array
{
    $st = db()->prepare('SELECT nome, serie, parte, emblema, lancamento FROM animes WHERE lancamento IS NOT NULL
        AND lancamento > NOW() - INTERVAL ? DAY AND lancamento <= NOW() + INTERVAL 3 DAY ORDER BY lancamento');
    $st->execute([$dias]);
    return array_map(fn($a) => ['nome' => $a['nome'], 'emblema' => $a['emblema'] ?: '✨', 'lancamento' => $a['lancamento'],
        'lancado' => strtotime($a['lancamento']) <= time(), 'segundos' => abs(strtotime($a['lancamento']) - time())], $st->fetchAll());
}
