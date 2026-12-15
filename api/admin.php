<?php
// Painel do administrador: cartas, envio de cartas/moedas, eventos, missões e campeonatos.
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';
require __DIR__ . '/../lib/extras.php';
require_once __DIR__ . '/../lib/visual.php';
require_once __DIR__ . '/../lib/partida.php';
require_once __DIR__ . '/../lib/eventos_tema.php';
require_once __DIR__ . '/../lib/animes.php';
require_once __DIR__ . '/../lib/grupos.php';

function admin_slug(string $t): string
{
    $t = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t) ?: $t;
    return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($t)), '-');
}

function admin_data(?string $v, bool $obrig = true): ?string
{
    $v = trim((string)$v);
    if ($v === '') {
        if ($obrig) {
            falhar('Preencha as datas.');
        }
        return null;
    }
    $t = strtotime(str_replace('T', ' ', $v));
    if ($t === false) {
        falhar('Data inválida: ' . $v);
    }
    return date('Y-m-d H:i:s', $t);
}

function admin_texto($v, int $max, string $campo, bool $obrig = true): string
{
    $v = trim((string)$v);
    if ($obrig && $v === '') {
        falhar("Preencha: $campo.");
    }
    return mb_substr($v, 0, $max);
}

/** Valida e monta os campos de uma carta vindos do formulário. */
function admin_carta(array $in): array
{
    $d = regras_dados();
    $val = [];
    foreach (atributos() as $a) {
        $n = (int)($in['valores'][$a['id']] ?? -1);
        if ($n < 1 || $n > 100) {
            falhar("{$a['nome']}: use um número de 1 a 100.");
        }
        $val[$a['id']] = $n;
    }
    $rar = (string)($in['raridade'] ?? '');
    if (!in_array($rar, RARIDADES, true)) {
        falhar('Raridade inválida.');
    }
    $grupo = strtoupper((string)($in['grupo'] ?? ''));
    if (!preg_match('/^[A-H]$/', $grupo)) {
        falhar('Grupo deve ser de A a H.');
    }
    $el = (string)($in['elemento'] ?? '');
    if (!isset($d['elementos'][$el])) {
        falhar('Elemento inválido.');
    }
    $h = (array)($in['habilidade'] ?? []);
    $ef = (string)($h['efeito'] ?? '');
    if (!isset($d['efeitos'][$ef])) {
        falhar('Efeito do golpe inválido.');
    }
    $hab = ['nome' => admin_texto($h['nome'] ?? '', 40, 'nome do golpe'), 'efeito' => $ef, 'custo' => max(1, min(5, (int)($h['custo'] ?? 1)))];
    if ($ef === 'bonus') {
        $hab['valor'] = max(1, min((int)(config('golpe_max') ?? 10), (int)($h['valor'] ?? 5)));
    }
    $titulo = admin_texto($in['titulo'] ?? '', 80, 'anime');
    $vis = an_visual($titulo); // cores, emblema e 6º atributo do anime (ou da parte criada no painel)
    return [
        'nome' => admin_texto($in['nome'] ?? '', 60, 'nome'),
        'versao' => admin_texto($in['versao'] ?? '', 60, 'versão', false) ?: null,
        'titulo' => $titulo,
        'raridade' => $rar,
        'grupo' => $grupo,
        'mestra' => !empty($in['mestra']) && empty($in['exclusiva']) ? 1 : 0, // carta exclusiva de evento não pode ser Mestre
        'exclusiva' => !empty($in['exclusiva']) ? 1 : 0, // só sai em evento (chefe, loja do evento, missão, prêmio final)
        'descricao' => admin_texto($in['descricao'] ?? '', 255, 'descrição', false),
        'elemento' => $el,
        'habilidade' => json_encode($hab, JSON_UNESCAPED_UNICODE),
        'visual' => json_encode($vis, JSON_UNESCAPED_UNICODE),
        'valores' => json_encode($val),
    ];
}

/** Cada anime tem só uma carta Mestre (ativa). */
function admin_uma_capita(array $k, string $id): void
{
    if (!$k['mestra']) {
        return;
    }
    $st = db()->prepare('SELECT nome FROM cartas WHERE titulo = ? AND mestra = 1 AND ativa = 1 AND id <> ? LIMIT 1');
    $st->execute([$k['titulo'], $id]);
    if ($outra = $st->fetchColumn()) {
        falhar("{$k['titulo']} já tem uma carta Mestre ($outra). Cada anime só pode ter uma: desmarque a outra primeiro.");
    }
}

/** Guarda (ou tira) o endereço da imagem da carta em img/imagens.json. */
function admin_imagem(string $id, $url): void
{
    if ($url === null) {
        return;
    }
    $url = trim((string)$url);
    if ($url !== '' && !preg_match('#^https://[^\s"<>]+$#', $url)) {
        falhar('A imagem precisa ser um endereço https://');
    }
    $arq = __DIR__ . '/../img/imagens.json';
    $urls = is_file($arq) ? (json_decode((string)file_get_contents($arq), true) ?: []) : [];
    if ($url === '') {
        unset($urls[$id]);
    } else {
        $urls[$id] = $url;
    }
    if (!is_dir(dirname($arq))) {
        mkdir(dirname($arq), 0775, true);
    }
    file_put_contents($arq, json_encode($urls, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    if ($url !== '') {
        try {
            imagem_baixar($id, $url); // guarda uma cópia na pasta do jogo
        } catch (Throwable $e) {
            // sem cópia local: a carta usa o link até alguém baixar pela ferramenta de imagens
        }
    }
}

function admin_jogador(string $nome): int
{
    $st = db()->prepare('SELECT id FROM usuarios WHERE nome = ? OR email = ?');
    $st->execute([$nome, $nome]);
    $id = (int)$st->fetchColumn();
    if (!$id) {
        falhar("Jogador \"$nome\" não encontrado.");
    }
    return $id;
}

api(function (string $acao, array $in, string $metodo) {
    exigir_admin();
    $post = fn() => $metodo === 'POST' || falhar('Use POST.', 405);
    switch ($acao) {
        case 'resumo':
            $q = fn($sql) => (int)db()->query($sql)->fetchColumn();
            return [
                'jogadores' => $q('SELECT COUNT(*) FROM usuarios'),
                'cartas' => $q('SELECT COUNT(*) FROM cartas WHERE ativa = 1'),
                'cartas_criadas' => $q('SELECT COUNT(*) FROM cartas WHERE criada_admin = 1'),
                'partidas' => $q('SELECT COUNT(*) FROM partidas'),
                'eventos_ativos' => count(eventos_ativos()), // eventos rápidos
                'eventos_tema_ativos' => count(array_filter(et_ativos(), fn($e) => empty($e['crossover']))),
                'crossovers_ativos' => count(array_filter(et_ativos(), fn($e) => !empty($e['crossover']))),
                'objetivos' => OBJETIVOS,
                'animes' => array_column(an_lista(), 'nome'), // inclui partes ainda não lançadas
            ];

        case 'animes': // animes e partes (arcos)
            return ['animes' => an_lista(), 'tamanho_deck' => (int)config('tamanho_deck')];

        case 'salvar_anime':
            $post();
            $nome = admin_texto($in['nome'] ?? '', 80, 'nome');
            $cor = fn($k) => preg_match('/^#[0-9a-fA-F]{6}$/', (string)($in[$k] ?? '')) ? (string)$in[$k] : '';
            $novo = !empty($in['novo']);
            if ($novo && (db()->query('SELECT 1 FROM cartas WHERE titulo = ' . db()->quote($nome))->fetchColumn() || isset(an_dados()[$nome]))) {
                falhar("Já existe um anime chamado $nome.");
            }
            if ($novo && ($virou = db()->query('SELECT novo FROM anime_renomes WHERE antigo = ' . db()->quote($nome))->fetchColumn())) {
                falhar("O nome $nome já foi usado e hoje se chama $virou. Escolha outro nome (ou renomeie $virou de volta).");
            }
            an_salvar(['nome' => $nome, 'serie' => admin_texto($in['serie'] ?? '', 80, 'série', false), 'parte' => admin_texto($in['parte'] ?? '', 80, 'parte', false),
                'emblema' => mb_substr(trim((string)($in['emblema'] ?? '')), 0, 4), 'cor1' => $cor('cor1'), 'cor2' => $cor('cor2'),
                'sexto' => admin_texto($in['sexto'] ?? '', 30, '6º atributo', false), 'lancamento' => admin_data($in['lancamento'] ?? '', false)]);
            return ['animes' => an_lista()];

        case 'cartas_lote': // várias cartas de uma vez: definir arco ou mover para outra parte
            $post();
            $ids = array_values(array_filter(array_map('strval', (array)($in['ids'] ?? []))));
            if (!$ids) {
                falhar('Marque pelo menos uma carta.');
            }
            if (isset($in['grupo'])) { // grupo (organização): acrescentar ou tirar
                $n = gr_definir($ids, [(string)$in['grupo']], ($in['modo'] ?? '') === 'tirar' ? 'tirar' : 'somar');
            } elseif (isset($in['arco'])) {
                $n = an_definir_arco($ids, (string)$in['arco']);
            } else {
                $n = an_mover_cartas($ids, admin_texto($in['parte'] ?? '', 80, 'parte'));
            }
            return ['alteradas' => $n, 'animes' => an_lista()];

        case 'definir_capita': // marca ou tira a carta Mestre de uma carta (uma por anime)
            $post();
            an_definir_capita((string)($in['id'] ?? ''), !empty($in['capita']));
            return ['animes' => an_lista()];

        case 'renomear_anime':
            $post();
            an_renomear(admin_texto($in['antigo'] ?? '', 80, 'nome atual'), admin_texto($in['novo'] ?? '', 80, 'nome novo'));
            return ['animes' => an_lista()];

        case 'apagar_anime':
            $post();
            an_apagar((string)($in['nome'] ?? ''));
            return ['animes' => an_lista()];

        case 'estatisticas': // balanceamento: cartas, animes, atributos, Mestres, decks e golpes
            $importadas = stat_importar_antigas();
            $modo = (string)($_GET['modo'] ?? $in['modo'] ?? 'valendo');
            $dias = max(0, min(3650, (int)($_GET['dias'] ?? $in['dias'] ?? 30)));
            return stat_relatorio($modo, $dias, !empty($_GET['todos'] ?? $in['todos'] ?? '')) + ['importadas' => $importadas, 'modos' => STAT_MODOS];

        case 'equilibrio': // alertas: o que está forte ou fraco demais, bônus que decidem rodadas, Mestre, quem começa
            require_once __DIR__ . '/../lib/simulador.php';
            $modo = (string)($_GET['modo'] ?? 'valendo');
            return stat_alertas($modo, max(0, min(3650, (int)($_GET['dias'] ?? 30))), !empty($_GET['todos']) || $modo === 'simulacao')
                + ['simuladas' => sim_total(), 'simulacao_max' => (int)(config('balanceamento')['simulacao_max'] ?? 10000)];

        case 'simular': // computador x computador, gravado como modo "simulacao"
            $post();
            require_once __DIR__ . '/../lib/simulador.php';
            @set_time_limit(60);
            return sim_rodar((int)($in['n'] ?? 200), ['decks' => (string)($in['decks'] ?? 'misto'), 'nivel' => (string)($in['nivel'] ?? 'dificil'),
                'estrelas' => !empty($in['estrelas']), 'carta' => ($in['carta'] ?? '') !== '' ? (string)$in['carta'] : null,
                'anime' => (string)($in['anime'] ?? '')], 8.0);

        case 'simular_apagar':
            $post();
            require_once __DIR__ . '/../lib/simulador.php';
            return ['apagadas' => sim_apagar()];

        case 'estatisticas_detalhe': // cruzamento de uma carta ou de um anime
            $tipo = ($_GET['tipo'] ?? '') === 'anime' ? 'anime' : 'carta';
            return stat_detalhe($tipo, (string)($_GET['id'] ?? ''), (string)($_GET['modo'] ?? 'valendo'),
                max(0, min(3650, (int)($_GET['dias'] ?? 30))), !empty($_GET['todos']));

        case 'ajustes': // histórico de ajustes de balanceamento (de uma carta ou de todas), com antes/depois
            require_once __DIR__ . '/../lib/ajustes.php';
            $c = (string)($_GET['carta'] ?? '');
            return ['ajustes' => aj_historico($c === '' ? null : $c, max(1, min(90, (int)($_GET['dias'] ?? 14)))),
                'atual' => $c === '' ? null : aj_atual($c),
                'atualizacoes' => $c === '' ? null : (function () use ($c) {
                    require_once __DIR__ . '/../lib/atualizacoes.php';
                    return atu_da_carta($c);
                })(),
                'limites' => ['atributo' => aj_limites('x'), 'golpe_valor' => aj_limites('golpe_valor'), 'golpe_custo' => aj_limites('golpe_custo')]];

        case 'ajustar': // muda atributos/golpe de uma carta pelas Estatísticas
            $post();
            require_once __DIR__ . '/../lib/ajustes.php';
            $n = aj_salvar(usuario_id(), (string)($in['carta'] ?? ''), (array)($in['valores'] ?? []), (string)($in['motivo'] ?? ''));
            return ['mudou' => $n, 'atual' => aj_atual((string)$in['carta'])];

        case 'desfazer_ajuste':
            $post();
            require_once __DIR__ . '/../lib/ajustes.php';
            aj_desfazer((int)($in['id'] ?? 0));
            return [];

        case 'atualizacoes': // atualizações de balanceamento (agendadas, com notas)
            require_once __DIR__ . '/../lib/atualizacoes.php';
            return ['atualizacoes' => atu_admin(), 'agora' => time()];

        case 'atu_criar':
            $post();
            require_once __DIR__ . '/../lib/atualizacoes.php';
            $id = atu_criar(usuario_id(), (string)($in['titulo'] ?? ''), (string)($in['notas'] ?? ''), (int)($in['vigor'] ?? 0));
            return ['id' => $id, 'atualizacoes' => atu_admin()];

        case 'atu_editar':
            $post();
            require_once __DIR__ . '/../lib/atualizacoes.php';
            atu_editar((int)($in['id'] ?? 0), (string)($in['titulo'] ?? ''), (string)($in['notas'] ?? ''), (int)($in['vigor'] ?? 0));
            return ['atualizacoes' => atu_admin()];

        case 'atu_status': // publicar aviso (agendada), voltar para rascunho ou cancelar
            $post();
            require_once __DIR__ . '/../lib/atualizacoes.php';
            atu_status((int)($in['id'] ?? 0), (string)($in['status'] ?? ''));
            return ['atualizacoes' => atu_admin()];

        case 'atu_planejar': // coloca as mudanças de uma carta numa atualização (valem só na data)
            $post();
            require_once __DIR__ . '/../lib/atualizacoes.php';
            $n = atu_planejar((int)($in['id'] ?? 0), (string)($in['carta'] ?? ''), (array)($in['valores'] ?? []), (string)($in['motivo'] ?? ''));
            return ['mudou' => $n];

        case 'atu_tirar':
            $post();
            require_once __DIR__ . '/../lib/atualizacoes.php';
            atu_tirar_item((int)($in['item'] ?? 0));
            return ['atualizacoes' => atu_admin()];

        case 'atu_aplicar': // aplica agora, sem esperar a data
            $post();
            require_once __DIR__ . '/../lib/atualizacoes.php';
            $n = atu_aplicar((int)($in['id'] ?? 0), usuario_id());
            return ['mudou' => $n, 'atualizacoes' => atu_admin()];

        case 'compras': // compras com dinheiro (Mercado Pago) e liberações à mão
            require_once __DIR__ . '/../lib/passe.php';
            $t = rq_temporada();
            return ['compras' => pg_lista(), 'configurado' => pg_configurado(), 'preco' => (float)pg_cfg()['preco_passe'],
                'temporada' => $t['nome'], 'tema' => ps_tema($t['id'])['nome'],
                'premium' => (int)db()->query('SELECT COUNT(*) FROM passe WHERE premium = 1 AND temporada_id = ' . (int)$t['id'])->fetchColumn(),
                'suspeitas' => adm_suspeitas()];

        case 'liberar_premium': // dá (ou tira) o Passe premium da temporada atual de um jogador
            $post();
            require_once __DIR__ . '/../lib/passe.php';
            return ps_liberar(usuario_id(), (string)($in['nome'] ?? ''), !isset($in['dar']) || !empty($in['dar']), (string)($in['obs'] ?? ''));

        case 'conferir_estornos': // pagamentos aprovados que foram devolvidos depois: tira as moedas ou o premium
            $post();
            return ['estornos' => pg_conferir_estornos(200)];

        case 'verificar_compra': // pergunta de novo ao Mercado Pago por uma compra pendente
            $post();
            require_once __DIR__ . '/../lib/passe.php';
            $c = pg_compra((int)($in['id'] ?? 0));
            if (str_starts_with((string)$c['produto'], 'moedas-')) { // pacote de moedas
                require_once __DIR__ . '/../lib/moedas_pagas.php';
                mp_verificar((int)$c['usuario_id']);
                return ['status' => pg_compra((int)$c['id'])['status']];
            }
            $v = ps_verificar((int)$c['usuario_id']);
            return ['status' => $v['status']];

        case 'cartas': // todas, inclusive desativadas
            $r = [];
            foreach (db()->query('SELECT * FROM cartas ORDER BY ativa DESC, grupo, CAST(codigo AS UNSIGNED)') as $c) {
                $r[] = formatar_carta($c) + ['ativa' => (bool)$c['ativa'], 'criada_admin' => (bool)$c['criada_admin']];
            }
            return ['cartas' => $r, 'grupos' => gr_lista()];

        case 'criar_carta':
            $post();
            $k = admin_carta($in);
            admin_uma_capita($k, '');
            $id = admin_slug($k['nome'] . ' ' . ($k['versao'] ?? ''));
            if ($id === '') {
                falhar('Nome inválido.');
            }
            $base = $id;
            for ($i = 2; db()->query('SELECT 1 FROM cartas WHERE id = ' . db()->quote($id))->fetchColumn(); $i++) {
                $id = "$base-$i";
            }
            $st = db()->prepare('SELECT MAX(CAST(codigo AS UNSIGNED)) FROM cartas WHERE grupo = ?');
            $st->execute([$k['grupo']]);
            $codigo = ((int)$st->fetchColumn() + 1) . $k['grupo'];
            $pers = trim((string)($in['personagem'] ?? '')) ?: $id;
            db()->prepare('INSERT INTO cartas (id, codigo, grupo, nome, versao, personagem, titulo, raridade, mestra, descricao, elemento, habilidade,
                busca, visual, valores, ativa, criada_admin, exclusiva) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1, ?)')
                ->execute([$id, $codigo, $k['grupo'], $k['nome'], $k['versao'], $pers, $k['titulo'], $k['raridade'], $k['mestra'], $k['descricao'],
                    $k['elemento'], $k['habilidade'], trim($k['nome'] . ' ' . ($k['versao'] ?? '')), $k['visual'], $k['valores'], $k['exclusiva']]);
            an_definir_arco([$id], (string)($in['arco'] ?? ''));
            if (isset($in['tags'])) {
                gr_definir([$id], $in['tags']);
            }
            admin_imagem($id, $in['imagem'] ?? null);
            return ['id' => $id, 'codigo' => $codigo];

        case 'editar_carta':
            $post();
            $id = (string)($in['id'] ?? '');
            $st = db()->prepare('SELECT grupo, codigo, titulo, mestra, criada_admin FROM cartas WHERE id = ?');
            $st->execute([$id]);
            $atual = $st->fetch();
            if (!$atual) {
                falhar('Carta não encontrada.', 404);
            }
            $k = admin_carta($in);
            admin_uma_capita($k, $id);
            $codigo = $atual['codigo'];
            if ($k['grupo'] !== $atual['grupo']) {
                $st = db()->prepare('SELECT MAX(CAST(codigo AS UNSIGNED)) FROM cartas WHERE grupo = ?');
                $st->execute([$k['grupo']]);
                $codigo = ((int)$st->fetchColumn() + 1) . $k['grupo'];
            }
            db()->prepare('UPDATE cartas SET codigo = ?, grupo = ?, nome = ?, versao = ?, titulo = ?, raridade = ?, mestra = ?, descricao = ?,
                elemento = ?, habilidade = ?, valores = ?, exclusiva = ? WHERE id = ?')
                ->execute([$codigo, $k['grupo'], $k['nome'], $k['versao'], $k['titulo'], $k['raridade'], $k['mestra'], $k['descricao'],
                    $k['elemento'], $k['habilidade'], $k['valores'], $k['exclusiva'], $id]);
            an_definir_arco([$id], (string)($in['arco'] ?? ''));
            if (isset($in['tags'])) {
                gr_definir([$id], $in['tags']);
            }
            if (!(int)$atual['criada_admin'] && ($k['titulo'] !== $atual['titulo'] || $k['mestra'] !== (int)$atual['mestra'])) {
                // mudou de parte ou de Mestre: vale também depois do instalar.php
                db()->prepare('INSERT INTO carta_partes (carta_id, titulo, mestra) VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE titulo = VALUES(titulo), mestra = IF(VALUES(mestra) IS NULL, mestra, VALUES(mestra))')
                    ->execute([$id, $k['titulo'], $k['mestra'] !== (int)$atual['mestra'] ? $k['mestra'] : null]);
            }
            admin_imagem($id, $in['imagem'] ?? null);
            return ['id' => $id, 'codigo' => $codigo, 'aviso' => 'Cartas do cartas.json voltam ao original se você rodar o instalar.php de novo.'];

        case 'mercado': // moderação do Mercado (lib/mercado_admin.php)
            require_once __DIR__ . '/../lib/mercado_admin.php';
            return ma_tela(mb_substr(trim((string)($_GET['q'] ?? '')), 0, 60));

        case 'historia': // aba História: intro, derrota e regras de cada anime (lib/historia_admin.php)
            require_once __DIR__ . '/../lib/historia_admin.php';
            return ha_lista();

        case 'historia_salvar':
            $post();
            require_once __DIR__ . '/../lib/historia_admin.php';
            ha_salvar((string)($in['anime'] ?? ''), $in, usuario_id());
            return [];

        case 'historia_padrao':
            $post();
            require_once __DIR__ . '/../lib/historia_admin.php';
            ha_padrao((string)($in['anime'] ?? ''));
            return [];

        case 'torneios': // aba Torneios: os de sábado e domingo desta semana (lib/torneio_admin.php)
            require_once __DIR__ . '/../lib/torneio_admin.php';
            return ta2_tela();

        case 'torneio_criar':
            $post();
            require_once __DIR__ . '/../lib/torneio_admin.php';
            $id = ta2_criar_especial((string)($in['nome'] ?? ''), (string)($in['dia'] ?? ''), (int)($in['hora'] ?? 14),
                isset($in['inscricao']) && $in['inscricao'] !== '' ? (int)$in['inscricao'] : null);
            return ['id' => $id];

        case 'torneio_cancelar':
            $post();
            require_once __DIR__ . '/../lib/torneio_admin.php';
            return ['devolvidas' => ta2_cancelar((int)($in['id'] ?? 0))];

        case 'torneio_comecar':
            $post();
            require_once __DIR__ . '/../lib/torneio_admin.php';
            ta2_comecar((int)($in['id'] ?? 0));
            return [];

        case 'configuracoes': // números do dia a dia por cima do config.php (lib/config_jogo.php)
            require_once __DIR__ . '/../lib/config_jogo.php';
            return ['grupos' => cj_tela()];

        case 'salvar_configuracoes':
            $post();
            require_once __DIR__ . '/../lib/config_jogo.php';
            $m = $in['mudancas'] ?? null;
            if (!is_array($m) || !$m) {
                falhar('Nada para salvar.');
            }
            return ['salvos' => cj_salvar($m, usuario_id()), 'grupos' => cj_tela()];

        case 'mercado_cancelar':
            $post();
            require_once __DIR__ . '/../lib/mercado_admin.php';
            ma_cancelar_anuncio((int)($in['id'] ?? 0), (string)($in['motivo'] ?? ''));
            return [];

        case 'troca_cancelar':
            $post();
            require_once __DIR__ . '/../lib/mercado_admin.php';
            ma_cancelar_troca((int)($in['id'] ?? 0), (string)($in['motivo'] ?? ''));
            return [];

        case 'uso_carta': // antes de desativar: quantos decks, donos, anúncios e trocas usam a carta
            require_once __DIR__ . '/../lib/cartas_retiradas.php';
            return cr_uso((string)($_GET['id'] ?? ''));

        case 'ativar_carta':
            $post();
            $id = (string)($in['id'] ?? '');
            db()->prepare('UPDATE cartas SET ativa = ? WHERE id = ?')->execute([!empty($in['ativa']) ? 1 : 0, $id]);
            if (empty($in['ativa'])) { // saiu do jogo: decks trocam a carta, Mercado e trocas cancelados, jogadores avisados
                require_once __DIR__ . '/../lib/cartas_retiradas.php';
                return ['retirada' => cr_retirar($id)];
            }
            return [];

        case 'visuais': // arenas, versos e avatares, inclusive desativados, com quantos jogadores compraram
            visual_avatares_animes(); // anime novo criado no painel ganha o avatar temático
            $donos = [];
            foreach (db()->query('SELECT tipo, item, COUNT(*) n FROM visuais GROUP BY tipo, item') as $r) {
                $donos[$r['tipo']][$r['item']] = (int)$r['n'];
            }
            $r = [];
            foreach (db()->query('SELECT * FROM itens_visuais ORDER BY tipo, ativo DESC, ordem, preco, nome') as $it) {
                $r[] = visual_formatar($it) + ['donos' => $donos[$it['tipo']][$it['id']] ?? 0];
            }
            return ['itens' => $r];

        case 'salvar_visual':
            $post();
            $tipo = (string)($in['tipo'] ?? '');
            if (!isset(VISUAL_TIPOS[$tipo])) {
                falhar('Tipo inválido.');
            }
            $nome = admin_texto($in['nome'] ?? '', 60, 'nome');
            $anime = admin_texto($in['anime'] ?? '', 80, 'anime', false) ?: null;
            $icone = mb_substr(trim((string)($in['icone'] ?? '')), 0, 8);
            $preco = max(-1, min(1000000, (int)($in['preco'] ?? 0)));
            $ordem = max(0, min(9999, (int)($in['ordem'] ?? 0)));
            $cor = fn($v, $pad) => preg_match('/^#[0-9a-fA-F]{6}$/', (string)$v) ? strtolower((string)$v) : $pad;
            $cor1 = $cor($in['cor1'] ?? '', '#7c3aed');
            $cor2 = $cor($in['cor2'] ?? '', '#0f172a');
            $id = (string)($in['id'] ?? '');
            if ($id !== '') {
                $st = db()->prepare('UPDATE itens_visuais SET nome = ?, anime = ?, icone = ?, preco = ?, ordem = ?, cor1 = ?, cor2 = ? WHERE tipo = ? AND id = ?');
                $st->execute([$nome, $anime, $icone, $preco, $ordem, $cor1, $cor2, $tipo, $id]);
                if (!db()->query('SELECT 1 FROM itens_visuais WHERE tipo = ' . db()->quote($tipo) . ' AND id = ' . db()->quote($id))->fetchColumn()) {
                    falhar('Item não encontrado.', 404);
                }
            } else {
                $base = substr(admin_slug($nome), 0, 26) ?: 'item';
                $id = $base;
                for ($i = 2; db()->query('SELECT 1 FROM itens_visuais WHERE tipo = ' . db()->quote($tipo) . ' AND id = ' . db()->quote($id))->fetchColumn() || in_array($id, ['aleatoria', 'ia', 'inicial'], true); $i++) {
                    $id = "$base-$i";
                }
                db()->prepare('INSERT INTO itens_visuais (tipo, id, nome, anime, icone, preco, ordem, cor1, cor2, criado_admin) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)')
                    ->execute([$tipo, $id, $nome, $anime, $icone, $preco, $ordem, $cor1, $cor2]);
            }
            if (!empty($in['remover_imagem'])) {
                visual_guardar_imagem($tipo, $id, null);
            } elseif (!empty($in['imagem']['dados'])) {
                $bytes = base64_decode((string)$in['imagem']['dados'], true);
                if ($bytes === false) {
                    falhar('Imagem inválida.');
                }
                visual_guardar_imagem($tipo, $id, $bytes, (string)($in['imagem']['tipo'] ?? ''));
            }
            return ['id' => $id];

        case 'ativar_visual':
            $post();
            db()->prepare('UPDATE itens_visuais SET ativo = ? WHERE tipo = ? AND id = ?')
                ->execute([!empty($in['ativo']) ? 1 : 0, (string)($in['tipo'] ?? ''), (string)($in['id'] ?? '')]);
            return [];

        case 'dar_visual': // dá uma arena ou um verso para jogadores (sem cobrar)
            $post();
            $tipo = (string)($in['tipo'] ?? '');
            $id = (string)($in['id'] ?? '');
            $st = db()->prepare('SELECT nome FROM itens_visuais WHERE tipo = ? AND id = ?');
            $st->execute([$tipo, $id]);
            $nomeItem = $st->fetchColumn();
            if ($nomeItem === false) {
                falhar('Item não encontrado.');
            }
            $ids = !empty($in['todos'])
                ? db()->query('SELECT id FROM usuarios')->fetchAll(PDO::FETCH_COLUMN)
                : array_map('admin_jogador', array_filter(array_map('trim', explode(',', (string)($in['para'] ?? '')))));
            if (!$ids) {
                falhar('Diga para quem dar.');
            }
            $msg = admin_texto($in['mensagem'] ?? '', 200, 'mensagem', false)
                ?: (['arena' => "Você ganhou a arena $nomeItem!", 'avatar' => "Você ganhou o avatar $nomeItem!"][$tipo] ?? "Você ganhou o verso $nomeItem!") . ' Escolha na Loja.';
            transacao(function () use ($ids, $tipo, $id, $msg) {
                $ins = db()->prepare('INSERT IGNORE INTO visuais (usuario_id, tipo, item) VALUES (?, ?, ?)');
                foreach (array_unique($ids) as $uid) {
                    $ins->execute([(int)$uid, $tipo, $id]);
                    presente_enviar((int)$uid, null, 0, 0, $msg);
                }
            });
            return ['enviados' => count(array_unique($ids))];

        case 'jogadores': // busca, ordem e páginas de 50 (lib/jogadores_admin.php)
            require_once __DIR__ . '/../lib/jogadores_admin.php';
            return ja_lista(mb_substr(trim((string)($_GET['q'] ?? '')), 0, 60), (string)($_GET['ordem'] ?? 'nome'), (int)($_GET['pagina'] ?? 1), (string)($_GET['filtro'] ?? ''));

        case 'jogadores_nomes': // só os nomes de todos (listas de sugestão do Enviar, Arenas e Passe)
            return ['jogadores' => array_map(fn($n) => ['nome' => $n], db()->query('SELECT nome FROM usuarios ORDER BY nome')->fetchAll(PDO::FETCH_COLUMN))];

        case 'jogador': // ficha de um jogador
            require_once __DIR__ . '/../lib/jogadores_admin.php';
            return ja_ficha((int)($_GET['id'] ?? 0));

        case 'bloquear':
            $post();
            require_once __DIR__ . '/../lib/jogadores_admin.php';
            ja_bloquear(usuario_id(), (int)($in['id'] ?? 0), (int)($in['dias'] ?? 0), (string)($in['motivo'] ?? ''));
            return [];

        case 'desbloquear':
            $post();
            require_once __DIR__ . '/../lib/jogadores_admin.php';
            ja_desbloquear((int)($in['id'] ?? 0));
            return [];

        case 'codigo_senha':
            $post();
            require_once __DIR__ . '/../lib/jogadores_admin.php';
            return ['codigo' => ja_codigo_senha(usuario_id(), (int)($in['id'] ?? 0))];

        case 'definir_admin':
            $post();
            require_once __DIR__ . '/../lib/jogadores_admin.php';
            ja_definir_admin(usuario_id(), (int)($in['id'] ?? 0), !empty($in['admin']));
            return [];

        case 'enviar':
            $post();
            $carta = trim((string)($in['carta'] ?? '')) ?: null;
            if ($carta !== null && !db()->query('SELECT 1 FROM cartas WHERE id = ' . db()->quote($carta))->fetchColumn()) {
                falhar('Carta não encontrada.');
            }
            $qtd = $carta ? max(1, min(99, (int)($in['quantidade'] ?? 1))) : 0;
            $moedas = max(-1000000, min(1000000, (int)($in['moedas'] ?? 0)));
            if (!$carta && !$moedas) {
                falhar('Escolha uma carta ou um valor em moedas.');
            }
            $msg = admin_texto($in['mensagem'] ?? '', 255, 'mensagem', false) ?: 'Presente do administrador';
            $ids = !empty($in['todos'])
                ? db()->query('SELECT id FROM usuarios')->fetchAll(PDO::FETCH_COLUMN)
                : array_map('admin_jogador', array_filter(array_map('trim', explode(',', (string)($in['para'] ?? '')))));
            if (!$ids) {
                falhar('Diga para quem enviar.');
            }
            transacao(function () use ($ids, $carta, $qtd, $moedas, $msg) {
                foreach (array_unique($ids) as $uid) {
                    presente_enviar((int)$uid, $carta, $qtd, $moedas, $msg);
                }
            });
            return ['enviados' => count(array_unique($ids))];

        case 'eventos':
            $r = db()->query('SELECT *, (inicio <= NOW() AND fim > NOW()) AS ativo FROM eventos ORDER BY fim DESC')->fetchAll();
            return ['eventos' => array_map(fn($e) => ['id' => (int)$e['id'], 'valor' => (int)$e['valor'], 'ativo' => (bool)$e['ativo']] + $e, $r)];

        case 'salvar_evento':
            $post();
            $tipo = (string)($in['tipo'] ?? '');
            if (!in_array($tipo, ['moedas', 'desconto'], true)) {
                falhar('Tipo de evento inválido.');
            }
            $valor = (int)($in['valor'] ?? 0);
            if ($valor < 1 || $valor > ($tipo === 'desconto' ? 90 : 500)) {
                falhar($tipo === 'desconto' ? 'Desconto de 1 a 90%.' : 'Moedas extras de 1 a 500%.');
            }
            $ini = admin_data($in['inicio'] ?? '');
            $fim = admin_data($in['fim'] ?? '');
            if ($fim <= $ini) {
                falhar('O fim precisa ser depois do início.');
            }
            $dados = [admin_texto($in['nome'] ?? '', 80, 'nome'), admin_texto($in['descricao'] ?? '', 255, 'descrição', false), $tipo, $valor, $ini, $fim];
            if (!empty($in['id'])) {
                db()->prepare('UPDATE eventos SET nome = ?, descricao = ?, tipo = ?, valor = ?, inicio = ?, fim = ? WHERE id = ?')->execute([...$dados, (int)$in['id']]);
            } else {
                db()->prepare('INSERT INTO eventos (nome, descricao, tipo, valor, inicio, fim) VALUES (?, ?, ?, ?, ?, ?)')->execute($dados);
            }
            return [];

        case 'apagar_evento':
            $post();
            db()->prepare('DELETE FROM eventos WHERE id = ?')->execute([(int)($in['id'] ?? 0)]);
            return [];

        case 'eventos_tema':
            return ['eventos' => et_admin_lista(), 'objetivos' => OBJETIVOS, 'desenhos' => config('desenhos') ?? [], 'classes' => array_keys(gr_lista()),
                'regras' => CX_TIPOS_REGRA, 'regras_atributo' => CX_REGRA_ATRIB];

        case 'salvar_evento_tema':
            $post();
            $ini = admin_data($in['inicio'] ?? '');
            $fim = admin_data($in['fim'] ?? '');
            if ($fim <= $ini) {
                falhar('O fim precisa ser depois do início.');
            }
            $todos = array_unique(array_column(catalogo(), 'titulo'));
            $animes = array_values(array_unique(array_filter(array_map(fn($a) => trim((string)$a), (array)($in['animes'] ?? [])))));
            foreach ($animes as $a) {
                if (!in_array($a, $todos, true)) {
                    falhar("Anime não encontrado: $a");
                }
            }
            $crossover = !empty($in['crossover']);
            $maxAnimes = $crossover ? 12 : 6; // crossover junta mais universos (animes e desenhos)
            if (count($animes) > $maxAnimes) {
                falhar("No máximo $maxAnimes animes por evento" . ($crossover ? '.' : ' (marque Crossover para juntar até 12).'));
            }
            $existe = fn($c) => $c === null || db()->query('SELECT 1 FROM cartas WHERE id = ' . db()->quote($c))->fetchColumn();
            $cartaFinal = trim((string)($in['final_carta'] ?? '')) ?: null;
            if (!$existe($cartaFinal)) {
                falhar('Carta do prêmio final não encontrada.');
            }
            $itemFinal = trim((string)($in['final_item'] ?? '')) ?: null; // "tipo:id" de arena, verso ou avatar
            if ($itemFinal !== null && !et_item($itemFinal)) {
                falhar('Item do prêmio final não encontrado.');
            }
            $pacote = !empty($in['pacote']);
            if ($pacote && !$animes) {
                falhar('O pacote do evento precisa de pelo menos um anime.');
            }
            $garantia = (string)($in['pacote_garantia'] ?? 'rara');
            if (!in_array($garantia, ['rara', 'epica', 'lendaria'], true)) {
                falhar('Garantia do pacote inválida.');
            }
            $num = fn($k, $min, $max, $padrao = 0) => max($min, min($max, (int)($in[$k] ?? $padrao)));
            $d = ['nome' => admin_texto($in['nome'] ?? '', 80, 'nome'), 'descricao' => admin_texto($in['descricao'] ?? '', 255, 'descrição', false),
                'animes' => json_encode($animes, JSON_UNESCAPED_UNICODE), 'emblema' => mb_substr(trim((string)($in['emblema'] ?? '')), 0, 4) ?: '🎪',
                'cor' => preg_match('/^#[0-9a-fA-F]{6}$/', (string)($in['cor'] ?? '')) ? $in['cor'] : '#8a5cff',
                'inicio' => $ini, 'fim' => $fim, 'publicado' => !empty($in['publicado']) ? 1 : 0, 'aviso_dias' => $num('aviso_dias', 0, 14, 3),
                'bonus_moedas' => $num('bonus_moedas', 0, ET_BONUS_MAX), 'chance_pacotes' => $animes ? $num('chance_pacotes', 0, ET_CHANCE_MAX) : 0,
                'pacote' => $pacote ? 1 : 0, 'pacote_nome' => admin_texto($in['pacote_nome'] ?? '', 80, 'nome do pacote', false),
                'pacote_preco' => $num('pacote_preco', 50, 10000, 400), 'pacote_qtd' => $num('pacote_qtd', 1, 10, 5),
                'pacote_chance' => $num('pacote_chance', 10, 100, 70), 'pacote_garantia' => $garantia,
                'final_moedas' => $num('final_moedas', 0, 100000), 'final_carta' => $cartaFinal, 'final_item' => $itemFinal,
                'crossover' => $crossover ? 1 : 0, 'ficha_nome' => admin_texto($in['ficha_nome'] ?? '', 30, 'nome das fichas', false),
                'ficha_emblema' => mb_substr(trim((string)($in['ficha_emblema'] ?? '')), 0, 4)];
            $missoes = [];
            foreach (array_slice((array)($in['missoes'] ?? []), 0, 12) as $m) {
                $obj = (string)($m['objetivo'] ?? '');
                if (!isset(OBJETIVOS[$obj])) {
                    falhar('Objetivo de missão inválido.');
                }
                if (in_array($obj, ['jogar_tema', 'vencer_tema'], true) && !$animes) {
                    falhar('Missões "com cartas do anime" precisam de um anime no evento.');
                }
                $carta = trim((string)($m['premio_carta'] ?? '')) ?: null;
                if (!$existe($carta)) {
                    falhar('Carta do prêmio de missão não encontrada.');
                }
                $missoes[] = ['id' => (int)($m['id'] ?? 0), 'titulo' => admin_texto($m['titulo'] ?? '', 80, 'título da missão'), 'objetivo' => $obj,
                    'meta' => max(1, min(10000, (int)($m['meta'] ?? 1))), 'premio_moedas' => max(0, min(100000, (int)($m['premio_moedas'] ?? 0))), 'premio_carta' => $carta,
                    'premio_fichas' => max(0, min(100000, (int)($m['premio_fichas'] ?? 0)))];
            }
            // Crossover: chefes com regras próprias e loja do evento (sem as listas no pedido, ficam como estão)
            $mexeCx = array_key_exists('chefes', $in) || array_key_exists('loja', $in);
            $chefes = $mexeCx ? cx_validar_chefes((array)($in['chefes'] ?? []), $animes) : null;
            $loja = $mexeCx ? cx_validar_loja((array)($in['loja'] ?? [])) : null;
            if (in_array(true, array_map(fn($m) => in_array($m['objetivo'], ['enfrentar_chefe', 'vencer_chefe'], true), $missoes), true) && $mexeCx && !$chefes) {
                falhar('Missões de chefe precisam de pelo menos um chefe no evento.');
            }
            // Aba Evento da Loja: pacotes do evento e arenas/versos/avatares à venda com moedas (sem as listas no pedido, ficam como estão)
            $pacotesEv = null;
            if (array_key_exists('pacotes', $in)) {
                $pacotesEv = [];
                foreach (array_slice((array)$in['pacotes'], 0, 6) as $i => $pc) {
                    $pAnimes = array_values(array_unique(array_filter(array_map(fn($a) => trim((string)$a), (array)($pc['animes'] ?? [])))));
                    foreach ($pAnimes as $a) {
                        if (!in_array($a, $todos, true)) {
                            falhar("Pacote do evento: anime não encontrado ($a).");
                        }
                    }
                    if (!$pAnimes && !$animes) {
                        falhar('Os pacotes do evento precisam de pelo menos um anime (no evento ou no próprio pacote).');
                    }
                    $gar = (string)($pc['garantia'] ?? 'rara');
                    if (!in_array($gar, ET_GARANTIAS, true)) {
                        falhar('Garantia do pacote inválida.');
                    }
                    $pacotesEv[] = ['id' => (int)($pc['id'] ?? 0), 'nome' => admin_texto($pc['nome'] ?? '', 80, 'nome do pacote ' . ($i + 1)),
                        'descricao' => admin_texto($pc['descricao'] ?? '', 255, 'descrição', false), 'preco' => max(10, min(100000, (int)($pc['preco'] ?? 400))),
                        'qtd' => max(1, min(10, (int)($pc['qtd'] ?? 5))), 'garantia' => $gar,
                        'chance' => !empty($pc['so_evento']) ? 100 : max(10, min(99, (int)($pc['chance'] ?? 70))), 'animes' => $pAnimes];
                }
            }
            $visuaisEv = null;
            if (array_key_exists('visuais_venda', $in)) {
                $visuaisEv = [];
                foreach (array_slice((array)$in['visuais_venda'], 0, 24) as $v) {
                    $it = et_item((string)($v['ref'] ?? ''));
                    if (!$it) {
                        falhar('Item à venda no evento não encontrado.');
                    }
                    $visuaisEv[$it['tipo'] . ':' . $it['id']] = ['tipo' => $it['tipo'], 'id' => $it['id'], 'preco' => max(0, min(1000000, (int)($v['preco'] ?? 0)))];
                }
                $visuaisEv = array_values($visuaisEv);
            }
            $id = et_salvar(!empty($in['id']) ? (int)$in['id'] : null, $d, $missoes, $chefes, $loja, $pacotesEv, $visuaisEv);
            return ['id' => $id, 'eventos' => et_admin_lista()];

        case 'apagar_evento_tema':
            $post();
            et_apagar((int)($in['id'] ?? 0));
            return ['eventos' => et_admin_lista()];

        case 'missoes':
            $r = [];
            foreach (db()->query('SELECT m.*, (SELECT COUNT(*) FROM missoes_progresso p WHERE p.missao_id = m.id AND p.progresso >= m.meta) AS completas,
                (SELECT COUNT(*) FROM missoes_progresso p WHERE p.missao_id = m.id AND p.resgatada = 1) AS resgatadas FROM missoes m WHERE m.evento_id IS NULL ORDER BY m.ativa DESC, m.id DESC') as $m) {
                $r[] = formatar_missao($m) + ['completas' => (int)$m['completas'], 'resgatadas' => (int)$m['resgatadas']];
            }
            return ['missoes' => $r, 'objetivos' => OBJETIVOS];

        case 'salvar_missao':
            $post();
            $obj = (string)($in['objetivo'] ?? '');
            if (!isset(OBJETIVOS[$obj]) || in_array($obj, ['jogar_tema', 'vencer_tema', 'enfrentar_chefe', 'vencer_chefe'], true)) {
                falhar('Objetivo inválido.');
            }
            $carta = trim((string)($in['premio_carta'] ?? '')) ?: null;
            if ($carta !== null && !db()->query('SELECT 1 FROM cartas WHERE id = ' . db()->quote($carta))->fetchColumn()) {
                falhar('Carta do prêmio não encontrada.');
            }
            $dados = [admin_texto($in['titulo'] ?? '', 80, 'título'), admin_texto($in['descricao'] ?? '', 255, 'descrição', false), $obj,
                max(1, min(10000, (int)($in['meta'] ?? 1))), max(0, min(1000000, (int)($in['premio_moedas'] ?? 0))), $carta,
                admin_data($in['inicio'] ?? '', false) ?? date('Y-m-d H:i:s'), admin_data($in['fim'] ?? '', false), !isset($in['ativa']) || $in['ativa'] ? 1 : 0];
            if (!empty($in['id'])) {
                db()->prepare('UPDATE missoes SET titulo = ?, descricao = ?, objetivo = ?, meta = ?, premio_moedas = ?, premio_carta = ?, inicio = ?, fim = ?, ativa = ? WHERE id = ? AND evento_id IS NULL')
                    ->execute([...$dados, (int)$in['id']]);
            } else {
                db()->prepare('INSERT INTO missoes (titulo, descricao, objetivo, meta, premio_moedas, premio_carta, inicio, fim, ativa) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute($dados);
            }
            return [];

        case 'apagar_missao':
            $post();
            db()->prepare('DELETE FROM missoes WHERE id = ? AND evento_id IS NULL')->execute([(int)($in['id'] ?? 0)]);
            return [];

        case 'campeonatos':
            return ['campeonatos' => campeonatos_lista()];

        case 'salvar_campeonato':
            $post();
            $ini = admin_data($in['inicio'] ?? '');
            $fim = admin_data($in['fim'] ?? '');
            if ($fim <= $ini) {
                falhar('O fim precisa ser depois do início.');
            }
            $premios = [];
            foreach (array_slice((array)($in['premios'] ?? []), 0, 10) as $p) {
                $carta = trim((string)($p['carta'] ?? '')) ?: null;
                if ($carta !== null && !db()->query('SELECT 1 FROM cartas WHERE id = ' . db()->quote($carta))->fetchColumn()) {
                    falhar("Carta do prêmio não encontrada: $carta");
                }
                $premios[] = ['moedas' => max(0, (int)($p['moedas'] ?? 0)), 'carta' => $carta];
            }
            $dados = [admin_texto($in['nome'] ?? '', 80, 'nome'), admin_texto($in['descricao'] ?? '', 255, 'descrição', false), $ini, $fim, json_encode($premios)];
            if (!empty($in['id'])) {
                db()->prepare("UPDATE campeonatos SET nome = ?, descricao = ?, inicio = ?, fim = ?, premios = ? WHERE id = ? AND status = 'aberto'")
                    ->execute([...$dados, (int)$in['id']]);
            } else {
                db()->prepare('INSERT INTO campeonatos (nome, descricao, inicio, fim, premios) VALUES (?, ?, ?, ?, ?)')->execute($dados);
            }
            return [];

        case 'temporadas': // aba Temporada e Passe: atual, próxima preparada, temas, prêmios e histórico
            require_once __DIR__ . '/../lib/temporada_admin.php';
            return ta_tela();

        case 'salvar_temporada':
            $post();
            require_once __DIR__ . '/../lib/temporada_admin.php';
            return ta_salvar($in);

        case 'apagar_temporada_proxima':
            $post();
            require_once __DIR__ . '/../lib/temporada_admin.php';
            ta_apagar_proxima();
            return [];

        case 'encerrar_temporada': // vira a temporada agora (premia e reinicia os pontos)
            $post();
            require_once __DIR__ . '/../lib/ranqueado.php';
            $t = rq_temporada();
            $pr = rq_encerrar($t['id']);
            return ['premiados' => $pr, 'nova' => rq_temporada()];

        case 'encerrar_campeonato':
            $post();
            return ['premiados' => campeonato_encerrar((int)($in['id'] ?? 0))];

        case 'apagar_campeonato':
            $post();
            db()->prepare('DELETE FROM campeonatos WHERE id = ?')->execute([(int)($in['id'] ?? 0)]);
            return [];
    }
    falhar('Ação desconhecida.', 404);
}, ['resumo', 'estatisticas', 'equilibrio', 'estatisticas_detalhe', 'ajustes', 'atualizacoes', 'compras', 'cartas', 'visuais', 'jogadores', 'eventos', 'eventos_tema', 'missoes', 'campeonatos', 'animes', 'temporadas', 'jogador', 'jogadores_nomes', 'uso_carta', 'mercado', 'configuracoes', 'torneios', 'historia']);

/** Últimas tentativas barradas pela proteção contra trapaça (lib/seguranca.php), com o nome das contas. */
function adm_suspeitas(): array
{
    try {
        $st = db()->query('SELECT s.tipo, s.obs, s.criado, a.nome AS conta, b.nome AS outra FROM suspeitas s
            LEFT JOIN usuarios a ON a.id = s.usuario_id LEFT JOIN usuarios b ON b.id = s.outro_id ORDER BY s.id DESC LIMIT 50');
        return array_map(fn($x) => ['tipo' => $x['tipo'], 'obs' => $x['obs'], 'criado' => (int)$x['criado'], 'conta' => $x['conta'], 'outra' => $x['outra']], $st->fetchAll());
    } catch (PDOException $e) {
        return [];
    }
}
