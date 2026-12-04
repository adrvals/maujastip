<?php
/**
 * Modul Blast Manual (v31) — Pusat WA Blast & Email Blast (Tagihan, Barang Tiba, Resi, Info Umum)
 * yang diatur dan dijalankan sendiri oleh Admin/Owner.
 */

function blast_filter_dari_request(): array
{
    $jenis = (string)Util::get('jenis', Util::post('jenis', 'tagih'));
    if (!isset(Blast::JENIS[$jenis])) $jenis = 'tagih';
    $sasaranDef = Blast::sasaranDefault($jenis);
    $sasaran = (string)Util::get('sasaran', Util::post('sasaran', $sasaranDef));
    if (!isset(Blast::SASARAN[$sasaran])) $sasaran = $sasaranDef;
    $tripId = (int)Util::get('trip_id', Util::post('trip_id', TripKerja::id()));
    $maks = Tagih::maks(Util::get('maks', Util::post('maks', '100')));
    $status = (string)Util::get('status', Util::post('status', 'semua'));
    if (!in_array($status, ['semua', 'kunci'], true)) $status = 'semua';
    $q = trim((string)Util::get('q', Util::post('q', '')));
    return compact('jenis', 'sasaran', 'tripId', 'maks', 'status', 'q');
}

function act_blast_index(): void
{
    $f = blast_filter_dari_request();
    if (isset($_GET['trip_id']) && (int)$_GET['trip_id'] !== TripKerja::id() && (int)$_GET['trip_id'] >= 0) {
        TripKerja::pilih((int)$_GET['trip_id']);
        $f['tripId'] = TripKerja::id();
    }
    $data = Blast::daftarPenerima($f['tripId'], $f['sasaran'], $f['maks'], $f['status'], $f['q']);
    $tpl = Blast::templat($f['jenis']);
    View::render('blast/index', $f + [
        'rows'    => $data['rows'],
        'ringkas' => $data['ringkas'],
        'tpl'     => $tpl,
        'trips'   => Tagih::trips(),
    ], 'Blast Chat, WA & Email');
}

/** Simpan templat pesan & subjek untuk jenis blast ini. */
function act_blast_simpan_tpl(): void
{
    if (!Util::isPost()) Util::redirect(url('blast'));
    $f = blast_filter_dari_request();
    try {
        Blast::simpanTemplat($f['jenis'], $_POST);
        Audit::log('blast_tpl_simpan', 'settings', 'blast_' . $f['jenis']);
        Util::flash('ok', 'Templat <b>' . e(Blast::JENIS[$f['jenis']]) . '</b> berhasil disimpan.');
    } catch (Throwable $e) {
        Util::flash('error', e($e->getMessage()));
    }
    Util::redirect(url('blast', ['jenis' => $f['jenis'], 'sasaran' => $f['sasaran'], 'maks' => $f['maks'], 'status' => $f['status'], 'q' => $f['q']]));
}

/** Kirim Email Uji (1 email ke alamat admin sendiri) dengan data penerima pertama sebagai contoh. */
function act_blast_uji(): void
{
    if (!Util::isPost()) Util::redirect(url('blast'));
    $f = blast_filter_dari_request();
    try {
        $ke = strtolower(trim((string)Util::post('uji_email', (string)(Auth::user()['email'] ?? ''))));
        if (!Mailer::alamatValid($ke)) throw new InvalidArgumentException('Isi alamat email tujuan uji coba yang valid.');
        $data = Blast::daftarPenerima($f['tripId'], $f['sasaran'], $f['maks'], $f['status'], $f['q']);
        $contoh = $data['rows'][0] ?? [
            'invoice_name' => 'CONTOH CUSTOMER', 'real_name' => 'Contoh Customer', 'number' => 'INV-CONTOH-001',
            'trip_name' => TripKerja::nama(), 'total' => 550000, 'paid' => 200000, 'sisa' => 350000, 'persen' => 36,
            'kurir' => 'J&T Express', 'resi' => 'JP1234567890', 'link' => Mailer::tautan('portal'),
        ];
        $subjek = Mailer::rapikanSubjek(Blast::renderTeks((string)Util::post('subjek', ''), $contoh));
        $judul  = Blast::renderTeks((string)Util::post('judul', ''), $contoh);
        $tombol = Blast::renderTeks((string)Util::post('tombol', 'Buka Portal'), $contoh);
        $teks   = Blast::renderTeks((string)Util::post('isi', ''), $contoh);
        $html   = Mailer::bungkus($judul, Blast::teksKeHtmlEmail($teks, $contoh, $f['jenis']), $tombol !== '' ? [$tombol, (string)$contoh['link']] : null);
        Mailer::kirim($ke, '[UJI BLAST] ' . $subjek, $html);
        Util::flash('ok', 'Email uji coba berhasil dikirim ke <b>' . e($ke) . '</b> (menggunakan contoh data <b>' . e((string)$contoh['invoice_name']) . '</b>). Silakan cek kotak masuk.');
    } catch (Throwable $e) {
        Util::flash('error', 'Gagal kirim email uji: ' . e($e->getMessage()));
    }
    Util::redirect(url('blast', ['jenis' => $f['jenis'], 'sasaran' => $f['sasaran'], 'maks' => $f['maks'], 'status' => $f['status'], 'q' => $f['q']]));
}

/** Eksekusi Email Blast ke customer yang dicentang admin. */
function act_blast_email(): void
{
    if (!Util::isPost()) Util::redirect(url('blast'));
    $f = blast_filter_dari_request();
    try {
        $pilihKeys = array_flip(array_map('strval', (array)($_POST['pilih'] ?? [])));
        if (!$pilihKeys) throw new InvalidArgumentException('Centang minimal satu customer penerima di tabel bawah.');
        $subjekTpl = trim((string)Util::post('subjek', ''));
        $judulTpl  = trim((string)Util::post('judul', ''));
        $tombolTpl = trim((string)Util::post('tombol', 'Buka Portal'));
        $isiTpl    = trim((string)Util::post('isi', ''));
        if ($subjekTpl === '' || $isiTpl === '') throw new InvalidArgumentException('Subjek email dan Isi pesan tidak boleh kosong.');

        // Simpan juga sebagai templat terakhir bila dicentang
        if (Util::post('simpan_tpl') === '1') {
            Blast::simpanTemplat($f['jenis'], ['subjek' => $subjekTpl, 'judul' => $judulTpl ?: $subjekTpl, 'tombol' => $tombolTpl, 'isi' => $isiTpl]);
        }

        $data = Blast::daftarPenerima($f['tripId'], $f['sasaran'], $f['maks'], $f['status'], $f['q']);
        $terpilih = array_values(array_filter($data['rows'], fn($r) => isset($pilihKeys[$r['row_key']])));
        if (!$terpilih) throw new InvalidArgumentException('Tidak ada penerima yang cocok dengan pilihan.');

        $h = Blast::kirimEmailBlast($terpilih, $f['jenis'], $subjekTpl, $judulTpl ?: $subjekTpl, $tombolTpl, $isiTpl);
        if ($h['antre'] < 1) {
            throw new RuntimeException('Tidak ada customer terpilih yang memiliki alamat email valid (' . $h['dilewati'] . ' belum mengisi email). Kamu bisa mengisi email customer di tabel atau gunakan WA Blast.');
        }
        Util::flash('ok', '📧 <b>' . $h['antre'] . ' email blast</b> berhasil dimasukkan ke antrean pengiriman & langsung diproses bertahap (anti-spam).'
            . ($h['dilewati'] > 0 ? ' (' . $h['dilewati'] . ' customer dilewati karena belum ada alamat email).' : ''));
    } catch (Throwable $e) {
        Util::flash('error', e($e->getMessage()));
    }
    Util::redirect(url('blast', ['jenis' => $f['jenis'], 'sasaran' => $f['sasaran'], 'maks' => $f['maks'], 'status' => $f['status'], 'q' => $f['q']]));
}

/** Catat bahwa 1 pesan WA Blast telah dikirim oleh admin (dipanggil otomatis via AJAX saat tombol antrean WA diklik). */
function act_blast_wa_catat(): void
{
    if (!Util::isPost()) Util::json(['ok' => false, 'pesan' => 'Method not allowed'], 405);
    $cid = (int)Util::post('cid', 0);
    $invId = (int)Util::post('invoice_id', 0);
    $jenis = (string)Util::post('jenis', 'tagih');
    $phone = Util::normPhone((string)Util::post('wa', ''));
    $pesan = mb_substr(trim((string)Util::post('pesan', '')), 0, 4000);
    try {
        if ($invId > 0 || $cid > 0) {
            Db::insert('wa_log', [
                'invoice_id' => $invId, 'customer_id' => $cid, 'mode' => 'blast_semi',
                'phone' => $phone, 'message' => $pesan, 'status' => 'terkirim',
                'response' => 'WA Blast manual (' . $jenis . ')',
                'created_by' => Auth::username(), 'created_at' => Util::now(),
            ]);
        }
        $ditagihInfo = null;
        if ($jenis === 'tagih' && $invId > 0) {
            $ditagihInfo = Tagih::catat($invId, 'WA Blast manual');
        }
        Util::json(['ok' => true, 'ditagih' => $ditagihInfo]);
    } catch (Throwable $e) {
        Util::json(['ok' => false, 'pesan' => $e->getMessage()]);
    }
}

/** Simpan cepat alamat email customer langsung dari tabel Blast. */
function act_blast_email_simpan(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    $cid = (int)Util::post('cid', 0);
    $email = strtolower(trim((string)Util::post('email', '')));
    try {
        if ($cid <= 0 || !CustomerRepo::find($cid)) throw new RuntimeException('Customer tidak ditemukan.');
        if ($email !== '' && !Mailer::alamatValid($email)) throw new InvalidArgumentException('Format alamat email tidak valid.');
        Db::update('customers', ['email' => $email !== '' ? $email : null, 'email_ok_at' => $email !== '' ? Util::now() : null, 'updated_at' => Util::now()], 'id = :id', ['id' => $cid]);
        Audit::log('customer_email_blast', 'customer', $cid, null, ['email' => $email]);
        Util::json(['ok' => true, 'email' => $email, 'valid' => $email !== '']);
    } catch (Throwable $e) {
        Util::json(['ok' => false, 'pesan' => $e->getMessage()]);
    }
}

/** Unduh CSV daftar WA Blast + Email Blast yang sudah terisi pesan personal masing-masing customer. */
function act_blast_csv(): void
{
    Persetujuan::hanyaOwner('Ekspor data blast customer');
    $f = blast_filter_dari_request();
    $tpl = Blast::templat($f['jenis']);
    $isiTpl = trim((string)Util::post('isi', Util::get('isi', $tpl['isi'])));
    $subTpl = trim((string)Util::post('subjek', Util::get('subjek', $tpl['subjek'])));
    $data = Blast::daftarPenerima($f['tripId'], $f['sasaran'], $f['maks'], $f['status'], $f['q']);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="blast-' . $f['jenis'] . '-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Customer', 'No Invoice', 'Trip', 'WhatsApp', 'Email', 'Total', 'Dibayar', 'Sisa Tagihan', 'Subjek Personal', 'Pesan Personal', 'Link Portal']);
    foreach ($data['rows'] as $r) {
        fputcsv($out, Util::csvBaris([
            $r['invoice_name'], $r['number'], $r['trip_name'], $r['wa_norm'], $r['email'],
            (int)$r['total'], (int)$r['paid'], (int)$r['sisa'],
            Blast::renderTeks($subTpl, $r), Blast::renderTeks($isiTpl, $r), $r['link']
        ]));
    }
    fclose($out);
    exit;
}


/** v38: Eksekusi Blast ke Ekosistem Chat Messenger Web (Chat Inbox Customer) untuk customer yang dicentang. */
function act_blast_chat(): void
{
    if (!Util::isPost()) Util::redirect(url('blast'));
    $f = blast_filter_dari_request();
    try {
        $pilihKeys = array_flip(array_map('strval', (array)($_POST['pilih'] ?? [])));
        if (!$pilihKeys) throw new InvalidArgumentException('Centang minimal satu customer penerima di tabel bawah.');
        $isiTpl = trim((string)Util::post('isi', ''));
        if ($isiTpl === '') throw new InvalidArgumentException('Isi pesan blast tidak boleh kosong.');

        if (Util::post('simpan_tpl') === '1') {
            $subjekTpl = trim((string)Util::post('subjek', ''));
            $judulTpl  = trim((string)Util::post('judul', ''));
            $tombolTpl = trim((string)Util::post('tombol', 'Buka Portal'));
            Blast::simpanTemplat($f['jenis'], ['subjek' => $subjekTpl, 'judul' => $judulTpl ?: $subjekTpl, 'tombol' => $tombolTpl, 'isi' => $isiTpl]);
        }

        $data = Blast::daftarPenerima($f['tripId'], $f['sasaran'], $f['maks'], $f['status'], $f['q']);
        $terpilih = array_values(array_filter($data['rows'], fn($r) => isset($pilihKeys[$r['row_key']])));
        if (!$terpilih) throw new InvalidArgumentException('Tidak ada penerima yang cocok dengan pilihan.');

        $h = Blast::kirimChatBlast($terpilih, $f['jenis'], $isiTpl);
        if ($h['terkirim'] < 1) {
            throw new RuntimeException('Tidak ada pesan chat yang berhasil dikirim.');
        }
        Util::flash('ok', '💬 <b>' . $h['terkirim'] . ' pesan Blast Chat Inbox (Messenger Web)</b> berhasil dikirim langsung ke ruang obrolan masing-masing customer!');
    } catch (Throwable $e) {
        Util::flash('error', e($e->getMessage()));
    }
    Util::redirect(url('blast', ['jenis' => $f['jenis'], 'sasaran' => $f['sasaran'], 'maks' => $f['maks'], 'status' => $f['status'], 'q' => $f['q']]));
}

/** v38: Kirim 1 pesan Blast ke Chat Inbox satuan langsung dari baris tabel Blast (AJAX). */
function act_blast_chat_satuan(): void
{
    if (!Util::isPost()) Util::json(['ok' => false, 'pesan' => 'Method not allowed'], 405);
    $cid = (int)Util::post('cid', 0);
    $invId = (int)Util::post('invoice_id', 0);
    $jenis = (string)Util::post('jenis', 'tagih');
    $pesan = mb_substr(trim((string)Util::post('pesan', '')), 0, 2000);
    try {
        if ($cid <= 0) throw new InvalidArgumentException('Customer tidak valid.');
        if ($pesan === '') throw new InvalidArgumentException('Isi pesan masih kosong.');
        $m = Chat::kirim(['cid' => $cid, 'dari' => 'admin', 'isi' => $pesan]);
        $ditagihInfo = null;
        if ($jenis === 'tagih' && $invId > 0) {
            $ditagihInfo = Tagih::catat($invId, 'Chat Inbox Blast');
        }
        Util::json(['ok' => true, 'tid' => (int)$m['thread_id'], 'ditagih' => $ditagihInfo]);
    } catch (Throwable $e) {
        Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422);
    }
}
