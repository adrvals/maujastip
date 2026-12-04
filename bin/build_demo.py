#!/usr/bin/env python3
"""
bin/build_demo.py — merakit halaman DEMO dari tangkapan halaman sistem yang asli.

Alur: bin/smoke-style curl menyimpan HTML tiap halaman ke /tmp/demo, skrip ini
menyatukannya menjadi satu berkas HTML mandiri (CSS & gambar ditanam sebagai data URI)
dengan bilah tab untuk berpindah layar. Tidak ada data yang bisa diubah dari demo.
"""
import base64, mimetypes, os, re, sys

SRC = '/tmp/demo'
PUB = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'public')
OUT = sys.argv[1] if len(sys.argv) > 1 else '/home/claude/demo-sistem-jastip.html'

LAYAR = [
    ('portal',     'Portal customer', 'Halaman depan maujastipih.com yang dilihat customer.', True),
    ('verifikasi', 'Verifikasi',      'Nama saja tidak cukup — customer harus verifikasi dulu. Nomornya disamarkan acak.', True),
    ('portal-invoice-daftar', 'Invoice saya', 'Cukup satu invoice paling baru yang ditampilkan; sisanya di riwayat.', True),
    ('portal-invoice', 'Invoice versi web', 'Invoice sebagai halaman web yang bisa dipilih & di-zoom, plus tombol simpan sebagai gambar.', True),
    ('dashboard',  'Dashboard admin', 'Ringkasan harian dan daftar pekerjaan yang menunggu.', False),
    ('tulis',      'Tulis cepat',     'Catat order borongan saat live, satu baris satu order.', False),
    ('invoice',    'Invoice',         'Draft → validasi → finalisasi → kirim, lengkap dengan revisi.', False),
    ('packing',    'Packing',         'Satu ketukan ADA / KURANG / TIDAK ADA langsung tersimpan, invoice dihitung ulang.', False),
    ('belanja',    'Daftar belanja',  'Total pcs yang harus dibeli tampil besar; jumlah per customer bisa diturunkan saat kuota toko dibatasi.', False),
    ('order',      'Daftar order',    'Hapus massal, edit cepat di tempat, dan dua status: packing + sudah/belum dibeli.', False),
    ('inbox',      'Inbox customer',  'Pesan dari portal customer — tidak tenggelam di chat WhatsApp.', False),
    ('mutasi',     'Mutasi bank',     'Impor mutasi KlikBCA lalu cocokkan ke customer.', False),
    ('qris',       'Import QRIS',     'Laporan Merchant QRIS BCA dibaca dari judul kolomnya, masuk ke daftar mutasi yang sama.', False),
    ('shopee',     'Checkout Shopee', 'Dua kegunaan dipisah: memotong tagihan, atau hanya numpang gratis ongkir.', False),
    ('customer',   'Profil customer', 'Riwayat order, invoice, pembayaran, dan alias rekening.', False),
    ('laporan',    'Laporan',         'Enam jenis laporan dengan ekspor Excel, CSV, dan PDF.', False),
    ('pengaturan', 'Pengaturan',      'Semua tulisan & logo di portal customer bisa diubah dari sini.', False),
    ('perawatan',  'Perawatan',       'Ukuran data & pembersihan aman agar web tidak makin lambat.', False),
]


def data_uri(path_rel: str):
    p = os.path.join(PUB, path_rel.lstrip('/').split('?')[0])
    if not os.path.isfile(p):
        return None
    mime = mimetypes.guess_type(p)[0] or 'application/octet-stream'
    if p.endswith('.svg'):
        mime = 'image/svg+xml'
    with open(p, 'rb') as f:
        return 'data:%s;base64,%s' % (mime, base64.b64encode(f.read()).decode())


def isi_body(html: str) -> str:
    m = re.search(r'<body[^>]*>(.*)</body>', html, re.S)
    return m.group(1) if m else html


def bersihkan(html: str) -> str:
    html = re.sub(r'<script\b[^>]*>.*?</script>', '', html, flags=re.S)   # skrip halaman dibuang
    html = re.sub(r'<link\b[^>]*>', '', html)
    # gambar lokal ditanam
    def ganti(m):
        u = data_uri(m.group(1))
        return 'src="%s"' % (u if u else m.group(1))
    html = re.sub(r'src="(/(?:assets|uploads)/[^"]+)"', ganti, html)
    return html


def potong_baris(html: str, maks: int = 22) -> str:
    """Tabel sangat panjang dipotong agar berkas demo tetap ringan."""
    def per_tbody(m):
        isi = m.group(1)
        baris = re.findall(r'<tr\b.*?</tr>', isi, re.S)
        if len(baris) <= maks:
            return m.group(0)
        sisa = len(baris) - maks
        catatan = ('<tr><td colspan="12" style="text-align:center;color:var(--teks-2);padding:14px">'
                   '… %d baris lain disembunyikan agar demo ringan. Pada sistem asli semuanya tampil.'
                   '</td></tr>' % sisa)
        return '<tbody>' + ''.join(baris[:maks]) + catatan + '</tbody>'
    return re.sub(r'<tbody>(.*?)</tbody>', per_tbody, html, flags=re.S)


def main():
    css = []
    for nama in ('assets/app.css', 'assets/portal.css'):
        with open(os.path.join(PUB, nama), encoding='utf-8') as f:
            css.append(f.read())
    gaya = '\n'.join(css).replace('body.portal', '.portal')

    # sidebar dibuat sticky supaya tetap di dalam bingkai demo
    gaya += """
/* penyesuaian khusus halaman demo */
.layar .sidebar{position:sticky;height:100vh;top:0}
.layar .main{margin-left:0}
.layar .topbar{top:0}
@media (max-width:860px){ .layar .sidebar{position:fixed;height:auto} }
"""

    bagian = []
    tab = []
    for i, (kode, judul, ket, is_portal) in enumerate(LAYAR):
        berkas = os.path.join(SRC, kode + '.html')
        if not os.path.isfile(berkas):
            print('lewati (tidak ada):', kode); continue
        with open(berkas, encoding='utf-8') as f:
            isi = potong_baris(bersihkan(isi_body(f.read())))
        pembungkus = ' portal' if is_portal else ''
        bagian.append(
            '<section class="layar%s" id="layar-%s" %s aria-label="%s">%s</section>'
            % (pembungkus, kode, '' if i == 0 else 'hidden', judul, isi))
        tab.append('<button class="tab%s" data-layar="%s" type="button">%s</button>'
                   % (' on' if i == 0 else '', kode, judul))
    ket_map = {k: v for k, _, v, _ in [(a, b, c, d) for a, b, c, d in LAYAR]}

    kerangka = """<title>Demo Maujastipih</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
__GAYA__

/* ===== bingkai demo ===== */
:root{color-scheme:light}
body{background:#F4F5FC;margin:0}
.demo-bar{position:sticky;top:0;z-index:200;background:#232B4D;color:#fff;padding:10px 16px;
  display:flex;align-items:center;gap:12px;flex-wrap:wrap;box-shadow:0 6px 18px rgba(35,43,77,.18)}
.demo-bar .judul{font-weight:800;font-size:.98rem;display:flex;align-items:center;gap:9px}
.demo-bar .lencana{background:#F26A45;border-radius:999px;padding:3px 11px;font-size:.7rem;font-weight:800;letter-spacing:.06em}
.demo-bar .catatan{font-size:.8rem;opacity:.8;margin-left:auto}
.demo-tabs{display:flex;gap:6px;overflow-x:auto;padding:10px 16px;background:#2E3765;position:sticky;top:44px;z-index:199}
.demo-tabs .tab{white-space:nowrap;border:1px solid rgba(255,255,255,.18);background:transparent;color:#C9CEEA;
  border-radius:999px;padding:7px 14px;font-size:.83rem;font-weight:700;cursor:pointer;font-family:inherit}
.demo-tabs .tab:hover{background:rgba(255,255,255,.1);color:#fff}
.demo-tabs .tab.on{background:#fff;color:#232B4D;border-color:#fff}
.demo-ket{background:#fff;border-bottom:1px solid #E5E8F6;padding:11px 18px;font-size:.86rem;color:#767D9E}
.demo-ket b{color:#232B4D}
.layar{display:block}
.layar[hidden]{display:none}
.toast{position:fixed;left:50%;bottom:26px;transform:translateX(-50%) translateY(260%);background:#232B4D;color:#fff;
  padding:12px 20px;border-radius:14px;font-size:.88rem;font-weight:600;z-index:300;transition:transform .28s;
  box-shadow:0 14px 30px rgba(35,43,77,.3)}
.toast.on{transform:translateX(-50%) translateY(0)}
@media (max-width:700px){ .demo-bar .catatan{width:100%;margin-left:0} .demo-tabs{top:70px} }
@media (prefers-reduced-motion:reduce){ .toast{transition:none} }
</style>

<div class="demo-bar">
  <span class="judul"><span class="lencana">DEMO</span> Maujastipih · sistem jastip</span>
  <span class="catatan">Data contoh. Tombol &amp; formulir sengaja dinonaktifkan — buka di HP untuk melihat tampilan mobile.</span>
</div>
<div class="demo-tabs">__TAB__</div>
<div class="demo-ket" id="ket"></div>
__LAYAR__
<div class="toast" id="toast">Ini halaman demo — perubahan tidak disimpan.</div>

<script>
(function () {
  var ket = __KET__;
  var toast = document.getElementById('toast'), timer;
  function pesan(t) {
    toast.textContent = t; toast.classList.add('on');
    clearTimeout(timer); timer = setTimeout(function () { toast.classList.remove('on'); }, 2600);
  }
  function pilih(kode) {
    document.querySelectorAll('.layar').forEach(function (s) { s.hidden = s.id !== 'layar-' + kode; });
    document.querySelectorAll('.demo-tabs .tab').forEach(function (b) { b.classList.toggle('on', b.dataset.layar === kode); });
    document.getElementById('ket').innerHTML = '<b>' + (ket[kode] ? ket[kode][0] : '') + '</b> — ' + (ket[kode] ? ket[kode][1] : '');
    window.scrollTo({ top: 0, behavior: 'instant' in window ? 'instant' : 'auto' });
  }
  document.querySelectorAll('.demo-tabs .tab').forEach(function (b) {
    b.addEventListener('click', function () { pilih(b.dataset.layar); });
  });
  /* ikon interaktif portal tetap hidup di demo */
  document.addEventListener('click', function (e) {
    var chip = e.target.closest('.p-chip'); if (!chip) return;
    e.preventDefault(); e.stopPropagation();
    if (chip.dataset.jenis !== 'dalam') { pesan('Di sistem asli, ikon ini membuka ' + (chip.querySelector('.nama') || {}).textContent + '.'); return; }
    var nama = chip.querySelector('.nama');
    if (!chip.dataset.labelAsli) chip.dataset.labelAsli = nama ? nama.textContent : '';
    if (chip.classList.contains('siap')) {
      chip.classList.remove('siap');
      if (nama) nama.textContent = chip.dataset.labelAsli;
      var t = document.querySelector('.layar:not([hidden]) ' + chip.getAttribute('href'));
      if (t) t.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }
    document.querySelectorAll('.p-chip').forEach(function (c) {
      if (c === chip) return;
      c.classList.remove('sibuk', 'siap');
      if (c.dataset.labelAsli) c.querySelector('.nama').textContent = c.dataset.labelAsli;
    });
    chip.classList.add('sibuk');
    clearTimeout(chip._jam);
    chip._jam = setTimeout(function () {
      chip.classList.remove('sibuk'); chip.classList.add('siap');
      if (nama && chip.dataset.siap) nama.textContent = chip.dataset.siap;
    }, 1150);
  }, true);

  var peta = {'r=portal':'portal','r=dashboard':'dashboard','r=orders/bulk':'tulis','r=invoices':'invoice',
              'r=packing':'packing','r=bank':'mutasi','r=reports':'laporan','r=settings':'pengaturan',
              'r=customers':'customer','r=portal/verify':'verifikasi'};
  document.addEventListener('click', function (e) {
    var a = e.target.closest('a'); if (!a || a.closest('.p-chip')) return;
    var href = a.getAttribute('href') || '';
    if (href.indexOf('http') === 0 && href.indexOf('index.php') === -1) return; // tautan luar tetap jalan
    e.preventDefault();
    var tujuan = null;
    Object.keys(peta).forEach(function (k) { if (href.indexOf(encodeURI(k)) > -1 || href.indexOf(k) > -1) tujuan = peta[k]; });
    if (tujuan) { pilih(tujuan); } else { pesan('Halaman ini aktif di sistem asli. Demo hanya menampilkan layar utama.'); }
  });
  document.addEventListener('submit', function (e) { e.preventDefault(); pesan('Ini halaman demo — data tidak disimpan.'); });
  document.addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b || b.closest('.demo-tabs')) return;
    if (b.type === 'submit' || b.hasAttribute('data-copy')) return;
    e.preventDefault();
  });
  pilih('portal');
})();
</script>
"""
    html = (kerangka
            .replace('__GAYA__', gaya)
            .replace('__TAB__', ''.join(tab))
            .replace('__LAYAR__', '\n'.join(bagian))
            .replace('__KET__', repr({k: [j, c] for k, j, c, _ in LAYAR}).replace("'", '"')))

    with open(OUT, 'w', encoding='utf-8') as f:
        f.write(html)
    print('Demo dibuat: %s (%.0f KB, %d layar)' % (OUT, os.path.getsize(OUT) / 1024, len(bagian)))


if __name__ == '__main__':
    main()
