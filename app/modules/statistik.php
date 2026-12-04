<?php
/** Statistik pengunjung website & portal (v1.7.0). */
function act_statistik_index(): void
{
    $hari = (int)Util::get('hari', 30);
    if (!in_array($hari, [7, 30, 90, 183], true)) $hari = 30;
    View::render('statistik/index', ['s' => Visit::ringkas($hari), 'aktif' => Settings::bool('statistik_aktif', true)], 'Statistik Pengunjung');
}
