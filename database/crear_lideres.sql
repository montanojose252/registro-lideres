-- Crear líderes directamente en la base de datos (phpMyAdmin → pestaña SQL).
-- El token se genera con RANDOM_BYTES (aleatorio criptográfico, 32 caracteres hex).
-- Cambia los nombres y agrega o quita filas; cada fila recibe su propio token.

INSERT INTO lideres (nombre, token) VALUES
  ('Nombre Líder 1', LOWER(HEX(RANDOM_BYTES(16)))),
  ('Nombre Líder 2', LOWER(HEX(RANDOM_BYTES(16)))),
  ('Nombre Líder 3', LOWER(HEX(RANDOM_BYTES(16))));

-- Ver los líderes creados:
-- SELECT id, nombre, activo, creado_en FROM lideres ORDER BY id;
