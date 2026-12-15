-- Crear líderes directamente en la base de datos (phpMyAdmin → pestaña SQL).
-- Cada token se genera con RANDOM_BYTES (aleatorio criptográfico, 32 caracteres hex).
-- token = enlace de registro; token_panel = enlace privado del panel del líder.
-- El cupo por evento queda en 5 (puedes cambiarlo aquí o desde /admin).

INSERT INTO lideres (nombre, token, token_panel) VALUES
  ('Nombre Líder 1', LOWER(HEX(RANDOM_BYTES(16))), LOWER(HEX(RANDOM_BYTES(16)))),
  ('Nombre Líder 2', LOWER(HEX(RANDOM_BYTES(16))), LOWER(HEX(RANDOM_BYTES(16))));

-- Ver los líderes creados:
-- SELECT id, nombre, cupo, activo, creado_en FROM lideres ORDER BY id;
