<?php

declare(strict_types=1);

/** Stil özellikleri yönetim ekranı. @var \Forecor\Core\Router $router */

$c = 'Modules\Style\Controllers\AdminStyleController@';
$base = '/' . env('ADMIN_PATH', 'admin') . '/themes/properties';
$router->get($base, $c . 'index');
$router->post($base, $c . 'save');
