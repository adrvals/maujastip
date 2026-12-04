<?php
/** Seeder - data dasar sistem (mata uang, kategori, sumber order). Aman dijalankan berulang. */
class Seeder
{
    public static function baseData(): void
    {
        foreach (Fx::defaultCurrencies() as [$code, $name, $sym, $base, $active, $sort]) {
            if (!Db::val('SELECT COUNT(*) FROM currencies WHERE code = ?', [$code], 0)) {
                Db::insert('currencies', ['code' => $code, 'name' => $name, 'symbol' => $sym,
                    'default_base' => $base, 'active' => $active, 'sort' => $sort]);
            }
        }
        $kategori = ['Belanja Barang Customer','Transportasi','Bagasi','Hotel','Makan Operasional','Packaging',
                     'Ongkos Kirim','Refund','Biaya Admin Bank','Top Up E-Wallet','Pengeluaran Lainnya'];
        $i = 0;
        foreach ($kategori as $k) {
            $i++;
            if (!Db::val('SELECT COUNT(*) FROM expense_categories WHERE name = ?', [$k], 0)) {
                Db::insert('expense_categories', ['name' => $k, 'grup' => $k === 'Belanja Barang Customer' ? 'modal' : 'operasional',
                                                  'active' => 1, 'sort' => $i, 'created_at' => Util::now()]);
            }
        }
        $sumber = ['TikTok Live','WhatsApp Community','Instagram','PC/Chat Customer','Shopee','Lainnya'];
        $i = 0;
        foreach ($sumber as $s) {
            $i++;
            if (!Db::val('SELECT COUNT(*) FROM sources WHERE name = ?', [$s], 0)) {
                Db::insert('sources', ['name' => $s, 'active' => 1, 'sort' => $i, 'created_at' => Util::now()]);
            }
        }
    }

    public static function hasUsers(): bool
    {
        try { return (bool)Db::val('SELECT COUNT(*) FROM users', [], 0); } catch (Throwable $e) { return false; }
    }
}
