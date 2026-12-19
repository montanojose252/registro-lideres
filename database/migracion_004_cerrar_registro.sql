-- MIGRACIÓN 004: abrir / cerrar el registro por evento (formulario general y enlaces de los líderes).
-- Ejecútala UNA sola vez en phpMyAdmin → pestaña SQL. Todos los eventos quedan con el registro abierto.
-- Mientras no la ejecutes, la aplicación sigue funcionando con el registro siempre abierto.

ALTER TABLE eventos
  ADD COLUMN registro_abierto TINYINT(1) NOT NULL DEFAULT 1 AFTER activo;
