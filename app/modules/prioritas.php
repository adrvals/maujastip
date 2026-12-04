<?php
/**
 * Customer prioritas (v1.9.2) — halaman ADMIN saja. Ambang tingkat dipilih sendiri; tag tidak pernah tampil ke customer.
 */
function act_prioritas_index(): void
{
    if (Util::isPost() && Util::post('aksi') === 'simpan') {
        try {
            $n = Prioritas::simpan($_POST);
            Util::flash('ok', Prioritas::aktif() ? 'Pengaturan disimpan. ' . $n . ' customer berstatus prioritas.' : 'Pengaturan disimpan. Fitur Prioritas sedang MATI — tidak ada lencana yang tampil.');
        } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
        Util::redirect(url('prioritas'));
    }
    $q = trim((string)Util::get('q', ''));
    $tier = (int)Util::get('tier', 0);
    $w = ['(c.merged_into IS NULL OR c.merged_into = 0)']; $a = [];
    if ($q !== '') { $w[] = '(LOWER(c.invoice_name) LIKE ? OR LOWER(COALESCE(c.real_name, \'\')) LIKE ?)'; $k = '%' . mb_strtolower($q) . '%'; array_push($a, $k, $k); }
    elseif ($tier > 0) { $w[] = 'c.prio_rank >= ?'; $a[] = $tier; }
    else { $w[] = 'c.prio_rank > 0'; }
    $rows = Db::all('SELECT c.id, c.invoice_name, c.wa, c.prio_tier, c.prio_rank, c.prio_total, c.prio_manual, c.belanja_awal,
            (SELECT COUNT(*) FROM invoices i WHERE i.customer_id = c.id AND i.deleted_at IS NULL AND i.status <> \'batal\') AS jml_invoice,
            (SELECT COALESCE(SUM(CASE WHEN i.balance > 0 THEN i.balance ELSE 0 END), 0) FROM invoices i WHERE i.customer_id = c.id AND i.deleted_at IS NULL AND i.status <> \'batal\') AS sisa
        FROM customers c WHERE ' . implode(' AND ', $w) . ' ORDER BY c.prio_rank DESC, c.prio_total DESC, c.invoice_name LIMIT 100', $a);
    $tiers = Prioritas::tiers();
    $hitung = [];
    foreach ($tiers as $i => $t) $hitung[$i + 1] = (int)Db::val('SELECT COUNT(*) FROM customers WHERE (merged_into IS NULL OR merged_into = 0) AND prio_rank >= ?', [$i + 1], 0);
    View::render('prioritas/index', [
        'rows' => $rows, 'q' => $q, 'tier' => $tier, 'tiers' => $tiers, 'hitung' => $hitung,
        'aktif' => Prioritas::aktif(), 'dasar' => Prioritas::dasar(), 'periode' => Prioritas::periode(), 'minTrip' => Prioritas::minTrip(),
        'sim' => Prioritas::simulasi(array_column($tiers, 'ambang'), Prioritas::dasar(), Prioritas::periode(), Prioritas::minTrip()),
        'riwayat' => Db::all('SELECT l.*, c.invoice_name FROM prioritas_log l LEFT JOIN customers c ON c.id = l.customer_id ORDER BY l.id DESC LIMIT 15'),
    ], 'Customer prioritas');
}

/** Simulasi langsung saat ambang diubah (JSON): berapa customer di tiap ambang, tanpa menyimpan. */
function act_prioritas_simulasi(): void
{
    $amb = array_values(array_filter(array_map(fn($x) => (int)Util::parseNum($x), (array)($_GET['ambang'] ?? [])), fn($x) => $x > 0));
    $s = Prioritas::simulasi($amb, (string)Util::get('dasar', 'nilai'), (string)Util::get('periode', 'semua'), max(0, (int)Util::get('min_trip', 0)));
    Util::json(['ok' => true, 'total' => $s['total'], 'per' => $s['per'], 'tertinggi' => rp($s['tertinggi']), 'median' => rp($s['median'])]);
}

/** Atur manual satu customer + belanja sebelum memakai website. */
function act_prioritas_atur(): void
{
    if (!Util::isPost()) Util::redirect(url('prioritas'));
    try {
        $awalMentah = trim((string)Util::post('belanja_awal', ''));
        Prioritas::atur((int)Util::post('customer_id', 0), (string)Util::post('mode', ''), $awalMentah === '' ? null : Util::parseNum($awalMentah));
        Util::flash('ok', 'Pengaturan customer disimpan.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('prioritas'));
}

/** Hitung ulang semua customer (setelah banyak perubahan data). */
function act_prioritas_hitung(): void
{
    if (!Util::isPost()) Util::redirect(url('prioritas'));
    if (!Prioritas::aktif()) { Util::flash('error', 'Nyalakan fitur Prioritas dulu.'); Util::redirect(url('prioritas')); }
    Util::flash('ok', 'Dihitung ulang: ' . Prioritas::selaraskanSemua() . ' customer berstatus prioritas.');
    Util::redirect(url('prioritas'));
}
