-- Esquema normalizado (MySQL 5.7+ / MariaDB 10.3+, InnoDB, utf8mb4).
-- Un líder tiene muchas personas; cada persona guarda solo la FK al líder y a su comuna/corregimiento.

CREATE TABLE IF NOT EXISTS lideres (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre     VARCHAR(100) NOT NULL,
  token      CHAR(32)     NOT NULL,          -- aleatorio (random_bytes), nunca secuencial
  activo     TINYINT(1)   NOT NULL DEFAULT 1,
  creado_en  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lideres_token (token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catálogo de comunas (22) y corregimientos (15) de Santiago de Cali para la lista desplegable.
CREATE TABLE IF NOT EXISTS ubicaciones (
  id      TINYINT UNSIGNED NOT NULL,
  tipo    ENUM('comuna', 'corregimiento') NOT NULL,
  nombre  VARCHAR(40) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ubicaciones (tipo, nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO ubicaciones (id, tipo, nombre) VALUES
  (1, 'comuna', 'Comuna 1'),   (2, 'comuna', 'Comuna 2'),   (3, 'comuna', 'Comuna 3'),
  (4, 'comuna', 'Comuna 4'),   (5, 'comuna', 'Comuna 5'),   (6, 'comuna', 'Comuna 6'),
  (7, 'comuna', 'Comuna 7'),   (8, 'comuna', 'Comuna 8'),   (9, 'comuna', 'Comuna 9'),
  (10, 'comuna', 'Comuna 10'), (11, 'comuna', 'Comuna 11'), (12, 'comuna', 'Comuna 12'),
  (13, 'comuna', 'Comuna 13'), (14, 'comuna', 'Comuna 14'), (15, 'comuna', 'Comuna 15'),
  (16, 'comuna', 'Comuna 16'), (17, 'comuna', 'Comuna 17'), (18, 'comuna', 'Comuna 18'),
  (19, 'comuna', 'Comuna 19'), (20, 'comuna', 'Comuna 20'), (21, 'comuna', 'Comuna 21'),
  (22, 'comuna', 'Comuna 22'),
  (51, 'corregimiento', 'El Hormiguero'),
  (52, 'corregimiento', 'El Saladito'),
  (53, 'corregimiento', 'Felidia'),
  (54, 'corregimiento', 'Golondrinas'),
  (55, 'corregimiento', 'La Buitrera'),
  (56, 'corregimiento', 'La Castilla'),
  (57, 'corregimiento', 'La Elvira'),
  (58, 'corregimiento', 'La Leonera'),
  (59, 'corregimiento', 'La Paz'),
  (60, 'corregimiento', 'Los Andes'),
  (61, 'corregimiento', 'Montebello'),
  (62, 'corregimiento', 'Navarro'),
  (63, 'corregimiento', 'Pance'),
  (64, 'corregimiento', 'Pichindé'),
  (65, 'corregimiento', 'Villacarmelo');

CREATE TABLE IF NOT EXISTS personas (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  lider_id         INT UNSIGNED NOT NULL,
  nombre_completo  VARCHAR(120) NOT NULL,
  cedula           VARCHAR(10)  NOT NULL,    -- solo números; única para evitar duplicados
  telefono         CHAR(10)     NOT NULL,    -- celular colombiano (3XXXXXXXXX)
  direccion        VARCHAR(150) NOT NULL,
  ubicacion_id     TINYINT UNSIGNED NOT NULL,-- comuna o corregimiento
  correo           VARCHAR(120) NULL,        -- opcional
  creado_en        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_personas_cedula (cedula),
  KEY idx_personas_lider (lider_id),
  KEY idx_personas_ubicacion (ubicacion_id),
  CONSTRAINT fk_personas_lider FOREIGN KEY (lider_id)
    REFERENCES lideres (id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_personas_ubicacion FOREIGN KEY (ubicacion_id)
    REFERENCES ubicaciones (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
