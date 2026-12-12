<?php
// Ferramenta de imagens dos personagens (imagens.html e prompts.html) e dos fundos do álbum (fundos.html): só para o administrador logado.
// Salva endereços de imagem em img/imagens.json. Arquivos em img/cartas/ têm prioridade.
require __DIR__ . '/../lib/base.php';
require __DIR__ . '/../lib/cartas.php';

api(function (string $acao, array $in, string $metodo) {
    $uid = exigir_admin(); // só o administrador (entre no jogo com a conta de admin; links no painel Admin)
    $arq = __DIR__ . '/../img/imagens.json';
    $urls = is_file($arq) ? (json_decode((string)file_get_contents($arq), true) ?: []) : [];
    switch ($acao) {
        case 'listar':
            $r = [];
            foreach (catalogo() as $c) {
                $r[] = ['id' => $c['id'], 'nome' => $c['nome'], 'versao' => $c['versao'], 'titulo' => $c['titulo'],
                    'busca' => $c['busca'] ?: $c['nome'], 'wiki' => $c['wiki'],
                    'url' => $urls[$c['id']] ?? null, 'imagem' => $c['imagem'], 'baixada' => isset(imagens_baixadas()[$c['id']])];
            }
            $animes = json_decode((string)file_get_contents(__DIR__ . '/../data/cartas.json'), true)['animes'] ?? [];
            return ['cartas' => $r, 'animes' => $animes];

        case 'salvar':
            $ia = imagens_ia();
            foreach ((array)($in['urls'] ?? []) as $id => $url) {
                if (!isset(catalogo()[$id]) || isset($ia[$id])) { // imagem feita por IA não é trocada pela busca
                    continue;
                }
                if ($url === null || $url === '') {
                    unset($urls[$id]);
                } elseif (is_string($url) && preg_match('#^https://[^\s"<>]+$#', $url)) {
                    $urls[$id] = $url;
                }
            }
            if (!is_dir(dirname($arq))) {
                mkdir(dirname($arq), 0775, true);
            }
            file_put_contents($arq, json_encode($urls, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            // Imagens baixadas de um endereço que mudou ficam desatualizadas: precisam ser baixadas de novo.
            $baixadas = imagens_baixadas();
            $pendentes = array_keys(array_filter($urls, fn($u, $id) => ($baixadas[$id] ?? null) !== $u, ARRAY_FILTER_USE_BOTH));
            return ['salvas' => count($urls), 'pendentes' => $pendentes];

        case 'pendentes': // imagens escolhidas que ainda não estão na pasta do jogo
            $feitas = imagens_baixadas();
            return ['pendentes' => array_filter($urls, fn($u, $id) => ($feitas[$id] ?? null) !== $u, ARRAY_FILTER_USE_BOTH)];

        case 'mini_faltam': // miniaturas.html: imagens sem miniatura (servidor sem a extensão GD)
            return ['cartas' => imagem_mini_faltam(), 'gd' => mini_suportado()];
        case 'mini_enviar': // miniatura já feita no navegador (webp, 300 px de largura)
            $bytes = base64_decode((string)($in['dados'] ?? ''), true);
            try {
                imagem_mini_guardar((string)($in['id'] ?? ''), $bytes === false ? '' : $bytes);
            } catch (RuntimeException $e) {
                falhar($e->getMessage());
            }
            return [];
        case 'subir': // o navegador já baixou a imagem e manda os bytes (base64)
            $id = (string)($in['id'] ?? '');
            if (empty($urls[$id]) || $urls[$id] !== ($in['url'] ?? null)) {
                falhar('Esta não é a imagem escolhida para a carta.');
            }
            $bytes = base64_decode((string)($in['dados'] ?? ''), true);
            if ($bytes === false) {
                falhar('Dados inválidos.');
            }
            try {
                return ['arquivo' => imagem_guardar($id, $urls[$id], $bytes, (string)($in['tipo'] ?? ''))];
            } catch (RuntimeException $e) {
                falhar($e->getMessage());
            }

        case 'baixar': // baixa para img/cartas/ as imagens pedidas (ou as que ainda não foram baixadas)
            $baixadas = imagens_baixadas();
            $ids = isset($in['ids']) ? array_map('strval', (array)$in['ids'])
                : array_keys(array_filter($urls, fn($u, $id) => ($baixadas[$id] ?? null) !== $u, ARRAY_FILTER_USE_BOTH));
            $ok = [];
            $erros = [];
            foreach (array_slice($ids, 0, 15) as $id) { // aos poucos, para não estourar o tempo do PHP
                if (empty($urls[$id])) {
                    continue;
                }
                try {
                    $ok[$id] = imagem_baixar($id, $urls[$id]);
                } catch (Throwable $e) {
                    $erros[$id] = $e->getMessage();
                }
            }
            $feitas = imagens_baixadas(true);
            $faltam = count(array_filter($urls, fn($u, $id) => ($feitas[$id] ?? null) !== $u, ARRAY_FILTER_USE_BOTH));
            return ['baixadas' => $ok, 'erros' => $erros, 'faltam' => $faltam];

        // --- Imagens geradas por IA (prompts.html) ---
        case 'prompts': // prompts prontos (data/prompts.json) + imagem atual de cada carta
            $p = json_decode((string)file_get_contents(__DIR__ . '/../data/prompts.json'), true);
            $ia = imagens_ia();
            foreach ($p['prompts'] as &$x) {
                $x['imagem'] = imagem_carta($x['id']);
                $x['feita'] = isset($ia[$x['id']]);
            }
            unset($x);
            return $p;

        case 'enviar': // imagem gerada por IA, já recortada no navegador (680x800)
            $id = (string)($in['id'] ?? '');
            if (!isset(catalogo()[$id])) {
                falhar('Carta não encontrada: ' . $id);
            }
            $bytes = base64_decode((string)($in['dados'] ?? ''), true);
            if ($bytes === false) {
                falhar('Dados inválidos.');
            }
            try {
                imagem_guardar($id, 'ia', $bytes, (string)($in['tipo'] ?? ''));
            } catch (RuntimeException $e) {
                falhar($e->getMessage());
            }
            if (isset($urls[$id])) { // o endereço antigo da busca não vale mais
                unset($urls[$id]);
                file_put_contents($arq, json_encode($urls, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            }
            $ia = imagens_ia();
            $ia[$id] = date('c');
            file_put_contents(__DIR__ . '/../img/cartas/ia.json', json_encode($ia, JSON_PRETTY_PRINT));
            return ['arquivo' => imagem_carta($id), 'feitas' => count($ia)];

        case 'fundos': // fundos das folhas do álbum (fundos.html): um por álbum, com prompt pronto
            require_once __DIR__ . '/../lib/album_fundos.php';
            return ['albuns' => array_map(fn($a) => ['chave' => $a['anime'], 'tipo' => $a['tipo'], 'nome' => $a['nome'],
                'principal' => $a['principal'], 'cartas' => $a['total'], 'arquivo' => alb_slug($a['anime']),
                'fundo' => $a['fundo'], 'prompt' => alb_prompt($a, $a['principal'])], albuns($uid))];

        case 'fundo_enviar': // imagem já recortada no navegador (1500x1000); sem dados = apagar
            require_once __DIR__ . '/../lib/album_fundos.php';
            $chave = (string)($in['chave'] ?? '');
            if (!array_filter(albuns($uid), fn($a) => $a['anime'] === $chave)) {
                falhar('Álbum não encontrado: ' . $chave);
            }
            $bytes = isset($in['dados']) ? base64_decode((string)$in['dados'], true) : null;
            if ($bytes === false) {
                falhar('Dados inválidos.');
            }
            try {
                return ['imagem' => alb_guardar($chave, $bytes, (string)($in['tipo'] ?? ''))];
            } catch (RuntimeException $e) {
                falhar($e->getMessage());
            }
    }
    falhar('Ação desconhecida.', 404);
}, ['listar', 'pendentes', 'prompts', 'fundos']);
