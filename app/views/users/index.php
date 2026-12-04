<div class="page-head"><h1>Akun Admin</h1><a class="btn" href="<?= e(url('users/create')) ?>">+ Akun Baru</a></div>
<div class="card"><div class="bd" style="padding:0">
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Username</th><th>Nama</th><th>Peran</th><th>Hak Akses</th><th>Login Terakhir</th><th>Status</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $u): $perms = json_decode($u['permissions'] ?? '[]', true) ?: []; ?>
      <tr><td class="mono"><?= e($u['username']) ?></td><td><?= e($u['name']) ?></td>
        <td><span class="badge <?= $u['role'] === 'owner' ? 'b-ungu' : 'b-biru' ?>"><?= e($u['role']) ?></span></td>
        <td><?php if ($u['role'] === 'owner'): ?><span class="muted">semua modul</span>
          <?php else: foreach ($perms as $p): ?><span class="pill"><?= e(Auth::PERMISSIONS[$p] ?? $p) ?></span><?php endforeach; endif; ?></td>
        <td class="nowrap"><?= e(Util::fmtDateTime($u['last_login'])) ?></td>
        <td><span class="badge <?= (int)$u['active'] ? 'b-hijau' : 'b-abu' ?>"><?= (int)$u['active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
        <td><a class="btn sm ghost" href="<?= e(url('users/edit', ['id' => $u['id']])) ?>">Ubah</a></td></tr>
    <?php endforeach; ?></tbody></table></div>
</div></div>
