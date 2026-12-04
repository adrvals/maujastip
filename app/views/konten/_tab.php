<?php
/** Menu Konten Website. */
$menu = ['index' => ['Ringkasan', url('konten')], 'seo' => ['🔍 SEO Google', url('konten/teks', ['g' => 'seo'])],
         'hero' => ['Hero', url('konten/teks', ['g' => 'hero'])], 'trip' => ['Trip', url('konten/trip')],
         'testi' => ['Customer & testimoni', url('konten/testi')], 'bayar' => ['Pembayaran', url('konten/teks', ['g' => 'bayar'])],
         'faq' => ['FAQ', url('konten/faq')], 'kanal' => ['Kanal kontak', url('konten/teks', ['g' => 'kanal'])],
         'lain' => ['Teks lainnya', url('konten/teks', ['g' => 'tentang'])]];
$aktifKey = $hal === 'teks' ? (in_array($grup, ['seo', 'hero', 'bayar', 'kanal'], true) ? $grup : 'lain') : $hal;
?>
<div class="page-head"><h1>Konten Website</h1>
  <a class="btn ghost" href="<?= e(url('portal')) ?>" target="_blank"><?= Icon::svg('globe', 16) ?> Lihat website</a></div>
<nav class="tab-kirim" aria-label="Menu konten"><?php foreach ($menu as $k => [$l, $u]): ?><a href="<?= e($u) ?>" class="<?= $aktifKey === $k ? 'aktif' : '' ?>"><?= e($l) ?></a><?php endforeach; ?></nav>
