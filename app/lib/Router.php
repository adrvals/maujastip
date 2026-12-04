<?php
/** Router - pemetaan ?r=modul/aksi ke fungsi act_<modul>_<aksi>() di app/modules. */
class Router
{
    /** modul => hak akses yang dibutuhkan ('' = publik) */
    public const MODULE_PERM = [
        'dashboard'  => 'dashboard',
        'kalkulator' => ['orders', 'invoices', 'packing', 'rates', 'expenses', 'dashboard'],
        'customers'  => 'customers',
        'orders'     => 'orders',
        'invoices'   => 'invoices',
        'inbox'      => 'invoices',
        'requests'   => 'orders',
        'refund'     => 'payments',
        'bukti'      => 'payments',
        'referral'   => 'settings',
        'statistik'  => 'reports',
        'prioritas'  => 'settings',
        'konsistensi'=> 'settings',
        'reward'     => 'reports',
        'voucher'    => 'settings',
        'kirim'      => ['shipping', 'packing', 'invoices'],
        'payments'   => 'payments',
        'shopee'     => ['shipping', 'payments', 'packing'],
        'bank'       => 'bank',
        'expenses'   => 'expenses',
        'rates'      => 'rates',
        'packing'    => 'packing',
        'reseller'   => 'customers',
        'stoklebih'  => 'packing',
        'shipping'   => ['shipping', 'packing', 'invoices'],
        'reports'    => 'reports',
        'settings'   => 'settings',
        'users'      => 'users',
        'audit'      => 'settings',
        'portal'     => '',
        'rs'         => '',
        'poin'       => '',
        'rsadmin'    => 'orders',
        'poinadmin'  => 'settings',
        'api'        => '',
        'trip'       => '',
        'ulasan'     => 'settings',
        'konten'     => 'settings',
        'auth'       => '',
        'chat'       => 'chat',
        'blast'      => ['invoices', 'payments', 'chat', 'settings'],
        'daftar'     => '',
        'oper'       => ['orders', 'invoices', 'packing'],
        'persetujuan'=> '',
        'file'       => '',
    ];

    public static function dispatch(string $route): void
    {
        $route = trim(preg_replace('/[^a-zA-Z0-9_\/-]/', '', $route), '/');
        if ($route === '') $route = 'dashboard';
        $parts  = explode('/', $route, 2);
        $module = strtolower($parts[0]);
        $action = strtolower($parts[1] ?? 'index');
        $action = str_replace(['-', '/'], '_', $action);

        if ($module === 'login' || $module === 'logout') { $action = $module; $module = 'auth'; }

        $file = APP_PATH . '/modules/' . $module . '.php';
        if (!is_file($file)) { self::notFound($route); return; }
        require_once $file;

        $perm = self::MODULE_PERM[$module] ?? 'dashboard';
        if (is_array($perm)) {
            $boleh = array_values(array_filter($perm, fn($p) => Auth::can($p)));
            Auth::require($boleh[0] ?? $perm[0]);
        } elseif ($perm !== '') Auth::require($perm);

        $fn = 'act_' . $module . '_' . $action;
        if (!function_exists($fn)) { self::notFound($route); return; }
        $fn();
    }

    public static function notFound(string $route): void
    {
        http_response_code(404);
        if (Auth::check()) View::render('errors/404', ['route' => $route], 'Halaman tidak ditemukan');
        else Util::redirect(Util::url('login'));
    }
}
