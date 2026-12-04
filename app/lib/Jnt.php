<?php
/**
 * Jnt - susun data pengiriman sesuai template resmi "IMPORT LIST" J&T Express VIP Indonesia (32 kolom).
 * v33 + v36:
 *  - Perbaikan penuh validasi J&T VIP (orderImport):
 *    1) Apakah Dropship? -> '0' atau '1' (bukan 'Tidak')
 *    2) Apakah Input Asuransi? -> '0' atau '1' (bukan 'Tidak')
 *    3) Jenis Barang -> 'BARANG' atau 'DOKUMEN' (bukan 'Paket')
 *    4) Cara Pembayaran -> 'TUNAI' atau 'BULANAN' (bukan 'Sudah Dibayar')
 *    5) Kategori Barang -> wajib sesuai 443 kategori resmi J&T (pilihan cepat: Snack, Baju, Skincare, Aksesoris)
 *    6) Provinsi, Kota, Kecamatan (Pengirim & Penerima) -> otomatis dinormalisasi ke 7.323 Area Baru J&T Express.
 *    7) COD -> dikosongkan ('') sepenuhnya (bukan angka 0) karena tidak ada COD untuk J&T.
 */
class Jnt
{
    public const HEADERS = [
        'Berat','Nama Pengirim','Telepon Pengirim','Provinsi Pengirim','Kota Pengirim','Daerah Pengirim',
        'Alamat Pengirim','Informasi Alamat Pengirim','Apakah Dropship?',' Nama Dropshiper','Telfon Dropshiper',
        'Nama Penerima','Telepon Penerima','Provinsi Penerima','Kota Penerima','Kecamatan','Alamat Penerima',
        'Informasi Alamat Penerima','Cara Pembayaran','Nama Barang','Kategori Barang','Nilai Barang',
        'Jenis asuransi'," Apakah Input Asuransi? \n",'Jumlah','Jenis Barang','Keterangan',
        'Nomor pesanan e-commerce','COD','Jenis Layanan','Biaya Pengiriman','Biaya Lainnya',
    ];

    /** Kolom yang wajib terisi sebelum file dianggap siap diimpor ke J&T. */
    public const REQUIRED = [
        'Berat','Nama Pengirim','Telepon Pengirim','Provinsi Pengirim','Kota Pengirim','Daerah Pengirim',
        'Alamat Pengirim','Nama Penerima','Telepon Penerima','Provinsi Penerima','Kota Penerima','Kecamatan',
        'Alamat Penerima','Cara Pembayaran','Nama Barang','Kategori Barang','Jumlah','Jenis Barang','Jenis Layanan',
    ];

    /** Pilihan resmi Cara Pembayaran J&T VIP (exptemplete-Indonesia.xls). */
    public const CARA_BAYAR = [
        'TUNAI'   => 'TUNAI (Bayar di Gerai / Tunai)',
        'BULANAN' => 'BULANAN (Tagihan VIP Bulanan / Pascabayar)',
    ];

    /** Pilihan resmi Jenis Barang J&T VIP. */
    public const JENIS_BARANG = [
        'BARANG'  => 'BARANG (Paket Barang)',
        'DOKUMEN' => 'DOKUMEN (Surat / Dokumen)',
    ];

    /** Pilihan resmi Jenis Layanan J&T VIP. */
    public const LAYANAN = [
        'EZ'  => 'EZ (Reguler)',
        'JSD' => 'JSD (J&T Super Same Day)',
        'JND' => 'JND (J&T Super Next Day)',
    ];

    /** Pilihan resmi Jenis Asuransi J&T VIP. */
    public const JENIS_ASURANSI = [
        ''                            => 'Tanpa Asuransi (0)',
        'DOC Default'                 => 'DOC Default',
        'DOC Perlindungan Tambahan A' => 'DOC Perlindungan Tambahan A',
        'DOC Perlindungan Tambahan B' => 'DOC Perlindungan Tambahan B',
    ];

    /** v29: data pengirim (toko) yang dipakai di file J&T — kunci pengaturan => label. */
    public const PENGIRIM = [
        'shipper_name'     => 'Nama Pengirim',
        'shipper_phone'    => 'Telepon Pengirim',
        'shipper_province' => 'Provinsi Pengirim',
        'shipper_city'     => 'Kota Pengirim',
        'shipper_district' => 'Daerah/Kecamatan Pengirim',
        'shipper_address'  => 'Alamat Pengirim',
    ];

    public static function normalkanCaraBayar(?string $v): string
    {
        $u = mb_strtoupper(trim((string)$v));
        if ($u === 'BULANAN' || $u === 'PP_PM' || str_contains($u, 'BULAN')) {
            return 'BULANAN';
        }
        return 'TUNAI';
    }

    public static function normalkanJenisBarang(?string $v): string
    {
        $u = mb_strtoupper(trim((string)$v));
        return $u === 'DOKUMEN' ? 'DOKUMEN' : 'BARANG';
    }

    public static function normalkanLayanan(?string $v): string
    {
        $u = mb_strtoupper(trim((string)$v));
        return isset(self::LAYANAN[$u]) ? $u : 'EZ';
    }

    /** v29: kolom data pengirim yang masih kosong (dengan cadangan yang sama seperti di file J&T). @return array<string,string> */
    public static function pengirimKurang(): array
    {
        $nilai = [
            'shipper_name'  => Settings::get('shipper_name', Settings::get('business_legal_name')),
            'shipper_phone' => Settings::get('shipper_phone', Settings::get('wa_admin')),
        ];
        $kurang = [];
        foreach (self::PENGIRIM as $k => $label) {
            if (trim((string)($nilai[$k] ?? Settings::get($k))) === '') $kurang[$k] = $label;
        }
        return $kurang;
    }

    /** v29 + v33: simpan data pengirim & pengaturan bawaan J&T dari halaman Pengiriman (otomatis normalisasi Area J&T). */
    public static function simpanPengirim(array $in): void
    {
        $lama = [];
        $baru = [];
        foreach (array_keys(self::PENGIRIM) as $k) {
            $v = trim(preg_replace('/\s+/u', ' ', is_scalar($in[$k] ?? null) ? (string)$in[$k] : ''));
            $baru[$k] = mb_substr($v, 0, $k === 'shipper_address' ? 300 : 120);
            $lama[$k] = Settings::get($k);
        }
        if ($baru['shipper_phone'] !== '' && !Util::phoneValid(Util::normPhone($baru['shipper_phone']))) {
            throw new InvalidArgumentException('Telepon pengirim tidak valid. Contoh: 0812 3456 7890.');
        }
        // Normalisasi otomatis Provinsi, Kota, Kecamatan Pengirim ke standar J&T Express
        if ($baru['shipper_province'] !== '' || $baru['shipper_city'] !== '' || $baru['shipper_district'] !== '') {
            $area = JntArea::resolve($baru['shipper_province'], $baru['shipper_city'], $baru['shipper_district']);
            if ($area['valid']) {
                $baru['shipper_province'] = $area['province'];
                $baru['shipper_city']     = $area['city'];
                $baru['shipper_district'] = $area['district'];
            }
        }
        // Simpan juga pengaturan default J&T bila dikirim dari form yang sama
        if (isset($in['jnt_payment_method'])) {
            $baru['jnt_payment_method'] = self::normalkanCaraBayar((string)$in['jnt_payment_method']);
            $lama['jnt_payment_method'] = Settings::get('jnt_payment_method');
        }
        if (isset($in['jnt_default_category'])) {
            $baru['jnt_default_category'] = JntArea::normalkanKategori((string)$in['jnt_default_category']);
            $lama['jnt_default_category'] = Settings::get('jnt_default_category');
        }
        if (isset($in['jnt_default_service'])) {
            $baru['jnt_default_service'] = self::normalkanLayanan((string)$in['jnt_default_service']);
            $lama['jnt_default_service'] = Settings::get('jnt_default_service');
        }
        if (isset($in['jnt_default_weight'])) {
            $w = max(0.5, (float)str_replace(',', '.', (string)$in['jnt_default_weight']));
            $baru['jnt_default_weight'] = (string)$w;
            $lama['jnt_default_weight'] = Settings::get('jnt_default_weight', '1');
        }
        if ($lama === $baru) return;
        Settings::setMany($baru);
        Audit::log('pengirim_diubah', 'settings', 'kirim', $lama, $baru, 'Data pengirim & standar J&T diubah dari halaman Pengiriman');
    }

    public static function rowFor(array $ship, array $customer, ?array $invoice = null): array
    {
        $shipRec  = trim((string)($ship['recipient_name'] ?? ''));
        $realName = trim((string)($customer['real_name'] ?? ''));
        $invName  = trim((string)($customer['invoice_name'] ?? ''));
        if ($realName !== '' && ($shipRec === '' || strcasecmp($shipRec, $invName) === 0)) {
            $nama = $realName;
        } else {
            $nama = $shipRec !== '' ? $shipRec : ($realName !== '' ? $realName : $invName);
        }

        // 1. Normalisasi Area Pengirim sesuai database J&T (Informasi Area)
        $areaPengirim = JntArea::resolve(
            Settings::get('shipper_province'),
            Settings::get('shipper_city'),
            Settings::get('shipper_district')
        );

        // 2. Normalisasi Area Penerima sesuai database J&T (Informasi Area)
        $provPenerima = trim((string)($ship['province'] ?: ($customer['province'] ?? '')));
        $kotaPenerima = trim((string)($ship['city'] ?: ($customer['city'] ?? '')));
        $kecPenerima  = trim((string)($ship['district'] ?: ($customer['district'] ?? '')));
        $areaPenerima = JntArea::resolve($provPenerima, $kotaPenerima, $kecPenerima);

        // 3. Berat (kg): dukung desimal (mis. 1.5) atau bulat (1, 2, 3)
        $beratDef = (float)Settings::get('jnt_default_weight', 1);
        if ($beratDef <= 0) $beratDef = 1.0;
        $beratRaw = (float)($ship['weight'] ?? 0);
        $berat = $beratRaw > 0 ? $beratRaw : $beratDef;
        $beratVal = (abs($berat - round($berat)) < 0.001) ? (int)round($berat) : round($berat, 2);

        // 4. Kategori Barang resmi J&T (443 kategori: MAKANAN LAINNYA, KAOS, KOSMETIK, AKSESORIS, dst.)
        $invId = (int)($ship['invoice_id'] ?? ($invoice['id'] ?? 0));
        $kategori = JntArea::normalkanKategori((string)($ship['goods_category'] ?? ''), $invId);

        // 5. Cara Pembayaran resmi J&T ('TUNAI' atau 'BULANAN')
        $caraBayar = self::normalkanCaraBayar(Settings::get('jnt_payment_method', 'TUNAI'));

        // 6. Asuransi ('0' atau '1') & Jenis Asuransi
        $insRaw = trim((string)($ship['insurance'] ?? ''));
        $pakaiAsuransi = ($insRaw !== '' && $insRaw !== '0' && strtolower($insRaw) !== 'tidak');
        $jenisAsuransi = '';
        if ($pakaiAsuransi) {
            $jenisAsuransi = isset(self::JENIS_ASURANSI[$insRaw]) && $insRaw !== '' ? $insRaw : 'DOC Default';
        }

        // 7. Dropship ('0' atau '1')
        $namaDropship = trim((string)($ship['dropship_name'] ?? ''));
        $telpDropship = trim((string)($ship['dropship_phone'] ?? ''));
        $apakahDropship = ($namaDropship !== '' && $telpDropship !== '') ? '1' : '0';

        // 8. Jenis Barang ('BARANG' atau 'DOKUMEN') & Layanan ('EZ' / 'JSD' / 'JND')
        $jenisBarang = self::normalkanJenisBarang((string)($ship['goods_type'] ?? 'BARANG'));
        $layanan     = self::normalkanLayanan((string)($ship['service'] ?: Settings::get('jnt_default_service', 'EZ')));

        // 9. Biaya opsional (Biaya Pengiriman & Biaya Lainnya dikosongkan bila 0; COD selalu dikosongkan '')
        $biayaKirim = (float)($ship['shipping_fee'] ?? 0);
        $biayaLain  = (float)($ship['other_fee'] ?? 0);

        $r = [
            'Berat'                       => $beratVal,
            'Nama Pengirim'               => Settings::get('shipper_name', Settings::get('business_legal_name')),
            'Telepon Pengirim'            => Util::normPhone(Settings::get('shipper_phone', Settings::get('wa_admin'))),
            'Provinsi Pengirim'           => $areaPengirim['province'],
            'Kota Pengirim'               => $areaPengirim['city'],
            'Daerah Pengirim'             => $areaPengirim['district'],
            'Alamat Pengirim'             => Settings::get('shipper_address'),
            'Informasi Alamat Pengirim'   => '',
            'Apakah Dropship?'            => $apakahDropship,
            ' Nama Dropshiper'            => $apakahDropship === '1' ? $namaDropship : '',
            'Telfon Dropshiper'           => $apakahDropship === '1' ? Util::normPhone($telpDropship) : '',
            'Nama Penerima'               => $nama,
            'Telepon Penerima'            => Util::normPhone($ship['wa'] ?: ($customer['wa'] ?? '')),
            'Provinsi Penerima'           => $areaPenerima['province'],
            'Kota Penerima'               => $areaPenerima['city'],
            'Kecamatan'                   => $areaPenerima['district'],
            'Alamat Penerima'             => trim((string)($ship['address'] ?: ($customer['address'] ?? ''))),
            'Informasi Alamat Penerima'   => trim(trim((string)($ship['subdistrict'] ?: ($customer['subdistrict'] ?? ''))) . ' ' . trim((string)($ship['postal'] ?: ($customer['postal'] ?? '')))),
            'Cara Pembayaran'             => $caraBayar,
            'Nama Barang'                 => trim((string)($ship['goods_name'] ?: 'Barang Titipan')),
            'Kategori Barang'             => $kategori,
            'Nilai Barang'                => (int)round((float)($ship['goods_value'] ?: ($invoice['total'] ?? 0))),
            'Jenis asuransi'              => $jenisAsuransi,
            " Apakah Input Asuransi? \n"  => $pakaiAsuransi ? '1' : '0',
            'Jumlah'                      => max(1, (int)($ship['packages'] ?: 1)),
            'Jenis Barang'                => $jenisBarang,
            'Keterangan'                  => (string)($ship['notes'] ?? ''),
            'Nomor pesanan e-commerce'    => (string)($invoice['number'] ?? ''),
            'COD'                         => '', // v36: selalu kosong (bukan 0) karena tidak ada COD untuk J&T
            'Jenis Layanan'               => $layanan,
            'Biaya Pengiriman'            => $biayaKirim > 0 ? (int)round($biayaKirim) : '',
            'Biaya Lainnya'               => $biayaLain > 0 ? (int)round($biayaLain) : '',
        ];
        $out = [];
        foreach (self::HEADERS as $h) $out[$h] = $r[$h] ?? '';
        return $out;
    }

    /** @return string[] daftar kolom wajib yang masih kosong atau area belum sesuai J&T */
    public static function validateRow(array $row): array
    {
        $kurang = [];
        foreach (self::REQUIRED as $h) {
            $v = $row[$h] ?? '';
            if ($v === '' || $v === null || (is_numeric($v) && (float)$v <= 0 && in_array($h, ['Berat','Jumlah'], true))) {
                $kurang[] = $h;
            }
        }
        if (!$kurang) {
            $p = (string)($row['Provinsi Penerima'] ?? '');
            $k = (string)($row['Kota Penerima'] ?? '');
            $c = (string)($row['Kecamatan'] ?? '');
            $cek = JntArea::resolve($p, $k, $c);
            if (!$cek['valid']) {
                $kurang[] = "Area J&T tidak dikenal ($c, $k, $p)";
            }
        }
        return $kurang;
    }

    /**
     * Bangun file ekspor. @return array{file_xlsx:string,file_csv:string,rows:int,skipped:array,batch:string}
     */
    public static function export(array $shipmentIds, bool $markExported = true): array
    {
        $batch = 'JNT-' . date('Ymd-His');
        $data = [self::HEADERS];
        $skipped = [];
        $ok = [];
        foreach ($shipmentIds as $sid) {
            $s = Db::first('SELECT * FROM shipments WHERE id = ?', [(int)$sid]);
            if (!$s) continue;
            if ($s['method'] !== 'jnt') {
                $skipped[] = ['id' => $sid, 'alasan' => 'Metode bukan J&T Express'];
                continue;
            }
            if (!empty($s['exported_at'])) {
                $skipped[] = ['id' => $sid, 'alasan' => 'Pengiriman sudah diekspor; reset status ekspor untuk mengekspor ulang'];
                continue;
            }
            $c = CustomerRepo::find((int)$s['customer_id']) ?: [];
            $inv = $s['invoice_id'] ? InvoiceRepo::find((int)$s['invoice_id']) : null;
            $row = self::rowFor($s, $c, $inv);
            $kurang = self::validateRow($row);
            if ($kurang) {
                $skipped[] = ['id' => $sid, 'alasan' => 'Data belum sesuai J&T: ' . implode(', ', $kurang)];
                continue;
            }
            $data[] = array_values($row);
            $ok[] = (int)$s['id'];
        }

        $dir = STORAGE_PATH . '/exports';
        Util::ensureDir($dir);
        $xlsx = $dir . '/' . $batch . '.xlsx';
        $csv  = $dir . '/' . $batch . '.csv';
        XlsxWriter::write($xlsx, $data, 'IMPORT LIST');
        XlsxWriter::csv($csv, $data);

        if ($markExported && $ok) {
            foreach ($ok as $id) {
                $sNow = Db::first('SELECT * FROM shipments WHERE id = ?', [$id]);
                $upd = [
                    'exported_at'  => Util::now(),
                    'export_batch' => $batch,
                    'status'       => ($sNow && $sNow['status'] === 'dikirim') ? 'dikirim' : 'siap_kirim',
                    'updated_at'   => Util::now(),
                ];
                // Simpan sekaligus hasil normalisasi area & kategori ke baris shipment
                if ($sNow) {
                    $cNow = CustomerRepo::find((int)$sNow['customer_id']) ?: [];
                    $area = JntArea::resolve(
                        (string)($sNow['province'] ?: ($cNow['province'] ?? '')),
                        (string)($sNow['city'] ?: ($cNow['city'] ?? '')),
                        (string)($sNow['district'] ?: ($cNow['district'] ?? ''))
                    );
                    if ($area['valid']) {
                        $upd['province'] = $area['province'];
                        $upd['city']     = $area['city'];
                        $upd['district'] = $area['district'];
                    }
                    $upd['goods_category'] = JntArea::normalkanKategori((string)($sNow['goods_category'] ?? ''), (int)($sNow['invoice_id'] ?? 0));
                }
                Db::update('shipments', $upd, 'id = :id', ['id' => $id]);
            }
            Audit::log('jnt_diekspor', 'shipment', $batch, null, ['jumlah' => count($ok), 'ids' => $ok]);
        }
        return ['file_xlsx' => $xlsx, 'file_csv' => $csv, 'rows' => count($ok), 'skipped' => $skipped, 'batch' => $batch, 'ids' => $ok];
    }

    /**
     * v33: Normalisasi massal seluruh data shipments & pengirim ke standar J&T Express (Area + Kategori Barang).
     * @return array{diperbarui:int,total:int}
     */
    public static function rapikanSemuaDataJnt(): array
    {
        // 1. Rapikan data pengirim di Settings
        $spProv = (string)Settings::get('shipper_province', '');
        $spKota = (string)Settings::get('shipper_city', '');
        $spKec  = (string)Settings::get('shipper_district', '');
        if ($spProv !== '' || $spKota !== '' || $spKec !== '') {
            $areaP = JntArea::resolve($spProv, $spKota, $spKec);
            if ($areaP['valid'] && $areaP['changed']) {
                Settings::setMany([
                    'shipper_province' => $areaP['province'],
                    'shipper_city'     => $areaP['city'],
                    'shipper_district' => $areaP['district'],
                ]);
            }
        }
        $cb = (string)Settings::get('jnt_payment_method', 'TUNAI');
        if (!isset(self::CARA_BAYAR[$cb])) {
            Settings::set('jnt_payment_method', self::normalkanCaraBayar($cb));
        }
        $katDef = (string)Settings::get('jnt_default_category', 'MAKANAN LAINNYA');
        if (!JntArea::kategoriValid($katDef) || strtoupper($katDef) === 'LAINNYA') {
            Settings::set('jnt_default_category', JntArea::normalkanKategori($katDef));
        }

        // 2. Rapikan baris shipments
        $rows = Db::all("SELECT * FROM shipments WHERE status <> 'batal' ORDER BY id DESC LIMIT 2000");
        $diperbarui = 0;
        foreach ($rows as $s) {
            $c = CustomerRepo::find((int)$s['customer_id']) ?: [];
            $prov = trim((string)($s['province'] ?: ($c['province'] ?? '')));
            $kota = trim((string)($s['city'] ?: ($c['city'] ?? '')));
            $kec  = trim((string)($s['district'] ?: ($c['district'] ?? '')));
            $area = JntArea::resolve($prov, $kota, $kec);
            $katBaru = JntArea::normalkanKategori((string)($s['goods_category'] ?? ''), (int)($s['invoice_id'] ?? 0));
            $wBaru = (float)($s['weight'] ?? 0) > 0 ? (float)$s['weight'] : 1.0;

            $upd = [];
            if ($area['valid'] && ($area['province'] !== (string)$s['province'] || $area['city'] !== (string)$s['city'] || $area['district'] !== (string)$s['district'])) {
                $upd['province'] = $area['province'];
                $upd['city']     = $area['city'];
                $upd['district'] = $area['district'];
            }
            if ($katBaru !== (string)$s['goods_category']) {
                $upd['goods_category'] = $katBaru;
            }
            if ((float)($s['weight'] ?? 0) <= 0) {
                $upd['weight'] = $wBaru;
            }
            if ($upd) {
                $upd['updated_at'] = Util::now();
                Db::update('shipments', $upd, 'id = :id', ['id' => (int)$s['id']]);
                $diperbarui++;
            }
        }
        return ['diperbarui' => $diperbarui, 'total' => count($rows)];
    }

    /** Impor kembali nomor resi: file berisi kolom nomor invoice/ID + resi. */
    public static function importAwb(string $file): array
    {
        $stat = ['ok' => 0, 'gagal' => 0, 'detail' => []];
        $rows = [];
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if ($ext === 'csv' || $ext === 'txt') {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $rows[] = Util::csvLine($line);
            }
        }
        foreach ($rows as $r) {
            if (count($r) < 2) continue;
            $key = trim((string)$r[0]);
            $awb = trim((string)$r[1]);
            if ($key === '' || $awb === '' || strtolower($key) === 'invoice') continue;
            $inv = InvoiceRepo::findByNumber($key);
            $sh = $inv ? Db::first('SELECT * FROM shipments WHERE invoice_id = ? ORDER BY id DESC LIMIT 1', [(int)$inv['id']])
                       : Db::first('SELECT * FROM shipments WHERE id = ?', [(int)$key]);
            if (!$sh) {
                $stat['gagal']++;
                $stat['detail'][] = "Tidak ditemukan: $key";
                continue;
            }
            Db::update('shipments', ['awb' => $awb, 'status' => 'dikirim', 'updated_at' => Util::now()], 'id = :id', ['id' => (int)$sh['id']]);
            $stat['ok']++;
        }
        Audit::log('resi_diimpor', 'shipment', basename($file), null, $stat);
        return $stat;
    }
}
