<?php
/**
 * v30 #18 Oper barang — dari halaman Invoice, Order, dan Packing.
 * Halaman ringkas: pilih customer tujuan (yang sudah ada), jumlah pcs, alasan → pratinjau dua tagihan → Oper.
 */
function oper_kembali(array $o): string
{
    $k = (string)Util::get('kembali', (string)Util::post('kembali', ''));
    // hanya alamat di dalam aplikasi ini (tidak boleh dialihkan ke situs lain)
    $p = $k !== '' && !preg_match('~[\r\n\\\\]~', $k) && !str_starts_with($k, '//') ? parse_url($k) : false;
    if ($p && !isset($p['scheme']) && !isset($p['host']) && str_ends_with((string)($p['path'] ?? ''), 'index.php') && str_starts_with((string)($p['query'] ?? ''), 'r=')) return $k;
    return url('invoices/view', ['id' => (int)$o['invoice_id']]);
}

function act_oper_index(): void
{
    $o = OrderRepo::find((int)Util::get('order_id', 0));
    if (!$o) { Util::flash('error', 'Barang tidak ditemukan.'); Util::redirect(url('orders')); }
    $dari = CustomerRepo::find((int)$o['customer_id']) ?: [];
    View::render('oper/index', [
        'o' => $o, 'dari' => $dari, 'inv' => InvoiceRepo::find((int)$o['invoice_id']) ?: [],
        'tidakBisa' => Oper::alasanTidakBisa($o), 'maks' => Oper::maks($o), 'perluSetuju' => Oper::perluSetuju($o),
        'mode' => Persetujuan::boleh('oper'), 'kembali' => oper_kembali($o),
        'label' => Oper::label([(int)$o['id']])[(int)$o['id']] ?? [],
        'menunggu' => Persetujuan::menungguUntuk('order', [(int)$o['id']])[(int)$o['id']] ?? '',
    ], 'Oper barang');
}

/** Cari customer tujuan (hanya yang sudah terdaftar). */
function act_oper_cari(): void
{
    $kecuali = (int)Util::get('kecuali', 0);
    $out = [];
    foreach (CustomerRepo::search((string)Util::get('q', ''), 12) as $r) {
        if ((int)$r['id'] === $kecuali) continue;
        $out[] = ['id' => (int)$r['id'], 'nama' => (string)$r['invoice_name'], 'asli' => (string)$r['real_name'], 'kode' => (string)$r['code'], 'order' => (int)$r['order_count']];
    }
    Util::json(['ok' => true, 'data' => $out]);
}

function act_oper_pratinjau(): void
{
    try {
        $p = Oper::pratinjau((int)Util::get('order_id', 0), (int)Util::get('qty', 0), (int)Util::get('ke', 0));
        Util::json(['ok' => true, 'p' => $p, 'rp' => [
            'nilai' => rp($p['nilai']), 'asal_total' => rp($p['asal']['total']), 'asal_baru' => rp($p['asal']['total_baru']), 'asal_sisa' => rp($p['asal']['sisa_baru']),
            'tuj_total' => rp($p['tujuan']['total']), 'tuj_baru' => rp($p['tujuan']['total_baru']), 'tuj_sisa' => rp($p['tujuan']['sisa_baru']),
        ]]);
    } catch (Throwable $ex) { Util::json(['ok' => false, 'pesan' => $ex->getMessage()]); }
}

function act_oper_jalankan(): void
{
    if (!Util::isPost()) Util::redirect(url('orders'));
    $oid = (int)Util::post('order_id', 0);
    $o = OrderRepo::find($oid);
    $balik = $o ? oper_kembali($o) : url('orders');
    $qty = (int)Util::post('qty', 0); $ke = (int)Util::post('ke', 0);
    $alasan = (string)Util::post('alasan', ''); $catatan = (string)Util::post('catatan', '');
    try {
        if (!$o) throw new RuntimeException('Barang tidak ditemukan.');
        $p = Oper::pratinjau($oid, $qty, $ke);   // periksa dulu (pesan jelas sebelum diajukan)
        if (!isset(Oper::ALASAN[$alasan])) throw new InvalidArgumentException('Pilih alasan oper: Kesepakatan customer atau Salah input.');
        if ($p['perlu_setuju']) {
            Persetujuan::minta('oper', [
                'judul' => 'Oper ' . $qty . ' pcs ' . $p['barang'] . ' → ' . $p['tujuan']['nama'],
                'ringkasan' => 'Dari ' . $p['asal']['nama'] . ' (' . $p['asal']['nomor'] . ') ke ' . $p['tujuan']['nama'] . ' (' . $p['tujuan']['nomor'] . ')'
                    . ($p['dibeli'] > 0 ? "\n" . $p['dibeli'] . ' pcs sudah dibeli.' : '') . ($p['asal']['bayar'] > 0.5 ? "\nInvoice asal sudah dibayar " . rp($p['asal']['bayar']) . '.' : ''),
                'nominal' => $p['nilai'], 'alasan' => Oper::ALASAN[$alasan] . (trim($catatan) !== '' ? ': ' . trim($catatan) : ''),
                'sebelum' => ['Tagihan ' . $p['asal']['nama'] => rp($p['asal']['total']), 'Tagihan ' . $p['tujuan']['nama'] => rp($p['tujuan']['total'])],
                'sesudah' => ['Tagihan ' . $p['asal']['nama'] => rp($p['asal']['total_baru']), 'Tagihan ' . $p['tujuan']['nama'] => rp($p['tujuan']['total_baru'])],
                'ref_type' => 'order', 'ref_id' => $oid, 'customer_id' => (int)$o['customer_id'], 'invoice_id' => (int)$o['invoice_id'], 'kembali' => $balik,
            ]);
        }
        $h = Oper::jalankan($oid, $qty, $ke, $alasan, $catatan, (int)Util::post('dari', 0));
        Util::flash('ok', '↪ ' . $qty . ' pcs ' . e($p['barang']) . ' dioper ke <b>' . e($p['tujuan']['nama']) . '</b> (' . e((string)$h['invoice_tujuan']['number']) . '). '
            . 'Tagihan ' . e($p['asal']['nama']) . ' sekarang ' . rp($h['invoice_asal']['total']) . ', ' . e($p['tujuan']['nama']) . ' ' . rp($h['invoice_tujuan']['total']) . '.');
    } catch (PersetujuanSelesai $ps) { throw $ps; }
    catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); Util::redirect(url('oper', ['order_id' => $oid, 'kembali' => $balik])); }
    Util::redirect($balik);
}
