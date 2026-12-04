<?php
/**
 * Db - lapisan database tunggal (PDO). Mendukung MySQL/MariaDB (produksi)
 * dan SQLite (pengembangan / hosting tanpa MySQL). Semua query modul lewat sini.
 */
class Db
{
    private static ?PDO $pdo = null;
    private static string $sqlitePath = '';
    private static string $driver = 'sqlite';

    public static function init(array $cfg): void
    {
        if (self::$pdo instanceof PDO) return;
        $driver = strtolower($cfg['driver'] ?? 'sqlite');
        self::$driver = $driver;
        $opt = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        if ($driver === 'mysql') {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $cfg['host'] ?? '127.0.0.1',
                (int)($cfg['port'] ?? 3306),
                $cfg['database'] ?? ''
            );
            self::$pdo = new PDO($dsn, $cfg['username'] ?? '', $cfg['password'] ?? '', $opt);
            self::$pdo->exec("SET sql_mode='STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");
            self::$pdo->exec("SET time_zone = '+07:00'");
        } else {
            $path = $cfg['path'] ?? (dirname(__DIR__, 2) . '/storage/db.sqlite');
            self::$sqlitePath = $path;
            if (!is_dir(dirname($path))) @mkdir(dirname($path), 0775, true);
            self::$pdo = new PDO('sqlite:' . $path, null, null, $opt);
            self::$pdo->exec('PRAGMA foreign_keys = ON');
            self::$pdo->exec('PRAGMA journal_mode = WAL');
            self::$pdo->exec('PRAGMA busy_timeout = 8000');
        }
    }

    public static function pdo(): PDO
    {
        if (!self::$pdo) throw new RuntimeException('Database belum diinisialisasi.');
        return self::$pdo;
    }

    public static function driver(): string { return self::$driver; }
    public static function isMysql(): bool { return self::$driver === 'mysql'; }

    /** Lokasi berkas database SQLite (kosong bila memakai MySQL). */
    public static function sqlitePath(): string { return self::$sqlitePath; }

    /** Jumlah query yang sudah dijalankan pada permintaan ini (untuk pengukuran performa). */
    public static int $n = 0;
    /** Bila diisi array, setiap SQL dicatat di sini (hanya dipakai alat ukur). */
    public static ?array $log = null;

    public static function run(string $sql, array $args = []): PDOStatement
    {
        self::$n++;
        if (self::$log !== null) self::$log[] = $sql;
        $st = self::pdo()->prepare($sql);
        foreach ($args as $k => $v) {
            $key = is_int($k) ? $k + 1 : $k;
            if (is_bool($v)) $v = $v ? 1 : 0;
            $type = is_int($v) ? PDO::PARAM_INT : (is_null($v) ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $st->bindValue($key, $v, $type);
        }
        $st->execute();
        return $st;
    }

    public static function all(string $sql, array $args = []): array { return self::run($sql, $args)->fetchAll(); }
    public static function first(string $sql, array $args = []): ?array
    {
        $r = self::run($sql, $args)->fetch();
        return $r === false ? null : $r;
    }
    public static function val(string $sql, array $args = [], $default = null)
    {
        $r = self::run($sql, $args)->fetch(PDO::FETCH_NUM);
        return $r === false ? $default : $r[0];
    }

    public static function insert(string $table, array $data): int
    {
        if (array_key_exists('trip_id', $data) && $data['trip_id'] === null) $data['trip_id'] = 0;   // v1.9.3: 0 = tanpa trip (tidak pernah NULL)
        $cols = array_keys($data);
        $ph   = array_map(fn($c) => ':' . $c, $cols);
        $sql  = 'INSERT INTO ' . self::q($table) . ' (' . implode(',', array_map([self::class,'q'], $cols)) . ') VALUES (' . implode(',', $ph) . ')';
        self::run($sql, $data);
        return (int)self::pdo()->lastInsertId();
    }

    public static function update(string $table, array $data, string $where, array $args = []): int
    {
        if (array_key_exists('trip_id', $data) && $data['trip_id'] === null) $data['trip_id'] = 0;
        $sets = [];
        foreach ($data as $c => $v) $sets[] = self::q($c) . ' = :s_' . $c;
        $params = [];
        foreach ($data as $c => $v) $params['s_' . $c] = $v;
        foreach ($args as $k => $v) $params[$k] = $v;
        $sql = 'UPDATE ' . self::q($table) . ' SET ' . implode(', ', $sets) . ' WHERE ' . $where;
        return self::run($sql, $params)->rowCount();
    }

    public static function delete(string $table, string $where, array $args = []): int
    {
        return self::run('DELETE FROM ' . self::q($table) . ' WHERE ' . $where, $args)->rowCount();
    }

    /** Quote identifier sesuai driver */
    public static function q(string $ident): string
    {
        $ident = preg_replace('/[^A-Za-z0-9_]/', '', $ident);
        return self::isMysql() ? "`$ident`" : "\"$ident\"";
    }

    public static function begin(): void { if (!self::pdo()->inTransaction()) self::pdo()->beginTransaction(); }
    public static function commit(): void { if (self::pdo()->inTransaction()) self::pdo()->commit(); }
    public static function rollback(): void { if (self::pdo()->inTransaction()) self::pdo()->rollBack(); }

    /** Akhiran untuk pembacaan yang mengunci baris (MariaDB). Dipakai di dalam transaksi supaya dua proses tidak memakai saldo yang sama. */
    public static function kunci(): string { return self::isMysql() ? ' FOR UPDATE' : ''; }

    public static function transaction(callable $fn)
    {
        $own = !self::pdo()->inTransaction();
        if ($own) self::begin();
        try {
            $res = $fn();
            if ($own) self::commit();
            return $res;
        } catch (Throwable $e) {
            if ($own) self::rollback();
            throw $e;
        }
    }

    /** Ekspresi tanggal-saja lintas driver untuk kolom datetime */
    public static function dateExpr(string $col): string
    {
        return self::isMysql() ? "DATE($col)" : "date($col)";
    }

    public static function tableExists(string $table): bool
    {
        try {
            if (self::isMysql()) {
                return (bool)self::val('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]);
            }
            return (bool)self::val("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name = ?", [$table]);
        } catch (Throwable $e) { return false; }
    }

    public static function columns(string $table): array
    {
        if (!self::tableExists($table)) return [];
        if (self::isMysql()) {
            return array_column(self::all('SELECT COLUMN_NAME AS name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?', [$table]), 'name');
        }
        return array_column(self::all('PRAGMA table_info(' . self::q($table) . ')'), 'name');
    }
}
