/**
 * ocr-nominal.js (v1.9.2) — membaca NOMINAL transfer dari teks hasil OCR bukti transfer.
 * Dipakai di browser (window.OcrNominal) dan di Node untuk pengujian (module.exports).
 *
 * Prinsip: hasilnya hanya SARAN. Tiap kandidat diberi nilai berdasarkan petunjuk di sekitarnya
 * (awalan Rp/IDR, kata "nominal / total / jumlah / transfer", tanda "saldo / biaya admin / referensi" yang mengurangi nilai),
 * lalu diberi tingkat keyakinan: 'tinggi' | 'sedang' | 'rendah'. Customer selalu diminta memastikan angkanya.
 */
(function (root) {
  'use strict';

  var MIN = 1000, MAX = 500000000;
  var KATA_BAIK = /(nominal|total|jumlah|amount|transfer\s*(?:berhasil|sebesar)|sebesar|terpakai)/i;
  var KATA_BURUK = /(\bsaldo\b(?!\s*terpakai)|biaya|\badmin\b|\bfee\b|\bref(?:erensi)?\b|\bno\.?\s|\bnomor\b|\brek(?:ening)?\b|\bkode\b|\bva\b|virtual|\bid\s*trans|cashback|\bpoin\b|diskon|promo|potongan|voucher|hemat|ongkir|lainnya|bonus|\blimit\b|\bjam\b|\bwaktu\b|\btanggal\b)/i;
  var KATA_BIAYA = /(biaya|\badmin\b|\bfee\b)/i;

  /** Ubah "750,000.00" / "200.000,00" / "1.234.567" / "750000" menjadi angka rupiah utuh; null bila tak masuk akal. */
  function angka(tok) {
    var t = String(tok).replace(/[^\d.,]/g, '');
    if (!t) return null;
    // buang pecahan sen di ujung: ,00 / .00 / ,50 (dua digit setelah pemisah TERAKHIR, dan sebelumnya ada ribuan atau memang pecahan)
    var m = t.match(/^(.*?)[.,](\d{2})$/);
    if (m && /\d/.test(m[1]) && !/^\d{1,3}$/.test(m[1].replace(/[.,]/g, '')) ) { t = m[1]; }
    else if (m && /[.,]\d{3}/.test(m[1])) { t = m[1]; }
    else if (m && m[2] === '00') { t = m[1]; }
    var d = t.replace(/[.,]/g, '');
    if (!/^\d+$/.test(d) || d.length > 12) return null;
    var n = parseInt(d, 10);
    return n;
  }

  /** Semua angka bernilai uang dalam satu teks, lengkap dengan konteks barisnya. */
  function kandidat(teks) {
    var baris = String(teks || '').replace(/\r/g, '').split('\n');
    var out = [];
    var re = /(-\s*)?((?:rp|idr)\.?\s*)?(-?\d{1,3}(?:[.,]\d{3})+(?:[.,]\d{1,2})?|\d{4,9}(?:[.,]\d{1,2})?)(?![\d])/gi;
    for (var i = 0; i < baris.length; i++) {
      var b = baris[i], m;
      re.lastIndex = 0;
      while ((m = re.exec(b)) !== null) {
        if (m[1] || m[3].charAt(0) === '-') continue;                       // angka bertanda minus = potongan, bukan nominal
        var n = angka(m[3]);
        if (n === null || n < MIN || n > MAX) continue;
        var rp = !!m[2];
        var polos = !/[.,]/.test(m[3]);                                    // tanpa pemisah ribuan
        var ctxBaris = b + ' ' + (i > 0 ? baris[i - 1] : '');
        if (!rp && n >= 1900 && n <= 2100 && polos) continue;              // tahun
        if (!rp && polos && !KATA_BAIK.test(ctxBaris)) continue;           // angka polos tanpa petunjuk (kode pos, referensi, nomor)
        // lewati angka yang bagian dari rangkaian digit panjang (nomor rekening / referensi)
        var sekitar = b.substr(Math.max(0, m.index - 1), m[0].length + 2);
        if (/\d{11,}/.test(sekitar.replace(/[\s.,]/g, ''))) continue;
        out.push({ n: n, rp: rp, baris: b, prev: i > 0 ? baris[i - 1] : '', ctx: ctxBaris, i: i, mentah: m[0].replace(/^-\s*/, '').trim() });
      }
    }
    return out;
  }

  function nilai(k, semua) {
    var s = 0;
    if (k.rp) s += 5;
    var lokal = k.baris.replace(k.mentah, ' ');
    var labelPendek = k.prev.trim().length > 0 && k.prev.trim().length < 32;   // label di baris sendiri, nilainya di baris berikutnya
    var sisaLokal = lokal.replace(/rp|idr/ig, '').replace(/[^A-Za-z]/g, '');
    if (KATA_BAIK.test(lokal)) s += 4; else if (labelPendek && KATA_BAIK.test(k.prev) && sisaLokal.length < 4) s += 3;
    if (KATA_BURUK.test(lokal)) s -= 6; else if (labelPendek && KATA_BURUK.test(k.prev) && sisaLokal.length < 4) s -= 5;
    // muncul berulang (judul + rincian) → lebih meyakinkan
    var ulang = 0; for (var j = 0; j < semua.length; j++) if (semua[j].n === k.n && semua[j] !== k) ulang++;
    s += Math.min(ulang, 2) * 2;
    // angka bulat ratusan/ribuan lebih lazim sebagai nominal transfer daripada angka acak
    if (k.n % 100 === 0) s += 1;
    // letak: nominal biasanya di bagian atas / tengah bukti
    s -= k.i * 0.05;
    return s;
  }

  /**
   * @param {string} teks hasil OCR
   * @returns {{amount:(number|null), conf:('tinggi'|'sedang'|'rendah'|''), kandidat:Array}}
   */
  function baca(teks) {
    var semua = kandidat(teks);
    if (!semua.length) return { amount: null, conf: '', kandidat: [] };
    var nilaiK = semua.map(function (k) { return { k: k, s: nilai(k, semua) }; });
    nilaiK.sort(function (a, b) { return b.s - a.s; });
    var atas = nilaiK[0];
    // "Total transaksi" = nominal + biaya admin: yang diterima penerima adalah NOMINAL-nya (sama dengan mutasi bank)
    var biaya = semua.filter(function (k) { return KATA_BIAYA.test(k.baris.replace(k.mentah, ' ')) || (k.prev.trim().length < 32 && KATA_BIAYA.test(k.prev) && k.baris.replace(k.mentah, '').replace(/rp|idr/ig, '').replace(/[^A-Za-z]/g, '').length < 4); }).map(function (k) { return k.n; });
    if (biaya.length && !/nominal/i.test(atas.k.baris.replace(atas.k.mentah, ' '))) {
      for (var q = 1; q < nilaiK.length; q++) {
        var c = nilaiK[q];
        if (/nominal/i.test(c.k.baris.replace(c.k.mentah, ' ')) && biaya.some(function (f) { return c.k.n + f === atas.k.n; })) { atas = c; break; }
      }
    }
    // kumpulkan nilai berbeda untuk membandingkan "pesaing"
    var pesaing = null;
    for (var i = 0; i < nilaiK.length; i++) if (nilaiK[i].k.n !== atas.k.n && nilaiK[i].s <= atas.s + 99 && !(biaya.indexOf(nilaiK[i].k.n) >= 0)) { pesaing = nilaiK[i]; break; }
    var selisih = pesaing ? atas.s - pesaing.s : 99;
    var conf;
    if (atas.s >= 8 && selisih >= 3) conf = 'tinggi';
    else if (atas.s >= 4 && selisih >= 1.5) conf = 'sedang';
    else conf = 'rendah';
    return {
      amount: atas.k.n, conf: conf,
      kandidat: nilaiK.slice(0, 5).map(function (x) { return { n: x.k.n, skor: Math.round(x.s * 10) / 10, baris: x.k.baris.trim().slice(0, 60) }; })
    };
  }

  var api = { baca: baca, angka: angka, kandidat: kandidat };
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
  else root.OcrNominal = api;
})(typeof window !== 'undefined' ? window : this);
