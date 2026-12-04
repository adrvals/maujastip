<?php
/** Audit - catat siapa mengubah apa, kapan, nilai sebelum & sesudah. */
class Audit
{
    /** v30: catatan tambahan otomatis (mis. "disetujui dari pengajuan #12 oleh Najla") selama aksi persetujuan dijalankan. */
    public static string $catatan = '';

    /** v1.9.3: rahasia (hash/PIN/token) tidak boleh ikut tersimpan di jejak audit. */
    private static function bersihkan($v)
    {
        if (!is_array($v)) return $v;
        foreach ($v as $k => $x) {
            if (is_string($k) && in_array(strtolower($k), ['password', 'password_hash', 'pin', 'pin_hash', 'token', 'secret', 'app_secret'], true)) $v[$k] = '[disembunyikan]';
            elseif (is_array($x)) $v[$k] = self::bersihkan($x);
        }
        return $v;
    }

    public static function log(string $action, string $entity = '', $entityId = '', $before = null, $after = null, string $note = ''): void
    {
        try {
            Db::insert('audit_log', [
                'user_id'     => Auth::id(),
                'username'    => Auth::username(),
                'action'      => $action,
                'entity'      => $entity,
                'entity_id'   => (string)$entityId,
                'before_json' => $before === null ? null : json_encode(self::bersihkan($before), JSON_UNESCAPED_UNICODE),
                'after_json'  => $after === null ? null : json_encode(self::bersihkan($after), JSON_UNESCAPED_UNICODE),
                'note'        => self::$catatan !== '' ? trim($note . ' · ' . self::$catatan, ' ·') : $note,
                'ip'          => Util::ip(),
                'created_at'  => Util::now(),
            ]);
        } catch (Throwable $e) { /* audit tidak boleh menggagalkan transaksi bisnis */ }
    }

    public static function forEntity(string $entity, $id, int $limit = 100): array
    {
        return Db::all('SELECT * FROM audit_log WHERE entity = ? AND entity_id = ? ORDER BY id DESC LIMIT ' . (int)$limit, [$entity, (string)$id]);
    }
}
