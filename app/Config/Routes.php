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

    // CRM CRUD API Routes
    $routes->group('api', static function (RouteCollection $routes) {
        $routes->get('bootstrap', 'Api\CrmApi::bootstrap');

        // Leads (Prospek, Agenda, Transaksi & KPR)
        $routes->get('leads', 'Api\LeadApi::listLeads');
        $routes->post('leads', 'Api\LeadApi::createLead');
        $routes->put('leads/(:num)', 'Api\LeadApi::updateLead/$1');
        $routes->post('leads/(:num)', 'Api\LeadApi::updateLead/$1');
        $routes->delete('leads/(:num)', 'Api\LeadApi::deleteLead/$1');

        // Units (Stok Unit)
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

        // Users & Sales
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
    });
});
