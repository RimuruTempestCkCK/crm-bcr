<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */

// Authentication Routes
$routes->get('login', 'Auth::login');
$routes->post('login', 'Auth::attempt');
$routes->get('logout', 'Auth::logout');

// Protected CRM Routes
$routes->group('', ['filter' => 'auth'], static function (RouteCollection $routes) {
    $routes->get('/', 'Dashboard::index');
    $routes->get('dashboard', 'Dashboard::index');
    $routes->get('prospek', 'Prospek::index');
    $routes->get('agenda', 'Agenda::index');
    $routes->get('stok-unit', 'StokUnit::index');
    $routes->get('transaksi', 'Transaksi::index');
    $routes->get('marketing', 'Marketing::index');
    $routes->get('laporan', 'Laporan::index');
    $routes->get('users', 'Users::index');
    $routes->get('sales-team', 'SalesTeam::index');
    $routes->get('approvals', 'Approvals::index');
    $routes->get('pengaturan', 'Pengaturan::index');

    // CRM CRUD API Routes
    $routes->group('api', static function (RouteCollection $routes) {
        $routes->get('bootstrap', 'Api\CrmApi::bootstrap');

        // Leads (Customer, Lead Lock, Follow-up, Legacy Stage)
        $routes->get('leads', 'Api\LeadApi::listLeads');
        $routes->get('leads/check-phone', 'Api\LeadApi::checkPhone');
        $routes->post('leads', 'Api\LeadApi::createLead');
        $routes->post('leads/(:num)/followup', 'Api\LeadApi::addFollowup/$1');
        $routes->post('leads/(:num)/ownership', 'Api\LeadApi::manageOwnership/$1');
        $routes->put('leads/(:num)', 'Api\LeadApi::updateLead/$1');
        $routes->post('leads/(:num)', 'Api\LeadApi::updateLead/$1');
        $routes->delete('leads/(:num)', 'Api\LeadApi::deleteLead/$1');

        // Appointments & Confirm Visit
        $routes->get('appointments', 'Api\AppointmentApi::listAppointments');
        $routes->post('appointments', 'Api\AppointmentApi::createAppointment');
        $routes->post('appointments/(:num)/confirm', 'Api\AppointmentApi::confirmVisit/$1');

        // Multi-Unit Bookings & 3-Stage Approval
        $routes->get('bookings', 'Api\BookingApi::listBookings');
        $routes->post('bookings', 'Api\BookingApi::createBooking');
        $routes->post('bookings/(:num)/decide', 'Api\BookingApi::decideApproval/$1');
        $routes->put('bookings/(:num)', 'Api\BookingApi::updateBookingDeal/$1');
        $routes->post('bookings/(:num)', 'Api\BookingApi::updateBookingDeal/$1');

        // Units (Master Stok Unit)
        $routes->get('units', 'Api\UnitApi::listUnits');
        $routes->post('units', 'Api\UnitApi::createUnit');
        $routes->put('units/(:num)', 'Api\UnitApi::updateUnit/$1');
        $routes->delete('units/(:num)', 'Api\UnitApi::deleteUnit/$1');

        // Ad Spends (Biaya Iklan)
        $routes->get('ad-spends', 'Api\MarketingApi::listAdSpends');
        $routes->post('ad-spends', 'Api\MarketingApi::saveAdSpend');
        $routes->delete('ad-spends/(:num)', 'Api\MarketingApi::deleteAdSpend/$1');

        // Marketing Contents (Konten ASTA)
        $routes->get('contents', 'Api\MarketingApi::listContents');
        $routes->post('contents', 'Api\MarketingApi::createContent');
        $routes->put('contents/(:num)', 'Api\MarketingApi::updateContent/$1');
        $routes->post('contents/(:num)', 'Api\MarketingApi::updateContent/$1');
        $routes->delete('contents/(:num)', 'Api\MarketingApi::deleteContent/$1');

        // Sales Targets (Target Penjualan)
        $routes->get('targets', 'Api\TeamUserApi::listTargets');
        $routes->post('targets', 'Api\TeamUserApi::saveTargets');
        $routes->put('targets', 'Api\TeamUserApi::saveTargets');

        // Users & Roles
        $routes->get('users', 'Api\TeamUserApi::listUsers');
        $routes->post('users', 'Api\TeamUserApi::createUser');
        $routes->put('users/(:num)', 'Api\TeamUserApi::updateUser/$1');
        $routes->post('users/(:num)', 'Api\TeamUserApi::updateUser/$1');
        $routes->delete('users/(:num)', 'Api\TeamUserApi::deleteUser/$1');

        // Sales Team CRUD
        $routes->get('sales', 'Api\TeamUserApi::listSales');
        $routes->post('sales', 'Api\TeamUserApi::createSale');
        $routes->put('sales/(:num)', 'Api\TeamUserApi::updateSale/$1');
        $routes->post('sales/(:num)', 'Api\TeamUserApi::updateSale/$1');
        $routes->delete('sales/(:num)', 'Api\TeamUserApi::deleteSale/$1');

        // Configurable Tariffs & Formulas
        $routes->get('settings', 'Api\SettingsApi::getSettings');
        $routes->put('settings', 'Api\SettingsApi::saveSettings');
        $routes->post('settings', 'Api\SettingsApi::saveSettings');
    });
});
