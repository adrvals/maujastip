<?php
/** Referral / ajak teman (v1.7.0): atur hadiah, pantau siapa mengajak siapa, tautkan manual. */
function act_referral_index(): void
{
    View::render('referral/index', [
        'aturan' => Referral::aturan() + ['aktif' => Referral::aktif()],
        'daftar' => Referral::daftar(), 'stat' => Referral::statistik(),
    ], 'Referral');
}

function act_referral_simpan(): void
{
    if (!Util::isPost()) Util::redirect(url('referral'));
    try {
        Referral::simpanAturan($_POST);
        Util::flash('ok', Referral::berjalan() ? 'Aturan referral disimpan. Kartu "Ajak teman" kini tampil di portal customer.' : 'Aturan referral disimpan. Referral sedang nonaktif.');
    } catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    Util::redirect(url('referral'));
}

/** Dari halaman customer: tautkan ke pengajak (kode ajak atau nama customer) atau lepas. */
function act_referral_tautkan(): void
{
    if (!Util::isPost()) Util::redirect(url('customers'));
    $friend = (int)Util::post('friend_id', 0);
    $balik = url('customers/view', ['id' => $friend]);
    try {
        if (!CustomerRepo::find($friend)) throw new InvalidArgumentException('Customer tidak ditemukan.');
        if (Util::post('aksi', '') === 'lepas') {
            Referral::lepas($friend);
            Util::flash('ok', 'Tautan pengajak dilepas.');
        } else {
            $q = trim((string)Util::post('pengajak', ''));
            $r = Referral::cariKode($q) ?: ($q !== '' ? CustomerRepo::byNorm($q) : null);
            if (!$r) throw new InvalidArgumentException('Pengajak tidak ditemukan. Isi kode ajak (6 huruf) atau nama invoice yang persis sama.');
            Referral::tautkan($friend, (int)$r['id'], 'Ditautkan manual oleh admin');
            Util::flash('ok', 'Tertaut: diajak ' . e($r['invoice_name']) . '. Hadiah cair otomatis setelah invoice teman ini lunas' . (Referral::berjalan() ? '.' : ' (referral sedang nonaktif, jadi belum ada hadiah).'));
        }
    } catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    Util::redirect($balik);
}

function act_referral_tier_simpan(): void
{
    if (!Util::isPost()) Util::redirect(url('referral'));
    try { Referral::simpanTier($_POST, (int)Util::post('id', 0) ?: null); Util::flash('ok', 'Tingkat hadiah disimpan. Jangan lupa menyalakan "Pakai hadiah bertingkat" di Aturan hadiah.'); }
    catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    Util::redirect(url('referral') . '#tier');
}

function act_referral_tier_hapus(): void
{
    if (!Util::isPost()) Util::redirect(url('referral'));
    try { Referral::hapusTier((int)Util::post('id', 0)); Util::flash('ok', 'Tingkat dihapus.'); }
    catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    Util::redirect(url('referral') . '#tier');
}
