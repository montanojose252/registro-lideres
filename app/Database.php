<?php
declare(strict_types=1);

/**
 * Acceso a datos. TODAS las consultas usan sentencias preparadas con parámetros
 * (prepares reales, no emulados) para evitar inyección SQL.
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $c = config('db');
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], (int) $c['port'], $c['name']);
            self::$pdo = new PDO($dsn, $c['user'], $c['password'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            // Hora de Colombia para NOW() y CURRENT_TIMESTAMP (el servidor puede estar en otra zona).
            self::$pdo->prepare('SET time_zone = ?')->execute([config('db_time_zone') ?? '-05:00']);
        }
        return self::$pdo;
    }

    public static function generarToken(): string
    {
        return bin2hex(random_bytes(16)); // 32 caracteres hex, 128 bits de entropía
    }

    /** Ejecuta $fn dentro de una transacción; si algo falla, no queda nada a medias. */
    private static function transaccion(callable $fn)
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $r = $fn($pdo);
            $pdo->commit();
            return $r;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    private static function uno(string $sql, array $params = []): ?array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetch() ?: null;
    }

    private static function todos(string $sql, array $params = []): array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    // =====================================================================
    // Líderes
    // =====================================================================

    public static function liderPorToken(string $token): ?array
    {
        return self::uno('SELECT id, nombre, activo, cupo FROM lideres WHERE token = ?', [$token]);
    }

    public static function liderPorTokenPanel(string $token): ?array
    {
        return self::uno('SELECT id, nombre, activo, cupo FROM lideres WHERE token_panel = ?', [$token]);
    }

    public static function liderPorId(int $id): ?array
    {
        return self::uno(
            'SELECT id, nombre, token, token_panel, cupo, activo, creado_en FROM lideres WHERE id = ?',
            [$id]
        );
    }

    /** Líderes con sus inscritos e ingresados en el evento indicado (0 si no hay evento). */
    public static function listarLideres(?int $eventoId): array
    {
        return self::todos(
            'SELECT l.id, l.nombre, l.token, l.token_panel, l.cupo, l.activo, l.creado_en,
                    COUNT(i.id) AS inscritos, COUNT(i.ingreso_en) AS ingresados
             FROM lideres l
             LEFT JOIN inscripciones i ON i.lider_id = l.id AND i.evento_id = ? AND i.activa = 1
             GROUP BY l.id, l.nombre, l.token, l.token_panel, l.cupo, l.activo, l.creado_en
             ORDER BY l.nombre',
            [$eventoId ?? 0]
        );
    }

    public static function crearLider(string $nombre): array
    {
        $st = self::pdo()->prepare('INSERT INTO lideres (nombre, token, token_panel) VALUES (?, ?, ?)');
        $st->execute([$nombre, self::generarToken(), self::generarToken()]);
        return self::liderPorId((int) self::pdo()->lastInsertId());
    }

    /**
     * Crea varios líderes en una sola transacción. Omite los que ya existen
     * (comparación por la collation de la tabla: no distingue mayúsculas ni tildes)
     * y los repetidos dentro del mismo archivo.
     *
     * @param array<int, array{fila: ?int, nombre: string}> $filas
     * @return array{creados: int, omitidos: array}
     */
    public static function importarLideres(array $filas): array
    {
        return self::transaccion(function (PDO $pdo) use ($filas) {
            $existe = $pdo->prepare('SELECT 1 FROM lideres WHERE nombre = ? LIMIT 1');
            $crear = $pdo->prepare('INSERT INTO lideres (nombre, token, token_panel) VALUES (?, ?, ?)');
            $creados = 0;
            $omitidos = [];
            foreach ($filas as $f) {
                $existe->execute([$f['nombre']]);
                if ($existe->fetchColumn()) {
                    $omitidos[] = ['fila' => $f['fila'], 'nombre' => $f['nombre'], 'motivo' => 'ya existe'];
                    continue;
                }
                $crear->execute([$f['nombre'], self::generarToken(), self::generarToken()]);
                $creados++;
            }
            return ['creados' => $creados, 'omitidos' => $omitidos];
        });
    }

    /** Mismo cupo por evento para todos los líderes. Devuelve cuántos líderes hay. */
    public static function cupoTodosLideres(int $cupo): int
    {
        self::pdo()->prepare('UPDATE lideres SET cupo = ?')->execute([$cupo]);
        return (int) self::pdo()->query('SELECT COUNT(*) FROM lideres')->fetchColumn();
    }

    public static function actualizarLider(int $id, string $nombre, bool $activo, int $cupo): array
    {
        $st = self::pdo()->prepare('UPDATE lideres SET nombre = ?, activo = ?, cupo = ? WHERE id = ?');
        $st->execute([$nombre, $activo ? 1 : 0, $cupo, $id]);
        return self::liderPorId($id);
    }

    public static function regenerarToken(int $id): array
    {
        $st = self::pdo()->prepare('UPDATE lideres SET token = ? WHERE id = ?');
        $st->execute([self::generarToken(), $id]);
        return self::liderPorId($id);
    }

    /**
     * Elimina un líder sin inscripciones. Devuelve 0 si lo borró, o cuántas
     * inscripciones tiene (en ese caso no borra nada). Bloquea la fila del líder
     * para que no entre un registro entre la verificación y el borrado.
     */
    public static function eliminarLider(int $id): int
    {
        return self::transaccion(function (PDO $pdo) use ($id) {
            $pdo->prepare('SELECT id FROM lideres WHERE id = ? FOR UPDATE')->execute([$id]);
            $st = $pdo->prepare('SELECT COUNT(*) FROM inscripciones WHERE lider_id = ?');
            $st->execute([$id]);
            $n = (int) $st->fetchColumn();
            if ($n === 0) {
                $pdo->prepare('DELETE FROM lideres WHERE id = ?')->execute([$id]);
            }
            return $n;
        });
    }

    // =====================================================================
    // Eventos
    // =====================================================================

    public static function eventoActivo(): ?array
    {
        // SELECT *: si aún no se corre la migración 004 (registro_abierto), sigue funcionando.
        return self::uno('SELECT * FROM eventos WHERE activo = 1 ORDER BY id DESC LIMIT 1');
    }

    public static function eventoPorId(int $id): ?array
    {
        return self::uno('SELECT * FROM eventos WHERE id = ?', [$id]);
    }

    public static function listarEventos(): array
    {
        return self::todos(
            'SELECT e.*,
                    (SELECT COUNT(*) FROM inscripciones i WHERE i.evento_id = e.id AND i.activa = 1) AS inscritos,
                    (SELECT COUNT(i.ingreso_en) FROM inscripciones i WHERE i.evento_id = e.id AND i.activa = 1) AS ingresados
             FROM eventos e
             ORDER BY e.id DESC'
        );
    }

    public static function crearEvento(string $nombre, ?string $fecha): array
    {
        $st = self::pdo()->prepare('INSERT INTO eventos (nombre, fecha) VALUES (?, ?)');
        $st->execute([$nombre, $fecha]);
        return self::eventoPorId((int) self::pdo()->lastInsertId());
    }

    /** Abre o cierra el registro del evento (requiere la migración 004). */
    public static function cambiarRegistroEvento(int $id, bool $abierto): void
    {
        self::pdo()->prepare('UPDATE eventos SET registro_abierto = ? WHERE id = ?')->execute([$abierto ? 1 : 0, $id]);
    }

    /** Inscritos activos e ingresados del evento (página de inicio del personal de ingreso). */
    public static function resumenIngreso(int $eventoId): array
    {
        $st = self::pdo()->prepare(
            'SELECT COUNT(*) AS inscritos, COUNT(ingreso_en) AS ingresados
             FROM inscripciones WHERE evento_id = ? AND activa = 1'
        );
        $st->execute([$eventoId]);
        $r = $st->fetch();
        return ['inscritos' => (int) $r['inscritos'], 'ingresados' => (int) $r['ingresados']];
    }

    /** Deja un único evento activo. */
    public static function activarEvento(int $id): void
    {
        self::transaccion(function (PDO $pdo) use ($id) {
            $pdo->exec('UPDATE eventos SET activo = 0 WHERE activo = 1');
            $pdo->prepare('UPDATE eventos SET activo = 1 WHERE id = ?')->execute([$id]);
        });
    }

    // =====================================================================
    // Registro (inscripción) y QR de la persona
    // =====================================================================

    /**
     * Inscribe a una persona en el evento a través del líder, respetando el cupo.
     * El líder se bloquea (FOR UPDATE) para que dos envíos simultáneos no superen el cupo.
     *
     * - Cédula nueva: crea la persona con su token_qr.
     * - Cédula existente: solo se inscribe si el celular coincide (así nadie modifica ni usa
     *   los datos de otra persona conociendo solo su cédula). Sus datos no se sobrescriben.
     *
     * @return array{estado: string, token_qr?: string, nombre?: string, cedula?: string}
     *   estado: ok | cupo_lleno | ya_inscrito | cedula_otro_celular
     */
    public static function inscribir(int $liderId, int $eventoId, array $d): array
    {
        return self::transaccion(function (PDO $pdo) use ($liderId, $eventoId, $d) {
            $lider = $pdo->prepare('SELECT cupo FROM lideres WHERE id = ? FOR UPDATE');
            $lider->execute([$liderId]);
            $cupo = (int) $lider->fetchColumn();

            $cuenta = $pdo->prepare('SELECT COUNT(*) FROM inscripciones WHERE lider_id = ? AND evento_id = ? AND activa = 1');
            $cuenta->execute([$liderId, $eventoId]);
            if ((int) $cuenta->fetchColumn() >= $cupo) {
                return ['estado' => 'cupo_lleno'];
            }

            $buscar = $pdo->prepare('SELECT id, telefono, token_qr, nombre_completo FROM personas WHERE cedula = ? FOR UPDATE');
            $buscar->execute([$d['cedula']]);
            $persona = $buscar->fetch();

            if ($persona) {
                if (!hash_equals($persona['telefono'], $d['telefono'])) {
                    return ['estado' => 'cedula_otro_celular'];
                }
                $ya = $pdo->prepare('SELECT id, activa FROM inscripciones WHERE persona_id = ? AND evento_id = ? FOR UPDATE');
                $ya->execute([$persona['id'], $eventoId]);
                $previa = $ya->fetch();
                if ($previa && (int) $previa['activa'] === 1) {
                    return ['estado' => 'ya_inscrito'];
                }
                if ($previa) {
                    // Estaba desactivada en este evento: se reactiva con el líder de este enlace (ya se validó el cupo).
                    $pdo->prepare('UPDATE inscripciones SET activa = 1, desactivada_en = NULL, lider_id = ? WHERE id = ?')
                        ->execute([$liderId, $previa['id']]);
                    return ['estado' => 'ok', 'token_qr' => $persona['token_qr'], 'nombre' => $persona['nombre_completo'], 'cedula' => $d['cedula']];
                }
                $personaId = (int) $persona['id'];
                $tokenQr = $persona['token_qr'];
                $nombre = $persona['nombre_completo'];
            } else {
                $tokenQr = self::generarToken();
                $pdo->prepare(
                    'INSERT INTO personas (nombre_completo, cedula, telefono, direccion, ubicacion_id, correo, token_qr)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $d['nombre_completo'], $d['cedula'], $d['telefono'],
                    $d['direccion'], $d['ubicacion_id'], $d['correo'], $tokenQr,
                ]);
                $personaId = (int) $pdo->lastInsertId();
                $nombre = $d['nombre_completo'];
            }

            $pdo->prepare('INSERT INTO inscripciones (persona_id, lider_id, evento_id) VALUES (?, ?, ?)')
                ->execute([$personaId, $liderId, $eventoId]);

            return ['estado' => 'ok', 'token_qr' => $tokenQr, 'nombre' => $nombre, 'cedula' => $d['cedula']];
        });
    }

    /** Líderes activos que aún tienen cupo en el evento (lista desplegable del formulario general). */
    public static function lideresConCupo(int $eventoId): array
    {
        return self::todos(
            'SELECT l.id, l.nombre
             FROM lideres l
             LEFT JOIN inscripciones i ON i.lider_id = l.id AND i.evento_id = ? AND i.activa = 1
             WHERE l.activo = 1
             GROUP BY l.id, l.nombre, l.cupo
             HAVING COUNT(i.id) < l.cupo
             ORDER BY l.nombre',
            [$eventoId]
        );
    }

    /** Inscripciones activas del evento con lo necesario para generar el boleto, ordenadas por líder. */
    public static function boletosEvento(int $eventoId): array
    {
        return self::todos(
            'SELECT l.id AS lider_id, l.nombre AS lider, i.id AS inscripcion_id,
                    p.nombre_completo, p.cedula, p.token_qr
             FROM inscripciones i
             JOIN personas p ON p.id = i.persona_id
             JOIN lideres l ON l.id = i.lider_id
             WHERE i.evento_id = ? AND i.activa = 1
             ORDER BY l.nombre, l.id, p.nombre_completo',
            [$eventoId]
        );
    }

    /** Reporte Excel: todas las inscripciones del evento (activas y desactivadas), ordenadas por líder. */
    public static function reporteInscritos(int $eventoId): array
    {
        $sql = 'SELECT l.nombre AS lider, p.nombre_completo, p.cedula, p.telefono, p.direccion, u.nombre AS ubicacion,
                       p.correo, i.activa, i.creado_en, i.ingreso_en, %s AS registrado_por
                FROM inscripciones i
                JOIN personas p ON p.id = i.persona_id
                JOIN lideres l ON l.id = i.lider_id
                JOIN ubicaciones u ON u.id = p.ubicacion_id
                %s
                WHERE i.evento_id = ?
                ORDER BY l.nombre, i.activa DESC, p.nombre_completo';
        try {
            return self::todos(sprintf($sql, "CASE WHEN i.ingreso_en IS NULL THEN NULL ELSE COALESCE(ui.nombre, 'PIN') END",
                'LEFT JOIN dispositivos d ON d.id = i.ingreso_dispositivo_id LEFT JOIN usuarios_ingreso ui ON ui.id = d.usuario_id'), [$eventoId]);
        } catch (PDOException $e) {
            return self::todos(sprintf($sql, "CASE WHEN i.ingreso_en IS NULL THEN NULL ELSE 'PIN' END", ''), [$eventoId]); // sin migración 005
        }
    }

    /** Cupo usado por el líder en el evento. */
    public static function inscritosLiderEvento(int $liderId, int $eventoId): int
    {
        $st = self::pdo()->prepare('SELECT COUNT(*) FROM inscripciones WHERE lider_id = ? AND evento_id = ? AND activa = 1');
        $st->execute([$liderId, $eventoId]);
        return (int) $st->fetchColumn();
    }

    /** Para recuperar el QR: exige cédula y celular. */
    public static function personaPorCedulaYCelular(string $cedula, string $telefono): ?array
    {
        $p = self::uno('SELECT nombre_completo, telefono, token_qr FROM personas WHERE cedula = ?', [$cedula]);
        return ($p && hash_equals($p['telefono'], $telefono)) ? $p : null;
    }

    /** Persona del QR + su inscripción en el evento indicado (si la tiene). */
    public static function personaParaIngreso(string $tokenQr, int $eventoId): ?array
    {
        return self::uno(
            'SELECT p.nombre_completo, p.cedula, u.nombre AS ubicacion,
                    i.id AS inscripcion_id, i.activa, i.ingreso_en, l.nombre AS lider
             FROM personas p
             JOIN ubicaciones u ON u.id = p.ubicacion_id
             LEFT JOIN inscripciones i ON i.persona_id = p.id AND i.evento_id = ?
             LEFT JOIN lideres l ON l.id = i.lider_id
             WHERE p.token_qr = ?',
            [$eventoId, $tokenQr]
        );
    }

    /** Marca el ingreso una sola vez. Devuelve false si ya estaba marcado. */
    public static function registrarIngreso(int $inscripcionId, int $dispositivoId): bool
    {
        $st = self::pdo()->prepare(
            'UPDATE inscripciones SET ingreso_en = NOW(), ingreso_dispositivo_id = ?
             WHERE id = ? AND ingreso_en IS NULL AND activa = 1'
        );
        $st->execute([$dispositivoId, $inscripcionId]);
        return $st->rowCount() === 1;
    }

    /** Personas inscritas por un líder en un evento (para /admin y para el panel del líder). */
    public static function personasDeLider(int $liderId, int $eventoId): array
    {
        return self::todos(
            'SELECT i.id AS inscripcion_id, i.activa, p.nombre_completo, p.cedula, p.telefono,
                    u.nombre AS ubicacion, p.token_qr, i.creado_en, i.ingreso_en
             FROM inscripciones i
             JOIN personas p ON p.id = i.persona_id
             JOIN ubicaciones u ON u.id = p.ubicacion_id
             WHERE i.lider_id = ? AND i.evento_id = ?
             ORDER BY i.activa DESC, p.nombre_completo',
            [$liderId, $eventoId]
        );
    }

    /**
     * Activa o desactiva una inscripción (por evento).
     * - Desactivar libera el cupo del líder; no se permite si la persona ya ingresó.
     * - Reactivar exige cupo disponible en el líder.
     * $liderId / $eventoId restringen el alcance (panel del líder: solo sus inscritos del evento activo).
     *
     * @return string ok | no_encontrada | ya_ingreso | cupo_lleno
     */
    public static function cambiarEstadoInscripcion(int $inscripcionId, bool $activa, ?int $liderId = null, ?int $eventoId = null): string
    {
        return self::transaccion(function (PDO $pdo) use ($inscripcionId, $activa, $liderId, $eventoId) {
            $st = $pdo->prepare('SELECT id, lider_id, evento_id, activa, ingreso_en FROM inscripciones WHERE id = ?');
            $st->execute([$inscripcionId]);
            $i = $st->fetch();
            if (!$i || ($liderId !== null && (int) $i['lider_id'] !== $liderId)
                || ($eventoId !== null && (int) $i['evento_id'] !== $eventoId)) {
                return 'no_encontrada';
            }
            // Bloquea primero el líder y luego la inscripción (mismo orden que inscribir()).
            $pdo->prepare('SELECT cupo FROM lideres WHERE id = ? FOR UPDATE')->execute([$i['lider_id']]);
            $st = $pdo->prepare('SELECT activa, ingreso_en FROM inscripciones WHERE id = ? FOR UPDATE');
            $st->execute([$inscripcionId]);
            $i = array_merge($i, $st->fetch());

            if ((bool) (int) $i['activa'] === $activa) {
                return 'ok'; // ya estaba en ese estado
            }
            if (!$activa) {
                if ($i['ingreso_en'] !== null) {
                    return 'ya_ingreso';
                }
                $pdo->prepare('UPDATE inscripciones SET activa = 0, desactivada_en = NOW() WHERE id = ?')->execute([$inscripcionId]);
                return 'ok';
            }
            $cupo = $pdo->prepare('SELECT cupo FROM lideres WHERE id = ?');
            $cupo->execute([$i['lider_id']]);
            $usados = $pdo->prepare('SELECT COUNT(*) FROM inscripciones WHERE lider_id = ? AND evento_id = ? AND activa = 1');
            $usados->execute([$i['lider_id'], $i['evento_id']]);
            if ((int) $usados->fetchColumn() >= (int) $cupo->fetchColumn()) {
                return 'cupo_lleno';
            }
            $pdo->prepare('UPDATE inscripciones SET activa = 1, desactivada_en = NULL WHERE id = ?')->execute([$inscripcionId]);
            return 'ok';
        });
    }

    /** Resumen por evento para el panel del líder. */
    public static function resumenLiderPorEvento(int $liderId): array
    {
        return self::todos(
            'SELECT e.id, e.nombre, e.fecha, e.activo,
                    COUNT(i.id) AS inscritos, COUNT(i.ingreso_en) AS ingresados
             FROM eventos e
             LEFT JOIN inscripciones i ON i.evento_id = e.id AND i.lider_id = ? AND i.activa = 1
             GROUP BY e.id, e.nombre, e.fecha, e.activo
             HAVING e.activo = 1 OR COUNT(i.id) > 0
             ORDER BY e.id DESC',
            [$liderId]
        );
    }

    public static function ubicaciones(): array
    {
        return self::pdo()->query(
            "SELECT id, tipo, nombre FROM ubicaciones ORDER BY tipo = 'corregimiento', id"
        )->fetchAll();
    }

    // =====================================================================
    // Dispositivos de validadores y control de intentos
    // =====================================================================

    /** $usuarioId null = celular autorizado con el PIN; con id = sesión de usuario del personal de ingreso. */
    public static function crearDispositivo(string $tokenHash, ?int $usuarioId): int
    {
        if ($usuarioId === null) {
            self::pdo()->prepare('INSERT INTO dispositivos (token_hash) VALUES (?)')->execute([$tokenHash]);
        } else {
            self::pdo()->prepare('INSERT INTO dispositivos (token_hash, usuario_id) VALUES (?, ?)')->execute([$tokenHash, $usuarioId]);
        }
        return (int) self::pdo()->lastInsertId();
    }

    /** Celular autorizado con el PIN (no revocado). Devuelve su id o null. */
    public static function dispositivoPin(string $tokenHash): ?int
    {
        try {
            $id = self::uno('SELECT id FROM dispositivos WHERE token_hash = ? AND revocado = 0 AND usuario_id IS NULL', [$tokenHash]);
        } catch (PDOException $e) {
            // Sin la migración 005 no existe usuario_id: todos los dispositivos son de PIN.
            $id = self::uno('SELECT id FROM dispositivos WHERE token_hash = ? AND revocado = 0', [$tokenHash]);
        }
        if (!$id) {
            return null;
        }
        self::pdo()->prepare('UPDATE dispositivos SET ultimo_uso = NOW() WHERE id = ?')->execute([$id['id']]);
        return (int) $id['id'];
    }

    /**
     * Sesión de usuario válida: no revocada y con un usuario de ingreso activo.
     * @return array{id: int, usuario_id: int, usuario: string}|null
     */
    public static function dispositivoValido(string $tokenHash): ?array
    {
        try {
            $d = self::uno(
                'SELECT d.id, u.id AS usuario_id, u.nombre AS usuario
                 FROM dispositivos d JOIN usuarios_ingreso u ON u.id = d.usuario_id AND u.activo = 1
                 WHERE d.token_hash = ? AND d.revocado = 0',
                [$tokenHash]
            );
        } catch (PDOException $e) {
            return null; // aún no se ejecuta la migración 005: nadie tiene sesión de ingreso
        }
        if (!$d) {
            return null;
        }
        self::pdo()->prepare('UPDATE dispositivos SET ultimo_uso = NOW() WHERE id = ?')->execute([$d['id']]);
        return ['id' => (int) $d['id'], 'usuario_id' => (int) $d['usuario_id'], 'usuario' => $d['usuario']];
    }

    // ---------- Usuarios del personal de ingreso ----------

    public static function usuarioIngresoPorUsuario(string $usuario): ?array
    {
        return self::uno('SELECT id, nombre, usuario, password_hash, activo FROM usuarios_ingreso WHERE usuario = ?', [$usuario]);
    }

    public static function usuarioIngresoPorId(int $id): ?array
    {
        return self::uno('SELECT id, nombre, usuario, activo, creado_en FROM usuarios_ingreso WHERE id = ?', [$id]);
    }

    /** Usuarios con cuántos ingresos registró cada uno y cuántos celulares tiene con sesión. */
    public static function listarUsuariosIngreso(): array
    {
        return self::todos(
            'SELECT u.id, u.nombre, u.usuario, u.activo, u.creado_en,
                    (SELECT COUNT(*) FROM inscripciones i JOIN dispositivos d ON d.id = i.ingreso_dispositivo_id
                      WHERE d.usuario_id = u.id) AS ingresos,
                    (SELECT COUNT(*) FROM dispositivos d WHERE d.usuario_id = u.id AND d.revocado = 0) AS sesiones
             FROM usuarios_ingreso u
             ORDER BY u.nombre'
        );
    }

    /** @return int|null id creado, o null si el usuario ya existe */
    public static function crearUsuarioIngreso(string $nombre, string $usuario, string $hash): ?int
    {
        try {
            self::pdo()->prepare('INSERT INTO usuarios_ingreso (nombre, usuario, password_hash) VALUES (?, ?, ?)')
                ->execute([$nombre, $usuario, $hash]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return null;
            }
            throw $e;
        }
        return (int) self::pdo()->lastInsertId();
    }

    /** Cambia estado y/o contraseña. Desactivar o cambiar la contraseña cierra las sesiones de ese usuario. */
    public static function actualizarUsuarioIngreso(int $id, ?bool $activo, ?string $hash): void
    {
        self::transaccion(function (PDO $pdo) use ($id, $activo, $hash) {
            if ($activo !== null) {
                $pdo->prepare('UPDATE usuarios_ingreso SET activo = ? WHERE id = ?')->execute([$activo ? 1 : 0, $id]);
            }
            if ($hash !== null) {
                $pdo->prepare('UPDATE usuarios_ingreso SET password_hash = ? WHERE id = ?')->execute([$hash, $id]);
            }
            if ($activo === false || $hash !== null) {
                $pdo->prepare('UPDATE dispositivos SET revocado = 1 WHERE usuario_id = ? AND revocado = 0')->execute([$id]);
            }
        });
    }

    public static function contarDispositivos(): int
    {
        return (int) self::pdo()->query('SELECT COUNT(*) FROM dispositivos WHERE revocado = 0')->fetchColumn();
    }

    /** Cierra la sesión de un solo celular (botón Salir del personal de ingreso). */
    public static function revocarDispositivo(string $tokenHash): void
    {
        self::pdo()->prepare('UPDATE dispositivos SET revocado = 1 WHERE token_hash = ?')->execute([$tokenHash]);
    }

    public static function revocarDispositivos(): int
    {
        return self::pdo()->exec('UPDATE dispositivos SET revocado = 1 WHERE revocado = 0');
    }

    /** true si la IP superó $max intentos fallidos del tipo en los últimos $minutos. */
    public static function bloqueadoPorIntentos(string $tipo, string $ip, int $max = 10, int $minutos = 15): bool
    {
        $st = self::pdo()->prepare(
            'SELECT COUNT(*) FROM intentos WHERE tipo = ? AND ip = ? AND creado_en > (NOW() - INTERVAL ? MINUTE)'
        );
        $st->execute([$tipo, $ip, $minutos]);
        return (int) $st->fetchColumn() >= $max;
    }

    public static function registrarIntentoFallido(string $tipo, string $ip): void
    {
        $pdo = self::pdo();
        $pdo->prepare('INSERT INTO intentos (tipo, ip) VALUES (?, ?)')->execute([$tipo, $ip]);
        $pdo->exec('DELETE FROM intentos WHERE creado_en < (NOW() - INTERVAL 1 DAY)'); // limpieza
    }

    // =====================================================================
    // Consulta que alimenta la gráfica (siempre sobre la BD real)
    // =====================================================================

    public static function estadisticas(int $eventoId): array
    {
        return self::transaccion(function (PDO $pdo) use ($eventoId) {
            $tot = $pdo->prepare(
                'SELECT COUNT(*) AS inscritos, COUNT(ingreso_en) AS ingresados FROM inscripciones WHERE evento_id = ? AND activa = 1'
            );
            $tot->execute([$eventoId]);
            $porLider = $pdo->prepare(
                'SELECT l.id, l.nombre, l.activo, l.cupo,
                        COUNT(i.id) AS inscritos, COUNT(i.ingreso_en) AS ingresados
                 FROM lideres l
                 LEFT JOIN inscripciones i ON i.lider_id = l.id AND i.evento_id = ? AND i.activa = 1
                 GROUP BY l.id, l.nombre, l.activo, l.cupo
                 ORDER BY inscritos DESC, l.nombre'
            );
            $porLider->execute([$eventoId]);
            return ['totales' => $tot->fetch(), 'porLider' => $porLider->fetchAll()];
        });
    }
}
