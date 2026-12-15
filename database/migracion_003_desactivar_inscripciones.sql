-- MIGRACIÓN 003: permitir desactivar personas por evento (no asistió / fue reemplazada).
-- Ejecútala UNA sola vez en phpMyAdmin → pestaña SQL, después de la migración 002.
-- Una inscripción desactivada no cuenta en el cupo del líder ni en el dashboard, y no puede ingresar.

ALTER TABLE inscripciones
  ADD COLUMN activa TINYINT(1) NOT NULL DEFAULT 1 AFTER evento_id,
  ADD COLUMN desactivada_en DATETIME NULL AFTER activa;
