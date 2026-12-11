<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', static fn () => service('response')->setBody(
    file_get_contents(dirname(FCPATH, 2) . DIRECTORY_SEPARATOR . 'frontend' . DIRECTORY_SEPARATOR . 'index.html')
));
$routes->post('api/login', 'AuthController::login');
$routes->post('api/register', 'AuthController::register');

$routes->group('api', ['filter' => 'bearer'], static function ($routes) {
    $routes->get('account', 'AccountController::show');
    $routes->put('account/profile', 'AccountController::updateProfile');
    $routes->put('account/password', 'AccountController::updatePassword');
    $routes->put('account/goal', 'AccountController::updateGoal');
    $routes->patch('account/notifications/(:num)/read', 'AccountController::markNotificationRead/$1');
    $routes->post('account/withdrawal-requests', 'WithdrawalRequestController::store');

    $routes->group('', ['filter' => 'admin'], static function ($routes) {
        $routes->get('data', 'DataController::show');
        $routes->put('data', 'DataController::update');
        $routes->get('admin/withdrawal-requests', 'WithdrawalRequestController::index');
        $routes->patch('admin/withdrawal-requests/(:num)', 'WithdrawalRequestController::review/$1');
    });
});
