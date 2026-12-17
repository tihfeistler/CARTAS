<?php
// Configurações do dia a dia pelo painel (aba ⚙️ Configurações): números da economia que antes só mudavam no config.php.
// O valor do painel fica na tabela config_jogo (caminho => valor, ex.: "recompensas.ia_facil.0" => 25) e vale por cima
// do config.php (lib/base.php config() aplica). Sem valor no painel, vale o config.php. Só os caminhos de cj_campos()
// podem ser mudados. Os pacotes de cartas da Loja usam o caminho "pacotes_loja.<id>.preco|qtd_cartas" (api/loja.php).
declare(strict_types=1);

/** Chaves do config.php que o painel pode mudar (as outras nem consultam o banco). */
const CJ_CHAVES = ['recompensas', 'xp', 'mercado', 'venda_repetida', 'login_diario', 'login_diario_extra', 'diarias', 'pacotes_moedas',
    'pagamento', 'ranqueado', 'passe', 'torneio', 'semanal'];

/** Todos os valores do painel (caminho => número), lidos uma vez por requisição. */
function cj_valores(bool $recarregar = false): array
{
    static $v = null;
    if ($v === null || $recarregar) {
        $v = [];
        try {
            foreach (db()->query('SELECT caminho, valor FROM config_jogo') as $r) {
                $v[$r['caminho']] = is_numeric($r['valor']) ? $r['valor'] + 0 : $r['valor'];
            }
        } catch (PDOException $e) {
            $v = []; // instalação antiga, sem a tabela: vale o config.php
        }
    }
    return $v;
}

/** Aplica os valores do painel numa chave do config. */
function cj_aplicar(string $chave, $valor)
{
    if (!is_array($valor)) {
        return $valor;
    }
    foreach (cj_valores() as $caminho => $v) {
        $partes = explode('.', $caminho);
        if (array_shift($partes) !== $chave) {
            continue;
        }
        $ref = &$valor;
        $ok = true;
        foreach ($partes as $i => $p) {
            if (!is_array($ref) || !array_key_exists($p, $ref)) {
                $ok = false;
                break;
            }
            $ref = &$ref[$p];
        }
        if ($ok && !is_array($ref)) {
            $ref = $v;
        }
        unset($ref);
    }
    return $valor;
}

/** Valor do config.php (sem o painel) num caminho. */
function cj_padrao(string $caminho)
{
    static $base = null;
    $base ??= require __DIR__ . '/../config.php';
    $ref = $base;
    foreach (explode('.', $caminho) as $p) {
        if (!is_array($ref) || !array_key_exists($p, $ref)) {
            return null;
        }
        $ref = $ref[$p];
    }
    return $ref;
}

/** Campos editáveis, em grupos: [caminho, rótulo, tipo (int|real), mínimo, máximo]. */
function cj_campos(): array
{
    $g = [];
    $nomesR = ['ia_facil' => 'Batalha fácil', 'ia_normal' => 'Batalha normal', 'ia_dificil' => 'Batalha difícil', 'online' => 'Online ranqueado', 'casual' => 'Online casual'];
    $f = [];
    foreach ($nomesR as $k => $n) {
        $f[] = ["recompensas.$k.0", "$n: vitória", 'int', 0, 10000];
        $f[] = ["recompensas.$k.1", "$n: derrota", 'int', 0, 10000];
    }
    $g[] = ['id' => 'partidas', 'nome' => '🎮 Moedas por partida', 'campos' => $f];
    $g[] = ['id' => 'xp', 'nome' => '⭐ XP e nível', 'campos' => [['xp.vitorias', 'XP por vitória', 'int', 0, 1000], ['xp.derrotas', 'XP por derrota', 'int', 0, 1000],
        ['xp.empates', 'XP por empate', 'int', 0, 1000], ['xp.premio_nivel', 'Moedas ao subir de nível', 'int', 0, 100000]]];
    $f = [];
    try {
        foreach (db()->query('SELECT id, nome, preco, qtd_cartas FROM pacotes ORDER BY ordem') as $p) {
            $f[] = ["pacotes_loja.{$p['id']}.preco", "{$p['nome']}: preço (moedas)", 'int', 1, 1000000, (int)$p['preco']];
            $f[] = ["pacotes_loja.{$p['id']}.qtd_cartas", "{$p['nome']}: cartas no pacote", 'int', 1, 20, (int)$p['qtd_cartas']];
        }
    } catch (PDOException $e) {
    }
    $g[] = ['id' => 'loja', 'nome' => '🃏 Pacotes de cartas da Loja', 'campos' => $f];
    $f = [['pagamento.preco_passe', 'Passe premium (R$)', 'real', 1, 500]];
    foreach (cj_padrao('pacotes_moedas') ?? [] as $i => $p) {
        $f[] = ["pacotes_moedas.$i.preco", "{$p['nome']}: preço (R$)", 'real', 0.5, 1000];
        $f[] = ["pacotes_moedas.$i.moedas", "{$p['nome']}: moedas", 'int', 1, 10000000];
        $f[] = ["pacotes_moedas.$i.bonus", "{$p['nome']}: moedas de bônus", 'int', 0, 10000000];
    }
    $g[] = ['id' => 'dinheiro', 'nome' => '💳 Compras com dinheiro', 'campos' => $f];
    $f = [];
    foreach (cj_padrao('login_diario') ?? [] as $d => $p) {
        $f[] = ["login_diario.$d.moedas", "Dia $d: moedas", 'int', 0, 100000];
    }
    $f[] = ['login_diario_extra.recuperar', 'Preço para recuperar a sequência', 'int', 0, 100000];
    $g[] = ['id' => 'login', 'nome' => '📅 Login diário', 'campos' => $f];
    $f = [];
    foreach (cj_padrao('diarias') ?? [] as $i => $m) {
        $f[] = ["diarias.$i.2", "{$m[3]}: moedas", 'int', 0, 100000];
    }
    $g[] = ['id' => 'diarias', 'nome' => '✅ Missões do dia (valem a partir das missões do dia seguinte)', 'campos' => $f];
    $g[] = ['id' => 'mercado', 'nome' => '🛒 Mercado', 'campos' => [['mercado.taxa', 'Taxa por venda (%)', 'int', 0, 50],
        ['mercado.max_anuncios', 'Anúncios abertos por jogador', 'int', 1, 100], ['mercado.max_trocas', 'Trocas esperando resposta por jogador', 'int', 1, 100],
        ['mercado.preco_max_vezes', 'Preço máximo (vezes o valor de venda)', 'int', 1, 1000], ['mercado.moedas_troca_max', 'Moedas extras numa troca (máximo)', 'int', 0, 1000000]]];
    $f = [];
    foreach (cj_padrao('venda_repetida') ?? [] as $r => $v) {
        $f[] = ["venda_repetida.$r", 'Vender ' . (['epica' => 'Épica', 'lendaria' => 'Lendária', 'mitica' => 'Mítica'][$r] ?? ucfirst($r)) . ' ao jogo', 'int', 0, 1000000];
    }
    $g[] = ['id' => 'repetidas', 'nome' => '♻️ Venda de repetidas (também é o preço mínimo no Mercado)', 'campos' => $f];
    $g[] = ['id' => 'ranqueado', 'nome' => '🏆 Ranqueado', 'campos' => [['ranqueado.dias', 'Dias de uma temporada automática', 'int', 1, 180],
        ['ranqueado.pontos_vitoria', 'Pontos por vitória (rival igual)', 'int', 1, 200], ['ranqueado.pontos_derrota', 'Pontos perdidos na derrota (rival igual)', 'int', 0, 200],
        ['ranqueado.reinicio', 'Reinício dos pontos (0 = todos voltam a 1000, 1 = ninguém volta)', 'real', 0, 1]]];
    $g[] = ['id' => 'passe', 'nome' => '🎟️ Passe da temporada', 'campos' => [['passe.ganho.vitorias', 'Pontos do Passe por vitória', 'int', 0, 1000],
        ['passe.ganho.empates', 'Pontos por empate', 'int', 0, 1000], ['passe.ganho.derrotas', 'Pontos por derrota', 'int', 0, 1000],
        ['passe.moedas_gratis', 'Moedas nos níveis sem prêmio (grátis)', 'int', 0, 100000], ['passe.moedas_premium', 'Moedas nos níveis sem prêmio (premium)', 'int', 0, 100000]]];
    $g[] = ['id' => 'torneio', 'nome' => '🥊 Torneio de fim de semana', 'campos' => [['torneio.inscricao', 'Inscrição (moedas)', 'int', 0, 100000],
        ['torneio.premio_pct', 'Parte das inscrições que vira prêmio (%)', 'int', 0, 100], ['torneio.garantia', 'Prêmio mínimo garantido', 'int', 0, 1000000],
        ['torneio.vagas', 'Vagas (4, 8, 16 ou 32)', 'int', 4, 32], ['torneio.inicio_hora', 'Hora de início (0 a 23, horário de Brasília)', 'int', 0, 23]]];
    $g[] = ['id' => 'semanal', 'nome' => '🏆 Campeonato semanal', 'campos' => [
        ['semanal.ligado', 'Ligado (1 = sim, 0 = não)', 'int', 0, 1],
        ['semanal.hora_ini', 'Pontos valem a partir de (hora, seg a sex)', 'int', 0, 23], ['semanal.hora_fim', 'Pontos valem até (hora)', 'int', 1, 24],
        ['semanal.vagas', 'Classificados para o mata-mata (máximo)', 'int', 2, 1024],
        ['semanal.sabado_horas.0', 'Sábado: hora da 1ª fase', 'int', 0, 23], ['semanal.sabado_horas.1', 'Sábado: hora da 2ª fase', 'int', 0, 23],
        ['semanal.sabado_horas.2', 'Sábado: hora da 3ª fase', 'int', 0, 23], ['semanal.sabado_horas.3', 'Sábado: hora da 4ª fase', 'int', 0, 23],
        ['semanal.domingo_horas.0', 'Domingo: hora das quartas', 'int', 0, 23], ['semanal.domingo_horas.1', 'Domingo: hora da semifinal', 'int', 0, 23],
        ['semanal.domingo_horas.2', 'Domingo: hora da final e 3º lugar', 'int', 0, 23],
        ['semanal.lobby_min', 'Lobby abre quantos minutos antes', 'int', 0, 120], ['semanal.tolerancia_min', 'Tolerância para chegar ao lobby (min)', 'int', 1, 240],
        ['semanal.preparo_seg', 'Tempo para escolher o deck (segundos)', 'int', 0, 600], ['semanal.serie_min', 'MD3: minutos para voltar ao lobby entre partidas', 'int', 1, 120],
        ['semanal.premios.campeao', 'Prêmio do campeão', 'int', 0, 10000000], ['semanal.premios.vice', 'Prêmio do vice', 'int', 0, 10000000],
        ['semanal.premios.terceiro', 'Prêmio do 3º lugar', 'int', 0, 10000000], ['semanal.premios.quarto', 'Prêmio do 4º lugar', 'int', 0, 10000000],
        ['semanal.premios.quartas', 'Prêmio de quem cai nas quartas', 'int', 0, 10000000],
        ['semanal.substitui_torneio', 'Desligar o torneio automático de sáb/dom (1 = sim)', 'int', 0, 1],
        ['semanal.substitui_campeonatos', 'Desligar os campeonatos de pontos corridos (1 = sim)', 'int', 0, 1]]];
    return $g;
}

/** Tudo para a tela: grupos com valor atual, padrão e se foi mudado no painel. */
function cj_tela(): array
{
    $vals = cj_valores(true);
    return array_map(function ($grupo) use ($vals) {
        $grupo['campos'] = array_map(function ($c) use ($vals) {
            $padrao = str_starts_with($c[0], 'pacotes_loja.') ? ($c[5] ?? null) : cj_padrao($c[0]);
            return ['caminho' => $c[0], 'nome' => $c[1], 'tipo' => $c[2], 'min' => $c[3], 'max' => $c[4], 'padrao' => $padrao,
                'valor' => $vals[$c[0]] ?? $padrao, 'mudado' => array_key_exists($c[0], $vals)];
        }, $grupo['campos']);
        return $grupo;
    }, cj_campos());
}

/** Salva: caminho => número, ou '' / null para voltar ao config.php. */
function cj_salvar(array $mudancas, int $admin): int
{
    $campos = [];
    foreach (cj_campos() as $g) {
        foreach ($g['campos'] as $c) {
            $campos[$c[0]] = $c;
        }
    }
    $n = 0;
    foreach ($mudancas as $caminho => $v) {
        $c = $campos[$caminho] ?? null;
        if (!$c) {
            falhar("Configuração desconhecida: $caminho");
        }
        if ($v === null || $v === '') {
            db()->prepare('DELETE FROM config_jogo WHERE caminho = ?')->execute([$caminho]);
            $n++;
            continue;
        }
        if (!is_numeric($v)) {
            falhar("{$c[1]}: use um número.");
        }
        $num = $c[2] === 'int' ? (int)round((float)$v) : round((float)$v, 2);
        if ($num < $c[3] || $num > $c[4]) {
            falhar("{$c[1]}: use um número de {$c[3]} a {$c[4]}.");
        }
        if ($caminho === 'torneio.vagas' && !in_array($num, [4, 8, 16, 32], true)) {
            falhar('Vagas do torneio: use 4, 8, 16 ou 32.');
        }
        db()->prepare('INSERT INTO config_jogo (caminho, valor, admin_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor), admin_id = VALUES(admin_id)')
            ->execute([$caminho, (string)$num, $admin]);
        $n++;
    }
    cj_valores(true);
    return $n;
}
