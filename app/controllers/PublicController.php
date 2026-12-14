<?php
declare(strict_types=1);

final class PublicController
{
    /** Líder activo a partir del token; null si no existe, está inactivo o el formato es inválido. */
    private static function liderActivo(string $token): ?array
    {
        if (!Validator::token($token)) {
            return null;
        }
        $lider = Database::liderPorToken($token);
        return ($lider && (int) $lider['activo'] === 1) ? $lider : null;
    }

    /** GET /r/{token} — formulario de registro (enlace o QR del líder). */
    public static function formulario(string $token): void
    {
        $lider = self::liderActivo($token);
        if (!$lider) {
            Http::view('enlace-invalido', [], 404);
            return;
        }
        Http::view('registro', [
            'lider'       => $lider['nombre'],
            'token'       => $token,
            'ubicaciones' => Database::ubicaciones(),
        ]);
    }

    /** POST /api/registro/{token} — guarda la persona asociada al líder del token. */
    public static function registrar(string $token): void
    {
        // El líder se resuelve en el servidor desde el token, nunca desde un id enviado por el cliente.
        $lider = self::liderActivo($token);
        if (!$lider) {
            Http::json(['error' => 'Enlace no válido o inactivo.'], 404);
            return;
        }

        $idsUbicacion = array_map('intval', array_column(Database::ubicaciones(), 'id'));
        [$datos, $errores] = Validator::persona(Http::jsonBody(), $idsUbicacion);
        if ($errores) {
            Http::json(['error' => 'Revisa los campos marcados.', 'campos' => $errores], 422);
            return;
        }

        try {
            Database::crearPersona((int) $lider['id'], $datos);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) { // clave única duplicada (cédula)
                Http::json([
                    'error'  => 'Esta cédula ya está registrada.',
                    'campos' => ['cedula' => 'Cédula ya registrada.'],
                ], 409);
                return;
            }
            throw $e; // lo maneja el handler global sin exponer detalles
        }
        Http::json(['ok' => true, 'mensaje' => 'Registro guardado correctamente.'], 201);
    }
}
