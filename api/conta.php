<?php
// Cadastro, login, sair e dados do jogador logado.
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';
require __DIR__ . '/../lib/partida.php';

api(function (string $acao, array $in, string $metodo) {
    switch ($acao) {
        case 'cadastro':
            $nome = trim((string)($in['nome'] ?? ''));
            $email = strtolower(trim((string)($in['email'] ?? '')));
            $senha = (string)($in['senha'] ?? '');
            if (!preg_match('/^[\p{L}\p{N}_ .-]{3,20}$/u', $nome)) {
                falhar('O nome precisa ter de 3 a 20 letras, números, espaço, ponto, hífen ou _.');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                falhar('E-mail inválido.');
            }
            if (mb_strlen($senha) < 6) {
                falhar('A senha precisa ter pelo menos 6 caracteres.');
            }
            $st = db()->prepare('SELECT nome, email FROM usuarios WHERE nome = ? OR email = ?');
            $st->execute([$nome, $email]);
            if ($r = $st->fetch()) {
                falhar(strcasecmp($r['email'], $email) === 0 ? 'Este e-mail já tem conta.' : 'Este nome já está em uso.');
            }
            $uid = transacao(function ($pdo) use ($nome, $email, $senha) {
                $pdo->prepare('INSERT INTO usuarios (nome, email, senha_hash, moedas) VALUES (?, ?, ?, ?)')
                    ->execute([$nome, $email, password_hash($senha, PASSWORD_DEFAULT), (int)config('moedas_iniciais')]);
                $uid = (int)$pdo->lastInsertId();
                // Cartas iniciais: comuns e incomuns diferentes, para montar o primeiro deck.
                $iniciais = array_values(array_filter(catalogo(), fn($c) => in_array($c['raridade'], ['comum', 'incomum'], true) && !$c['mestra']));
                shuffle($iniciais);
                foreach (array_slice($iniciais, 0, (int)config('cartas_iniciais')) as $c) {
                    dar_carta($uid, $c['id']);
                }
                $deck = deck_automatico(colecao($uid));
                $pdo->prepare('INSERT INTO decks (usuario_id, cartas) VALUES (?, ?)')->execute([$uid, json_encode($deck)]);
                return $uid;
            });
            session_regenerate_id(true);
            $_SESSION['uid'] = $uid;
            return ['usuario' => usuario($uid)];

        case 'login':
            $login = trim((string)($in['login'] ?? ''));
            $st = db()->prepare('SELECT id, senha_hash FROM usuarios WHERE email = ? OR nome = ?');
            $st->execute([strtolower($login), $login]);
            $r = $st->fetch();
            if (!$r || !password_verify((string)($in['senha'] ?? ''), $r['senha_hash'])) {
                falhar('Login ou senha incorretos.', 401);
            }
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$r['id'];
            return ['usuario' => usuario((int)$r['id'])];

        case 'sair':
            $_SESSION = [];
            session_destroy();
            return [];

        case 'eu':
            $uid = usuario_id();
            return ['usuario' => usuario($uid), 'partida_atual' => partida_em_andamento($uid), 'capita_escolha' => capita_opcoes($uid)];

        case 'escolher_capita': // Capitã de boas-vindas: 1 das 3 sorteadas (contas novas e antigas)
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            $uid = usuario_id();
            escolher_capita($uid, (string)($in['id'] ?? ''));
            return ['colecao' => colecao($uid)];

        case 'ranking':
            usuario_id();
            $r = db()->query('SELECT nome, pontos, vitorias, derrotas FROM usuarios ORDER BY pontos DESC, vitorias DESC LIMIT 50')->fetchAll();
            return ['ranking' => $r];
    }
    falhar('Ação desconhecida.', 404);
});
