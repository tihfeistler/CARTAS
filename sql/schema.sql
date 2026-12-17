-- Esquema do banco do jogo de cartas (MySQL 5.7+/MariaDB 10.4+, XAMPP)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS usuarios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(40) NOT NULL UNIQUE,
  email VARCHAR(190) NOT NULL UNIQUE,
  senha_hash VARCHAR(255) NOT NULL,
  moedas INT NOT NULL DEFAULT 0,
  vitorias INT NOT NULL DEFAULT 0,
  derrotas INT NOT NULL DEFAULT 0,
  empates INT NOT NULL DEFAULT 0,
  pontos INT NOT NULL DEFAULT 1000,
  admin TINYINT(1) NOT NULL DEFAULT 0,  -- conta de administrador (painel)
  arena VARCHAR(30) NOT NULL DEFAULT 'aleatoria', -- fundo da partida escolhido (visual)
  verso VARCHAR(30) NOT NULL DEFAULT 'kame',  -- costas das cartas escolhidas (visual)
  avatar VARCHAR(50) NOT NULL DEFAULT 'inicial',  -- bolinha do perfil: inicial, item da Loja ou carta:<id>
  capita_ganha TINYINT(1) NOT NULL DEFAULT 0,
  tutorial_feito TINYINT(1) NOT NULL DEFAULT 0, -- já terminou o tutorial (o prêmio é pago uma vez)  -- já escolheu a Capitã de boas-vindas
  capita_opcoes VARCHAR(255) NULL,  -- as 3 Capitãs sorteadas para escolher (JSON)
  jogos_temporada INT NOT NULL DEFAULT 0,  -- partidas ranqueadas (online) na temporada atual
  visto_em DATETIME NULL,  -- último sinal (para os amigos verem quem está online)
  bloqueado_ate DATETIME NULL,  -- conta bloqueada pelo admin até esta data (2099 = sem data para acabar)
  bloqueio_motivo VARCHAR(255) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Atributos comparáveis das cartas (vêm de data/cartas.json)
CREATE TABLE IF NOT EXISTS atributos (
  id VARCHAR(30) PRIMARY KEY,
  nome VARCHAR(40) NOT NULL,
  unidade VARCHAR(15) NOT NULL DEFAULT '',
  maior_vence TINYINT(1) NOT NULL DEFAULT 1,
  ordem INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cartas (
  id VARCHAR(40) PRIMARY KEY,
  codigo VARCHAR(5) NOT NULL,          -- ex.: 37B (número + grupo)
  grupo CHAR(1) NOT NULL,              -- A..H
  nome VARCHAR(60) NOT NULL,
  versao VARCHAR(60) NULL,             -- fase/forma: Super Saiyajin 2, Mangekyou Sharingan...
  personagem VARCHAR(40) NULL,         -- id da carta base do personagem
  titulo VARCHAR(80) NOT NULL DEFAULT '',
  raridade ENUM('comum','incomum','rara','epica','lendaria','mitica','divina') NOT NULL,
  mestra TINYINT(1) NOT NULL DEFAULT 0, -- vence todas, menos as do grupo A
  descricao VARCHAR(255) NOT NULL DEFAULT '',
  elemento VARCHAR(10) NULL,           -- fogo, vento, terra, raio, agua
  habilidade TEXT NULL,                -- JSON: golpe do personagem (nome, efeito, valor, custo), 1x por partida
  busca VARCHAR(100) NULL,             -- nome para buscar a imagem do personagem (na versão)
  wiki VARCHAR(60) NULL,               -- wiki fandom do anime (para buscar imagens)
  visual JSON NULL,                    -- cores/ícone para a arte gerada
  valores JSON NOT NULL,               -- {"forca": 80, ...}
  ativa TINYINT(1) NOT NULL DEFAULT 1,
  criada_admin TINYINT(1) NOT NULL DEFAULT 0, -- criada no painel (não vem do cartas.json)
  arco VARCHAR(80) NULL,                 -- arco da carta (etiqueta para filtrar, não muda o jogo)
  exclusiva TINYINT(1) NOT NULL DEFAULT 0 -- só sai em evento (prêmio, chefe, loja do evento): fora dos pacotes, do computador e dos álbuns
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS colecao (
  usuario_id INT NOT NULL,
  carta_id VARCHAR(40) NOT NULL,
  quantidade INT NOT NULL DEFAULT 1,
  estrelas TINYINT NOT NULL DEFAULT 1,  -- 1 a 5: cartas evoluídas com repetidas
  obtida_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (usuario_id, carta_id),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  FOREIGN KEY (carta_id) REFERENCES cartas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Um deck por jogador (lista de ids de cartas)
CREATE TABLE IF NOT EXISTS decks (
  usuario_id INT PRIMARY KEY,
  cartas JSON NOT NULL,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pacotes (
  id VARCHAR(30) PRIMARY KEY,
  nome VARCHAR(60) NOT NULL,
  descricao VARCHAR(255) NOT NULL DEFAULT '',
  preco INT NOT NULL,
  qtd_cartas INT NOT NULL,
  chances JSON NOT NULL,               -- {"comum":60,...} por carta
  garantia VARCHAR(10) NULL,           -- raridade mínima de pelo menos 1 carta
  ordem INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS aberturas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT NOT NULL,
  pacote_id VARCHAR(30) NOT NULL,
  cartas JSON NOT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Partidas: contra IA (j2 = NULL) ou online (j2 = outro jogador)
CREATE TABLE IF NOT EXISTS partidas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  modo ENUM('ia','online','sala') NOT NULL,
  nivel_ia ENUM('facil','normal','dificil') NULL,
  j1 INT NOT NULL,
  j2 INT NULL,
  codigo_sala CHAR(6) NULL UNIQUE,
  status ENUM('aguardando','andamento','fim') NOT NULL DEFAULT 'andamento',
  vencedor TINYINT NULL,               -- 0 empate, 1 ou 2
  estado JSON NULL,
  versao INT NOT NULL DEFAULT 0,
  recompensa_paga TINYINT(1) NOT NULL DEFAULT 0,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX (j1, status), INDEX (j2, status),
  FOREIGN KEY (j1) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Fila do modo online (pareamento por pontos)
CREATE TABLE IF NOT EXISTS fila (
  usuario_id INT PRIMARY KEY,
  pontos INT NOT NULL,
  entrou_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  visto_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Painel do administrador: presentes, eventos, missões e campeonatos =====

-- Cartas/moedas enviadas pelo administrador (o jogador vê o aviso no início)
CREATE TABLE IF NOT EXISTS presentes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT NOT NULL,
  carta_id VARCHAR(40) NULL,
  quantidade INT NOT NULL DEFAULT 0,
  moedas INT NOT NULL DEFAULT 0,
  mensagem VARCHAR(255) NOT NULL DEFAULT '',
  visto TINYINT(1) NOT NULL DEFAULT 0,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (usuario_id, visto),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Eventos com prazo: moedas extras nas partidas ou desconto nos pacotes
CREATE TABLE IF NOT EXISTS eventos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(80) NOT NULL,
  descricao VARCHAR(255) NOT NULL DEFAULT '',
  tipo ENUM('moedas','desconto') NOT NULL,
  valor INT NOT NULL,                  -- % de moedas a mais ou % de desconto
  inicio DATETIME NOT NULL,
  fim DATETIME NOT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Missões: objetivo + meta + prêmio (moedas e/ou carta)
CREATE TABLE IF NOT EXISTS missoes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  titulo VARCHAR(80) NOT NULL,
  descricao VARCHAR(255) NOT NULL DEFAULT '',
  objetivo VARCHAR(20) NOT NULL,       -- jogar, vencer, vencer_ia, vencer_online, abrir_pacote
  meta INT NOT NULL,
  premio_moedas INT NOT NULL DEFAULT 0,
  premio_carta VARCHAR(40) NULL,
  inicio DATETIME NOT NULL,
  fim DATETIME NULL,
  ativa TINYINT(1) NOT NULL DEFAULT 1,
  evento_id INT NULL,                  -- missão de um evento temático (eventos_tema)
  premio_fichas INT NOT NULL DEFAULT 0, -- fichas do evento (só em missão de evento)
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS missoes_progresso (
  usuario_id INT NOT NULL,
  missao_id INT NOT NULL,
  progresso INT NOT NULL DEFAULT 0,
  resgatada TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (usuario_id, missao_id),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  FOREIGN KEY (missao_id) REFERENCES missoes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Campeonatos em pontos corridos: partidas online/sala entre inscritos contam (vitória 3, empate 1)
CREATE TABLE IF NOT EXISTS campeonatos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(80) NOT NULL,
  descricao VARCHAR(255) NOT NULL DEFAULT '',
  inicio DATETIME NOT NULL,
  fim DATETIME NOT NULL,
  premios JSON NOT NULL,               -- [{"moedas":1000,"carta":"goku"}, ...] por colocação
  status ENUM('aberto','encerrado') NOT NULL DEFAULT 'aberto',
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS campeonato_jogadores (
  campeonato_id INT NOT NULL,
  usuario_id INT NOT NULL,
  pontos INT NOT NULL DEFAULT 0,
  vitorias INT NOT NULL DEFAULT 0,
  empates INT NOT NULL DEFAULT 0,
  derrotas INT NOT NULL DEFAULT 0,
  PRIMARY KEY (campeonato_id, usuario_id),
  FOREIGN KEY (campeonato_id) REFERENCES campeonatos(id) ON DELETE CASCADE,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Prêmio de álbum (todas as cartas de um anime) já resgatado
CREATE TABLE IF NOT EXISTS albuns_resgatados (
  usuario_id INT NOT NULL,
  anime VARCHAR(80) NOT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (usuario_id, anime),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Missões diárias automáticas (sorteadas por jogador a cada dia). objetivo 'bau' = completar as outras.
CREATE TABLE IF NOT EXISTS diarias (
  usuario_id INT NOT NULL,
  dia DATE NOT NULL,
  idx TINYINT NOT NULL,
  objetivo VARCHAR(20) NOT NULL,
  texto VARCHAR(80) NOT NULL,
  meta INT NOT NULL,
  premio INT NOT NULL,
  progresso INT NOT NULL DEFAULT 0,
  resgatada TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (usuario_id, dia, idx),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Itens visuais comprados na Loja (arenas, versos e avatares). Os gratuitos não precisam de linha aqui.
CREATE TABLE IF NOT EXISTS visuais (
  usuario_id INT NOT NULL,
  tipo VARCHAR(10) NOT NULL,           -- arena, verso ou avatar
  item VARCHAR(30) NOT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (usuario_id, tipo, item),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Arenas, versos e avatares (itens visuais). O instalar.php cria os do config.php, e o painel admin cria, edita e desativa.
CREATE TABLE IF NOT EXISTS itens_visuais (
  tipo VARCHAR(10) NOT NULL,            -- arena ou verso
  id VARCHAR(30) NOT NULL,
  nome VARCHAR(60) NOT NULL,
  anime VARCHAR(80) NULL,
  icone VARCHAR(16) NOT NULL DEFAULT '',
  preco INT NOT NULL DEFAULT 0,         -- 0 = grátis para todos
  cor1 VARCHAR(9) NOT NULL DEFAULT '#7c3aed',  -- desenho de reserva (quando não há desenho pronto nem imagem)
  cor2 VARCHAR(9) NOT NULL DEFAULT '#0f172a',
  ordem INT NOT NULL DEFAULT 0,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  criado_admin TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (tipo, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Ranqueado: temporadas e o resultado de cada jogador no fim delas
CREATE TABLE IF NOT EXISTS temporadas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(60) NOT NULL,
  inicio DATETIME NOT NULL,
  fim DATETIME NOT NULL,
  encerrada TINYINT(1) NOT NULL DEFAULT 0,
  planejada TINYINT(1) NOT NULL DEFAULT 0,  -- próxima temporada preparada no painel (começa quando a atual acabar)
  dias INT NULL,                            -- duração da planejada (dias, contados de quando ela começar)
  tema TEXT NULL,                           -- tema do Passe escolhido no painel (JSON), vazio = rodízio do config.php
  premios TEXT NULL,                        -- prêmios por divisão escolhidos no painel (JSON), vazio = config.php
  trilhas TEXT NULL                         -- prêmios por nível do Passe escolhidos no painel (JSON {g,p}), vazio = config.php
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS temporada_resultados (
  temporada_id INT NOT NULL,
  usuario_id INT NOT NULL,
  pontos INT NOT NULL,
  divisao VARCHAR(20) NOT NULL,
  posicao INT NOT NULL,
  PRIMARY KEY (temporada_id, usuario_id),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Mercado entre jogadores: a cópia anunciada sai da coleção e fica guardada até vender ou cancelar
CREATE TABLE IF NOT EXISTS mercado (
  id INT AUTO_INCREMENT PRIMARY KEY,
  vendedor_id INT NOT NULL,
  carta_id VARCHAR(40) NOT NULL,
  preco INT NOT NULL,
  status ENUM('aberto','vendido','cancelado') NOT NULL DEFAULT 'aberto',
  comprador_id INT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fechado_em DATETIME NULL,
  INDEX (status, carta_id),
  INDEX (vendedor_id, status),
  FOREIGN KEY (vendedor_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Trocas: carta por carta (+ moedas opcionais de quem propõe), que também ficam guardadas até a resposta
CREATE TABLE IF NOT EXISTS trocas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  de_id INT NOT NULL,
  para_id INT NOT NULL,
  carta_dou VARCHAR(40) NOT NULL,
  carta_quero VARCHAR(40) NOT NULL,
  moedas INT NOT NULL DEFAULT 0,
  status ENUM('pendente','aceita','recusada','cancelada') NOT NULL DEFAULT 'pendente',
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fechado_em DATETIME NULL,
  INDEX (para_id, status),
  INDEX (de_id, status),
  FOREIGN KEY (de_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  FOREIGN KEY (para_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Modo história: fases vencidas por anime (a 1ª vitória em cada fase paga o prêmio)
CREATE TABLE IF NOT EXISTS historia_progresso (
  usuario_id INT NOT NULL,
  anime VARCHAR(100) NOT NULL,
  fase TINYINT NOT NULL,
  estrelas TINYINT NOT NULL DEFAULT 1,
  vencida_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (usuario_id, anime, fase),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Anime da semana (segunda a domingo, horário de Brasília): pacote temático e mais chance nos pacotes
CREATE TABLE IF NOT EXISTS destaques (
  semana VARCHAR(10) PRIMARY KEY,
  anime VARCHAR(100) NOT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Perfil: números acumulados, uso de cada carta e conquistas resgatadas
CREATE TABLE IF NOT EXISTS perfil_stats (
  usuario_id INT PRIMARY KEY,
  partidas INT NOT NULL DEFAULT 0,
  golpes INT NOT NULL DEFAULT 0,
  rodadas INT NOT NULL DEFAULT 0,
  sequencia INT NOT NULL DEFAULT 0,
  melhor_sequencia INT NOT NULL DEFAULT 0,
  max_pontos INT NOT NULL DEFAULT 0,
  perfeitas INT NOT NULL DEFAULT 0,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS perfil_cartas (
  usuario_id INT NOT NULL,
  carta_id VARCHAR(40) NOT NULL,
  partidas INT NOT NULL DEFAULT 0,
  rodadas INT NOT NULL DEFAULT 0,
  PRIMARY KEY (usuario_id, carta_id),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS conquistas (
  usuario_id INT NOT NULL,
  conquista VARCHAR(30) NOT NULL,
  nivel TINYINT NOT NULL,
  resgatada_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (usuario_id, conquista, nivel),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Vários decks por jogador: espaços com nome. O deck ativo também fica copiado na tabela decks (usada nas partidas).
CREATE TABLE IF NOT EXISTS decks_salvos (
  usuario_id INT NOT NULL,
  slot TINYINT NOT NULL,
  nome VARCHAR(24) NOT NULL,
  cartas JSON NOT NULL,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (usuario_id, slot),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Missões de nível: liberam ao chegar ao nível (config missoes_nivel), o progresso conta a partir daí
CREATE TABLE IF NOT EXISTS missoes_nivel (
  usuario_id INT NOT NULL,
  missao VARCHAR(20) NOT NULL,
  progresso INT NOT NULL DEFAULT 0,
  resgatada TINYINT(1) NOT NULL DEFAULT 0,
  liberada_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (usuario_id, missao),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Estatísticas de balanceamento (painel do administrador): uma linha por partida e uma por rodada
CREATE TABLE IF NOT EXISTS stat_partidas (
  partida_id INT PRIMARY KEY,
  criado DATETIME NOT NULL,
  modo VARCHAR(12) NOT NULL,
  nivel VARCHAR(10) NULL,
  vencedor TINYINT NOT NULL,
  motivo VARCHAR(12) NULL,
  rodadas INT NOT NULL DEFAULT 0,
  humano1 TINYINT(1) NOT NULL DEFAULT 1,
  humano2 TINYINT(1) NOT NULL DEFAULT 0,
  deck1 TEXT NULL,
  deck2 TEXT NULL,
  completa TINYINT(1) NOT NULL DEFAULT 1,
  comecou TINYINT NULL,
  INDEX (criado), INDEX (modo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS stat_rodadas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  partida_id INT NOT NULL,
  criado DATETIME NOT NULL,
  modo VARCHAR(12) NOT NULL,
  carta1 VARCHAR(40) NOT NULL,
  carta2 VARCHAR(40) NOT NULL,
  atributo VARCHAR(20) NOT NULL,
  escolheu TINYINT NOT NULL,
  vencedor TINYINT NOT NULL,
  humano1 TINYINT(1) NOT NULL DEFAULT 1,
  humano2 TINYINT(1) NOT NULL DEFAULT 0,
  golpes TEXT NULL,
  motivo VARCHAR(10) NULL,
  bonus VARCHAR(160) NULL,
  INDEX (criado), INDEX (modo), INDEX (partida_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Amigos: pedido (pendente) e amizade (aceito). "de" pediu para "para".
CREATE TABLE IF NOT EXISTS amigos (
  de INT NOT NULL,
  para INT NOT NULL,
  status ENUM('pendente','aceito') NOT NULL DEFAULT 'pendente',
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (de, para),
  INDEX (para, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Convite direto para uma Sala (vale alguns minutos e é apagado depois de 1 dia)
CREATE TABLE IF NOT EXISTS convites (
  id INT AUTO_INCREMENT PRIMARY KEY,
  de INT NOT NULL,
  para INT NOT NULL,
  partida_id INT NOT NULL,
  recusado TINYINT(1) NOT NULL DEFAULT 0,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (para), INDEX (partida_id), INDEX (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Chat rápido da partida (número da frase pronta). Apagado quando a partida acaba.
CREATE TABLE IF NOT EXISTS chat (
  id INT AUTO_INCREMENT PRIMARY KEY,
  partida_id INT NOT NULL,
  lado TINYINT NOT NULL,
  msg TINYINT NOT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (partida_id, id), INDEX (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Passe da temporada: pontos, se comprou a trilha premium e os prêmios já resgatados (lista JSON como "g5", "p10")
CREATE TABLE IF NOT EXISTS passe (
  usuario_id INT NOT NULL,
  temporada_id INT NOT NULL,
  pontos INT NOT NULL DEFAULT 0,
  premium TINYINT(1) NOT NULL DEFAULT 0,
  resgatados TEXT NULL,
  PRIMARY KEY (usuario_id, temporada_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Torneio de fim de semana (horários em segundos Unix, para não depender do fuso do banco)
CREATE TABLE IF NOT EXISTS torneios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  sabado DATE NOT NULL UNIQUE,
  status VARCHAR(12) NOT NULL DEFAULT 'inscricoes',
  rodada TINYINT NOT NULL DEFAULT 0,
  inicio INT NOT NULL,
  nome VARCHAR(60) NULL,                 -- torneio especial criado no painel (data própria)
  inscricao INT NULL,                    -- inscrição própria do torneio especial (vazio = a do config)
  especial TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS torneio_inscritos (
  torneio_id INT NOT NULL,
  usuario_id INT NOT NULL,
  pago INT NULL,                         -- moedas pagas na inscrição (devolvidas se o torneio for cancelado)
  PRIMARY KEY (torneio_id, usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Lugares da chave: uma conta ou um rival automático (bot_nome)
CREATE TABLE IF NOT EXISTS torneio_jogadores (
  torneio_id INT NOT NULL,
  slot TINYINT NOT NULL,
  usuario_id INT NULL,
  bot_nome VARCHAR(40) NULL,
  bot_pontos INT NOT NULL DEFAULT 1000,
  PRIMARY KEY (torneio_id, slot)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS torneio_jogos (
  torneio_id INT NOT NULL,
  rodada TINYINT NOT NULL,
  jogo TINYINT NOT NULL,
  a TINYINT NOT NULL,
  b TINYINT NOT NULL,
  vencedor TINYINT NULL,
  partida_id INT NULL,
  pronto_a INT NULL,
  pronto_b INT NULL,
  wo TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (torneio_id, rodada, jogo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Ajustes de balanceamento feitos no painel (atributos e golpe de uma carta). O último ajuste não desfeito de cada
-- carta e campo vale por cima do cartas.json (o instalar.php reaplica). "criado" usa o mesmo relógio das estatísticas.
CREATE TABLE IF NOT EXISTS carta_ajustes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  carta_id VARCHAR(40) NOT NULL,
  campo VARCHAR(20) NOT NULL,
  antes INT NOT NULL,
  depois INT NOT NULL,
  motivo VARCHAR(200) NOT NULL DEFAULT '',
  admin_id INT NULL,
  criado DATETIME NOT NULL,
  desfeito TINYINT(1) NOT NULL DEFAULT 0,
  atualizacao_id INT NULL,
  INDEX (carta_id, campo), INDEX (criado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Compras com dinheiro (Passe premium) pelo Mercado Pago. status: pendente, aprovado, recusado, expirado.
-- liberado_por = admin que liberou à mão (sem pagamento pelo jogo).
CREATE TABLE IF NOT EXISTS compras (
  id INT AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT NOT NULL,
  produto VARCHAR(20) NOT NULL,
  temporada_id INT NOT NULL,
  valor DECIMAL(10,2) NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'pendente',
  referencia VARCHAR(60) NOT NULL UNIQUE,
  mp_preferencia VARCHAR(80) NULL,
  mp_link VARCHAR(300) NULL,
  mp_pagamento VARCHAR(40) NULL,
  liberado_por INT NULL,
  obs VARCHAR(200) NULL,
  criado INT NOT NULL,
  atualizado INT NOT NULL,
  INDEX (usuario_id), INDEX (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Atualizações (notas de balanceamento): o admin planeja ajustes de cartas com data para entrar em vigor.
-- status: rascunho (só o admin vê), agendada (jogadores já veem o aviso e as notas), aplicada, cancelada.
-- vigor = momento (Unix) em que os ajustes passam a valer.
CREATE TABLE IF NOT EXISTS atualizacoes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  titulo VARCHAR(80) NOT NULL,
  notas TEXT NOT NULL,
  vigor INT NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'rascunho',
  admin_id INT NULL,
  criado DATETIME NOT NULL,
  aplicada DATETIME NULL,
  INDEX (status, vigor)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Mudanças planejadas de cada atualização (antes = valor quando foi planejada, e na aplicação vira o valor daquele momento).
CREATE TABLE IF NOT EXISTS atualizacao_itens (
  id INT AUTO_INCREMENT PRIMARY KEY,
  atualizacao_id INT NOT NULL,
  carta_id VARCHAR(40) NOT NULL,
  campo VARCHAR(20) NOT NULL,
  antes INT NOT NULL,
  depois INT NOT NULL,
  motivo VARCHAR(200) NOT NULL DEFAULT '',
  UNIQUE (atualizacao_id, carta_id, campo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Proteção contra quem tenta adivinhar senhas e contra criar contas em massa (lib/seguranca.php).
-- tipo: falha (login errado) ou cadastro. Linhas antigas são apagadas sozinhas.
CREATE TABLE IF NOT EXISTS tentativas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tipo VARCHAR(10) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  login VARCHAR(100) NOT NULL DEFAULT '',
  criado INT NOT NULL,
  INDEX (tipo, ip, criado), INDEX (tipo, login, criado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Prêmio de login diário: sequência de 7 dias (lib/login_diario.php). dia = posição na sequência (1..7) do último resgate.
CREATE TABLE IF NOT EXISTS login_diario (
  usuario_id INT PRIMARY KEY,
  ultimo DATE NOT NULL,
  dia TINYINT NOT NULL DEFAULT 1,
  total INT NOT NULL DEFAULT 0,
  semanas INT NOT NULL DEFAULT 0,
  sequencia INT NOT NULL DEFAULT 0,
  recuperado DATE NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Eventos temáticos programados pelo admin: datas, animes, pacote próprio, bônus e missões =====
-- As missões do evento ficam na tabela missoes (coluna evento_id), com as datas do evento.
CREATE TABLE IF NOT EXISTS eventos_tema (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(80) NOT NULL,
  descricao VARCHAR(255) NOT NULL DEFAULT '',
  animes TEXT NULL,                        -- lista JSON de animes (vazia = evento geral)
  emblema VARCHAR(16) NOT NULL DEFAULT '',
  cor VARCHAR(7) NOT NULL DEFAULT '#8a5cff',
  inicio DATETIME NOT NULL,
  fim DATETIME NOT NULL,
  publicado TINYINT(1) NOT NULL DEFAULT 0, -- rascunho (0) ou programado (1)
  aviso_dias INT NOT NULL DEFAULT 3,       -- quantos dias antes os jogadores veem o anúncio
  bonus_moedas INT NOT NULL DEFAULT 0,     -- % de moedas ao vencer com 3+ cartas dos animes (ou em toda vitória, se geral)
  chance_pacotes INT NOT NULL DEFAULT 0,   -- % de cada carta dos pacotes normais virar uma dos animes
  pacote TINYINT(1) NOT NULL DEFAULT 0,
  pacote_nome VARCHAR(80) NOT NULL DEFAULT '',
  pacote_preco INT NOT NULL DEFAULT 400,
  pacote_qtd INT NOT NULL DEFAULT 5,
  pacote_chance INT NOT NULL DEFAULT 70,   -- % de cada carta do pacote ser dos animes
  pacote_garantia VARCHAR(10) NOT NULL DEFAULT 'rara',
  final_moedas INT NOT NULL DEFAULT 0,     -- prêmio por completar todas as missões do evento
  final_carta VARCHAR(40) NULL,
  final_item VARCHAR(45) NULL,             -- item visual do prêmio final (tipo:id), ex.: avatar:an-naruto
  crossover TINYINT(1) NOT NULL DEFAULT 0, -- selo de crossover (junta até 12 animes/desenhos)
  ficha_nome VARCHAR(30) NOT NULL DEFAULT '', -- moeda própria do evento (vazio = Fichas)
  ficha_emblema VARCHAR(8) NOT NULL DEFAULT '',
  criado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (inicio), KEY (fim)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS evento_final (
  usuario_id INT NOT NULL,
  evento_id INT NOT NULL,
  criado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (usuario_id, evento_id),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Crossover: chefes com regras próprias, fichas do evento e loja do evento (tudo criado no painel) =====
-- Qualquer evento temático pode ter chefes e loja. A coluna "crossover" (coluna em eventos_tema) só muda o selo e deixa juntar até 12 animes.
CREATE TABLE IF NOT EXISTS evento_chefes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  evento_id INT NOT NULL,
  ordem INT NOT NULL DEFAULT 0,
  nome VARCHAR(80) NOT NULL,
  lider VARCHAR(40) NOT NULL,              -- carta que aparece como o chefe (vai sempre no deck dele)
  intro VARCHAR(255) NOT NULL DEFAULT '',  -- fala antes da partida
  derrota VARCHAR(255) NOT NULL DEFAULT '',-- fala quando perde
  nivel VARCHAR(10) NOT NULL DEFAULT 'normal',
  estrelas TINYINT NOT NULL DEFAULT 1,     -- nível de estrelas das cartas do chefe (1 = normal, 6 = 5★)
  deck TEXT NULL,                          -- JSON: cartas escolhidas (o resto completa sozinho)
  regras TEXT NULL,                        -- JSON: [{tipo, atributo, valor, nome, anime?}] (mesmos tipos do Modo História + forte)
  entrada TEXT NULL,                       -- JSON: {animes, classes, raridade_max, elementos, minimo}: que deck o jogador pode usar
  tentativas_dia INT NOT NULL DEFAULT 0,   -- 0 = sem limite
  em_ordem TINYINT(1) NOT NULL DEFAULT 0,  -- só libera depois de vencer o chefe anterior
  premio_moedas INT NOT NULL DEFAULT 0,    -- 1ª vitória
  premio_carta VARCHAR(40) NULL,
  premio_item VARCHAR(45) NULL,
  premio_fichas INT NOT NULL DEFAULT 0,
  fichas_vitoria INT NOT NULL DEFAULT 0,   -- cada vitória depois da 1ª
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  KEY (evento_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS evento_chefe_prog (
  usuario_id INT NOT NULL,
  chefe_id INT NOT NULL,
  vitorias INT NOT NULL DEFAULT 0,
  derrotas INT NOT NULL DEFAULT 0,
  estrelas TINYINT NOT NULL DEFAULT 0,     -- melhor resultado (1 a 3)
  dia DATE NULL,                           -- tentativas contadas neste dia
  tentativas INT NOT NULL DEFAULT 0,
  primeira DATETIME NULL,                  -- quando venceu pela 1ª vez
  PRIMARY KEY (usuario_id, chefe_id),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS evento_fichas (
  usuario_id INT NOT NULL,
  evento_id INT NOT NULL,
  saldo INT NOT NULL DEFAULT 0,
  ganhas INT NOT NULL DEFAULT 0,
  PRIMARY KEY (usuario_id, evento_id),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS evento_loja (
  id INT AUTO_INCREMENT PRIMARY KEY,
  evento_id INT NOT NULL,
  ordem INT NOT NULL DEFAULT 0,
  tipo VARCHAR(10) NOT NULL,               -- carta, item (arena/verso/avatar) ou moedas
  ref VARCHAR(45) NULL,                    -- id da carta ou tipo:id do item
  qtd INT NOT NULL DEFAULT 1,              -- cópias da carta ou quantidade de moedas
  preco INT NOT NULL,                      -- em fichas do evento
  limite INT NOT NULL DEFAULT 1,           -- por jogador (0 = sem limite)
  KEY (evento_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Aba "Evento" da Loja (moedas normais): pacotes do evento e arenas/versos/avatares à venda só durante o evento
CREATE TABLE IF NOT EXISTS evento_pacotes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  evento_id INT NOT NULL,
  ordem INT NOT NULL DEFAULT 0,
  nome VARCHAR(80) NOT NULL,
  descricao VARCHAR(255) NOT NULL DEFAULT '',
  preco INT NOT NULL DEFAULT 400,
  qtd INT NOT NULL DEFAULT 5,
  garantia VARCHAR(10) NOT NULL DEFAULT 'rara',
  chance INT NOT NULL DEFAULT 70,          -- % de cada carta ser dos animes (100 = só cartas dos animes)
  animes TEXT NULL,                        -- JSON (vazio = os animes do evento)
  KEY (evento_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS evento_visuais (
  evento_id INT NOT NULL,
  tipo VARCHAR(10) NOT NULL,               -- arena, verso ou avatar
  item VARCHAR(30) NOT NULL,
  preco INT NOT NULL,                      -- moedas (vale também para item "só como prêmio")
  ordem INT NOT NULL DEFAULT 0,
  PRIMARY KEY (evento_id, tipo, item)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS evento_loja_compras (
  usuario_id INT NOT NULL,
  item_id INT NOT NULL,
  qtd INT NOT NULL DEFAULT 0,
  PRIMARY KEY (usuario_id, item_id),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Animes e partes (arcos): cada parte é um anime separado (Naruto Clássico, Naruto Shippuden...) =====
-- Dados de um anime criado ou ajustado no painel: série, parte, visual das cartas novas e data de lançamento.
CREATE TABLE IF NOT EXISTS animes (
  nome VARCHAR(80) PRIMARY KEY,            -- igual ao campo titulo das cartas
  serie VARCHAR(80) NOT NULL DEFAULT '',   -- agrupa as partes (ex.: Naruto)
  parte VARCHAR(80) NOT NULL DEFAULT '',   -- ex.: Clássico, Shippuden, Dressrosa
  emblema VARCHAR(16) NOT NULL DEFAULT '',
  cor1 VARCHAR(7) NOT NULL DEFAULT '',
  cor2 VARCHAR(7) NOT NULL DEFAULT '',
  sexto VARCHAR(30) NOT NULL DEFAULT '',   -- nome do 6º atributo (Chakra, Haki...)
  lancamento DATETIME NULL,                -- antes disso as cartas não aparecem para os jogadores
  criado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Animes renomeados no painel: o instalar.php aplica de novo por cima do cartas.json
CREATE TABLE IF NOT EXISTS anime_renomes (
  antigo VARCHAR(80) PRIMARY KEY,
  novo VARCHAR(80) NOT NULL,
  criado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Cartas do cartas.json movidas para outra parte (anime) ou com a Capitã trocada no painel: o instalar.php aplica de novo
CREATE TABLE IF NOT EXISTS carta_partes (
  carta_id VARCHAR(60) PRIMARY KEY,
  titulo VARCHAR(80) NOT NULL,
  mestra TINYINT(1) NULL,                -- Capitã marcada ou tirada no painel (vazio = a do cartas.json)
  criado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Grupos (organizações) das cartas trocados no painel: valem por cima do data/grupos.json, também depois do instalar.php
CREATE TABLE IF NOT EXISTS carta_tags (
  carta_id VARCHAR(60) PRIMARY KEY,
  tags VARCHAR(500) NOT NULL,            -- JSON: lista de grupos, por exemplo Akatsuki e Vila da Folha
  criado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Limite de requisições por conta e por endereço (lib/seguranca.php seg_limite). Tabela na memória: zera quando o MySQL reinicia.
CREATE TABLE IF NOT EXISTS limites (
  chave VARCHAR(60) PRIMARY KEY,
  janela INT NOT NULL,
  n INT NOT NULL
) ENGINE=MEMORY;

-- Endereços de onde cada conta jogou (por dia). Contas que dividem endereço não negociam entre si nem se enfrentam no Online.
CREATE TABLE IF NOT EXISTS usuario_ips (
  usuario_id INT NOT NULL,
  ip VARCHAR(45) NOT NULL,
  visto DATE NOT NULL,
  PRIMARY KEY (usuario_id, ip),
  INDEX (ip)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tentativas barradas pela proteção contra trapaça (o admin vê na aba de compras e segurança).
CREATE TABLE IF NOT EXISTS suspeitas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tipo VARCHAR(20) NOT NULL,
  usuario_id INT NOT NULL,
  outro_id INT NULL,
  obs VARCHAR(255) NOT NULL DEFAULT '',
  criado INT NOT NULL,
  INDEX (criado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Passe de Iniciante (lib/iniciante.php): etapas e missões de primeiros passos até o nível 10 =====
-- chave 'inicio' = a conta entrou no passe (resgatada 1 = formatura concluída), 'e<N>' = baú da etapa N,
-- o resto = id da missão (config iniciante). opcoes guarda as cartas sorteadas para a escolha final.
CREATE TABLE IF NOT EXISTS iniciante (
  usuario_id INT NOT NULL,
  chave VARCHAR(20) NOT NULL,
  progresso INT NOT NULL DEFAULT 0,
  resgatada TINYINT(1) NOT NULL DEFAULT 0,
  opcoes JSON NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (usuario_id, chave),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Código de recuperação de senha gerado pelo admin (aba Jogadores): vale 24 h e uma vez só
CREATE TABLE IF NOT EXISTS senha_codigos (
  usuario_id INT PRIMARY KEY,
  codigo_hash VARCHAR(255) NOT NULL,
  expira DATETIME NOT NULL,
  criado_por INT NULL,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Números do dia a dia mudados no painel (aba Configurações), por cima do config.php. Caminho = chave.subchave (ex.: recompensas.ia_facil.0)
CREATE TABLE IF NOT EXISTS config_jogo (
  caminho VARCHAR(120) PRIMARY KEY,
  valor VARCHAR(40) NOT NULL,
  admin_id INT NULL,
  atualizado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Modo História pelo painel (aba História): intro, derrota e regras de um anime por cima de data/historia.json (dados = JSON)
CREATE TABLE IF NOT EXISTS historia_ajustes (
  anime VARCHAR(120) PRIMARY KEY,
  dados TEXT NOT NULL,
  admin_id INT NULL,
  atualizado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Campeonato semanal (lib/semanal.php): pontos de segunda a sexta (19h-22h, Online) e mata-mata no sábado e domingo.
CREATE TABLE IF NOT EXISTS semanal (
  semana DATE PRIMARY KEY,               -- segunda-feira da semana
  status VARCHAR(12) NOT NULL DEFAULT 'pontos',  -- pontos, mata, fim, cancelado
  fase TINYINT NOT NULL DEFAULT 0,
  plano TEXT NULL,                       -- fases do mata-mata (JSON: nome, dia, prazo, vitórias necessárias)
  campeao INT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS semanal_pontos (
  semana DATE NOT NULL,
  usuario_id INT NOT NULL,
  pontos INT NOT NULL DEFAULT 0,
  vitorias INT NOT NULL DEFAULT 0,
  empates INT NOT NULL DEFAULT 0,
  derrotas INT NOT NULL DEFAULT 0,
  jogos INT NOT NULL DEFAULT 0,
  ultimo INT NOT NULL DEFAULT 0,         -- última partida que contou (desempate: quem chegou antes)
  PRIMARY KEY (semana, usuario_id),
  KEY (semana, pontos)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS semanal_classificados (
  semana DATE NOT NULL,
  usuario_id INT NOT NULL,
  posicao INT NOT NULL,
  pontos INT NOT NULL DEFAULT 0,
  PRIMARY KEY (semana, usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Confrontos do mata-mata (b vazio = passou direto). Domingo é melhor de 3: vit_a/vit_b contam a série.
-- pronto_a/pronto_b = última vez que cada um estava no lobby do campeonato.
CREATE TABLE IF NOT EXISTS semanal_jogos (
  semana DATE NOT NULL,
  fase TINYINT NOT NULL,
  jogo SMALLINT NOT NULL,
  a INT NOT NULL,
  b INT NULL,
  vencedor INT NULL,
  vit_a TINYINT NOT NULL DEFAULT 0,
  vit_b TINYINT NOT NULL DEFAULT 0,
  partida_id INT NULL,
  pronto_a INT NULL,
  pronto_b INT NULL,
  wo TINYINT(1) NOT NULL DEFAULT 0,
  terceiro TINYINT(1) NOT NULL DEFAULT 0,  -- disputa do 3º lugar
  horario INT NOT NULL DEFAULT 0,        -- hora marcada (Unix). Na série MD3, o fim da partida anterior
  inicio INT NULL,                       -- os dois chegaram ao lobby: a partida começa nesta hora (2 min para o deck)
  PRIMARY KEY (semana, fase, jogo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
