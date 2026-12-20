-- Esquema normalizado (MySQL 5.7+ / MariaDB 10.3+, InnoDB, utf8mb4). Instalación NUEVA.
-- Si ya tienes la base desplegada con la versión anterior, usa database/migracion_002_eventos_ingresos.sql.
--
-- lideres 1─N inscripciones N─1 personas      (un líder inscribe personas en cada evento, con cupo)
-- eventos 1─N inscripciones                    (el ingreso se marca en la inscripción de ese evento)

CREATE TABLE IF NOT EXISTS lideres (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre       VARCHAR(100) NOT NULL,
  token        CHAR(32)     NOT NULL,          -- enlace/QR de registro (aleatorio, nunca secuencial)
  token_panel  CHAR(32)     NOT NULL,          -- enlace privado del panel del líder
  cupo         SMALLINT UNSIGNED NOT NULL DEFAULT 5,  -- máximo de inscritos POR EVENTO
  activo       TINYINT(1)   NOT NULL DEFAULT 1,
  creado_en    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lideres_token (token),
  UNIQUE KEY uq_lideres_token_panel (token_panel)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS eventos (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre     VARCHAR(120) NOT NULL,
  fecha      DATE         NULL,
  activo     TINYINT(1)   NOT NULL DEFAULT 0,  -- solo uno activo a la vez (lo garantiza la aplicación)
  registro_abierto TINYINT(1) NOT NULL DEFAULT 1,  -- 0 = formulario y enlaces de líderes cerrados
  creado_en  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catálogo de comunas (22) y corregimientos (15) de Santiago de Cali.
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
  (51, 'corregimiento', 'El Hormiguero'), (52, 'corregimiento', 'El Saladito'),
  (53, 'corregimiento', 'Felidia'),       (54, 'corregimiento', 'Golondrinas'),
  (55, 'corregimiento', 'La Buitrera'),   (56, 'corregimiento', 'La Castilla'),
  (57, 'corregimiento', 'La Elvira'),     (58, 'corregimiento', 'La Leonera'),
  (59, 'corregimiento', 'La Paz'),        (60, 'corregimiento', 'Los Andes'),
  (61, 'corregimiento', 'Montebello'),    (62, 'corregimiento', 'Navarro'),
  (63, 'corregimiento', 'Pance'),         (64, 'corregimiento', 'Pichindé'),
  (65, 'corregimiento', 'Villacarmelo');

-- Datos de la persona (una sola vez por cédula). token_qr es lo que va en su QR de ingreso.
CREATE TABLE IF NOT EXISTS personas (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre_completo  VARCHAR(120) NOT NULL,
  cedula           VARCHAR(10)  NOT NULL,
  telefono         CHAR(10)     NOT NULL,
  direccion        VARCHAR(150) NOT NULL,
  ubicacion_id     TINYINT UNSIGNED NOT NULL,
  correo           VARCHAR(120) NULL,
  token_qr         CHAR(32)     NOT NULL,      -- aleatorio y asociado a la cédula (no es la cédula)
  creado_en        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_personas_cedula (cedula),
  UNIQUE KEY uq_personas_token_qr (token_qr),
  KEY idx_personas_ubicacion (ubicacion_id),
  CONSTRAINT fk_personas_ubicacion FOREIGN KEY (ubicacion_id)
    REFERENCES ubicaciones (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Usuarios del personal de ingreso (los crea el admin).
CREATE TABLE IF NOT EXISTS usuarios_ingreso (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre         VARCHAR(100) NOT NULL,
  usuario        VARCHAR(40)  NOT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  activo         TINYINT(1)   NOT NULL DEFAULT 1,
  creado_en      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuarios_ingreso_usuario (usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Celulares de validadores autorizados con el PIN. Se guarda el hash del token, no el token.
CREATE TABLE IF NOT EXISTS dispositivos (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  token_hash   CHAR(64)     NOT NULL,
  usuario_id   INT UNSIGNED NULL,               -- usuario del personal de ingreso que abrió la sesión
  creado_en    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ultimo_uso   DATETIME     NULL,
  revocado     TINYINT(1)   NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_dispositivos_token (token_hash),
  KEY idx_dispositivos_usuario (usuario_id),
  CONSTRAINT fk_dispositivos_usuario FOREIGN KEY (usuario_id)
    REFERENCES usuarios_ingreso (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inscripción de una persona a un evento a través de un líder; aquí se marca el ingreso.
CREATE TABLE IF NOT EXISTS inscripciones (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  persona_id       INT UNSIGNED NOT NULL,
  lider_id         INT UNSIGNED NOT NULL,
  evento_id        INT UNSIGNED NOT NULL,
  activa           TINYINT(1)   NOT NULL DEFAULT 1,  -- 0 = desactivada (no asistió / reemplazada): no cuenta
  desactivada_en   DATETIME     NULL,
  creado_en        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ingreso_en       DATETIME     NULL,          -- NULL = aún no ingresa
  ingreso_dispositivo_id INT UNSIGNED NULL,    -- celular que validó el ingreso
  PRIMARY KEY (id),
  UNIQUE KEY uq_inscripcion_persona_evento (persona_id, evento_id),  -- una inscripción por evento
  KEY idx_inscripciones_lider_evento (lider_id, evento_id),
  KEY idx_inscripciones_evento (evento_id),
  CONSTRAINT fk_insc_persona FOREIGN KEY (persona_id) REFERENCES personas (id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_insc_lider   FOREIGN KEY (lider_id)   REFERENCES lideres (id)  ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_insc_evento  FOREIGN KEY (evento_id)  REFERENCES eventos (id)  ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_insc_dispositivo FOREIGN KEY (ingreso_dispositivo_id) REFERENCES dispositivos (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Intentos fallidos (PIN de validador y recuperación de QR) para frenar ataques de fuerza bruta.
CREATE TABLE IF NOT EXISTS intentos (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tipo       VARCHAR(20)  NOT NULL,
  ip         VARCHAR(45)  NOT NULL,
  creado_en  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_intentos (tipo, ip, creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
