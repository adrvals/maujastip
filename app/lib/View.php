<?php
/** View - render template PHP di dalam layout. */
class View
{
    public static array $shared = [];
    public static string $title = '';
    public static string $layout = 'layout/admin';

    public static function render(string $tpl, array $data = [], string $title = '', ?string $layout = null): void
    {
        // v30: aksi yang dijalankan ulang dari Persetujuan tidak menampilkan halaman (pesan hasilnya tetap tersimpan untuk Owner)
        if (class_exists('Persetujuan', false) && Persetujuan::$replay !== null) throw new PersetujuanSelesai('render', $tpl);
        self::$title = $title;
        $layout = $layout ?? self::$layout;
        $content = self::capture($tpl, $data);
        $data['content'] = $content;
        $data['title'] = $title;
        echo self::capture($layout, $data);
    }

    public static function capture(string $tpl, array $data = []): string
    {
        $__file = APP_PATH . '/views/' . $tpl . '.php';
        if (!is_file($__file)) {
            return '<div class="alert alert-error">Template tidak ditemukan: ' . Util::e($tpl) . '</div>';
        }
        $__vars = array_merge(self::$shared, $data);
        unset($tpl, $data);
        // variabel milik template (mis. $file) tidak boleh tertimpa variabel internal fungsi ini
        extract($__vars, EXTR_SKIP);
        ob_start();
        include $__file;
        return (string)ob_get_clean();
    }

    public static function partial(string $tpl, array $data = []): void
    {
        echo self::capture($tpl, $data);
    }
}
