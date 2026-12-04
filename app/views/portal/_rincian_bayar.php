<?php
/**
 * v1.9.3 — Rincian pembayaran yang SUDAH MASUK & disetujui admin, supaya customer bisa menghitung sendiri.
 * Hanya pembayaran aktif (payments, tidak dibatalkan) milik invoice ini. Angka akhir memakai nilai yang sama dengan invoice
 * (InvoiceRepo::recalc), jadi selalu cocok dengan kartu invoice, PDF, dan gambar.
 * v1.9.3: bukti transfer yang dikirim customer digabung ke tabel ini (status = ikon): pending (jam), diterima (centang hijau), ditolak (X).
 * Pembayaran yang dicatat admin tanpa bukti langsung berstatus centang. Bukti pending/ditolak TIDAK dihitung ke angka invoice.
 * Variabel: $inv (InvoiceRepo::full), $buktiDaftar (opsional), $terbuka (bool).
 */
$bayar = array_values($inv['payments'] ?? []);
$tg = Jr::tagihan($inv);
$jumlahKeluar = 0.0;
$paymentRows = [];
$ikSt = [
  'pending' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
  'ok' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
  'tolak' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>',
];
$tglPendek = function (string $d): string {
    $t = strtotime($d); if (!$t) return '';
    $x = Jr::tgl(date('Y-m-d', $t));
    return date('Y', $t) === date('Y') ? preg_replace('/\s\d{4}$/', '', $x) : $x;
};
$baris = [];
// 1) pembayaran yang sudah dicatat admin (dengan atau tanpa bukti) → langsung centang
foreach ($bayar as $b) {
    $amt = (float)$b['amount'];
    if ($amt < 0) $jumlahKeluar += -$amt;
    $jenis = PaymentRepo::KINDS[$b['kind']] ?? $b['kind'];
    $metode = trim((string)$b['method']);
    $note = trim((string)$b['note']);
    if (str_starts_with($note, 'Bukti transfer dari portal')) $note = '';
    $ket = $amt < 0 ? $jenis . ($metode !== '' && strcasecmp($metode, $jenis) !== 0 ? ' · ' . $metode : '') : ($metode !== '' ? $metode : $jenis);
    $baris[] = ['t' => (int)strtotime((string)$b['paid_at']), 'tgl' => $tglPendek((string)$b['paid_at']), 'ket' => $ket,
                'dari' => trim((string)$b['sender_name']), 'cat' => $note, 'amt' => $amt, 'st' => 'ok', 'lbl' => 'Diterima', 'tt' => 'Pembayaran sudah dicatat', 'bukti' => []];
    $paymentRows[] = ['row' => array_key_last($baris), 'payment' => $b];
}
// 2) bukti dari customer yang belum jadi pembayaran: menunggu dicek / ditolak (yang disetujui sudah muncul di atas)
$pendingProofs = [];
foreach ((array)($buktiDaftar ?? []) as $p) {
    $stp = (string)($p['status'] ?? '');
    if (!in_array($stp, ['menunggu', 'diakui', 'ditolak'], true)) continue;
    if (!empty($p['invoice_id']) && (int)$p['invoice_id'] !== (int)$inv['id']) continue;
    if (in_array($stp, ['menunggu', 'diakui'], true)) {
        $pendingProofs[] = $p;
        continue;
    }
    $tolak = $stp === 'ditolak';
    $tp = (string)($p['paid_date'] ?? '') ?: substr((string)($p['created_at'] ?? ''), 0, 10);
    $baris[] = ['t' => (int)strtotime($tp), 'tgl' => $tglPendek($tp), 'ket' => 'Transfer', 'dari' => trim((string)($p['sender_name'] ?? '')),
                'cat' => $tolak ? 'Alasan: ' . trim((string)($p['reject_reason'] ?? 'bukti tidak sesuai')) . ' — kirim ulang yang benar.' : '',
                'amt' => (float)($p['amount'] ?? 0), 'st' => $tolak ? 'tolak' : 'pending', 'lbl' => $tolak ? 'Ditolak' : 'Pending',
                'tt' => $tolak ? 'Bukti ditolak admin' : 'Bukti terkirim, menunggu dicek admin'];
}
$cocok = [];
$jumlahCocokPerBayar = [];
foreach ($pendingProofs as $i => $p) {
    $cocok[$i] = [];
    $tglBukti = (string)($p['paid_date'] ?? '');
    $namaBukti = trim((string)($p['sender_name'] ?? ''));
    if ((int)($p['invoice_id'] ?? 0) !== (int)$inv['id'] || $tglBukti === '' || $namaBukti === '') continue;
    foreach ($paymentRows as $j => $data) {
        $pay = $data['payment'];
        $tglBayar = substr((string)($pay['paid_at'] ?? ''), 0, 10);
        $namaBayar = trim((string)($pay['sender_name'] ?? ''));
        if ((int)($pay['bank_tx_id'] ?? 0) <= 0 || (float)$pay['amount'] <= 0
            || abs((float)$pay['amount'] - (float)$p['amount']) >= 0.5
            || (int)($pay['trip_id'] ?? 0) !== (int)($inv['trip_id'] ?? 0)
            || $tglBayar !== $tglBukti || $namaBayar === ''
            || Util::similarPct($namaBukti, $namaBayar) < 70) continue;
        $cocok[$i][] = $j;
        $jumlahCocokPerBayar[$j] = ($jumlahCocokPerBayar[$j] ?? 0) + 1;
    }
}
foreach ($cocok as $i => $daftar) {
    if (count($daftar) !== 1 || ($jumlahCocokPerBayar[$daftar[0]] ?? 0) !== 1) continue;
    $paymentRow = $paymentRows[$daftar[0]]['row'];
    $baris[$paymentRow]['bukti'][] = $pendingProofs[$i];
    unset($pendingProofs[$i]);
}
foreach ($pendingProofs as $p) {
    $tp = (string)($p['paid_date'] ?? '') ?: substr((string)($p['created_at'] ?? ''), 0, 10);
    $baris[] = ['t' => (int)strtotime($tp), 'tgl' => $tglPendek($tp), 'ket' => 'Transfer', 'dari' => trim((string)($p['sender_name'] ?? '')),
                'cat' => '', 'amt' => (float)($p['amount'] ?? 0), 'st' => 'pending', 'lbl' => 'Pending',
                'tt' => 'Bukti terkirim, menunggu dicek admin'];
}
usort($baris, fn($a, $b) => $a['t'] <=> $b['t']);
$terbuka = ($terbuka ?? true) || (bool)array_filter($baris, fn($r) => $r['st'] !== 'ok');
?>
<details class="kartu riw rincibayar" id="rincian-bayar" <?= $terbuka ? 'open' : '' ?>><summary>Rincian pembayaran masuk (<?= count($baris) ?>)</summary>
  <?php if (!$baris): ?><p class="muted" style="padding:0 0 14px;margin:0">Belum ada pembayaran.</p>
  <?php else: ?>
  <div class="rb-wrap"><table class="rb-tabel">
    <thead><tr><th>Tanggal</th><th>Keterangan</th><th class="r">Jumlah</th></tr></thead>
    <tbody>
    <?php foreach ($baris as $r): ?>
      <tr<?= $r['st'] !== 'ok' ? ' class="rb-' . $r['st'] . '"' : '' ?>>
        <td class="tg"><?= e($r['tgl']) ?></td>
        <td><div class="rb-ket-baris"><b><?= e($r['ket']) ?></b><span class="bs-inline bs-<?= $r['st'] ?>" title="<?= e($r['tt']) ?>"><?= $ikSt[$r['st']] ?><span><?= e($r['lbl']) ?></span></span></div><?php if ($r['dari'] !== ''): ?><small class="dari" title="<?= e($r['dari']) ?>">dari <?= e($r['dari']) ?></small><?php endif; ?><?php if (!empty($r['bukti'])): ?><small class="cat" title="Bukti upload merujuk ke pembayaran ini, tetapi verifikasi bukti admin belum selesai.">Bukti customer juga diunggah · menunggu dicek</small><?php endif; ?><?php if ($r['cat'] !== ''): ?><small class="cat" title="<?= e($r['cat']) ?>"><?= e($r['cat']) ?></small><?php endif; ?></td>
        <td class="r"><b><?= $r['amt'] < 0 ? '− ' . rp(-$r['amt']) : rp($r['amt']) ?></b></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
  <div class="rb-hitung">
    <div><span>Total tagihan invoice</span><b><?= rp($inv['total']) ?></b></div>
    <div><span>Total pembayaran masuk<?= $jumlahKeluar > 0.5 ? ' (sudah dikurangi pengembalian ' . rp($jumlahKeluar) . ')' : '' ?></span><b>− <?= rp($inv['paid']) ?></b></div>
    <div class="rb-hasil"><span><?= e($tg['label']) ?></span><b><?= e($tg['nilai']) ?></b></div>
  </div>
</details>
