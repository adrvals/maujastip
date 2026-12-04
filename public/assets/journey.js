// Portal customer (desain Journey) — header, notifikasi, carousel testimoni, angka berjalan. Tanpa pustaka luar.
(function () {
  'use strict';
  var kurangGerak = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* header: transparan di atas hero, blur saat di-scroll */
  var head = document.querySelector('[data-jhead]');
  if (head) {
    var cekHead = function () { head.classList.toggle('di-atas', window.scrollY < 12); };
    cekHead();
    window.addEventListener('scroll', cekHead, { passive: true });
  }

  /* notifikasi: bisa ditutup; yang "ok"/"info" hilang sendiri */
  document.querySelectorAll('.j-flash > div').forEach(function (d) {
    var b = document.createElement('button');
    b.type = 'button'; b.className = 'j-tutup'; b.setAttribute('aria-label', 'Tutup'); b.textContent = '×';
    b.addEventListener('click', function () { d.remove(); });
    d.appendChild(b);
    if (d.classList.contains('ok') || d.classList.contains('info')) setTimeout(function () { if (d.isConnected) d.remove(); }, 9000);
  });

  /* angka customer berjalan saat terlihat */
  document.querySelectorAll('[data-hitung]').forEach(function (el) {
    var akhir = parseInt(el.getAttribute('data-hitung'), 10) || 0;
    var suffix = el.getAttribute('data-akhir') || '';
    var fmt = function (n) { return n.toLocaleString('id-ID') + suffix; };
    if (kurangGerak || !('IntersectionObserver' in window) || akhir <= 0) { el.textContent = fmt(akhir); return; }
    var io = new IntersectionObserver(function (en) {
      if (!en[0].isIntersecting) return;
      io.disconnect();
      var mulai = null, lama = 1400;
      var langkah = function (t) {
        if (!mulai) mulai = t;
        var p = Math.min(1, (t - mulai) / lama);
        el.textContent = fmt(Math.round(akhir * (1 - Math.pow(1 - p, 3))));
        if (p < 1) requestAnimationFrame(langkah);
      };
      requestAnimationFrame(langkah);
    }, { threshold: 0.4 });
    io.observe(el);
  });

  /* carousel: geser otomatis, bisa di-swipe, berhenti saat disorot/disentuh */
  document.querySelectorAll('[data-carbox]').forEach(function (box) {
    var car = box.querySelector('[data-car]'), jalur = car && car.querySelector('.jalur');
    if (!jalur) return;
    var kartu = Array.prototype.slice.call(jalur.children);
    if (kartu.length < 2) return;
    var titik = box.querySelector('[data-titik]');
    var i = 0, timer = null, jeda = false;

    function perLayar() {
      var w = kartu[0].getBoundingClientRect().width;
      return w > 0 ? Math.max(1, Math.round(car.clientWidth / w)) : 1;
    }
    function maks() { return Math.max(0, kartu.length - perLayar()); }
    function geserKe(n) {
      var m = maks();
      i = n > m ? 0 : (n < 0 ? m : n);
      var x = kartu[i].offsetLeft - kartu[0].offsetLeft;
      jalur.style.transform = 'translateX(' + (-x) + 'px)';
      if (titik) Array.prototype.forEach.call(titik.children, function (b, k) { b.classList.toggle('on', k === i); b.setAttribute('aria-current', k === i ? 'true' : 'false'); });
    }
    function buatTitik() {
      box.classList.toggle('j-carbox-diam', maks() === 0);   // semua kartu sudah terlihat → panah & titik disembunyikan
      if (!titik) return;
      titik.innerHTML = '';
      for (var k = 0; k <= maks(); k++) {
        var b = document.createElement('button');
        b.type = 'button'; b.setAttribute('aria-label', 'Testimoni ' + (k + 1));
        (function (n) { b.addEventListener('click', function () { geserKe(n); mulai(); }); })(k);
        titik.appendChild(b);
      }
    }
    function mulai() {
      clearInterval(timer);
      if (kurangGerak) return;
      timer = setInterval(function () { if (!jeda && !document.hidden && maks() > 0) geserKe(i + 1); }, 5000);
    }

    var prev = box.querySelector('[data-prev]'), next = box.querySelector('[data-next]');
    if (prev) prev.addEventListener('click', function () { geserKe(i - 1); mulai(); });
    if (next) next.addEventListener('click', function () { geserKe(i + 1); mulai(); });
    box.addEventListener('mouseenter', function () { jeda = true; });
    box.addEventListener('mouseleave', function () { jeda = false; });
    box.addEventListener('focusin', function () { jeda = true; });
    box.addEventListener('focusout', function () { jeda = false; });

    // swipe (sentuh & mouse)
    var x0 = null, y0 = 0, dx = 0, basis = 0;
    jalur.addEventListener('pointerdown', function (e) {
      if (e.pointerType === 'mouse' && e.button !== 0) return;
      x0 = e.clientX; y0 = e.clientY; dx = 0; jeda = true;
      basis = -(kartu[i].offsetLeft - kartu[0].offsetLeft);
      jalur.classList.add('geser');
    });
    window.addEventListener('pointermove', function (e) {
      if (x0 === null) return;
      dx = e.clientX - x0;
      if (Math.abs(dx) > Math.abs(e.clientY - y0)) jalur.style.transform = 'translateX(' + (basis + dx) + 'px)';
    });
    var lepas = function () {
      if (x0 === null) return;
      jalur.classList.remove('geser');
      x0 = null; jeda = false;
      if (dx < -50) geserKe(i + 1); else if (dx > 50) geserKe(i - 1); else geserKe(i);
      mulai();
    };
    window.addEventListener('pointerup', lepas);
    window.addEventListener('pointercancel', lepas);
    jalur.addEventListener('click', function (e) { if (Math.abs(dx) > 8) { e.preventDefault(); e.stopPropagation(); } }, true);
    jalur.addEventListener('dragstart', function (e) { e.preventDefault(); });

    var ukur;
    window.addEventListener('resize', function () { clearTimeout(ukur); ukur = setTimeout(function () { buatTitik(); geserKe(Math.min(i, maks())); }, 150); });
    buatTitik(); geserKe(0); mulai();
  });
})();
