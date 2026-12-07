<?php

declare(strict_types=1);

/**
 * Editör modülü: yönetim ekranı + Jodit/Summernote dosyaları (kendi sunucumuzdan).
 *
 * @var \Forecor\Core\Router $router
 */

$c = 'Modules\\Editor\\Controllers\\';
$base = '/' . env('ADMIN_PATH', 'admin') . '/editor-options';

$router->get($base, $c . 'AdminEditorController@index');
$router->post($base . '/activate', $c . 'AdminEditorController@activate');
$router->post($base . '/save', $c . 'AdminEditorController@save');
$router->post($base . '/reset', $c . 'AdminEditorController@reset');

$router->get('/ui-vendor/jodit/{*path}', $c . 'VendorAssetController@jodit');
$router->get('/ui-vendor/summernote/{*path}', $c . 'VendorAssetController@summernote');
