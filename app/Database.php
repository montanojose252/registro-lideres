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
        }
        return self::$pdo;
    }

    public static function generarToken(): string
    {
        return bin2hex(random_bytes(16)); // 32 caracteres hex, 128 bits de entropía
    }

    // ---------- Líderes ----------

    public static function liderPorToken(string $token): ?array
    {
        $st = self::pdo()->prepare('SELECT id, nombre, activo FROM lideres WHERE token = ?');
        $st->execute([$token]);
        return $st->fetch() ?: null;
    }

    public static function liderPorId(int $id): ?array
    {
        $st = self::pdo()->prepare('SELECT id, nombre, token, activo, creado_en FROM lideres WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public static function listarLideres(): array
    {
        return self::pdo()->query(
            'SELECT l.id, l.nombre, l.token, l.activo, l.creado_en, COUNT(p.id) AS total_personas
             FROM lideres l
             LEFT JOIN personas p ON p.lider_id = l.id
             GROUP BY l.id, l.nombre, l.token, l.activo, l.creado_en
             ORDER BY l.nombre'
        )->fetchAll();
    }

    public static function crearLider(string $nombre): array
    {
        $st = self::pdo()->prepare('INSERT INTO lideres (nombre, token) VALUES (?, ?)');
        $st->execute([$nombre, self::generarToken()]);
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
        $pdo = self::pdo();
        $existe = $pdo->prepare('SELECT 1 FROM lideres WHERE nombre = ? LIMIT 1');
        $crear = $pdo->prepare('INSERT INTO lideres (nombre, token) VALUES (?, ?)');
        $creados = 0;
        $omitidos = [];

        $pdo->beginTransaction();
        try {
            foreach ($filas as $f) {
                $existe->execute([$f['nombre']]);
                if ($existe->fetchColumn()) {
                    $omitidos[] = ['fila' => $f['fila'], 'nombre' => $f['nombre'], 'motivo' => 'ya existe'];
                    continue;
                }
                $crear->execute([$f['nombre'], self::generarToken()]);
                $creados++;
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack(); // si algo falla no queda una carga a medias
            throw $e;
        }
        return ['creados' => $creados, 'omitidos' => $omitidos];
    }

    public static function actualizarLider(int $id, string $nombre, bool $activo): array
    {
        $st = self::pdo()->prepare('UPDATE lideres SET nombre = ?, activo = ? WHERE id = ?');
        $st->execute([$nombre, $activo ? 1 : 0, $id]);
        return self::liderPorId($id);
    }

    public static function regenerarToken(int $id): array
    {
        $st = self::pdo()->prepare('UPDATE lideres SET token = ? WHERE id = ?');
        $st->execute([self::generarToken(), $id]);
        return self::liderPorId($id);
    }

    // ---------- Personas ----------

    public static function crearPersona(int $liderId, array $d): void
    {
        $st = self::pdo()->prepare(
            'INSERT INTO personas (lider_id, nombre_completo, cedula, telefono, direccion, ubicacion_id, correo)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $st->execute([
            $liderId, $d['nombre_completo'], $d['cedula'], $d['telefono'],
            $d['direccion'], $d['ubicacion_id'], $d['correo'],
        ]);
    }

    // ---------- Catálogo de comunas y corregimientos ----------

    public static function ubicaciones(): array
    {
        return self::pdo()->query(
            "SELECT id, tipo, nombre FROM ubicaciones ORDER BY tipo = 'corregimiento', id"
        )->fetchAll();
    }

    // ---------- Consulta que alimenta la gráfica (siempre sobre la BD real) ----------

    public static function estadisticas(): array
    {
        $pdo = self::pdo();
        $pdo->beginTransaction(); // misma "foto" de datos para el total y el desglose
        try {
            $total = (int) $pdo->query('SELECT COUNT(*) FROM personas')->fetchColumn();
            $porLider = $pdo->query(
                'SELECT l.id, l.nombre, l.activo, COUNT(p.id) AS total
                 FROM lideres l
                 LEFT JOIN personas p ON p.lider_id = l.id
                 GROUP BY l.id, l.nombre, l.activo
                 ORDER BY total DESC, l.nombre'
            )->fetchAll();
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return ['total' => $total, 'porLider' => $porLider];
    }
}
