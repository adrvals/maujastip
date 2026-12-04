<?php
function act_rates_index(): void
{
    $date = (string)Util::get('date', Util::today());
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = Util::today();

    if (Util::isPost()) {
        $tgl = (string)Util::post('rate_date', $date);
        $n = 0; $warn = [];
        foreach ((array)($_POST['rate'] ?? []) as $code => $val) {
            $val = Util::parseNum($val);
            if ($val <= 0) continue;
            $base = (int)($_POST['base'][$code] ?? 1);
            try {
                $r = Fx::setRate($tgl, (string)$code, (float)$val, $base, (string)($_POST['note'][$code] ?? ''));
                $n++;
                if ($r['warning']) $warn[] = $code . ': ' . $r['warning'];
                if ($r['transaksi_terisi']) $warn[] = $code . ': ' . $r['transaksi_terisi'] . ' transaksi yang tadinya belum berkurs sudah dihitung ke IDR.';
            } catch (Throwable $ex) { $warn[] = $code . ': ' . $ex->getMessage(); }
        }
        Util::flash($n ? 'ok' : 'warn', $n . ' kurs disimpan untuk tanggal ' . Util::fmtDate($tgl) . '.');
        foreach ($warn as $w) Util::flash('warn', e($w));
        Util::redirect(url('rates', ['date' => $tgl]));
    }

    $currencies = array_values(array_filter(Fx::currencies(), fn($c) => $c['code'] !== 'IDR'));
    $rates = [];
    foreach (Db::all('SELECT * FROM fx_rates WHERE rate_date = ?', [$date]) as $r) $rates[$r['currency']] = $r;
    $terakhir = [];
    foreach ($currencies as $c) $terakhir[$c['code']] = Fx::nearestRate($date, $c['code']);

    View::render('rates/index', [
        'date' => $date, 'currencies' => $currencies, 'rates' => $rates, 'terakhir' => $terakhir,
        'riwayat' => Db::all('SELECT * FROM fx_rates ORDER BY rate_date DESC, currency ASC LIMIT 120'),
        'belum' => Db::all("SELECT e.*, k.name AS kategori FROM expenses e LEFT JOIN expense_categories k ON k.id = e.category_id
                            WHERE e.rate_status = 'belum' ORDER BY e.tx_date DESC LIMIT 100"),
    ], 'Kurs Harian');
}

function act_rates_delete(): void
{
    if (!Util::isPost()) Util::redirect(url('rates'));
    $id = (int)Util::post('id', 0);
    $r = Db::first('SELECT * FROM fx_rates WHERE id = ?', [$id]);
    if ($r) {
        Db::delete('fx_rates', 'id = :id', ['id' => $id]);
        Audit::log('kurs_dihapus', 'fx_rate', $id, $r, null, 'Transaksi yang sudah memakai kurs ini tidak berubah (snapshot).');
        Util::flash('ok', 'Kurs dihapus. Transaksi lama tetap memakai kurs yang tersimpan saat transaksi dibuat.');
    }
    Util::back(url('rates'));
}
