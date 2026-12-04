<?php
/**
 * Kartu "Request Barang" (v44 — Maks. 3 barang per permintaan, setiap barang bisa upload s/d 5 foto, Jumlah opsional).
 * Variabel: $pc = array customer yang sedang login portal (boleh null), $beli = nama barang dari tombol "Titip ini".
 */
$pc = $pc ?? null;
$beli = trim((string)($beli ?? ''));
?>
<div class="kartu" id="request">
  <div class="req-head-top">
    <div>
      <h3 style="margin:0 0 2px">Request Barang</h3>
      <p class="sub" style="margin:0">Hanya nama barang yang wajib diisi. Bisa lampirkan s/d 5 foto per barang (maks. 3 barang sekali kirim).</p>
    </div>
  </div>
  <form method="post" action="<?= e(url('portal/request')) ?>" enctype="multipart/form-data" class="form req-form-v44" data-req-form>
    <?= Util::csrfField() ?>
    <?php if ($pc): ?>
      <input type="hidden" name="cid" value="<?= (int)$pc['id'] ?>">
      <div class="penuh req-identitas">Request atas nama <b><?= e($pc['invoice_name']) ?></b></div>
    <?php else: ?>
      <div><label>Nama / Instagram *</label><input name="customer_name" required placeholder="Nama yang biasa dipakai order"></div>
      <div><label>Nomor WhatsApp *</label><input name="wa" required inputmode="tel" placeholder="08xxxxxxxxxx"></div>
    <?php endif; ?>

    <div class="penuh req-items-wrap" data-req-list>
      <div class="req-item-box" data-req-item>
        <div class="req-item-bar" data-req-bar hidden>
          <span class="req-item-lbl" data-req-num>Barang 1</span>
          <button type="button" class="req-item-del" data-req-hapus title="Hapus barang ini">&times; Hapus</button>
        </div>
        <div class="req-col-nama-full">
          <label data-req-label-nama>Nama Barang *</label>
          <input name="item_names[]" required placeholder="Contoh: Uniqlo Airism Hitam size M" value="<?= e($beli) ?>">
        </div>
        <div class="req-item-sub2">
          <div class="req-col-qty">
            <label>Jumlah <span class="muted">(opsional)</span></label>
            <input type="number" name="qtys[]" min="1" max="99" placeholder="1">
          </div>
          <div class="req-col-note">
            <label>Catatan <span class="muted">(opsional)</span></label>
            <input name="notes[]" placeholder="Warna / ukuran / alternatif">
          </div>
        </div>
        <div class="req-col-foto-multi">
          <div class="req-foto-head">
            <label style="margin:0">Foto Barang <span class="muted">(opsional · maks. 5 foto)</span></label>
            <span class="req-foto-count" data-req-fcount>0/5 foto</span>
          </div>
          <input type="file" name="photos_0[]" accept="image/*" multiple data-req-file hidden>
          <div class="req-foto-area">
            <div class="req-foto-thumbs" data-req-thumbs hidden></div>
            <button type="button" class="req-foto-pick" data-req-pick>📷 <span>Pilih foto (bisa sampai 5 gambar)</span></button>
          </div>
        </div>
      </div>
    </div>

    <div class="penuh req-footer-bar">
      <button type="button" class="req-btn-tambah" data-req-tambah>+ Tambah barang</button>
      <button class="btn u" type="submit" data-req-submit><?= Jr::ikon('kirim') ?> <span>Kirim Request</span></button>
    </div>
  </form>
</div>
<script>
(function(){
  if (window._mjiReqMultiV44) return;
  window._mjiReqMultiV44 = true;
  var MAKS_BARANG = 3;
  var MAKS_FOTO = 5;

  function sinkronFileInput(box) {
    var files = box._daftarFoto || [];
    var inp = box.querySelector('[data-req-file]');
    var thumbs = box.querySelector('[data-req-thumbs]');
    var cnt = box.querySelector('[data-req-fcount]');
    var pickBtn = box.querySelector('[data-req-pick]');
    if (cnt) cnt.textContent = files.length + '/' + MAKS_FOTO + ' foto';
    if (inp && window.DataTransfer) {
      try {
        var dt = new DataTransfer();
        files.forEach(function(f) { dt.items.add(f); });
        inp.files = dt.files;
      } catch (e) {}
    }
    if (thumbs) {
      thumbs.innerHTML = '';
      thumbs.hidden = (files.length === 0);
      files.forEach(function(f, fIdx) {
        var wrap = document.createElement('div');
        wrap.className = 'req-thumb-chip';
        var img = document.createElement('img');
        img.alt = f.name || ('Foto ' + (fIdx + 1));
        try { img.src = URL.createObjectURL(f); } catch (e) {}
        var del = document.createElement('button');
        del.type = 'button';
        del.className = 'req-thumb-del';
        del.innerHTML = '&times;';
        del.title = 'Hapus foto ini';
        del.onclick = function(ev) {
          ev.preventDefault();
          box._daftarFoto.splice(fIdx, 1);
          sinkronFileInput(box);
        };
        wrap.appendChild(img);
        wrap.appendChild(del);
        thumbs.appendChild(wrap);
      });
    }
    if (pickBtn) {
      pickBtn.hidden = (files.length >= MAKS_FOTO);
      var sp = pickBtn.querySelector('span');
      if (sp) sp.textContent = files.length > 0 ? ('+ Tambah foto lagi (' + files.length + '/' + MAKS_FOTO + ')') : 'Pilih foto (bisa sampai 5 gambar)';
    }
  }

  function pasangBoxFoto(box) {
    if (box._fotoInit) return;
    box._fotoInit = true;
    box._daftarFoto = [];
    var inp = box.querySelector('[data-req-file]');
    var pick = box.querySelector('[data-req-pick]');
    if (!inp || !pick) return;
    pick.addEventListener('click', function(ev) {
      ev.preventDefault();
      inp.click();
    });
    inp.addEventListener('change', function() {
      var dipilih = Array.prototype.slice.call(inp.files || []);
      if (!dipilih.length) return;
      if (!window.DataTransfer) {
        // Browser lama: batasi langsung
        box._daftarFoto = dipilih.slice(0, MAKS_FOTO);
        sinkronFileInput(box);
        return;
      }
      dipilih.forEach(function(f) {
        if (box._daftarFoto.length < MAKS_FOTO && /^image\//i.test(f.type || '')) {
          box._daftarFoto.push(f);
        }
      });
      sinkronFileInput(box);
    });
  }

  function segarkanForm(form) {
    var list = form.querySelector('[data-req-list]');
    if (!list) return;
    var items = list.querySelectorAll('[data-req-item]');
    var jml = items.length;
    items.forEach(function(el, idx) {
      pasangBoxFoto(el);
      var no = idx + 1;
      var bar = el.querySelector('[data-req-bar]');
      var num = el.querySelector('[data-req-num]');
      var lbl = el.querySelector('[data-req-label-nama]');
      var inp = el.querySelector('input[name="item_names[]"]');
      var fileInp = el.querySelector('[data-req-file]');
      if (bar) bar.hidden = (jml <= 1);
      if (num) num.textContent = 'Barang ' + no;
      if (lbl) lbl.textContent = (jml > 1 ? 'Nama Barang ' + no + ' *' : 'Nama Barang *');
      if (inp) inp.required = (idx === 0);
      if (fileInp) fileInp.name = 'photos_' + idx + '[]';
    });
    var btnTambah = form.querySelector('[data-req-tambah]');
    if (btnTambah) {
      btnTambah.hidden = (jml >= MAKS_BARANG);
      btnTambah.textContent = '+ Tambah barang' + (jml > 1 ? ' (' + jml + '/' + MAKS_BARANG + ')' : '');
    }
    var btnSub = form.querySelector('[data-req-submit] span');
    if (btnSub) {
      btnSub.textContent = jml > 1 ? ('Kirim ' + jml + ' Barang') : 'Kirim Request';
    }
  }

  document.querySelectorAll('[data-req-form]').forEach(segarkanForm);

  document.addEventListener('click', function(ev) {
    var t = ev.target.closest('[data-req-tambah]');
    if (t) {
      ev.preventDefault();
      var form = t.closest('[data-req-form]');
      if (!form) return;
      var list = form.querySelector('[data-req-list]');
      var items = list.querySelectorAll('[data-req-item]');
      if (items.length >= MAKS_BARANG) return;
      var klon = items[0].cloneNode(true);
      klon._fotoInit = false;
      klon._daftarFoto = [];
      klon.querySelectorAll('input').forEach(function(inp) {
        inp.value = '';
      });
      var thumbs = klon.querySelector('[data-req-thumbs]');
      if (thumbs) { thumbs.innerHTML = ''; thumbs.hidden = true; }
      list.appendChild(klon);
      segarkanForm(form);
      sinkronFileInput(klon);
      var inpBaru = klon.querySelector('input[name="item_names[]"]');
      if (inpBaru) inpBaru.focus();
      return;
    }
    var h = ev.target.closest('[data-req-hapus]');
    if (h) {
      ev.preventDefault();
      var form2 = h.closest('[data-req-form]');
      var box = h.closest('[data-req-item]');
      if (!form2 || !box) return;
      var list2 = form2.querySelector('[data-req-list]');
      if (list2.querySelectorAll('[data-req-item]').length <= 1) return;
      box.remove();
      segarkanForm(form2);
    }
  });
})();
</script>
