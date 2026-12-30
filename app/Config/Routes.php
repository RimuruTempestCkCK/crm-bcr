<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */

// Authentication Routes (Username + Password)
$routes->get('login', 'Auth::login');
$routes->post('login', 'Auth::attempt');
$routes->get('logout', 'Auth::logout');

// Protected Application Routes
$routes->group('', ['filter' => 'auth'], static function (RouteCollection $routes) {
    // Legacy/unprefixed routes (AuthFilter redirects to /{role}/{page})
    $routes->get('/', 'Dashboard::index');
    $routes->get('dashboard', 'Dashboard::index');
    $routes->get('pengajuan', 'Pengajuan::index');
    $routes->get('stok-unit', 'StokUnit::index');
    $routes->get('ganti-password', 'GantiPassword::index');
    $routes->addRedirect('users', 'admin/users', 302);
    $routes->addRedirect('rekap-penjualan', 'admin/rekap-penjualan', 302);

    // Role-prefixed routes: /admin/*, /sales/*, /sm/*, /gm/*, /dm/*, /coo/*, /direksi/*, /finance/*
    foreach (['admin', 'sales', 'sm', 'gm', 'dm', 'coo', 'direksi', 'finance'] as $prefix) {
        $routes->group($prefix, static function (RouteCollection $routes) use ($prefix) {
            $routes->get('/', 'Dashboard::index');
            $routes->get('dashboard', 'Dashboard::index');
            $routes->get('pengajuan', 'Pengajuan::index');
            $routes->get('stok-unit', 'StokUnit::index');
            $routes->get('ganti-password', 'GantiPassword::index');
            $routes->get('logs', 'Logs::index');

            if ($prefix === 'admin') {
                $routes->get('users', 'Users::index');
                $routes->get('komisi/sop', 'Komisi::sop');
            }
            if ($prefix === 'sales' || $prefix === 'finance' || $prefix === 'admin') {
                $routes->get('komisi', 'Komisi::index');
            }
            if ($prefix !== 'sales') {
                $routes->get('rekap-penjualan', 'RekapPenjualan::index');
            }
        });
    }

    // JSON API Routes
    $routes->group('api', static function (RouteCollection $routes) {
        // Dashboard summary
        $routes->get('dashboard', 'Api\DashboardApi::summary');

        // Pengajuan & Approval Berjenjang (Sales -> SM -> GM -> DM -> COO -> Direksi)
        $routes->get('submissions', 'Api\SubmissionApi::index');
        $routes->get('submissions/(:num)', 'Api\SubmissionApi::show/$1');
        $routes->post('submissions', 'Api\SubmissionApi::create');
        $routes->post('submissions/(:num)/decide', 'Api\SubmissionApi::decide/$1');
        $routes->post('submissions/(:num)/resubmit', 'Api\SubmissionApi::resubmit/$1');

        // Rekap Data Penjualan & Jadwal Cicilan
        $routes->get('submissions/rekap', 'Api\SalesRecapApi::rekap');
        $routes->get('submissions/rekap/(:num)/schedule', 'Api\SalesRecapApi::rekapSchedule/$1');
        $routes->post('submissions/rekap/(:num)/payment', 'Api\SalesRecapApi::saveRekapPayment/$1');

        // Export Excel (.xls)
        $routes->get('submissions/export', 'Api\ExportApi::exportExcel');

        // Komisi Sales, Pencairan Finance, & Aturan SOP
        $routes->get('komisi', 'Api\CommissionApi::komisi');
        $routes->get('komisi/finance', 'Api\CommissionApi::komisiFinance');
        $routes->post('komisi/(:num)/disburse', 'Api\CommissionApi::disburseKomisi/$1');
        $routes->post('komisi/(:num)/items', 'Api\CommissionApi::addCustomCommissionItem/$1');
        $routes->delete('komisi/(:num)/items/(:num)', 'Api\CommissionApi::deleteCustomCommissionItem/$1/$2');
        $routes->get('settings/commission', 'Api\CommissionApi::getCommissionRate');
        $routes->post('settings/commission', 'Api\CommissionApi::saveCommissionRate');
        $routes->post('settings/commission/rules', 'Api\CommissionApi::createCommissionRule');
        $routes->put('settings/commission/rules/(:num)', 'Api\CommissionApi::updateCommissionRule/$1');
        $routes->post('settings/commission/rules/(:num)', 'Api\CommissionApi::updateCommissionRule/$1');
        $routes->delete('settings/commission/rules/(:num)', 'Api\CommissionApi::deleteCommissionRule/$1');

        // Skema Pembayaran & Booking Fee
        $routes->get('payment-schemes', 'Api\PaymentSchemeApi::getPaymentSchemes');
        $routes->post('payment-schemes/booking-fees', 'Api\PaymentSchemeApi::savePaymentSchemeBookingFees');
        $routes->post('submissions/(:num)/booking-fee', 'Api\PaymentSchemeApi::updateSubmissionBookingFee/$1');

        // Master Stok Rumah (CRUD khusus Admin, read-only semua role)
        $routes->get('units', 'Api\UnitApi::index');
        $routes->post('units', 'Api\UnitApi::create');
        $routes->put('units/(:num)', 'Api\UnitApi::update/$1');
        $routes->post('units/(:num)', 'Api\UnitApi::update/$1');
        $routes->delete('units/(:num)', 'Api\UnitApi::delete/$1');

        // Kelola Data User (khusus Admin, termasuk lihat password)
        $routes->get('users', 'Api\UserApi::index');
        $routes->get('users/(:num)/password', 'Api\UserApi::revealPassword/$1');
        $routes->post('users', 'Api\UserApi::create');
        $routes->put('users/(:num)', 'Api\UserApi::update/$1');
        $routes->post('users/(:num)', 'Api\UserApi::update/$1');
        $routes->delete('users/(:num)', 'Api\UserApi::delete/$1');

        // Ganti Password Mandiri (semua role)
        $routes->post('profile/password', 'Api\ProfileApi::changePassword');

        // Log Sistem (khusus username: andre)
        $routes->get('logs', 'Api\LogApi::index');
    });
});
