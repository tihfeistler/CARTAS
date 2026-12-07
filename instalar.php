<?php
// Cria o banco, as tabelas e carrega as cartas de data/cartas.json.
// Rode de novo sempre que mudar o arquivo de cartas (não apaga contas nem coleções).
// Uso: abra http://localhost/cartas/instalar.php ou rode "php instalar.php".
declare(strict_types=1);

$cli = PHP_SAPI === 'cli';
if (!$cli && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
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
    $tipoHab = $pdo->query("SHOW COLUMNS FROM cartas LIKE 'habilidade'")->fetch(PDO::FETCH_ASSOC)['Type'] ?? '';
    if (stripos($tipoHab, 'text') === false) {
        $pdo->exec('ALTER TABLE cartas MODIFY habilidade TEXT NULL');
    }
    if (!in_array('admin', $pdo->query('SHOW COLUMNS FROM usuarios')->fetchAll(PDO::FETCH_COLUMN), true)) {
        $pdo->exec('ALTER TABLE usuarios ADD COLUMN admin TINYINT(1) NOT NULL DEFAULT 0');
    }
    if (!in_array('criada_admin', $pdo->query('SHOW COLUMNS FROM cartas')->fetchAll(PDO::FETCH_COLUMN), true)) {
        $pdo->exec('ALTER TABLE cartas ADD COLUMN criada_admin TINYINT(1) NOT NULL DEFAULT 0');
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
    $pdo->exec('DELETE FROM pacotes');
    $st = $pdo->prepare('INSERT INTO pacotes (id, nome, descricao, preco, qtd_cartas, chances, garantia, ordem) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($dados['pacotes'] as $i => $p) {
        $st->execute([$p['id'], $p['nome'], $p['descricao'], $p['preco'], $p['qtd_cartas'], json_encode($p['chances']), $p['garantia'], $i]);
    }
    $pdo->commit();
    echo 'Tema: ' . $dados['tema'] . ' — ' . count($dados['cartas']) . ' cartas, ' . count($dados['pacotes']) . " pacotes.\n";
    if (!is_dir(__DIR__ . '/img/cartas')) {
        @mkdir(__DIR__ . '/img/cartas', 0775, true);
    }
    echo "Pronto! Abra http://localhost/cartas/\n";
    echo "Imagens dos personagens: http://localhost/cartas/imagens.html\n";
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Erro: ' . $e->getMessage() . "\nConfira se o MySQL do XAMPP está ligado e os dados em config.php.\n";
    exit(1);
}
