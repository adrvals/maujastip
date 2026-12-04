<div class="card"><div class="bd empty">
  <div class="big">🔒</div>
  <h2>Akses ditolak</h2>
  <p class="muted">Akun Anda tidak memiliki hak akses untuk modul <b><?= e(Auth::PERMISSIONS[$perm ?? ''] ?? ($perm ?? '')) ?></b>.</p>
  <p>Hubungi Owner untuk meminta akses.</p>
  <p><a class="btn" href="<?= e(url('dashboard')) ?>">Kembali ke Dashboard</a></p>
</div></div>
