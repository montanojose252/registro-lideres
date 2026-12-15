-- MIGRACIÓN para una base ya desplegada con la versión anterior (personas con lider_id).
-- Ejecútala UNA sola vez en phpMyAdmin → pestaña SQL. Antes, exporta un respaldo de la base.
--
-- Qué hace:
--  1. Agrega a lideres: token_panel (enlace privado) y cupo (5 por defecto).
--  2. Crea eventos, inscripciones, dispositivos e intentos.
--  3. Crea el evento "Evento inicial" (activo) y pasa a él los registros existentes,
--     conservando el líder de cada persona.
--  4. Da a cada persona existente su token_qr y quita personas.lider_id.

-- 1. Líderes
ALTER TABLE lideres
  ADD COLUMN token_panel CHAR(32) NULL AFTER token,
  ADD COLUMN cupo SMALLINT UNSIGNED NOT NULL DEFAULT 5 AFTER token_panel;
UPDATE lideres SET token_panel = LOWER(HEX(RANDOM_BYTES(16))) WHERE token_panel IS NULL;
ALTER TABLE lideres
  MODIFY token_panel CHAR(32) NOT NULL,
  ADD UNIQUE KEY uq_lideres_token_panel (token_panel);

-- 2. Tablas nuevas
CREATE TABLE IF NOT EXISTS eventos (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre     VARCHAR(120) NOT NULL,
  fecha      DATE         NULL,
  activo     TINYINT(1)   NOT NULL DEFAULT 0,
  creado_en  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dispositivos (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  token_hash   CHAR(64)     NOT NULL,
  creado_en    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ultimo_uso   DATETIME     NULL,
  revocado     TINYINT(1)   NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_dispositivos_token (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inscripciones (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  persona_id       INT UNSIGNED NOT NULL,
  lider_id         INT UNSIGNED NOT NULL,
  evento_id        INT UNSIGNED NOT NULL,
  creado_en        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ingreso_en       DATETIME     NULL,
  ingreso_dispositivo_id INT UNSIGNED NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inscripcion_persona_evento (persona_id, evento_id),
  KEY idx_inscripciones_lider_evento (lider_id, evento_id),
  KEY idx_inscripciones_evento (evento_id),
  CONSTRAINT fk_insc_persona FOREIGN KEY (persona_id) REFERENCES personas (id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_insc_lider   FOREIGN KEY (lider_id)   REFERENCES lideres (id)  ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_insc_evento  FOREIGN KEY (evento_id)  REFERENCES eventos (id)  ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_insc_dispositivo FOREIGN KEY (ingreso_dispositivo_id) REFERENCES dispositivos (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS intentos (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tipo       VARCHAR(20)  NOT NULL,
  ip         VARCHAR(45)  NOT NULL,
  creado_en  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_intentos (tipo, ip, creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Evento inicial con los registros actuales (cámbiale el nombre luego desde /admin si quieres)
INSERT INTO eventos (nombre, activo) VALUES ('Evento inicial', 1);
SET @evento := LAST_INSERT_ID();
INSERT INTO inscripciones (persona_id, lider_id, evento_id, creado_en)
  SELECT id, lider_id, @evento, creado_en FROM personas;

-- 4. Personas: token del QR y retiro de lider_id (ahora vive en inscripciones)
ALTER TABLE personas ADD COLUMN token_qr CHAR(32) NULL AFTER correo;
UPDATE personas SET token_qr = LOWER(HEX(RANDOM_BYTES(16))) WHERE token_qr IS NULL;
ALTER TABLE personas
  MODIFY token_qr CHAR(32) NOT NULL,
  ADD UNIQUE KEY uq_personas_token_qr (token_qr);
ALTER TABLE personas DROP FOREIGN KEY fk_personas_lider;
ALTER TABLE personas DROP INDEX idx_personas_lider, DROP COLUMN lider_id;
