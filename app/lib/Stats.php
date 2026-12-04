<?php
/** Stats - angka dashboard & laporan, seluruhnya dihitung dari database nyata dan mengikuti Buku Trip aktif. */
class Stats
{
    /** Bangun klausa WHERE dari filter yang dipakai bersama di dashboard & laporan. */
    public static function filters(array $f): array
    {
        $from = $f['from'] ?? '';
        $to   = $f['to'] ?? '';
        return ['from' => $from, 'to' => $to] + $f;
    }

    public static function overview(array $f = []): array
    {
        $from = $f['from'] ?? null; $to = $f['to'] ?? null;
        $wInv = ["i.status <> 'batal'", 'i.deleted_at IS NULL']; $aInv = [];
        if ($from) { $wInv[] = '(p.end_date IS NULL OR p.end_date >= ? OR SUBSTR(i.created_at,1,10) >= ?)'; $aInv[] = $from; $aInv[] = $from; }
        if ($to)   { $wInv[] = '(p.start_date IS NULL OR p.start_date <= ? OR SUBSTR(i.created_at,1,10) <= ?)'; $aInv[] = $to; $aInv[] = $to; }
        if (!empty($f['period_id']))  { $wInv[] = 'i.period_id = ?';  $aInv[] = (int)$f['period_id']; }
        if (!empty($f['customer_id'])){ $wInv[] = 'i.customer_id = ?';$aInv[] = (int)$f['customer_id']; }
        if (!empty($f['trip_id']))    { $wInv[] = 'i.trip_id = ?';    $aInv[] = (int)$f['trip_id']; }
        if (!empty($f['status']))     { $wInv[] = 'i.status = ?';     $aInv[] = $f['status']; }
        $joinInv = 'FROM invoices i LEFT JOIN periods p ON p.id = i.period_id WHERE ' . implode(' AND ', $wInv);

        $wOrd = ['o.deleted_at IS NULL']; $aOrd = [];
        if ($from) { $wOrd[] = 'o.order_date >= ?'; $aOrd[] = $from; }
        if ($to)   { $wOrd[] = 'o.order_date <= ?'; $aOrd[] = $to; }
        if (!empty($f['customer_id'])) { $wOrd[] = 'o.customer_id = ?'; $aOrd[] = (int)$f['customer_id']; }
        if (!empty($f['trip_id']))     { $wOrd[] = 'o.trip_id = ?';     $aOrd[] = (int)$f['trip_id']; }
        if (!empty($f['source']))      { $wOrd[] = 'o.source = ?';      $aOrd[] = $f['source']; }
        if (!empty($f['packing']))     { $wOrd[] = 'o.status = ?';      $aOrd[] = $f['packing']; }
        $joinOrd = 'FROM orders o WHERE ' . implode(' AND ', $wOrd);

        $wPay = ['py.voided_at IS NULL']; $aPay = [];
        if ($from) { $wPay[] = 'py.paid_at >= ?'; $aPay[] = $from; }
        if ($to)   { $wPay[] = 'py.paid_at <= ?'; $aPay[] = $to; }
        if (!empty($f['customer_id'])) { $wPay[] = 'py.customer_id = ?'; $aPay[] = (int)$f['customer_id']; }
        if (!empty($f['trip_id'])) {
            $wPay[] = '(py.trip_id = ? OR py.invoice_id IN (SELECT id FROM invoices WHERE trip_id = ?))';
            $aPay[] = (int)$f['trip_id'];
            $aPay[] = (int)$f['trip_id'];
        }
        $joinPay = 'FROM payments py WHERE ' . implode(' AND ', $wPay);
        $uangNyata = " AND COALESCE(py.method,'') NOT IN ('store credit','penyesuaian')";

        $masuk = (float)Db::val('SELECT COALESCE(SUM(py.amount),0) ' . $joinPay . $uangNyata . ' AND py.amount > 0', $aPay, 0);
        $wRef = ["kind = 'refund'", "status <> 'batal'"]; $aRef = [];
        if ($from) { $wRef[] = 'created_at >= ?'; $aRef[] = $from . ' 00:00:00'; }
        if ($to)   { $wRef[] = 'created_at <= ?'; $aRef[] = $to . ' 23:59:59'; }
        if (!empty($f['customer_id'])) { $wRef[] = 'customer_id = ?'; $aRef[] = (int)$f['customer_id']; }
        if (!empty($f['trip_id'])) { $wRef[] = 'source_invoice_id IN (SELECT id FROM invoices WHERE trip_id = ?)'; $aRef[] = (int)$f['trip_id']; }
        $refund = (float)Db::val('SELECT COALESCE(SUM(amount),0) FROM store_credits WHERE ' . implode(' AND ', $wRef), $aRef, 0);

        $expFilter = ['trip_id' => $f['trip_id'] ?? null, 'category_id' => $f['category_id'] ?? null];
        $tidInt = (int)($f['trip_id'] ?? 0);

        return [
            'total_order'      => (int)Db::val('SELECT COUNT(*) ' . $joinOrd, $aOrd, 0),
            'total_qty'        => (int)Db::val('SELECT COALESCE(SUM(o.qty),0) ' . $joinOrd, $aOrd, 0),
            'jumlah_customer'  => (!empty($f['trip_id']) || !empty($f['customer_id']) || !empty($f['period_id']))
                ? (int)Db::val('SELECT COUNT(DISTINCT i.customer_id) ' . $joinInv, $aInv, 0)
                : (int)Db::val('SELECT COUNT(*) FROM customers WHERE merged_into IS NULL OR merged_into = 0', [], 0),
            'jumlah_invoice'   => (int)Db::val('SELECT COUNT(*) ' . $joinInv, $aInv, 0),
            'nilai_invoice'    => (float)Db::val('SELECT COALESCE(SUM(i.total),0) ' . $joinInv, $aInv, 0),
            'total_dp'         => (float)Db::val("SELECT COALESCE(SUM(py.amount),0) " . $joinPay . $uangNyata . " AND py.kind = 'dp'", $aPay, 0),
            'total_pembayaran' => $masuk - $refund,
            'sisa_tagihan'     => (float)Db::val('SELECT COALESCE(SUM(i.balance),0) ' . $joinInv . " AND i.balance > 0", $aInv, 0),
            'total_pemasukan'  => $masuk - $refund,
            'total_masuk_kotor'=> $masuk,
            'total_refund'     => $refund,
            'total_pengeluaran'=> ExpenseRepo::total($from, $to, $expFilter),
            'per_grup'         => ExpenseRepo::perGrup($from, $to, $expFilter),
            'kas_masuk'        => self::kas('CR', $from, $to, $tidInt),
            'kas_keluar'       => self::kas('DB', $from, $to, $tidInt),
            'per_mata_uang'    => ExpenseRepo::byCurrency($from, $to, $expFilter),
            'tanpa_kurs'       => Fx::missingCount(),
            'invoice_sisa'     => (int)Db::val('SELECT COUNT(*) ' . $joinInv . " AND i.balance > 0", $aInv, 0),
            'invoice_belum_bayar' => (int)Db::val('SELECT COUNT(*) ' . $joinInv . " AND i.balance > 0 AND i.sent_at IS NULL", $aInv, 0),
            'nilai_belum_bayar'=> (float)Db::val('SELECT COALESCE(SUM(i.balance),0) ' . $joinInv . " AND i.balance > 0", $aInv, 0),
            'mutasi_belum'     => (int)Db::val("SELECT COUNT(*) FROM bank_transactions WHERE status = 'unmatched' AND direction = 'CR'" . ($tidInt > 0 ? ' AND trip_id = ?' : ''), $tidInt > 0 ? [$tidInt] : [], 0),
            'order_belum_cek'  => (int)Db::val("SELECT COUNT(*) FROM orders WHERE status = 'belum_dicek' AND deleted_at IS NULL AND takeout = 0" . ($tidInt > 0 ? ' AND trip_id = ?' : ''), $tidInt > 0 ? [$tidInt] : [], 0),
            'packing_belum'    => (int)Db::val("SELECT COUNT(DISTINCT invoice_id) FROM orders WHERE status = 'belum_dicek' AND deleted_at IS NULL AND takeout = 0" . ($tidInt > 0 ? ' AND trip_id = ?' : ''), $tidInt > 0 ? [$tidInt] : [], 0),
            'kirim_belum'      => (int)Db::val("SELECT COUNT(*) FROM shipments s WHERE s.status IN ('draft','siap_kirim') AND (s.awb IS NULL OR s.awb = '')
                                              AND s.invoice_id IN (SELECT id FROM invoices WHERE status <> 'batal' AND deleted_at IS NULL" . ($tidInt > 0 ? ' AND trip_id = ' . $tidInt : '') . ")", [], 0),
            'invoice_draft'    => (int)Db::val('SELECT COUNT(*) ' . $joinInv . " AND i.total <= 0.5 AND i.paid <= 0.5", $aInv, 0),
            'store_credit'     => (float)Db::val("SELECT COALESCE(SUM(amount - used_amount),0) FROM store_credits WHERE status = 'aktif'", [], 0),
        ];
    }

    /** Total mutasi bank per arah (CR = masuk, DB = keluar) pada rentang tanggal & Buku Trip. */
    private static function kas(string $arah, ?string $from, ?string $to, int $tripId = 0): float
    {
        $sql = 'SELECT COALESCE(SUM(amount),0) FROM bank_transactions WHERE direction = ?';
        $args = [$arah];
        if ($tripId > 0) { $sql .= ' AND trip_id = ?'; $args[] = $tripId; }
        if ($from) { $sql .= ' AND tx_date >= ?'; $args[] = $from; }
        if ($to)   { $sql .= ' AND tx_date <= ?'; $args[] = $to; }
        return (float)Db::val($sql, $args, 0);
    }

    public static function invoiceStatusBreakdown(array $f = []): array
    {
        $w = ["status <> 'batal'"]; $a = [];
        if (!empty($f['period_id'])) { $w[] = 'period_id = ?'; $a[] = (int)$f['period_id']; }
        if (!empty($f['trip_id'])) { $w[] = 'trip_id = ?'; $a[] = (int)$f['trip_id']; }
        $w[] = 'deleted_at IS NULL';
        return Db::all('SELECT status, COUNT(*) AS jumlah, COALESCE(SUM(total),0) AS nilai FROM invoices WHERE ' . implode(' AND ', $w) . ' GROUP BY status ORDER BY nilai DESC', $a);
    }

    public static function sourceBreakdown(?string $from = null, ?string $to = null, int $tripId = 0): array
    {
        $w = ['deleted_at IS NULL', 'takeout = 0']; $a = [];
        if ($tripId) { $w[] = 'trip_id = ?'; $a[] = $tripId; }
        if ($from) { $w[] = 'order_date >= ?'; $a[] = $from; }
        if ($to)   { $w[] = 'order_date <= ?'; $a[] = $to; }
        return Db::all("SELECT CASE WHEN source IS NULL OR source = '' THEN 'Tidak diisi' ELSE source END AS sumber,
                        COUNT(*) AS jumlah, COUNT(*) AS n, COALESCE(SUM(qty),0) AS qty, COALESCE(SUM(subtotal),0) AS nilai
                        FROM orders
                        WHERE " . implode(' AND ', $w) . ' GROUP BY sumber ORDER BY nilai DESC', $a);
    }

    public static function topCustomers(int $limit = 10, ?string $from = null, ?string $to = null, int $tripId = 0): array
    {
        $w = ["i.status <> 'batal'", 'i.deleted_at IS NULL']; $a = [];
        if ($tripId) { $w[] = 'i.trip_id = ?'; $a[] = $tripId; }
        if ($from) { $w[] = '(p.end_date IS NULL OR p.end_date >= ? OR SUBSTR(i.created_at,1,10) >= ?)'; $a[] = $from; $a[] = $from; }
        if ($to)   { $w[] = '(p.start_date IS NULL OR p.start_date <= ? OR SUBSTR(i.created_at,1,10) <= ?)'; $a[] = $to; $a[] = $to; }
        return Db::all('SELECT c.id, c.code, c.invoice_name, c.prio_tier, c.prio_rank,
                        COUNT(i.id) AS invoice,
                        COALESCE(SUM(i.total),0) AS nilai,
                        COALESCE(SUM(i.total),0) AS belanja,
                        COALESCE(SUM(i.paid),0) AS dibayar,
                        COALESCE(SUM(CASE WHEN i.balance > 0 THEN i.balance ELSE 0 END),0) AS sisa
                        FROM invoices i JOIN customers c ON c.id = i.customer_id LEFT JOIN periods p ON p.id = i.period_id
                        WHERE ' . implode(' AND ', $w) . ' GROUP BY c.id, c.code, c.invoice_name, c.prio_tier, c.prio_rank ORDER BY nilai DESC LIMIT ' . (int)$limit, $a);
    }

    public static function topItems(int $limit = 10, ?string $from = null, ?string $to = null, int $tripId = 0): array
    {
        $w = ['o.deleted_at IS NULL', 'o.takeout = 0']; $a = [];
        if ($tripId) { $w[] = 'o.trip_id = ?'; $a[] = $tripId; }
        if ($from) { $w[] = 'o.order_date >= ?'; $a[] = $from; }
        if ($to)   { $w[] = 'o.order_date <= ?'; $a[] = $to; }
        return Db::all("SELECT o.item_name, COALESCE(SUM(o.qty),0) AS qty, COUNT(*) AS baris, COALESCE(SUM(o.subtotal),0) AS nilai
                        FROM orders o
                        WHERE " . implode(' AND ', $w) . "
                        GROUP BY o.item_name
                        ORDER BY qty DESC, nilai DESC
                        LIMIT " . (int)$limit, $a);
    }

    public static function expenseByCategory(?string $from = null, ?string $to = null, int $tripId = 0): array
    {
        $w = ['1=1']; $a = [];
        if ($tripId) { $w[] = 'e.trip_id = ?'; $a[] = $tripId; }
        if ($from) { $w[] = 'e.tx_date >= ?'; $a[] = $from; }
        if ($to)   { $w[] = 'e.tx_date <= ?'; $a[] = $to; }
        return Db::all("SELECT COALESCE(k.name,'Tanpa Kategori') AS kategori, COUNT(*) AS jumlah,
                        COALESCE(SUM(e.amount_idr),0) AS total_idr
                        FROM expenses e LEFT JOIN expense_categories k ON k.id = e.category_id
                        WHERE " . implode(' AND ', $w) . ' GROUP BY kategori ORDER BY total_idr DESC', $a);
    }

    public static function dailyCash(int $days = 14, int $tripId = 0): array
    {
        $start = Util::addDays(Util::today(), -$days + 1);
        $wPay = $tripId > 0 ? ' AND (trip_id = ' . (int)$tripId . ' OR invoice_id IN (SELECT id FROM invoices WHERE trip_id = ' . (int)$tripId . '))' : '';
        $wExp = $tripId > 0 ? ' AND trip_id = ' . (int)$tripId : '';
        $in = Db::all("SELECT paid_at AS tgl, COALESCE(SUM(amount),0) AS nilai FROM payments WHERE voided_at IS NULL AND paid_at >= ? AND amount > 0 AND COALESCE(method,'') NOT IN ('store credit','penyesuaian')$wPay GROUP BY paid_at", [$start]);
        $out = Db::all("SELECT tx_date AS tgl, COALESCE(SUM(amount_idr),0) AS nilai FROM expenses WHERE tx_date >= ?$wExp GROUP BY tx_date", [$start]);
        $map = [];
        for ($i = 0; $i < $days; $i++) {
            $d = Util::addDays($start, $i);
            $map[$d] = ['tgl' => $d, 'masuk' => 0.0, 'keluar' => 0.0];
        }
        foreach ($in as $r)  if (isset($map[$r['tgl']])) $map[$r['tgl']]['masuk']  = (float)$r['nilai'];
        foreach ($out as $r) if (isset($map[$r['tgl']])) $map[$r['tgl']]['keluar'] = (float)$r['nilai'];
        return array_values($map);
    }
}
