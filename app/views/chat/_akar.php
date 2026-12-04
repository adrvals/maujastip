<?php
/**
 * v29/v38: titik pasang chat (tombol pojok kanan bawah + jendela chat gaya Facebook Messenger).
 * $mode = 'cust' | 'admin', $cid (customer), $layout = 'widget' | 'penuh'.
 */
$mode = $mode ?? 'cust';
$layout = $layout ?? 'widget';
$logo = Settings::get('logo_path');
$k = [
    'mode' => $mode, 'layout' => $layout, 'csrf' => Util::csrf(),
    'bisnis' => Settings::get('business_name', 'Admin'),
    'logo' => $logo ? Util::asset($logo) : '',
    'minji' => ['nama' => Chat::nama(), 'foto' => Chat::foto()],
    'judulTombol' => Chat::judulTombol(),
    'hariIni' => Util::fmtDate(Util::today()),
    'vapid' => Push::kunciPublik(),
    'sw' => Util::asset('sw.js'),
];
if ($mode === 'admin') {
    $u = Auth::user();
    $k += [
        'nama' => (string)($u['name'] ?? 'Admin'),
        'belum' => Chat::jumlahBelumDibaca(),
        'templat' => Chat::templat(),
        'mulaiT' => (int)($mulaiT ?? 0), 'mulaiPesan' => (int)($mulaiPesan ?? 0),
        'statusTeks' => Chat::statusAdmin()['online'] ? 'Status: online' : 'Status: offline',
        'boleh' => [
            'invoice' => Auth::can('invoices'), 'rs' => Auth::can('orders') || Auth::can('packing'), 'order' => Auth::can('orders'),
            'voucher' => Persetujuan::boleh('voucher_chat') !== 'dilarang', 'voucherSetuju' => Persetujuan::boleh('voucher_chat') === 'setuju',
        ],
        'api' => [
            'poll' => url('chat/poll'), 'daftar' => url('chat/daftar'), 'buka' => url('chat/buka'), 'lama' => url('chat/lama'),
            'kirim' => url('chat/kirim'), 'baca' => url('chat/baca'), 'ketik' => url('chat/ketik'), 'reaksi' => url('chat/reaksi'),
            'tarik' => url('chat/tarik'), 'tanya' => url('chat/tanya'), 'push' => url('chat/push'), 'halaman' => url('chat'),
            'invoice' => url('invoices/view'), 'belum' => url('chat/belum'), 'beres' => url('chat/beres'), 'cari' => url('chat/cari'),
            'catatan' => url('chat/catatan'), 'kartu_data' => url('chat/kartu_data'), 'voucher' => url('chat/voucher'),
            'jadikan_order' => url('chat/jadikan_order'), 'requests' => url('requests'), 'rsadmin' => url('rsadmin'),
            'customer_cari' => url('chat/customer_cari'), 'mulai_json' => url('chat/mulai_json'), 'multi_kirim' => url('chat/multi_kirim'),
        ],
    ];
} else {
    $cid = (int)($cid ?? 0);
    try { Pengumuman::salurkan($cid); } catch (Throwable $e) {}   // v30: pengumuman MinJi muncul saat customer membuka website
    $c = CustomerRepo::find($cid) ?: [];
    $t = Chat::thread($cid, false);
    $wa = Settings::get('wa_admin');
    $k += [
        'cid' => $cid, 'nama' => (string)($c['invoice_name'] ?? ''),
        'belum' => $t ? (int)$t['unread_cust'] : 0,
        'status' => Chat::statusAdmin() + ['aktif' => Chat::aktif(), 'wa' => $wa ? Util::waLink($wa, 'Halo admin, saya ' . ($c['invoice_name'] ?? '') . ' mau tanya (urgent).') : ''],
        // menu "+" (pilihan yang tidak relevan disembunyikan)
        'menu' => array_values(array_filter([
            'tanya',
            'bukti',
            Settings::bool('req_aktif', true) ? 'request' : '',
            'alamat',
            'urgent',
        ])),
        'api' => [
            'buka' => url('portal/chat_buka'), 'poll' => url('portal/chat_poll'), 'lama' => url('portal/chat_lama'), 'kirim' => url('portal/chat_kirim'),
            'baca' => url('portal/chat_baca'), 'ketik' => url('portal/chat_ketik'), 'reaksi' => url('portal/chat_reaksi'),
            'tanya_data' => url('portal/chat_tanya_data'), 'push' => url('portal/chat_push'), 'urgent' => url('portal/chat_urgent'),
            'bukti_data' => url('portal/chat_bukti_data'), 'bukti' => url('portal/chat_bukti'), 'request' => url('portal/chat_request'),
            'alamat_data' => url('portal/chat_alamat_data'), 'alamat' => url('portal/chat_alamat'), 'klaim' => url('portal/chat_klaim'),
            'kabari' => url('portal/chat_kabari'), 'terima' => url('portal/chat_terima'), 'ulasan' => url('portal/chat_ulasan'),
            'rs_tambah' => url('rs/tambah'),
        ],
    ];
}
?>
<link rel="stylesheet" href="<?= e(Util::asset('assets/chat.css')) ?>?v=<?= APP_VERSION ?>.<?= Util::mt('assets/chat.css') ?>">
<div id="chat-akar" hidden data-k="<?= e(json_encode($k, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"></div>
<script src="<?= e(Util::asset('assets/chat.js')) ?>?v=<?= APP_VERSION ?>.<?= Util::mt('assets/chat.js') ?>" defer></script>
