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
  raridade ENUM('comum','incomum','rara','epica','lendaria') NOT NULL,
  mestra TINYINT(1) NOT NULL DEFAULT 0, -- vence todas, menos as do grupo A
  descricao VARCHAR(255) NOT NULL DEFAULT '',
  elemento VARCHAR(10) NULL,           -- fogo, vento, terra, raio, agua
  habilidade TEXT NULL,                -- JSON: golpe do personagem (nome, efeito, valor, custo), 1x por partida
  busca VARCHAR(100) NULL,             -- nome para buscar a imagem do personagem (na versão)
  wiki VARCHAR(60) NULL,               -- wiki fandom do anime (para buscar imagens)
  visual JSON NULL,                    -- cores/ícone para a arte gerada
  valores JSON NOT NULL,               -- {"forca": 80, ...}
  ativa TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS colecao (
  usuario_id INT NOT NULL,
  carta_id VARCHAR(40) NOT NULL,
  quantidade INT NOT NULL DEFAULT 1,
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
