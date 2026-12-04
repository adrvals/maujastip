<?php
/**
 * WaTpl (v1.7.6) — semua templat pesan WhatsApp ke customer di satu tempat.
 *
 * Tiap templat punya teks bawaan; admin bisa menggantinya di Pengaturan › WhatsApp. Kolom dikosongkan = kembali ke
 * bawaan. Isian seperti {nama} diganti otomatis sesuai customer/invoice masing-masing. Sebelum dikirim, admin masih
 * bisa mengubah isi pesan di jendela "Susun pesan" (lihat app.js) — perubahan di jendela itu hanya berlaku untuk
 * satu pesan itu, tidak menyimpan apa pun.
 */
class WaTpl
{
    /** key => [label, keterangan, kunci pengaturan, teks bawaan, isian yang tersedia] */
    public static function daftar(): array
    {
        return [
            'invoice' => ['Kirim invoice', 'Dipakai tombol "Kirim via WhatsApp" di halaman invoice.',
                'wa_message_template', null,
                ['{nama}','{nama_asli}','{no_invoice}','{periode}','{trip}','{bisnis}','{total}','{dibayar}','{sisa}','{jumlah_barang}','{link}','{rekening}']],
            'tagih' => ['Tagih / ingatkan pembayaran', 'Dipakai tombol "Tagih WA" di Pembayaran & DP › Perlu ditagih.',
                'wat_tagih',
                "Halo kak {nama} 👋\n\nIni admin {bisnis}, mau mengingatkan invoice {no_invoice} ({trip}).\n\nTotal tagihan: {total}\nSudah dibayar: {dibayar} ({persen}%)\nSisa tagihan: {sisa}\n\nDetail invoice: {link}\n\n{rekening}\n\nKalau sudah transfer, kirim bukti bayarnya ke sini ya kak 🙏",
                ['{nama}','{no_invoice}','{periode}','{trip}','{bisnis}','{total}','{dibayar}','{sisa}','{persen}','{link}','{rekening}']],
            'req_followup' => ['Request barang — follow-up', 'Tombol WA pada request yang baru masuk.',
                'wat_req_followup',
                "Halo kak {nama} 👋\nIni admin {bisnis}, mau follow-up request barang kakak:\n*{barang}*\n\nKami cek dulu ketersediaannya ya kak 🙏",
                ['{nama}','{barang}','{bisnis}']],
            'req_dicari' => ['Request barang — masih dicari', 'Tombol "WA: masih dicari".',
                'wat_req_dicari',
                "Halo kak {nama} 👋\nUpdate request barang kakak: *{barang}* masih kami carikan ya kak 🔍\nBegitu ada kepastian (ada / tidak ada) langsung kami kabari. Terima kasih sudah sabar menunggu 🙏",
                ['{nama}','{barang}','{bisnis}']],
            'req_ada' => ['Request barang — ada', 'Tombol WA setelah request dijadikan invoice.',
                'wat_req_ada',
                "Halo kak {nama} 🎉\nBarang *{barang}* ADA dan sudah kami masukkan ke invoice {no_invoice}.\nHarga {harga} x {qty} pcs. Terima kasih kak!",
                ['{nama}','{barang}','{no_invoice}','{harga}','{qty}','{bisnis}']],
            'req_tidak_ada' => ['Request barang — tidak ada', 'Tombol "WA: tidak ada".',
                'wat_req_tidak_ada',
                "Halo kak {nama} 🙏\nMohon maaf, barang *{barang}* yang kakak request sedang tidak tersedia.\nKalau ada request lain, kabari kami lagi ya kak.",
                ['{nama}','{barang}','{bisnis}']],
            'voucher' => ['Voucher khusus — kabari pemenang', 'Tombol "Kabari WA" di daftar penerima voucher khusus.',
                'wat_voucher',
                "Halo {nama} 👋\n\nSelamat! Kamu dapat voucher khusus \"{voucher}\" ({nilai}).\nMasuk ke portal {link} lalu klaim vouchernya sebelum {sampai}, otomatis terpakai di invoice berikutnya. 🩵",
                ['{nama}','{voucher}','{nilai}','{sampai}','{link}','{bisnis}']],
            'pin' => ['Ajak membuat PIN', 'Tombol "Ajak buat PIN" di daftar customer.',
                'portal_pin_wa_template', null, ['{nama}','{link}']],
            'inbox' => ['Balas pesan dari portal', 'Tombol "Balas via WhatsApp" di Kotak masuk.',
                'wat_inbox',
                'Halo {nama}, ini admin {bisnis}. Kami balas pesan kamu dari portal ya.',
                ['{nama}','{bisnis}']],
            'ulasan' => ['Terima kasih atas ulasan / masukan', 'Tombol WA di menu Ulasan (admin).',
                'wat_ulasan',
                "Halo kak {nama} 🩵\n\nTerima kasih sudah menulis untuk {bisnis}. Masukan kakak sangat berarti buat kami dan benar-benar kami baca satu per satu 🙏",
                ['{nama}','{bisnis}']],
            'sapa' => ['Sapa customer (profil customer)', 'Tombol "WhatsApp" di halaman profil customer.',
                'wat_sapa', 'Halo {nama}', ['{nama}','{bisnis}']],
        ];
    }

    /** Teks bawaan. 'invoice' dan 'pin' punya bawaan di Settings::defaults. */
    public static function bawaan(string $key): string
    {
        $d = self::daftar()[$key] ?? null;
        if (!$d) return '';
        if ($d[3] !== null) return $d[3];
        return (string)(Settings::defaults()[$d[2]] ?? '');
    }

    /** Teks templat yang berlaku (sudah diubah admin, atau bawaan bila kosong). */
    public static function teks(string $key): string
    {
        $d = self::daftar()[$key] ?? null;
        if (!$d) return '';
        $v = trim(Settings::get($d[2], ''));
        return $v !== '' ? Settings::get($d[2], '') : self::bawaan($key);
    }

    /** Isi templat dengan nilai. $nilai: ['{nama}' => 'Rina', ...]. Nilai tidak diproses ulang (aman dari "{...}" di nama). */
    public static function isi(string $key, array $nilai): string
    {
        $nilai += ['{bisnis}' => Settings::get('business_name', 'kami')];
        return strtr(self::teks($key), $nilai);
    }

    /** Simpan templat dari form (kunci pengaturan => teks). Kosong = pakai bawaan. */
    public static function simpan(array $post): int
    {
        $n = 0; $pairs = [];
        foreach (self::daftar() as $key => $d) {
            if ($key === 'invoice' || !array_key_exists($d[2], $post)) continue;
            $v = str_replace("\r\n", "\n", trim((string)$post[$d[2]]));
            // sama persis dengan bawaan = tidak perlu disimpan (supaya perubahan bawaan di versi baru ikut terbaca)
            $pairs[$d[2]] = ($v === self::bawaan($key)) ? '' : mb_substr($v, 0, 2000);
            $n++;
        }
        if ($pairs) Settings::setMany($pairs);
        return $n;
    }

    /** Isian untuk templat 'tagih' dari satu baris (invoice + customer) hasil query ringkas. */
    public static function nilaiTagih(array $r): array
    {
        $total = (float)$r['total']; $paid = (float)$r['paid'];
        $persen = $total > 0 ? (int)floor($paid * 100 / $total + 1e-9) : 0;
        return [
            '{nama}' => (string)$r['invoice_name'], '{no_invoice}' => (string)$r['number'],
            '{periode}' => !empty($r['start_date']) ? Periods::label(['start_date' => $r['start_date'], 'end_date' => $r['end_date']]) : '-',
            '{trip}' => (string)($r['trip_name'] ?? '') !== '' ? (string)$r['trip_name'] : '-',
            '{total}' => Util::rp($total), '{dibayar}' => Util::rp($paid), '{sisa}' => Util::rp(max(0, $total - $paid)),
            '{persen}' => (string)$persen, '{link}' => Wa::portalLinkNo((string)$r['number']), '{rekening}' => Wa::rekening(),
        ];
    }
}
