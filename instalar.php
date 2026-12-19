<?php
// Cria o banco, as tabelas e carrega as cartas de data/cartas.json.
// Rode de novo sempre que mudar o arquivo de cartas (não apaga contas nem coleções).
// Uso: abra http://localhost/cartas/instalar.php ou rode "php instalar.php".
declare(strict_types=1);

$cli = PHP_SAPI === 'cli';
if (!$cli && (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true) || isset($_SERVER['HTTP_X_FORWARDED_FOR']) || isset($_SERVER['HTTP_CF_CONNECTING_IP']))) {
    http_response_code(403);
    exit('Só pode rodar no próprio computador.');
}
if (!$cli) {
    header('Content-Type: text/plain; charset=utf-8');
}
$c = require __DIR__ . '/config.php';

try {
    $pdo = new PDO("mysql:host={$c['db_host']};port={$c['db_port']};charset=utf8mb4", $c['db_usuario'], $c['db_senha'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$c['db_nome']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `{$c['db_nome']}`");
    foreach (array_filter(array_map('trim', explode(';', file_get_contents(__DIR__ . '/sql/schema.sql')))) as $sql) {
        if (preg_replace('/^(--[^\n]*\n|\s)+/', '', $sql) !== '') {
            $pdo->exec($sql);
        }
    }
    // Instalações antigas: acrescenta colunas novas que faltarem.
    $cols = $pdo->query('SHOW COLUMNS FROM cartas')->fetchAll(PDO::FETCH_COLUMN);
    foreach (['elemento' => 'VARCHAR(10) NULL', 'habilidade' => 'TEXT NULL', 'busca' => 'VARCHAR(100) NULL', 'wiki' => 'VARCHAR(60) NULL',
        'versao' => 'VARCHAR(60) NULL', 'personagem' => 'VARCHAR(40) NULL'] as $col => $tipo) {
        if (!in_array($col, $cols, true)) {
            $pdo->exec("ALTER TABLE cartas ADD COLUMN $col $tipo AFTER descricao");
        }
    }
    $pdo->exec('ALTER TABLE cartas MODIFY codigo VARCHAR(5) NOT NULL, MODIFY busca VARCHAR(100) NULL');
    $pdo->exec("ALTER TABLE cartas MODIFY raridade ENUM('comum','incomum','rara','epica','lendaria','mitica','divina') NOT NULL");
    $tipoHab = $pdo->query("SHOW COLUMNS FROM cartas LIKE 'habilidade'")->fetch(PDO::FETCH_ASSOC)['Type'] ?? '';
    if (stripos($tipoHab, 'text') === false) {
        $pdo->exec('ALTER TABLE cartas MODIFY habilidade TEXT NULL');
    }
    $colsU = $pdo->query('SHOW COLUMNS FROM usuarios')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('admin', $colsU, true)) {
        $pdo->exec('ALTER TABLE usuarios ADD COLUMN admin TINYINT(1) NOT NULL DEFAULT 0');
    }
    if (!in_array('arena', $colsU, true)) {
        $pdo->exec("ALTER TABLE usuarios ADD COLUMN arena VARCHAR(30) NOT NULL DEFAULT 'aleatoria'");
    }
    if (!in_array('verso', $colsU, true)) {
        $pdo->exec("ALTER TABLE usuarios ADD COLUMN verso VARCHAR(30) NOT NULL DEFAULT 'kame'");
    }
    if (!in_array('avatar', $colsU, true)) { // bolinha do perfil
        $pdo->exec("ALTER TABLE usuarios ADD COLUMN avatar VARCHAR(50) NOT NULL DEFAULT 'inicial' AFTER verso");
    }
    if (!in_array('final_item', $pdo->query('SHOW COLUMNS FROM eventos_tema')->fetchAll(PDO::FETCH_COLUMN), true)) { // item visual do prêmio final
        $pdo->exec('ALTER TABLE eventos_tema ADD COLUMN final_item VARCHAR(45) NULL');
    }
    if (!in_array('capita_ganha', $colsU, true)) {
        $pdo->exec('ALTER TABLE usuarios ADD COLUMN capita_ganha TINYINT(1) NOT NULL DEFAULT 0');
    }
    if (!in_array('jogos_temporada', $colsU, true)) {
        $pdo->exec('ALTER TABLE usuarios ADD COLUMN jogos_temporada INT NOT NULL DEFAULT 0');
    }
    if (!in_array('vitrine_arena', $colsU, true)) { // "Minha vitrine" do perfil: arena de fundo e até 3 cartas
        $pdo->exec('ALTER TABLE usuarios ADD COLUMN vitrine_arena VARCHAR(30) NULL, ADD COLUMN vitrine_cartas VARCHAR(255) NULL');
    }
    if (!in_array('tutorial_feito', $colsU, true)) {
        $pdo->exec('ALTER TABLE usuarios ADD COLUMN tutorial_feito TINYINT(1) NOT NULL DEFAULT 0');
    }
    if (!in_array('capita_opcoes', $colsU, true)) {
        $pdo->exec('ALTER TABLE usuarios ADD COLUMN capita_opcoes VARCHAR(255) NULL');
    }
    if (!in_array('estrelas', $pdo->query('SHOW COLUMNS FROM historia_progresso')->fetchAll(PDO::FETCH_COLUMN), true)) { // estrelas por fase
        $pdo->exec('ALTER TABLE historia_progresso ADD COLUMN estrelas TINYINT NOT NULL DEFAULT 1 AFTER fase');
    }
    if (!in_array('visto_em', $colsU, true)) { // amigos: quem está online
        $pdo->exec('ALTER TABLE usuarios ADD COLUMN visto_em DATETIME NULL');
    }
    if (!in_array('xp', $colsU, true)) { // nível do jogador
        $pdo->exec('ALTER TABLE usuarios ADD COLUMN xp INT NOT NULL DEFAULT 0');
    }
    if (!in_array('tipo', $pdo->query('SHOW COLUMNS FROM fila')->fetchAll(PDO::FETCH_COLUMN), true)) { // ranqueado ou casual
        $pdo->exec("ALTER TABLE fila ADD COLUMN tipo VARCHAR(10) NOT NULL DEFAULT 'ranqueado'");
    }
    if (!in_array('deck_ativo', $colsU, true)) { // vários decks: qual está em uso e quantos espaços comprados
        $pdo->exec('ALTER TABLE usuarios ADD COLUMN deck_ativo TINYINT NOT NULL DEFAULT 1');
        $pdo->exec('ALTER TABLE usuarios ADD COLUMN deck_extras TINYINT NOT NULL DEFAULT 0');
    }
    if (!in_array('verso', $pdo->query('SHOW COLUMNS FROM decks_salvos')->fetchAll(PDO::FETCH_COLUMN), true)) { // verso e arena por deck
        $pdo->exec('ALTER TABLE decks_salvos ADD COLUMN verso VARCHAR(30) NULL AFTER cartas, ADD COLUMN arena VARCHAR(30) NULL AFTER verso');
    }
    if (!in_array('estrelas', $pdo->query('SHOW COLUMNS FROM colecao')->fetchAll(PDO::FETCH_COLUMN), true)) {
        $pdo->exec('ALTER TABLE colecao ADD COLUMN estrelas TINYINT NOT NULL DEFAULT 1 AFTER quantidade');
    }
    if (!in_array('criada_admin', $pdo->query('SHOW COLUMNS FROM cartas')->fetchAll(PDO::FETCH_COLUMN), true)) {
        $pdo->exec('ALTER TABLE cartas ADD COLUMN criada_admin TINYINT(1) NOT NULL DEFAULT 0');
    }
    if (!in_array('arco', $pdo->query('SHOW COLUMNS FROM cartas')->fetchAll(PDO::FETCH_COLUMN), true)) { // arco da carta (etiqueta)
        $pdo->exec('ALTER TABLE cartas ADD COLUMN arco VARCHAR(80) NULL');
    }
    if (!in_array('tags', $pdo->query('SHOW COLUMNS FROM cartas')->fetchAll(PDO::FETCH_COLUMN), true)) { // grupos (organizações) da carta
        $pdo->exec('ALTER TABLE cartas ADD COLUMN tags VARCHAR(500) NULL');
    }
    // Equilíbrio (12/12): o que decidiu cada rodada (bônus, Mestre) e quem começou a partida
    if (!in_array('bonus', $pdo->query('SHOW COLUMNS FROM stat_rodadas')->fetchAll(PDO::FETCH_COLUMN), true)) {
        $pdo->exec('ALTER TABLE stat_rodadas ADD COLUMN motivo VARCHAR(10) NULL, ADD COLUMN bonus VARCHAR(160) NULL');
    }
    if (!in_array('comecou', $pdo->query('SHOW COLUMNS FROM stat_partidas')->fetchAll(PDO::FETCH_COLUMN), true)) {
        $pdo->exec('ALTER TABLE stat_partidas ADD COLUMN comecou TINYINT NULL');
    }
    if (!in_array('evento_id', $pdo->query('SHOW COLUMNS FROM missoes')->fetchAll(PDO::FETCH_COLUMN), true)) { // missões de evento temático
        $pdo->exec('ALTER TABLE missoes ADD COLUMN evento_id INT NULL, ADD KEY (evento_id)');
    }
    if (!in_array('premio_fichas', $pdo->query('SHOW COLUMNS FROM missoes')->fetchAll(PDO::FETCH_COLUMN), true)) { // crossover: fichas do evento
        $pdo->exec('ALTER TABLE missoes ADD COLUMN premio_fichas INT NOT NULL DEFAULT 0');
    }
    $colsUb = $pdo->query('SHOW COLUMNS FROM usuarios')->fetchAll(PDO::FETCH_COLUMN); // bloqueio de conta pelo painel
    if (!in_array('bloqueado_ate', $colsUb, true)) {
        $pdo->exec('ALTER TABLE usuarios ADD COLUMN bloqueado_ate DATETIME NULL, ADD COLUMN bloqueio_motivo VARCHAR(255) NULL');
    }
    $colsTp = $pdo->query('SHOW COLUMNS FROM temporadas')->fetchAll(PDO::FETCH_COLUMN); // temporada e Passe pelo painel
    foreach (['planejada' => 'TINYINT(1) NOT NULL DEFAULT 0', 'dias' => 'INT NULL', 'tema' => 'TEXT NULL', 'premios' => 'TEXT NULL', 'trilhas' => 'TEXT NULL'] as $col => $tipo) {
        if (!in_array($col, $colsTp, true)) {
            $pdo->exec("ALTER TABLE temporadas ADD COLUMN $col $tipo");
        }
    }
    $colsSj = $pdo->query('SHOW COLUMNS FROM semanal_jogos')->fetchAll(PDO::FETCH_COLUMN); // campeonato semanal: horário marcado
    if (!in_array('horario', $colsSj, true)) {
        $pdo->exec('ALTER TABLE semanal_jogos ADD COLUMN horario INT NOT NULL DEFAULT 0, ADD COLUMN inicio INT NULL');
    }
    $colsEt = $pdo->query('SHOW COLUMNS FROM eventos_tema')->fetchAll(PDO::FETCH_COLUMN);
    foreach (['crossover' => 'TINYINT(1) NOT NULL DEFAULT 0', 'ficha_nome' => "VARCHAR(30) NOT NULL DEFAULT ''", 'ficha_emblema' => "VARCHAR(8) NOT NULL DEFAULT ''"] as $col => $tipo) {
        if (!in_array($col, $colsEt, true)) {
            $pdo->exec("ALTER TABLE eventos_tema ADD COLUMN $col $tipo");
        }
    }
    // pacote único antigo do evento vira o 1º da lista de pacotes do evento (aba Evento da Loja)
    $pdo->exec("INSERT INTO evento_pacotes (evento_id, nome, preco, qtd, garantia, chance)
        SELECT id, IF(pacote_nome = '', CONCAT('Pacote ', nome), pacote_nome), pacote_preco, pacote_qtd, pacote_garantia, pacote_chance
        FROM eventos_tema WHERE pacote = 1 AND id NOT IN (SELECT evento_id FROM evento_pacotes)");
    $pdo->exec('UPDATE eventos_tema SET pacote = 0 WHERE pacote = 1');
    if (!in_array('exclusiva', $pdo->query('SHOW COLUMNS FROM cartas')->fetchAll(PDO::FETCH_COLUMN), true)) { // carta só de evento
        $pdo->exec('ALTER TABLE cartas ADD COLUMN exclusiva TINYINT(1) NOT NULL DEFAULT 0');
    }
    if (!in_array('atualizacao_id', $pdo->query('SHOW COLUMNS FROM carta_ajustes')->fetchAll(PDO::FETCH_COLUMN), true)) {
        $pdo->exec('ALTER TABLE carta_ajustes ADD COLUMN atualizacao_id INT NULL');
    }
    // Regra do Tiago (18/12): nenhum bônus em % passa de 3% (o mais forte de todos é 3%, vale quebrado como 2,4%).
    // Roda uma vez por versão, pelo tipo das colunas antes/depois dos ajustes:
    //   INT          = valores originais: 1º passo (teto 5%) e depois o 2º (teto 3%);
    //   DECIMAL(6,1) = já estava no teto de 5%: só o 2º passo;
    //   DECIMAL(6,2) = já está no teto de 3%: nada a fazer.
    // 1º passo: golpe /2; regras da História e dos chefes: bonus /4, forte x5/12, elemento /5, casa x5/6, de 0,5 em 0,5, até 5.
    // 2º passo: tudo x0,6 com uma casa decimal, até 3 (a mesma conta feita no data/cartas.json e no data/historia.json).
    // Vale para golpes das cartas criadas no painel, ajustes e atualizações de golpe, regras da História editadas no
    // painel e regras dos chefes de evento. Nada é apagado.
    $tipoAntes = strtolower((string)($pdo->query("SHOW COLUMNS FROM carta_ajustes LIKE 'antes'")->fetch(PDO::FETCH_ASSOC)['Type'] ?? ''));
    $passo1 = str_contains($tipoAntes, 'int');
    if ($passo1 || $tipoAntes === 'decimal(6,1)') {
        $meio = fn(float $v): float => max(0.5, min(5.0, floor($v * 2 + 0.5) / 2));
        $tres = fn(float $v): float => max(0.1, min(3.0, round($v * 0.6, 1)));
        $escala = ['bonus' => 5 / 20, 'forte' => 5 / 12, 'elemento' => 5 / 25, 'casa' => 5 / 6];
        $pct = fn(string $tipo, float $v): float => $tres($passo1 ? $meio($v * $escala[$tipo]) : $v);
        $golpe = fn(float $v): float => $tres($passo1 ? $meio($v / 2) : $v);
        $encolher = function ($o) use (&$encolher, $pct, $escala) {
            if (!is_array($o)) {
                return $o;
            }
            if (isset($o['tipo'], $o['valor']) && isset($escala[$o['tipo']]) && (float)$o['valor'] > 0) {
                $o['valor'] = $pct($o['tipo'], (float)$o['valor']);
            }
            foreach ($o as $k => $v) {
                if (is_array($v)) {
                    $o[$k] = $encolher($v);
                }
            }
            return $o;
        };
        foreach (['carta_ajustes', 'atualizacao_itens'] as $tb) {
            $pdo->exec("ALTER TABLE $tb MODIFY antes DECIMAL(6,2) NOT NULL, MODIFY depois DECIMAL(6,2) NOT NULL");
            $up = $pdo->prepare("UPDATE $tb SET antes = ?, depois = ? WHERE id = ?");
            foreach ($pdo->query("SELECT id, antes, depois FROM $tb WHERE campo = 'golpe_valor'")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $up->execute([$golpe((float)$r['antes']), $golpe((float)$r['depois']), $r['id']]);
            }
        }
        foreach ($pdo->query('SELECT id, habilidade FROM cartas WHERE criada_admin = 1 AND habilidade IS NOT NULL')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $h = json_decode((string)$r['habilidade'], true);
            if (is_array($h) && ($h['efeito'] ?? '') === 'bonus' && (float)($h['valor'] ?? 0) > 0) {
                $h['valor'] = $golpe((float)$h['valor']);
                $pdo->prepare('UPDATE cartas SET habilidade = ? WHERE id = ?')->execute([json_encode($h, JSON_UNESCAPED_UNICODE), $r['id']]);
            }
        }
        foreach ($pdo->query('SELECT anime, dados FROM historia_ajustes')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $dd = json_decode((string)$r['dados'], true);
            if (is_array($dd)) {
                $pdo->prepare('UPDATE historia_ajustes SET dados = ? WHERE anime = ?')->execute([json_encode($encolher($dd), JSON_UNESCAPED_UNICODE), $r['anime']]);
            }
        }
        foreach ($pdo->query('SELECT id, regras FROM evento_chefes WHERE regras IS NOT NULL')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rg = json_decode((string)$r['regras'], true);
            if (is_array($rg)) {
                $pdo->prepare('UPDATE evento_chefes SET regras = ? WHERE id = ?')->execute([json_encode($encolher($rg), JSON_UNESCAPED_UNICODE), $r['id']]);
            }
        }
        echo "Bônus em % limitados a 3% (golpes do painel, ajustes de golpe, regras da História e dos chefes).\n";
    }
    if (!in_array('perfeitas', $pdo->query('SHOW COLUMNS FROM perfil_stats')->fetchAll(PDO::FETCH_COLUMN), true)) { // conquista Vitória perfeita
        $pdo->exec('ALTER TABLE perfil_stats ADD COLUMN perfeitas INT NOT NULL DEFAULT 0');
    }
    if (!in_array('sequencia', $pdo->query('SHOW COLUMNS FROM login_diario')->fetchAll(PDO::FETCH_COLUMN), true)) { // login: dias seguidos e recuperação
        $pdo->exec('ALTER TABLE login_diario ADD COLUMN sequencia INT NOT NULL DEFAULT 0, ADD COLUMN recuperado DATE NULL');
        $pdo->exec('UPDATE login_diario SET sequencia = dia');
    }
    // Arenas e versos do config.php entram no banco uma vez (edições feitas no painel são mantidas).
    $stV = $pdo->prepare('INSERT IGNORE INTO itens_visuais (tipo, id, nome, anime, icone, preco, ordem) VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach (['arena' => 'arenas', 'verso' => 'versos'] as $tipoV => $chaveV) {
        foreach ($c[$chaveV] ?? [] as $i => $it) {
            $stV->execute([$tipoV, $it['id'], $it['nome'], $it['anime'] ?? null, $it['icone'] ?? '', (int)($it['preco'] ?? 0), $i]);
        }
    }
    // Arenas/versos exclusivos do ranqueado (preço -1 = não vende na Loja; só como prêmio).
    $stX = $pdo->prepare('INSERT IGNORE INTO itens_visuais (tipo, id, nome, icone, preco, cor1, cor2, ordem) VALUES (?, ?, ?, ?, -1, ?, ?, 900)');
    foreach ($c['ranqueado']['exclusivos'] ?? [] as $it) {
        $stX->execute([$it['tipo'], $it['id'], $it['nome'], $it['icone'], $it['cor1'], $it['cor2']]);
    }
    // (09/12) a divisão Mestre virou Grão-Mestre: o verso dela acompanha o nome (só se ninguém trocou no painel)
    $pdo->exec("UPDATE itens_visuais SET nome = 'Coroa do Grão-Mestre' WHERE tipo = 'verso' AND id = 'coroa-mestre' AND nome = 'Coroa do Mestre'");
    // Itens exclusivos do Passe da temporada (um tema por temporada, em rodízio).
    foreach ($c['passe']['temas'] ?? [] as $temaP) {
        foreach ($temaP['itens'] ?? [] as [$tipoP, $idP, $nomeP, $icP, $c1P, $c2P]) {
            $stX->execute([$tipoP, $idP, $nomeP, $icP, $c1P, $c2P]);
        }
    }
    if ($itT = $c['semanal']['item_campeao'] ?? null) { // verso exclusivo do campeão do campeonato semanal
        $stX->execute([$itT[0], $itT[1], $itT[2], $itT[3], $itT[4], $itT[5]]);
    }
    if ($itT = $c['login_diario_extra']['avatar'] ?? null) { // avatar exclusivo de quem entra muitos dias
        $stX->execute([$itT[0], $itT[1], $itT[2], $itT[3], $itT[4], $itT[5]]);
    }
    if ($itT = $c['iniciante']['avatar'] ?? null) { // avatar exclusivo da formatura do Passe de Iniciante
        $stX->execute([$itT[0], $itT[1], $itT[2], $itT[3], $itT[4], $itT[5]]);
    }
    if ($itT = $c['semanal']['avatar_campeao'] ?? null) { // avatar exclusivo do campeão do campeonato semanal
        $stX->execute([$itT[0], $itT[1], $itT[2], $itT[3], $itT[4], $itT[5]]);
    }
    // Avatares (bolinha do perfil) do config.php: entram uma vez; depois valem as edições do painel.
    $stA = $pdo->prepare("INSERT IGNORE INTO itens_visuais (tipo, id, nome, anime, icone, preco, cor1, cor2, ordem) VALUES ('avatar', ?, ?, ?, ?, ?, ?, ?, ?)");
    foreach ($c['avatares'] ?? [] as $i => $it) {
        $stA->execute([$it['id'], $it['nome'], $it['anime'] ?? null, $it['icone'] ?? '', (int)($it['preco'] ?? 0), $it['cor1'] ?? '#7c3aed', $it['cor2'] ?? '#0f172a', $i]);
    }
    echo "Tabelas prontas.\n";
    // Torna uma conta administradora: instalar.php?admin=NOME (ou: php instalar.php admin=NOME)
    $novoAdmin = $cli ? (preg_match('/^admin=(.+)$/', $argv[1] ?? '', $m) ? $m[1] : '') : (string)($_GET['admin'] ?? '');
    if ($novoAdmin !== '') {
        $st = $pdo->prepare('UPDATE usuarios SET admin = 1 WHERE nome = ? OR email = ?');
        $st->execute([$novoAdmin, $novoAdmin]);
        echo $st->rowCount() ? "Conta \"$novoAdmin\" agora é administradora.\n" : "Conta \"$novoAdmin\" não encontrada (ou já era admin).\n";
    }

    $dados = json_decode(file_get_contents(__DIR__ . '/data/cartas.json'), true, 512, JSON_THROW_ON_ERROR);
    $pdo->beginTransaction();
    $pdo->exec('DELETE FROM atributos');
    $st = $pdo->prepare('INSERT INTO atributos (id, nome, unidade, maior_vence, ordem) VALUES (?, ?, ?, ?, ?)');
    foreach ($dados['atributos'] as $i => $a) {
        $st->execute([$a['id'], $a['nome'], $a['unidade'] ?? '', $a['maior_vence'] ? 1 : 0, $i]);
    }
    $pdo->exec('UPDATE cartas SET ativa = 0 WHERE criada_admin = 0'); // cartas criadas no painel ficam como estão
    $st = $pdo->prepare('INSERT INTO cartas (id, codigo, grupo, nome, titulo, raridade, mestra, descricao, elemento, habilidade, busca, wiki, versao, personagem, visual, valores, ativa)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
        ON DUPLICATE KEY UPDATE codigo = VALUES(codigo), grupo = VALUES(grupo), nome = VALUES(nome), titulo = VALUES(titulo),
        raridade = VALUES(raridade), mestra = VALUES(mestra), descricao = VALUES(descricao), elemento = VALUES(elemento),
        habilidade = VALUES(habilidade), busca = VALUES(busca), wiki = VALUES(wiki), versao = VALUES(versao), personagem = VALUES(personagem), visual = VALUES(visual),
        valores = VALUES(valores), ativa = 1');
    foreach ($dados['cartas'] as $k) {
        foreach ($dados['atributos'] as $a) {
            if (!isset($k['valores'][$a['id']])) {
                throw new RuntimeException("Carta {$k['id']} sem o atributo {$a['id']}.");
            }
        }
        $st->execute([$k['id'], $k['codigo'], $k['grupo'], $k['nome'], $k['titulo'] ?? '', $k['raridade'], !empty($k['mestra']) ? 1 : 0,
            $k['descricao'] ?? '', $k['elemento'] ?? null, isset($k['habilidade']) ? json_encode($k['habilidade'], JSON_UNESCAPED_UNICODE) : null, $k['busca'] ?? null, $k['wiki'] ?? null, $k['versao'] ?? null, $k['personagem'] ?? null, json_encode($k['visual'] ?? null, JSON_UNESCAPED_UNICODE), json_encode($k['valores'])]);
    }
    // Cartas criadas no painel antes de um atributo novo: recebem a média dos outros atributos.
    foreach ($pdo->query('SELECT id, valores FROM cartas WHERE criada_admin = 1')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $v = json_decode($r['valores'], true) ?: [];
        $media = $v ? (int)round(array_sum($v) / count($v)) : 50;
        $faltou = false;
        foreach ($dados['atributos'] as $a) {
            if (!isset($v[$a['id']])) {
                $v[$a['id']] = $media;
                $faltou = true;
            }
        }
        if ($faltou) {
            $pdo->prepare('UPDATE cartas SET valores = ? WHERE id = ?')->execute([json_encode($v), $r['id']]);
        }
    }
    // Animes renomeados no painel (partes: "Naruto" virou "Naruto Shippuden"...) valem por cima do cartas.json.
    $nRen = 0;
    foreach ($pdo->query('SELECT antigo, novo FROM anime_renomes ORDER BY criado, antigo')->fetchAll(PDO::FETCH_ASSOC) as $rn) {
        $stRn = $pdo->prepare('UPDATE cartas SET titulo = ? WHERE titulo = ? AND criada_admin = 0');
        $stRn->execute([$rn['novo'], $rn['antigo']]);
        $nRen += $stRn->rowCount();
    }
    // 12/12: os 20 desenhos viraram classes dentro do estúdio (Nickelodeon, Cartoon Network...). Álbum já resgatado
    // de um desenho passa a ser o álbum da classe; anime da semana que era um desenho passa a ser o estúdio.
    $estudioDe = ['Avatar: A Lenda de Aang' => 'Nickelodeon', 'Bob Esponja' => 'Nickelodeon', 'Os Padrinhos Mágicos' => 'Nickelodeon',
        'Danny Phantom' => 'Nickelodeon', 'Ben 10' => 'Cartoon Network', 'Steven Universo' => 'Cartoon Network',
        'Hora de Aventura' => 'Cartoon Network', 'Apenas um Show' => 'Cartoon Network', 'As Meninas Superpoderosas' => 'Cartoon Network',
        'O Laboratório de Dexter' => 'Cartoon Network', 'Gravity Falls' => 'Disney', 'Kim Possible' => 'Disney', 'Phineas e Ferb' => 'Disney',
        'Os Simpsons' => 'Disney', 'Looney Tunes' => 'Warner Bros.', 'Scooby-Doo' => 'Warner Bros.', 'Jovens Titãs' => 'Warner Bros.',
        'He-Man' => 'Clássicos dos Anos 80', 'ThunderCats' => 'Clássicos dos Anos 80', 'Tartarugas Ninja' => 'Clássicos dos Anos 80'];
    $stAl = $pdo->prepare('UPDATE IGNORE albuns_resgatados SET anime = ? WHERE anime = ?');
    $stDq = $pdo->prepare('UPDATE destaques SET anime = ? WHERE anime = ?');
    foreach ($estudioDe as $desenho => $estudio) {
        $stAl->execute(["grupo:$desenho", $desenho]);
        $stDq->execute([$estudio, $desenho]);
    }
    // cartas movidas de parte no painel, uma a uma
    if (!in_array('mestra', $pdo->query('SHOW COLUMNS FROM carta_partes')->fetchAll(PDO::FETCH_COLUMN), true)) {
        $pdo->exec('ALTER TABLE carta_partes ADD COLUMN mestra TINYINT(1) NULL');
    }
    $stMv = $pdo->prepare('UPDATE cartas SET titulo = ?, mestra = COALESCE(?, mestra) WHERE id = ? AND criada_admin = 0');
    foreach ($pdo->query('SELECT carta_id, titulo, mestra FROM carta_partes')->fetchAll(PDO::FETCH_ASSOC) as $mv) {
        $stMv->execute([$mv['titulo'], $mv['mestra'], $mv['carta_id']]);
        $nRen += $stMv->rowCount();
    }
    if ($nRen) {
        echo "Nomes de anime trocados no painel reaplicados em $nRen carta(s).\n";
    }
    // Grupos (organizações) para a sinergia e os álbuns: data/grupos.json por personagem, depois as trocas feitas no painel.
    // No grupos.json, o id do personagem vale para todas as versões; o id de uma versão vale só para ela; e "!id-da-versão"
    // tira só aquela versão do grupo (ex.: Eren Titã Fundador fica nos Titãs, mas sai da Tropa de Exploração).
    $porPers = [];
    $foraGr = [];
    foreach (json_decode((string)@file_get_contents(__DIR__ . '/data/grupos.json'), true) ?: [] as $gNome => $gPers) {
        foreach ($gPers as $gp) {
            if (str_starts_with($gp, '!')) {
                $foraGr[substr($gp, 1)][] = $gNome;
            } else {
                $porPers[$gp][] = $gNome;
            }
        }
    }
    $stTg = $pdo->prepare('UPDATE cartas SET tags = ? WHERE id = ?');
    foreach ($pdo->query('SELECT id, COALESCE(personagem, id) p FROM cartas WHERE criada_admin = 0')->fetchAll(PDO::FETCH_ASSOC) as $cTg) {
        $gCarta = array_merge($porPers[$cTg['p']] ?? [], $cTg['id'] !== $cTg['p'] ? ($porPers[$cTg['id']] ?? []) : []);
        $gCarta = array_values(array_unique(array_diff($gCarta, $foraGr[$cTg['id']] ?? [])));
        $stTg->execute([json_encode($gCarta, JSON_UNESCAPED_UNICODE), $cTg['id']]);
    }
    $nTg = 0;
    foreach ($pdo->query('SELECT carta_id, tags FROM carta_tags')->fetchAll(PDO::FETCH_ASSOC) as $tg) {
        $stTg->execute([$tg['tags'], $tg['carta_id']]);
        $nTg++;
    }
    echo 'Grupos das cartas: ' . count(array_unique(array_merge(...array_values($porPers ?: [[]])))) . " no grupos.json" . ($nTg ? ", $nTg carta(s) trocadas no painel" : '') . ".\n";
    // Ajustes de balanceamento feitos no painel valem por cima do cartas.json.
    // (mesma regra de aj_reaplicar em lib/ajustes.php: o último ajuste não desfeito de cada carta e campo)
    $nAj = 0;
    $aj = $pdo->query('SELECT a.carta_id, a.campo, a.depois FROM carta_ajustes a
        JOIN (SELECT carta_id, campo, MAX(id) id FROM carta_ajustes WHERE desfeito = 0 GROUP BY carta_id, campo) u ON u.id = a.id')->fetchAll(PDO::FETCH_ASSOC);
    $stAj = $pdo->prepare('SELECT valores, habilidade FROM cartas WHERE id = ?');
    foreach ($aj as $a) {
        $stAj->execute([$a['carta_id']]);
        $cAj = $stAj->fetch(PDO::FETCH_ASSOC);
        if (!$cAj) {
            continue;
        }
        if ($a['campo'] === 'golpe_valor' || $a['campo'] === 'golpe_custo') {
            $h = json_decode((string)$cAj['habilidade'], true);
            if (!$h) {
                continue;
            }
            $h[$a['campo'] === 'golpe_valor' ? 'valor' : 'custo'] = $a['campo'] === 'golpe_valor' ? round((float)$a['depois'], 1) : (int)$a['depois'];
            $pdo->prepare('UPDATE cartas SET habilidade = ? WHERE id = ?')->execute([json_encode($h, JSON_UNESCAPED_UNICODE), $a['carta_id']]);
        } else {
            $v = json_decode($cAj['valores'], true) ?: [];
            $v[$a['campo']] = (int)$a['depois'];
            $pdo->prepare('UPDATE cartas SET valores = ? WHERE id = ?')->execute([json_encode($v), $a['carta_id']]);
        }
        $nAj++;
    }
    if ($nAj) {
        echo "Ajustes de balanceamento do painel reaplicados: $nAj.\n";
    }
    $pdo->exec('DELETE FROM pacotes');
    $st = $pdo->prepare('INSERT INTO pacotes (id, nome, descricao, preco, qtd_cartas, chances, garantia, ordem) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($dados['pacotes'] as $i => $p) {
        $st->execute([$p['id'], $p['nome'], $p['descricao'], $p['preco'], $p['qtd_cartas'], json_encode($p['chances']), $p['garantia'], $i]);
    }
    $pdo->commit();
    echo 'Tema: ' . $dados['tema'] . ' — ' . count($dados['cartas']) . ' cartas, ' . count($dados['pacotes']) . " pacotes.\n";
    // Um avatar temático para cada anime (emblema + cores; a imagem se manda depois no painel, aba Avatares).
    require_once __DIR__ . '/lib/base.php';
    require_once __DIR__ . '/lib/visual.php';
    $nAv = visual_avatares_animes();
    echo 'Avatares: ' . $pdo->query("SELECT COUNT(*) FROM itens_visuais WHERE tipo = 'avatar'")->fetchColumn() . ($nAv ? " ($nAv novos de animes)" : '') . ".\n";
    // Miniaturas das imagens (celular e cartas pequenas): cria as que faltam por até 20 s; as outras saem na hora em que alguém abrir.
    require_once __DIR__ . '/lib/cartas.php';
    $mini = imagem_mini_todas(20);
    echo $mini['suportado'] ? "Miniaturas das cartas: {$mini['feitas']} criadas" . ($mini['faltam'] ? ", {$mini['faltam']} ficam para depois (rode de novo ou deixe o jogo criar)" : '') . ".\n"
        : "Miniaturas das cartas: o PHP está sem a extensão GD. Entre como admin e abra http://localhost/cartas/miniaturas.html (o navegador faz as miniaturas).\n";
    // Eventos, missões e campeonatos de exemplo: instalar.php?exemplos=1 (ou: php instalar.php exemplos=1). Não repete os que já existem.
    if ($cli ? in_array('exemplos=1', $argv, true) : !empty($_GET['exemplos'])) {
        $criados = 0;
        $dia = fn(int $d) => date('Y-m-d H:i:s', strtotime("$d days"));
        $novo = function (string $tabela, string $campoNome, array $linha) use ($pdo, &$criados) {
            $st = $pdo->prepare("SELECT 1 FROM $tabela WHERE $campoNome = ?");
            $st->execute([$linha[$campoNome]]);
            if ($st->fetchColumn()) {
                return;
            }
            $pdo->prepare("INSERT INTO $tabela (" . implode(', ', array_keys($linha)) . ') VALUES (' . implode(', ', array_fill(0, count($linha), '?')) . ')')
                ->execute(array_values($linha));
            $criados++;
        };
        $novo('eventos', 'nome', ['nome' => 'Semana em Dobro (teste)', 'descricao' => 'Todas as partidas pagam o dobro de moedas.', 'tipo' => 'moedas', 'valor' => 100, 'inicio' => $dia(0), 'fim' => $dia(7)]);
        $novo('eventos', 'nome', ['nome' => 'Liquidação de Pacotes (teste)', 'descricao' => 'Pacotes com 30% de desconto.', 'tipo' => 'desconto', 'valor' => 30, 'inicio' => $dia(0), 'fim' => $dia(3)]);
        $novo('eventos', 'nome', ['nome' => 'Festival de Fim de Ano (teste)', 'descricao' => 'Evento agendado: +50% de moedas.', 'tipo' => 'moedas', 'valor' => 50, 'inicio' => $dia(14), 'fim' => $dia(21)]);
        $missoes = [
            ['Primeiros passos', 'Jogue 3 partidas de qualquer tipo.', 'jogar', 3, 150, null],
            ['Caçador de vitórias', 'Vença 5 partidas.', 'vencer', 5, 300, null],
            ['Treino contra a máquina', 'Vença 3 partidas contra a IA.', 'vencer_ia', 3, 200, 'zenitsu-agatsuma'],
            ['Duelista online', 'Vença 2 partidas online ou em sala.', 'vencer_online', 2, 400, 'itachi-uchiha'],
            ['Colecionador', 'Abra 3 pacotes na loja.', 'abrir_pacote', 3, 250, 'goku-super-saiyajin-2'],
        ];
        foreach ($missoes as [$t, $d, $o, $m, $pm, $pc]) {
            $novo('missoes', 'titulo', ['titulo' => "$t (teste)", 'descricao' => $d, 'objetivo' => $o, 'meta' => $m, 'premio_moedas' => $pm, 'premio_carta' => $pc,
                'inicio' => $dia(0), 'fim' => $o === 'vencer_online' ? $dia(7) : null, 'ativa' => 1]);
        }
        $novo('campeonatos', 'nome', ['nome' => 'Copa de Dezembro (teste)', 'descricao' => 'Pontos corridos entre os inscritos durante duas semanas.', 'inicio' => $dia(0), 'fim' => $dia(14),
            'premios' => json_encode([['moedas' => 1000, 'carta' => 'vegeta-super-saiyajin-blue'], ['moedas' => 500, 'carta' => 'tanjiro-kamado'], ['moedas' => 250, 'carta' => null]])]);
        $novo('campeonatos', 'nome', ['nome' => 'Torneio Relâmpago (teste)', 'descricao' => 'Três dias, prêmio só em moedas.', 'inicio' => $dia(0), 'fim' => $dia(3),
            'premios' => json_encode([['moedas' => 600, 'carta' => null], ['moedas' => 300, 'carta' => null]])]);
        echo "Exemplos de teste: $criados criados (eventos, missões e campeonatos).\n";
    }
    if (!is_dir(__DIR__ . '/img/cartas')) {
        @mkdir(__DIR__ . '/img/cartas', 0775, true);
    }
    echo "Pronto! Abra http://localhost/cartas/\n";
    echo "Imagens por IA (prompts para o Gemini): http://localhost/cartas/prompts.html\n";
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Erro: ' . $e->getMessage() . "\nConfira se o MySQL do XAMPP está ligado e os dados em config.php.\n";
    exit(1);
}
