-- MIGRACIÓN 005: usuarios y contraseñas para el personal de ingreso (para el menú; el PIN compartido sigue sirviendo para registrar ingresos).
-- Ejecútala UNA sola vez en phpMyAdmin → pestaña SQL, ANTES de actualizar el código (Update from Remote).
-- Después crea los usuarios en /admin → "Personal de ingreso".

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

-- Cada celular con sesión queda ligado al usuario que la abrió (para saber quién registró cada ingreso).
ALTER TABLE dispositivos
  ADD COLUMN usuario_id INT UNSIGNED NULL AFTER token_hash,
  ADD KEY idx_dispositivos_usuario (usuario_id),
  ADD CONSTRAINT fk_dispositivos_usuario FOREIGN KEY (usuario_id)
    REFERENCES usuarios_ingreso (id) ON UPDATE CASCADE ON DELETE SET NULL;

-- Los celulares autorizados con el PIN anterior deben escribir el PIN una vez más.
UPDATE dispositivos SET revocado = 1 WHERE usuario_id IS NULL;
