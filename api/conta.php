<?php
// Cadastro, login, sair e dados do jogador logado.
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';
require __DIR__ . '/../lib/partida.php';
require __DIR__ . '/../lib/seguranca.php';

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
            if (mb_strlen($senha) > 200) {
                falhar('Senha comprida demais.');
            }
            seg_antes_cadastro();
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
                $iniciais = array_values(array_filter(catalogo_sorteio(), fn($c) => in_array($c['raridade'], ['comum', 'incomum'], true) && !$c['mestra']));
                shuffle($iniciais);
                foreach (array_slice($iniciais, 0, (int)config('cartas_iniciais')) as $c) {
                    dar_carta($uid, $c['id']);
                }
                $deck = deck_automatico(colecao($uid));
                $pdo->prepare('INSERT INTO decks (usuario_id, cartas) VALUES (?, ?)')->execute([$uid, json_encode($deck)]);
                return $uid;
            });
            seg_cadastrou();
            seg_registrar_ip($uid);
            session_regenerate_id(true);
            $_SESSION['uid'] = $uid;
            return ['usuario' => usuario($uid)];

        case 'login':
            $login = trim((string)($in['login'] ?? ''));
            seg_antes_login($login);
            $st = db()->prepare('SELECT id, senha_hash, bloqueado_ate, bloqueio_motivo FROM usuarios WHERE email = ? OR nome = ?');
            $st->execute([strtolower($login), $login]);
            $r = $st->fetch();
            if (!$r || !password_verify(substr((string)($in['senha'] ?? ''), 0, 400), $r['senha_hash'])) {
                seg_falhou($login);
                falhar('Login ou senha incorretos.', 401);
            }
            seg_acertou($login);
            require_once __DIR__ . '/../lib/jogadores_admin.php';
            if ($msg = ja_bloqueio_msg($r['bloqueado_ate'], $r['bloqueio_motivo'])) {
                falhar($msg, 403);
            }
            seg_registrar_ip((int)$r['id']);
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$r['id'];
            return ['usuario' => usuario((int)$r['id'])];

        case 'recuperar': // "Esqueci a senha": código que o admin gerou + senha nova
            require_once __DIR__ . '/../lib/jogadores_admin.php';
            ja_recuperar(trim((string)($in['login'] ?? '')), (string)($in['codigo'] ?? ''), (string)($in['senha'] ?? ''));
            return ['mensagem' => 'Senha trocada! Agora entre com a senha nova.'];

        case 'sair':
            $_SESSION = [];
            session_destroy();
            return [];

        case 'eu':
            $uid = usuario_id();
            return ['usuario' => usuario($uid), 'partida_atual' => partida_em_andamento($uid), 'capita_escolha' => capita_opcoes($uid), 'tutorial_feito' => tut_feito($uid)];

        case 'escolher_capita': // Mestre de boas-vindas: 1 das 3 sorteadas (contas novas e antigas)
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            $uid = usuario_id();
            escolher_capita($uid, (string)($in['id'] ?? ''));
            return ['colecao' => colecao($uid)];

        case 'perfil': // o meu, ou de outro jogador pelo nome (público: sem histórico)
            $eu = usuario_id();
            $nome = trim((string)($_GET['nome'] ?? ''));
            if ($nome === '' || $nome === usuario($eu)['nome']) {
                return ['perfil' => pf_perfil($eu, true)];
            }
            $st = db()->prepare('SELECT id FROM usuarios WHERE nome = ?');
            $st->execute([$nome]);
            $id = $st->fetchColumn();
            if (!$id) {
                falhar('Jogador não encontrado.');
            }
            require_once __DIR__ . '/../lib/amigos.php';
            $rel = am_relacao($eu, (int)$id);
            $perfil = pf_perfil((int)$id, false);
            $perfil['id'] = (int)$id;
            $perfil['amizade'] = !$rel ? 'nenhuma' : ($rel['status'] === 'aceito' ? 'amigo' : ($rel['de'] === $eu ? 'enviado' : 'recebido'));
            return ['perfil' => $perfil];

        case 'salvar_vitrine': // "Minha vitrine": arena de fundo do perfil e até 3 cartas expostas
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            $uid = usuario_id();
            return ['vitrine' => pf_salvar_vitrine($uid, (string)($in['arena'] ?? ''), (array)($in['cartas'] ?? [])),
                'opcoes' => pf_vitrine_opcoes($uid)];

        case 'vitrine': // para a janela "Minha vitrine"
            $uid = usuario_id();
            return ['vitrine' => pf_vitrine($uid), 'opcoes' => pf_vitrine_opcoes($uid)];

        case 'resgatar_conquista':
            if ($metodo !== 'POST') {
                falhar('Use POST.', 405);
            }
            $uid = usuario_id();
            $m = pf_resgatar($uid, (string)($in['id'] ?? ''));
            return ['moedas' => $m, 'usuario' => usuario($uid), 'perfil' => pf_perfil($uid, true)];

        case 'ranking':
            usuario_id();
            require_once __DIR__ . '/../lib/ranqueado.php';
            return rq_tela(usuario_id());
    }
    falhar('Ação desconhecida.', 404);
}, ['eu', 'perfil', 'ranking', 'vitrine']);
