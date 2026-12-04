<div class="page-head"><h1>Audit Log</h1><span class="badge b-biru"><?= number_format($total, 0, ',', '.') ?> catatan</span></div>
<form method="get" class="card" data-noguard><input type="hidden" name="r" value="audit">
  <div class="bd"><div class="grid g4">
    <div class="field"><label>Cari</label><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="catatan / user / id"></div>
    <div class="field"><label>Entitas</label><select name="entity"><option value="">Semua</option>
      <?php foreach ($entities as $x): ?><option value="<?= e($x['entity']) ?>" <?= $f['entity'] === $x['entity'] ? 'selected' : '' ?>><?= e($x['entity']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Aksi</label><select name="action"><option value="">Semua</option>
      <?php foreach ($actions as $x): ?><option value="<?= e($x['action']) ?>" <?= $f['action'] === $x['action'] ? 'selected' : '' ?>><?= e($x['action']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>&nbsp;</label><button class="btn" type="submit" style="width:100%">Filter</button></div>
  </div></div>
</form>
<div class="card"><div class="bd" style="padding:0">
  <div class="tbl-wrap"><table class="tbl" style="min-width:900px">
    <thead><tr><th>Waktu</th><th>User</th><th>Aksi</th><th>Entitas</th><th>Catatan</th><th>Perubahan</th></tr></thead>
    <tbody><?php foreach ($rows as $a): ?>
      <tr><td class="nowrap"><?= e(Util::fmtDateTime($a['created_at'])) ?></td>
        <td><?= e($a['username']) ?><br><small class="muted"><?= e($a['ip']) ?></small></td>
        <td><?= e($a['action']) ?></td>
        <td><?= e($a['entity']) ?> <span class="mono muted">#<?= e($a['entity_id']) ?></span></td>
        <td style="max-width:280px"><?= e(mb_substr((string)$a['note'], 0, 200)) ?></td>
        <td style="max-width:300px"><?php if ($a['before_json'] || $a['after_json']): ?>
          <details><summary style="cursor:pointer;font-size:.78rem">lihat</summary>
            <div style="font-size:.72rem"><b>Sebelum:</b><pre style="white-space:pre-wrap;margin:2px 0"><?= e(mb_substr((string)$a['before_json'], 0, 600)) ?></pre>
            <b>Sesudah:</b><pre style="white-space:pre-wrap;margin:2px 0"><?= e(mb_substr((string)$a['after_json'], 0, 600)) ?></pre></div>
          </details><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
</div>
<?php $pages = (int)ceil($total / $per); if ($pages > 1): ?>
<div class="ft"><div class="pager"><?= Util::pagerLinks('audit', $f, $page, $pages, '') ?></div></div><?php endif; ?>
</div>
