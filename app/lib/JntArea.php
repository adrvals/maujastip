<?php
/**
 * JntArea — Database & Normalisasi Resmi Area (7.323 Kecamatan) dan Kategori Barang (443 Kategori) J&T Express VIP Indonesia.
 * Sumber data: Informasi Area (1).xls & exptemplete-List Kategori Barang.xls resmi J&T Express.
 */
class JntArea
{
    private static ?array $data = null;
    private static ?array $kecIndex = null;
    private static ?array $provIndex = null;

    /** 4 Pilihan Utama Kategori Barang sesuai permintaan Admin (dipetakan ke kode resmi J&T VIP). */
    public const KATEGORI_PILIHAN = [
        'MAKANAN LAINNYA' => '🍪 Snack / Makanan (MAKANAN LAINNYA)',
        'KAOS'            => '👕 Baju / Pakaian (KAOS)',
        'KOSMETIK'        => '🧴 Skincare / Kosmetik (KOSMETIK)',
        'AKSESORIS'       => '🎀 Aksesoris (AKSESORIS)',
    ];

    /** Label singkat untuk tampilan tabel kompak. */
    public const KATEGORI_PENDEK = [
        'MAKANAN LAINNYA' => '🍪 Snack',
        'KAOS'            => '👕 Baju',
        'KOSMETIK'        => '🧴 Skincare',
        'AKSESORIS'       => '🎀 Aksesoris',
    ];

    /** Alias provinsi umum -> Provinsi Baru resmi J&T. */
    private const PROV_ALIASES = [
        'jabar' => 'Jawa Barat', 'jawabarat' => 'Jawa Barat', 'west java' => 'Jawa Barat',
        'jateng' => 'Jawa Tengah', 'jawatengah' => 'Jawa Tengah', 'central java' => 'Jawa Tengah',
        'jatim' => 'Jawa Timur', 'jawatimur' => 'Jawa Timur', 'east java' => 'Jawa Timur',
        'dki' => 'DKI Jakarta', 'jakarta' => 'DKI Jakarta', 'dki jakarta' => 'DKI Jakarta',
        'daerah khusus ibukota jakarta' => 'DKI Jakarta', 'jakarta raya' => 'DKI Jakarta',
        'jakarta barat' => 'DKI Jakarta', 'jakarta pusat' => 'DKI Jakarta',
        'jakarta selatan' => 'DKI Jakarta', 'jakarta timur' => 'DKI Jakarta', 'jakarta utara' => 'DKI Jakarta',
        'diy' => 'Daerah Istimewa Yogyakarta', 'di yogyakarta' => 'Daerah Istimewa Yogyakarta',
        'd i yogyakarta' => 'Daerah Istimewa Yogyakarta', 'yogyakarta' => 'Daerah Istimewa Yogyakarta',
        'daerah istimewa yogyakarta' => 'Daerah Istimewa Yogyakarta', 'jogja' => 'Daerah Istimewa Yogyakarta', 'jogjakarta' => 'Daerah Istimewa Yogyakarta',
        'babel' => 'Kepulauan Bangka Belitung', 'bangka belitung' => 'Kepulauan Bangka Belitung',
        'kep bangka belitung' => 'Kepulauan Bangka Belitung', 'kepulauan bangka belitung' => 'Kepulauan Bangka Belitung',
        'kepri' => 'Kepulauan Riau', 'kep riau' => 'Kepulauan Riau', 'kepulauan riau' => 'Kepulauan Riau',
        'sulsel' => 'Sulawesi Selatan', 'south sulawesi' => 'Sulawesi Selatan', 'sulawesi selatan' => 'Sulawesi Selatan',
        'sulut' => 'Sulawesi Utara', 'north sulawesi' => 'Sulawesi Utara',
        'sulteng' => 'Sulawesi Tengah', 'sultra' => 'Sulawesi Tenggara', 'sulbar' => 'Sulawesi Barat',
        'sumsel' => 'Sumatera Selatan', 'sumatra selatan' => 'Sumatera Selatan', 'south sumatra' => 'Sumatera Selatan',
        'sumut' => 'Sumatera Utara', 'sumatra utara' => 'Sumatera Utara', 'north sumatra' => 'Sumatera Utara',
        'sumbar' => 'Sumatera Barat', 'sumatra barat' => 'Sumatera Barat', 'west sumatra' => 'Sumatera Barat',
        'kalbar' => 'Kalimantan Barat', 'kalsel' => 'Kalimantan Selatan', 'kalteng' => 'Kalimantan Tengah',
        'kaltim' => 'Kalimantan Timur', 'kaltara' => 'Kalimantan Utara',
        'ntb' => 'Nusa Tenggara Barat', 'ntt' => 'Nusa Tenggara Timur',
        'nad' => 'Aceh', 'nanggroe aceh darussalam' => 'Aceh', 'di aceh' => 'Aceh',
    ];

    public static function load(): array
    {
        if (self::$data !== null) return self::$data;
        $file = __DIR__ . '/jnt_data.json';
        if (!is_file($file)) {
            self::$data = ['tree' => [], 'old_kec' => [], 'categories' => array_keys(self::KATEGORI_PILIHAN)];
            return self::$data;
        }
        $raw = @file_get_contents($file);
        $dec = is_string($raw) ? json_decode($raw, true) : null;
        self::$data = is_array($dec) ? $dec : ['tree' => [], 'old_kec' => [], 'categories' => array_keys(self::KATEGORI_PILIHAN)];
        return self::$data;
    }

    /** @return string[] 443 kategori resmi J&T */
    public static function semuaKategori(): array
    {
        return self::load()['categories'] ?? array_keys(self::KATEGORI_PILIHAN);
    }

    public static function kategoriValid(string $kat): bool
    {
        $u = mb_strtoupper(trim($kat));
        return in_array($u, self::semuaKategori(), true);
    }

    /**
     * Normalisasi Kategori Barang agar 100% sesuai daftar resmi J&T VIP (tidak pernah menghasilkan 'Lainnya').
     */
    public static function normalkanKategori(?string $kat, ?int $invoiceId = null): string
    {
        $u = mb_strtoupper(trim((string)$kat));
        $semua = self::semuaKategori();
        if ($u !== '' && $u !== 'LAINNYA' && in_array($u, $semua, true)) {
            return $u;
        }
        if ($u !== '' && $u !== 'LAINNYA') {
            if (preg_match('/(SNACK|MAKAN|MINUM|COKLAT|KERIPIK|KUE|ROTI|MIE|RAMEN|FOOD)/i', $u)) return 'MAKANAN LAINNYA';
            if (preg_match('/(BAJU|PAKAIAN|KAOS|KEMEJA|CELANA|DRESS|JAKET|SWEATER|ROK|PIYAMA|FASHION)/i', $u)) return 'KAOS';
            if (preg_match('/(SKIN\s*CARE|SKINCARE|KOSMETIK|MAKE\s*UP|LOTION|SABUN|SERUM|CREAM|KRIM|PARFUM|BEDAK|LIP)/i', $u)) return 'KOSMETIK';
            if (preg_match('/(AKSESORIS|ACCESSOR|TAS|DOMPET|BONEKA|MAINAN|JAM|TOPI|KACAMATA|GANTUNGAN|SEPATU|SANDAL)/i', $u)) return 'AKSESORIS';
        }
        if ($invoiceId && $invoiceId > 0) {
            $teks = self::teksItemInvoice($invoiceId);
            if ($teks !== '') {
                $skor = [
                    'MAKANAN LAINNYA' => preg_match_all('/\b(snack|coklat|choco|matcha|kitkat|pocky|royce|banana|shiroi|letao|bake|ramen|ichiran|mie|bumbu|kue|mochi|permen|gummy|jelly|teh|kopi|keripik|calbee|jagabee|bourbon|meiji|morinaga|lotte|orihiro|taro|furikake|mayo|senbei|biskuit|cookies|wafer|pudding|keju|cheese)\b/iu', $teks),
                    'KAOS'            => preg_match_all('/\b(baju|kaos|tshirt|t-shirt|uniqlo|gu|kemeja|celana|jeans|rok|dress|jaket|hoodie|sweater|cardigan|piyama|bra|airism|heattech|sock|kaos kaki|inner|blouse|rompi|vest|pants|shirt)\b/iu', $teks),
                    'KOSMETIK'        => preg_match_all('/\b(skincare|serum|lotion|cream|krim|sunscreen|sunblock|biore|anessa|skin aqua|hada labo|senka|dhc|rohto|melano|kose|shiseido|canmake|cezanne|masker|mask|toner|cleanser|facial|sabun|shampoo|conditioner|lip|blush|cushion|bedak|eyeliner|mascara|parfum|deodorant|vitamin|suplemen|koyo|salonpas|tetes mata|collagen|lululun|fino|tsubaki|curel|muji)\b/iu', $teks),
                    'AKSESORIS'       => preg_match_all('/\b(aksesoris|tas|bag|dompet|wallet|pouch|gantungan|keychain|strap|charm|boneka|plush|mainan|figure|gundam|tomica|sanrio|disney|jam|watch|kacamata|topi|cap|hat|payung|tumbler|botol|mug|sepatu|sandal|onitsuka|nike|adidas|new balance|converse|puma|smiggle|legato|anello)\b/iu', $teks),
                ];
                arsort($skor);
                $topKat = (string)array_key_first($skor);
                if (($skor[$topKat] ?? 0) > 0) return $topKat;
            }
        }
        $def = mb_strtoupper(trim((string)Settings::get('jnt_default_category', 'MAKANAN LAINNYA')));
        if ($def !== '' && $def !== 'LAINNYA' && in_array($def, $semua, true)) return $def;
        return 'MAKANAN LAINNYA';
    }

    private static function teksItemInvoice(int $invoiceId): string
    {
        try {
            $rows = Db::all('SELECT item_name, notes FROM orders WHERE invoice_id = ? AND deleted_at IS NULL LIMIT 50', [$invoiceId]);
            $parts = [];
            foreach ($rows as $r) {
                $parts[] = (string)($r['item_name'] ?? '');
                $parts[] = (string)($r['notes'] ?? '');
            }
            return implode(' ', $parts);
        } catch (Throwable $e) {
            return '';
        }
    }

    private static function cleanToken(?string $s): string
    {
        $s = mb_strtolower(trim((string)$s));
        $s = preg_replace('/[^a-z0-9]+/u', ' ', $s) ?? $s;
        return trim($s);
    }

    private static function cleanKec(?string $s): string
    {
        $s = self::cleanToken($s);
        $s = preg_replace('/^(kecamatan|kec)\s+/u', '', $s) ?? $s;
        return trim($s);
    }

    /** @return array{0:string,1:string} [full_clean, base_without_kota_kab] */
    private static function cleanKota(?string $s): array
    {
        $full = self::cleanToken($s);
        $base = preg_replace('/^(kota administrasi|kota adm|kotamadya|kota|kabupaten|kab)\s+/u', '', $full) ?? $full;
        return [$full, trim($base)];
    }

    private static function buildIndex(): void
    {
        if (self::$kecIndex !== null) return;
        $d = self::load();
        $tree = $d['tree'] ?? [];
        self::$kecIndex = [];
        self::$provIndex = [];

        foreach ($tree as $prov => $kotas) {
            self::$provIndex[self::cleanToken($prov)] = $prov;
            foreach ($kotas as $kota => $kecs) {
                foreach ($kecs as $kec) {
                    $kc = self::cleanKec($kec);
                    $kns = str_replace(' ', '', $kc);
                    $entry = [$prov, $kota, $kec];
                    self::$kecIndex[$kc][] = $entry;
                    if ($kns !== $kc) {
                        self::$kecIndex[$kns][] = $entry;
                    }
                }
            }
        }
    }

    /**
     * Cek apakah kombinasi (Provinsi, Kota, Kecamatan) sudah persis sama dengan database J&T Baru.
     */
    public static function isExactValid(string $prov, string $kota, string $kec): bool
    {
        $tree = self::load()['tree'] ?? [];
        return isset($tree[$prov][$kota]) && in_array($kec, $tree[$prov][$kota], true);
    }

    /**
     * Cari wilayah resmi J&T Express (Kecamatan, Kota/Kabupaten, Provinsi) dari kata kunci.
     * Mendukung pencarian multi-kata (mis. "coblong bandung" atau "setiabudi jakarta").
     * @return array<int,array{district:string,city:string,province:string,label:string}>
     */
    public static function search(string $q, int $limit = 35): array
    {
        $q = trim(preg_replace('/\s+/u', ' ', mb_strtolower($q)));
        if (mb_strlen($q) < 2) return [];
        $qClean = preg_replace('/^(kecamatan|kec\.?)\s+/iu', '', $q) ?? $q;
        $tokens = array_values(array_filter(explode(' ', preg_replace('/[^a-z0-9\s]+/u', ' ', $qClean) ?? $qClean), fn($t) => $t !== ''));
        if (!$tokens) return [];

        $tree = self::load()['tree'] ?? [];
        $tier1 = []; // Kecamatan diawali kata kunci
        $tier2 = []; // Kecamatan mengandung kata kunci pertama
        $tier3 = []; // Semua token cocok di gabungan Kecamatan + Kota + Provinsi

        foreach ($tree as $prov => $kotas) {
            $provLow = mb_strtolower($prov);
            foreach ($kotas as $kota => $kecs) {
                $kotaLow = mb_strtolower($kota);
                foreach ($kecs as $kec) {
                    $kecLow = mb_strtolower($kec);
                    $gabung = $kecLow . ' ' . $kotaLow . ' ' . $provLow;
                    $cocokSemua = true;
                    foreach ($tokens as $tk) {
                        if (!str_contains($gabung, $tk)) { $cocokSemua = false; break; }
                    }
                    if (!$cocokSemua) continue;

                    $item = [
                        'district' => $kec,
                        'city'     => $kota,
                        'province' => $prov,
                        'label'    => $kec . ' — ' . $kota . ', ' . $prov,
                    ];
                    if (str_starts_with($kecLow, $qClean) || str_starts_with($kecLow, $tokens[0])) {
                        $tier1[] = $item;
                    } elseif (str_contains($kecLow, $tokens[0])) {
                        $tier2[] = $item;
                    } else {
                        $tier3[] = $item;
                    }
                    if (count($tier1) >= $limit) break 3;
                }
            }
        }
        return array_slice(array_merge($tier1, $tier2, $tier3), 0, $limit);
    }

    /**
     * Resolusi & normalisasi (Provinsi, Kota, Kecamatan) ke format resmi J&T Express (`Informasi Area (1).xls`).
     * @return array{province:string,city:string,district:string,valid:bool,changed:bool}
     */
    public static function resolve(?string $provIn, ?string $kotaIn, ?string $kecIn): array
    {
        self::buildIndex();
        $provOrig = trim((string)$provIn);
        $kotaOrig = trim((string)$kotaIn);
        $kecOrig  = trim((string)$kecIn);

        if (self::isExactValid($provOrig, $kotaOrig, $kecOrig)) {
            return [
                'province' => $provOrig,
                'city'     => $kotaOrig,
                'district' => $kecOrig,
                'valid'    => true,
                'changed'  => false,
            ];
        }

        $pClean = self::cleanToken($provOrig);
        $pMapped = self::PROV_ALIASES[$pClean] ?? (self::$provIndex[$pClean] ?? null);

        [$kFull, $kBase] = self::cleanKota($kotaOrig);
        $kecClean = self::cleanKec($kecOrig);
        $kecNoSpace = str_replace(' ', '', $kecClean);

        $candidates = [];
        if ($kecClean !== '' && isset(self::$kecIndex[$kecClean])) {
            $candidates = self::$kecIndex[$kecClean];
        } elseif ($kecNoSpace !== '' && isset(self::$kecIndex[$kecNoSpace])) {
            $candidates = self::$kecIndex[$kecNoSpace];
        } else {
            $oldMap = self::load()['old_kec'] ?? [];
            if ($kecClean !== '' && isset($oldMap[$kecClean])) {
                $candidates = [$oldMap[$kecClean]];
            } elseif ($kecClean !== '') {
                foreach (self::$kecIndex as $kKey => $list) {
                    if (str_contains($kKey, ' ') && (str_contains($kKey, $kecClean) || str_contains($kecClean, $kKey))) {
                        foreach ($list as $item) $candidates[] = $item;
                    }
                }
            }
        }

        $uniq = [];
        foreach ($candidates as $c) {
            $uniq[$c[0] . '|' . $c[1] . '|' . $c[2]] = $c;
        }
        $candidates = array_values($uniq);

        if (count($candidates) === 1) {
            $best = $candidates[0];
            return [
                'province' => $best[0],
                'city'     => $best[1],
                'district' => $best[2],
                'valid'    => true,
                'changed'  => ($best[0] !== $provOrig || $best[1] !== $kotaOrig || $best[2] !== $kecOrig),
            ];
        }

        if (count($candidates) > 1) {
            $best = null;
            $bestScore = -1;
            $inputHasKab = (bool)preg_match('/\b(kabupaten|kab)\b/i', $kotaOrig);
            $inputHasKota = (bool)preg_match('/\b(kota|kotamadya)\b/i', $kotaOrig);

            foreach ($candidates as $c) {
                $score = 0;
                if ($pMapped !== null && $c[0] === $pMapped) {
                    $score += 10;
                }
                [$rkFull, $rkBase] = self::cleanKota($c[1]);
                $isKab = str_starts_with($c[1], 'Kab.');
                if ($kFull !== '' && $kFull === $rkFull) {
                    $score += 20;
                } elseif ($kBase !== '' && $kBase === $rkBase) {
                    $score += 15;
                    if ($inputHasKab && $isKab) $score += 4;
                    elseif ($inputHasKota && !$isKab) $score += 4;
                    elseif (!$inputHasKab && !$isKab) $score += 2;
                } elseif ($kBase !== '' && (str_contains($rkBase, $kBase) || str_contains($kBase, $rkBase))) {
                    $score += 8;
                }
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = $c;
                }
            }
            if ($best !== null) {
                return [
                    'province' => $best[0],
                    'city'     => $best[1],
                    'district' => $best[2],
                    'valid'    => true,
                    'changed'  => ($best[0] !== $provOrig || $best[1] !== $kotaOrig || $best[2] !== $kecOrig),
                ];
            }
        }

        $tree = self::load()['tree'] ?? [];
        $provFinal = $pMapped ?? $provOrig;
        $kotaFinal = $kotaOrig;
        if (isset($tree[$provFinal])) {
            foreach ($tree[$provFinal] as $kCandidate => $kecs) {
                [$rkFull, $rkBase] = self::cleanKota($kCandidate);
                if ($kFull === $rkFull || ($kBase !== '' && $kBase === $rkBase)) {
                    $kotaFinal = $kCandidate;
                    break;
                }
            }
        }

        $valid = self::isExactValid($provFinal, $kotaFinal, $kecOrig);
        return [
            'province' => $provFinal,
            'city'     => $kotaFinal,
            'district' => $kecOrig,
            'valid'    => $valid,
            'changed'  => ($provFinal !== $provOrig || $kotaFinal !== $kotaOrig),
        ];
    }
}
