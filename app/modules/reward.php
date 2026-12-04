<?php
/** Reward (v1.7.4): peringkat customer untuk hadiah, dan pemberian voucher khusus ke pemenangnya. */

/** Kumpulkan parameter + hasil peringkat dari query string. */
function reward_hitung(): array
{
    $tab = (string)Util::get('tab', 'trip');
    if (!in_array($tab, ['trip', 'rentang', 'duluan'], true)) $tab = 'trip';
    $trips = Db::all('SELECT id, name FROM trips ORDER BY id DESC LIMIT 60');
    $tripId = (int)Util::get('trip_id', $trips ? (int)$trips[0]['id'] : 0);
    if ($tab !== 'rentang' && $tripId <= 0 && $trips) $tripId = (int)$trips[0]['id'];
    $gabung = (string)Util::get('gabung', '') === '1';
    $lunas = (string)Util::get('lunas', '') === '1';
    $limit = Reward::limit(Util::get('limit', 10));
    $dari = (string)Util::get('dari', date('Y-m-d', strtotime(Util::today() . ' -30 days')));
    $sampai = (string)Util::get('sampai', Util::today());
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari)) $dari = date('Y-m-d', strtotime(Util::today() . ' -30 days'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) $sampai = Util::today();
    $nominalTeks = (string)Util::get('nominal', '500000');
    $nominal = Reward::nominalDaftar($nominalTeks);
    if (!$nominal) $nominal = [500000.0];

    $hasil = [];   // judul => daftar baris
    if ($tab === 'trip') $hasil['Invoice terbesar'] = Reward::perTrip($tripId, $gabung, $lunas);
    elseif ($tab === 'rentang') $hasil['Nilai terbesar ' . Util::fmtDate($dari) . ' – ' . Util::fmtDate($sampai)] = Reward::perRentang($dari, $sampai, $tripId, $gabung, $lunas);
    else foreach ($nominal as $n) $hasil['Lebih dulu mencapai ' . Util::rp($n)] = Reward::duluan($tripId, $n);

    return compact('tab', 'trips', 'tripId', 'gabung', 'lunas', 'limit', 'dari', 'sampai', 'nominalTeks', 'nominal', 'hasil');
}

function act_reward_index(): void
{
    $d = reward_hitung();
    if ((string)Util::get('unduh', '') === '1') { reward_unduh($d); return; }
    $d['bisaBeri'] = Auth::can('settings');
    View::render('reward/index', $d, 'Reward');
}

function reward_unduh(array $d): void
{
    $tripNama = '';
    foreach ($d['trips'] as $t) if ((int)$t['id'] === (int)$d['tripId']) $tripNama = $t['name'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="reward-' . $d['tab'] . '-' . date('Ymd') . '.csv"');
    $o = fopen('php://output', 'w');
    fwrite($o, "\xEF\xBB\xBF");
    foreach ($d['hasil'] as $judul => $rows) {
        fputcsv($o, [$judul . ($tripNama !== '' && $d['tab'] !== 'rentang' ? ' — ' . $tripNama : '')], ',', '"', '');
        if ($d['tab'] === 'duluan') {
            fputcsv($o, ['Peringkat', 'Customer', 'Tercapai pada', 'Barang yang menembus', 'Total saat itu', 'Total sekarang'], ',', '"', '');
            foreach ($rows as $r) fputcsv($o, Util::csvBaris([$r['rank'], $r['nama'], $r['tercapai'], $r['barang'], (int)$r['jumlah_saat_itu'], (int)$r['total_kini']]), ',', '"', '');
        } else {
            fputcsv($o, ['Peringkat', 'Customer', 'Invoice', 'Nilai barang'], ',', '"', '');
            foreach ($rows as $r) fputcsv($o, Util::csvBaris([$r['rank'], $r['nama'], $r['nomor'], (int)$r['nilai']]), ',', '"', '');
        }
        fputcsv($o, [], ',', '"', '');
    }
    fclose($o);
    exit;
}

/** Buat voucher khusus untuk customer terpilih dari peringkat. */
function act_reward_beri(): void
{
    Auth::require('settings');
    if (!Util::isPost()) Util::redirect(url('reward'));
    $balik = (string)Util::post('balik', '');
    // hanya kembali ke halaman Reward di situs ini (tanpa alamat luar)
    $kembali = ($balik !== '' && strpos($balik, 'r=reward') !== false && !preg_match('~^([a-z][a-z0-9+.-]*:|//)~i', $balik)) ? $balik : url('reward');
    try {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['cid'] ?? [])), fn($x) => $x > 0)));
        if (!$ids) throw new InvalidArgumentException('Centang minimal satu penerima.');
        if (count($ids) > 300) throw new InvalidArgumentException('Maksimal 300 penerima sekaligus.');
        $alasan = mb_substr(trim((string)Util::post('alasan', '')), 0, 255);
        $nid = Voucher::simpan($_POST + ['aktif' => 1], null, $ids, $alasan);
        Util::flash('ok', 'Voucher khusus dibuat untuk ' . count($ids) . ' customer. Mereka bisa mengklaimnya dari portal — kabari lewat tombol WA di bawah.');
        Util::redirect(url('voucher/lihat', ['id' => $nid]));
    } catch (Throwable $e) {
        Util::flash('error', e($e->getMessage()));
        Util::redirect($kembali);
    }
}
