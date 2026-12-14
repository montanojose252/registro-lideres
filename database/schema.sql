-- Esquema normalizado (MySQL 5.7+ / MariaDB 10.3+, InnoDB, utf8mb4).
-- Un líder tiene muchas personas; cada persona solo guarda la FK al líder.

CREATE TABLE IF NOT EXISTS lideres (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre     VARCHAR(100) NOT NULL,
  token      CHAR(32)     NOT NULL,          -- aleatorio (random_bytes), nunca secuencial
  activo     TINYINT(1)   NOT NULL DEFAULT 1,
  creado_en  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lideres_token (token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS personas (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  lider_id         INT UNSIGNED NOT NULL,
  nombres          VARCHAR(60)  NOT NULL,
  apellidos        VARCHAR(60)  NOT NULL,
  numero_documento VARCHAR(15)  NOT NULL,    -- único: evita registrar dos veces a la misma persona
  telefono         VARCHAR(16)  NOT NULL,
  correo           VARCHAR(120) NULL,        -- opcional
  creado_en        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_personas_documento (numero_documento),
  KEY idx_personas_lider (lider_id),
  CONSTRAINT fk_personas_lider FOREIGN KEY (lider_id)
    REFERENCES lideres (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
