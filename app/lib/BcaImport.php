<?php
/**
 * BcaImport - baca mutasi KlikBCA (CSV asli & PDF berbasis teks) lalu tampilkan preview.
 * Setiap transaksi punya fingerprint sehingga file yang sama tidak masuk dua kali.
 */
class BcaImport
{
    /** Parse file apa pun berdasarkan ekstensi/isi. @return array{account:string,rows:array,warnings:array} */
    public static function parseFile(string $path, string $originalName = ''): array
    {
        $ext = strtolower(pathinfo($originalName ?: $path, PATHINFO_EXTENSION));
        if ($ext === 'pdf') return self::parsePdf($path, $originalName);
        return self::parseCsv($path, $originalName);
    }

    /* ---------------- CSV KlikBCA ---------------- */
    public static function parseCsv(string $path, string $originalName = ''): array
    {
        $content = (string)file_get_contents($path);
        if (!mb_check_encoding($content, 'UTF-8')) $content = mb_convert_encoding($content, 'UTF-8', 'ISO-8859-1');
        $lines = preg_split("/\r\n|\n|\r/", $content);

        $account = ''; $rows = []; $warn = []; $mulai = false;
        $tglTerakhir = '';   // dipakai untuk baris PEND yang belum punya tanggal
        $jmlPending = 0;
        foreach ($lines as $line) {
            if (trim($line) === '') continue;
            $c = Util::csvLine($line);
            $c0 = strtolower(trim((string)($c[0] ?? '')));

            if (str_starts_with($c0, 'no. rekening') || str_starts_with($c0, 'no rekening')) {
                $account = ltrim(trim((string)($c[2] ?? $c[1] ?? '')), "'");
                continue;
            }
            if (str_starts_with($c0, 'nama') && count($c) >= 3 && trim((string)$c[1]) === '=') continue;
            if (str_starts_with($c0, 'mata uang')) continue;
            if ($c0 === 'tanggal') { $mulai = true; continue; }
            if (str_starts_with($c0, 'saldo awal') || str_starts_with($c0, 'mutasi kredit')
                || str_starts_with($c0, 'mutasi debet') || str_starts_with($c0, 'mutasi debit')
                || str_starts_with($c0, 'saldo akhir')) continue;

            if (count($c) < 5) continue;
            $row = self::mapCsvRow($c, $account, $tglTerakhir);
            if ($row === null) { if ($mulai) $warn[] = 'Baris tidak dikenali: ' . mb_substr($line, 0, 90); continue; }
            if (!$row['pending']) $tglTerakhir = $row['tx_date']; else $jmlPending++;
            $rows[] = $row;
        }
        if ($jmlPending && $tglTerakhir !== '') {
            foreach ($rows as &$r) {
                if ($r['pending'] && $r['tx_date'] < $tglTerakhir) {
                    $r['tx_date'] = $tglTerakhir;
                    $r['fingerprint'] = self::fingerprint($r['account'], $r['tx_date'], Util::parseNum($r['amount']),
                        $r['direction'], $r['description'], Util::parseNum($r['balance_after']));
                }
            }
            unset($r);
        }
        if ($jmlPending) {
            $warn[] = $jmlPending . ' transaksi masih berstatus PENDING di BCA (belum punya tanggal buku). ' .
                'Semuanya tetap diimpor dan diberi tanda "Pending"; saat file mutasi berikutnya memuat versi ' .
                'final-nya, baris pending akan otomatis diperbarui — tidak akan dobel.';
        }
        if (!$rows) $warn[] = 'Tidak ada baris transaksi yang terbaca. Pastikan file adalah hasil unduhan mutasi KlikBCA (format asli, header tidak diubah).';
        return ['account' => $account, 'rows' => $rows, 'warnings' => $warn];
    }

    private static function mapCsvRow(array $c, string $account, string $tglTerakhir = ''): ?array
    {
        $c = array_map(fn($x) => trim((string)$x), $c);
        $tanggal = ltrim($c[0], "'");
        $pending = false;

        if (strcasecmp($tanggal, 'PEND') === 0 || strcasecmp($tanggal, 'PENDING') === 0) {
            $pending = true;
            $date = $tglTerakhir !== '' ? $tglTerakhir : Util::today();
        } elseif (preg_match('#^(\d{1,2})[/-](\d{1,2})[/-](\d{2,4})$#', $tanggal, $m)) {
            $th = strlen($m[3]) === 2 ? '20' . $m[3] : $m[3];
            $date = sprintf('%04d-%02d-%02d', (int)$th, (int)$m[2], (int)$m[1]);
        } elseif (preg_match('#^(\d{1,2})[/-](\d{1,2})$#', $tanggal, $m2)) {
            $date = sprintf('%04d-%02d-%02d', (int)date('Y'), (int)$m2[2], (int)$m2[1]);
        } else {
            return null;
        }

        $n = count($c);
        $saldo = Util::parseNum($c[$n - 1] ?? 0);
        $dir   = strtoupper($c[$n - 2] ?? '');
        $jum   = Util::parseNum($c[$n - 3] ?? 0);
        $cab   = ltrim((string)($c[$n - 4] ?? ''), "'");
        if (!in_array($dir, ['DB', 'CR', 'DR'], true)) {
            for ($i = 1; $i < $n; $i++) {
                if (in_array(strtoupper($c[$i]), ['DB', 'CR', 'DR'], true)) {
                    $dir = strtoupper($c[$i]);
                    $jum = Util::parseNum($c[$i - 1] ?? 0);
                    $saldo = Util::parseNum($c[$i + 1] ?? 0);
                    $cab = ltrim((string)($c[$i - 2] ?? ''), "'");
                    break;
                }
            }
        }
        if ($dir === 'DR') $dir = 'DB';
        if (!in_array($dir, ['DB', 'CR'], true)) return null;

        $desc = trim(implode(' ', array_slice($c, 1, max(0, $n - 5))));
        if ($desc === '') $desc = (string)($c[1] ?? '');

        return self::buildRow($account, $date, $desc, $jum, $dir, $saldo, $cab, implode(',', $c), $pending);
    }

    /* ---------------- PDF KlikBCA ---------------- */
    public static function parsePdf(string $path, string $originalName = ''): array
    {
        $text = PdfText::extract($path);
        $warn = [];
        if (trim($text) === '') {
            return ['account' => '', 'rows' => [], 'warnings' => [
                'PDF ini tidak mengandung teks yang bisa dibaca (kemungkinan hasil scan/gambar). ' .
                'Gunakan file CSV KlikBCA, atau aktifkan OCR (tesseract) di server.',
            ]];
        }
        $account = '';
        if (preg_match('/\b(\d{10})\b/', $text, $m)) $account = $m[1];

        $rows = [];
        $lines = preg_split("/\r\n|\n|\r/", $text);
        $buffer = '';
        foreach ($lines as $line) {
            $line = trim(preg_replace('/\s+/', ' ', $line));
            if ($line === '') continue;
            if (preg_match('#^\d{1,2}[/-]\d{1,2}(?:[/-]\d{2,4})?\b#', $line)) $buffer = $line;
            else $buffer = $buffer === '' ? $line : $buffer . ' ' . $line;
            if (preg_match('#^(\d{1,2}[/-]\d{1,2}(?:[/-]\d{2,4})?)\s+(.*?)\s+([\d.,]+)\s*(DB|CR|DR)\s+([\d.,]+)\s*$#i', $buffer, $m)) {
                $tgl = $m[1];
                if (!preg_match('#\d{1,2}[/-]\d{1,2}[/-]\d{2,4}#', $tgl)) $tgl .= '/' . date('Y');
                [$d, $mo, $y] = preg_split('#[/-]#', $tgl);
                $y = strlen($y) === 2 ? '20' . $y : $y;
                $date = sprintf('%04d-%02d-%02d', (int)$y, (int)$mo, (int)$d);
                $dir = strtoupper($m[4]) === 'DR' ? 'DB' : strtoupper($m[4]);
                $rows[] = self::buildRow($account, $date, trim($m[2]), Util::parseNum($m[3]), $dir, Util::parseNum($m[5]), '', $buffer);
                $buffer = '';
            } elseif (strlen($buffer) > 400) {
                $buffer = '';
            }
        }
        if (!$rows) $warn[] = 'Teks PDF terbaca tetapi format barisnya tidak dikenali. Silakan gunakan CSV, atau kirim contoh PDF agar pola dapat ditambahkan.';
        return ['account' => $account, 'rows' => $rows, 'warnings' => $warn];
    }

    /* ---------------- inti ---------------- */
    private static function buildRow(string $account, string $date, string $desc, float $amount, string $dir, float $saldo, string $cabang, string $raw, bool $pending = false): array
    {
        $desc = rtrim($desc);
        [$sender, $berita] = self::extractSender($desc);
        $fp = self::fingerprint($account, $date, $amount, $dir, $desc, $saldo);
        return [
            'account'       => $account,
            'tx_date'       => $date,
            'description'   => $desc,
            'sender_name'   => $sender,
            'berita'        => $berita,
            'amount'        => Util::idr($amount),
            'direction'     => $dir,
            'balance_after' => Util::idr($saldo),
            'branch'        => $cabang,
            'ref'           => self::extractRef($desc),
            'fingerprint'   => $fp,
            'pending'       => $pending,
            'pending_key'   => self::pendingKey($account, $amount, $dir, $desc),
            'raw'           => $raw,
        ];
    }

    public static function pendingKey(string $account, float $amount, string $dir, string $desc): string
    {
        $inti = preg_replace('/\s+/', ' ', mb_strtolower(trim($desc)));
        return md5($account . '|' . number_format($amount, 2, '.', '') . '|' . $dir . '|' . mb_substr($inti, 0, 120));
    }

    public static function fingerprint(string $account, string $date, float $amount, string $dir, string $desc, float $saldo): string
    {
        $key = strtolower($account . '|' . $date . '|' . number_format($amount, 2, '.', '') . '|' . $dir . '|'
             . preg_replace('/\s+/', ' ', $desc) . '|' . number_format($saldo, 2, '.', ''));
        return md5($key);
    }

    public static function extractSender(string $desc): array
    {
        $d = $desc;
        if (preg_match('/BI-FAST\s+(?:CR|DB)?\s*TRANSFER\s+(?:DR|CR)?\s*\d*\s*(.+)$/i', $d, $m)) {
            return [trim($m[1]), ''];
        }
        if (preg_match('/(?:TRSF E-BANKING|TRANSFER)\s+(?:CR|DB)\b.*?(\d+\.\d{2})(.*)$/i', $d, $m)) {
            $rest = $m[2];
            if (mb_strlen($rest) > 18) {
                $berita = trim(mb_substr($rest, 0, 18));
                $nama   = trim(mb_substr($rest, 18));
            } else { $berita = ''; $nama = trim($rest); }
            if ($nama === '' && $berita !== '') { $nama = $berita; $berita = ''; }
            return [trim($nama), $berita];
        }
        if (preg_match('/SWITCHING\s+(?:CR|DB)\s+TRF\s+(.+)$/i', $d, $m)) {
            $sisa = trim($m[1]);
            $sisa = preg_replace('/\s+(?:MBK|MB|ATM|DIGI|SKN|RTG)[A-Z]*\s*(?:DIGI)?\s*$/i', '', $sisa);
            $nama = trim(preg_replace('/\d+\s*$/', '', $sisa));
            if ($nama !== '') return [$nama, ''];
        }
        if (preg_match('/\b(?:DARI|FROM)\s+(.+)$/i', $d, $m)) return [trim($m[1]), ''];
        if (preg_match('/([A-Z][A-Z .\'-]{5,})\s*$/', $d, $m)) return [trim($m[1]), ''];
        return ['', ''];
    }

    public static function extractRef(string $desc): string
    {
        if (preg_match('/\b(WS\w+|FT\w+|\d{12,})\b/', $desc, $m)) return substr($m[1], 0, 100);
        return '';
    }

    public static function tandaiKembar(array $parsed): array
    {
        $hitung = [];
        foreach ($parsed['rows'] as &$r) {
            $fp = (string)($r['fingerprint'] ?? '');
            if ($fp === '') continue;
            $hitung[$fp] = ($hitung[$fp] ?? 0) + 1;
            if ($hitung[$fp] > 1) {
                $r['fingerprint'] = md5($fp . '#' . $hitung[$fp]);
                if (!empty($r['pending_key'])) $r['pending_key'] = md5($r['pending_key'] . '#' . $hitung[$fp]);
            }
        }
        unset($r);
        return $parsed;
    }

    private static function pendingSudahAdaRow(array $r, array $kecualiIds = []): ?array
    {
        if (empty($r['pending']) || empty($r['pending_key'])) return null;
        $tgl = (string)$r['tx_date'];
        $kec = $kecualiIds ? ' AND id NOT IN (' . implode(',', array_map('intval', $kecualiIds)) . ')' : '';
        return Db::first('SELECT id, tx_date, source_file, imported_at FROM bank_transactions
                          WHERE pending = 1 AND pending_key = ? AND tx_date BETWEEN ? AND ?' . $kec . ' ORDER BY id ASC LIMIT 1',
            [$r['pending_key'], Util::addDays($tgl, -4), Util::addDays($tgl, 4)]) ?: null;
    }

    private static function pendingSudahAda(array $r, array $kecualiIds = []): bool { return self::pendingSudahAdaRow($r, $kecualiIds) !== null; }

    private static function pendingLamaUntukFinal(array $r): ?array
    {
        if (!empty($r['pending']) || empty($r['pending_key'])) return null;
        $tgl = (string)$r['tx_date'];
        return Db::first('SELECT * FROM bank_transactions WHERE pending = 1 AND pending_key = ? AND tx_date BETWEEN ? AND ? ORDER BY id ASC LIMIT 1',
            [$r['pending_key'], Util::addDays($tgl, -7), Util::addDays($tgl, 1)]) ?: null;
    }

    public static function preview(array $parsed): array
    {
        $parsed = self::tandaiKembar($parsed);
        $out = [];
        foreach ($parsed['rows'] as $r) {
            $ada = Db::first('SELECT id, tx_date, source_file, imported_at FROM bank_transactions WHERE fingerprint = ? LIMIT 1', [$r['fingerprint']]);
            if (!$ada) $ada = self::pendingSudahAdaRow($r);
            $dup = (bool)$ada;
            $upgrade = (!$dup) ? self::pendingLamaUntukFinal($r) : null;
            $mirip = null;
            if (!$dup && !empty($r['pending'])) {
                $tgl = (string)$r['tx_date'];
                $mirip = Db::first('SELECT id, tx_date FROM bank_transactions WHERE pending = 0 AND account = ? AND amount = ? AND direction = ? AND description = ?
                                    AND tx_date BETWEEN ? AND ? ORDER BY id ASC LIMIT 1',
                    [$r['account'], $r['amount'], $r['direction'], $r['description'], Util::addDays($tgl, -1), Util::addDays($tgl, 7)]) ?: null;
            }
            $saran = null;
            if ($r['direction'] === 'CR' && $r['sender_name'] !== '') {
                $c = CustomerRepo::bySenderAlias($r['sender_name']);
                if ($c) $saran = ['id' => (int)$c['id'], 'nama' => $c['invoice_name'], 'alasan' => 'alias/nama pengirim cocok'];
            }
            $r['duplikat'] = $dup;
            $r['dup_info'] = $ada ?: null;
            $r['mirip'] = $mirip;
            $r['upgrade_id'] = $upgrade ? (int)$upgrade['id'] : 0;
            $r['saran'] = $saran;
            $out[] = $r;
        }
        return $out;
    }

    /** Simpan ke database. v37: Masuk ke buku trip yang sedang dibuka (TripKerja::id()) atau trip berjalan. */
    public static function commit(array $rows, string $filename, string $fileHash = '', string $jenis = 'mutasi_bca'): array
    {
        $stat = ['total' => count($rows), 'baru' => 0, 'duplikat' => 0, 'pending' => 0, 'final' => 0, 'dipaksa' => 0, 'ids' => []];
        $defaultTripId = (int)(TripKerja::id() ?: TripRepo::bawaan());
        Db::transaction(function () use ($rows, $filename, $defaultTripId, &$stat) {
            foreach ($rows as $r) {
                $paksa = !empty($r['paksa']);
                if ($paksa) {
                    $r['fingerprint'] = md5($r['fingerprint'] . '#ulang#' . bin2hex(random_bytes(4)));
                    $stat['dipaksa']++;
                } else {
                    if (Db::val('SELECT COUNT(*) FROM bank_transactions WHERE fingerprint = ?', [$r['fingerprint']], 0)) { $stat['duplikat']++; continue; }
                    if (self::pendingSudahAda($r, $stat['ids'])) { $stat['duplikat']++; continue; }
                }

                if (empty($r['pending']) && !empty($r['pending_key'])) {
                    $lama = self::pendingLamaUntukFinal($r);
                    if ($lama) {
                        Db::update('bank_transactions', [
                            'fingerprint'   => $r['fingerprint'],
                            'tx_date'       => $r['tx_date'],
                            'description'   => $r['description'],
                            'sender_name'   => $r['sender_name'],
                            'balance_after' => $r['balance_after'],
                            'branch'        => $r['branch'] ?? '',
                            'ref'           => $r['ref'] ?? '',
                            'pending'       => 0,
                            'raw'           => $r['raw'] ?? '',
                        ], 'id = :id', ['id' => (int)$lama['id']]);
                        Audit::log('mutasi_pending_final', 'bank_tx', (int)$lama['id'], $lama, null,
                            'Transaksi PENDING kini dibukukan BCA pada ' . $r['tx_date'] . '.');
                        $stat['final']++; $stat['ids'][] = (int)$lama['id'];
                        continue;
                    }
                }
                try {
                    $tripBaris = (int)($r['trip_id'] ?? 0) ?: $defaultTripId;
                    $id = Db::insert('bank_transactions', [
                        'fingerprint'   => $r['fingerprint'],
                        'source_file'   => $filename,
                        'account'       => $r['account'] ?? '',
                        'tx_date'       => $r['tx_date'],
                        'description'   => $r['description'],
                        'sender_name'   => $r['sender_name'],
                        'amount'        => $r['amount'],
                        'direction'     => $r['direction'],
                        'balance_after' => $r['balance_after'],
                        'branch'        => $r['branch'] ?? '',
                        'ref'           => $r['ref'] ?? '',
                        'status'        => 'unmatched',
                        'note'          => $r['berita'] ?? '',
                        'pending'       => !empty($r['pending']) ? 1 : 0,
                        'pending_key'   => $r['pending_key'] ?? '',
                        'raw'           => $r['raw'] ?? '',
                        'imported_by'   => Auth::username(),
                        'imported_at'   => Util::now(),
                        // v37: ikuti Buku Trip yang sedang dibuka saat mengimpor
                        'trip_id'       => $tripBaris,
                    ]);
                    $stat['baru']++; $stat['ids'][] = $id;
                    if (!empty($r['pending'])) $stat['pending']++;
                } catch (Throwable $e) { $stat['duplikat']++; }
            }
        });
        Db::insert('import_batches', [
            'kind' => $jenis, 'filename' => $filename, 'file_hash' => $fileHash,
            'rows_total' => $stat['total'], 'rows_new' => $stat['baru'], 'rows_dup' => $stat['duplikat'],
            'created_by' => Auth::username(), 'created_at' => Util::now(),
        ]);
        Audit::log($jenis === 'qris_bca' ? 'qris_diimpor' : 'mutasi_diimpor', 'bank', $filename, null, $stat);
        return $stat;
    }
}
