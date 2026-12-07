<?php

declare(strict_types=1);

/**
 * Döküman modülü rotaları (çekirdek modül; eklenti değil). Yükleyici: PluginLoader::loadModuleRoutes.
 *
 * @var \Forecor\Core\Router $router
 */

$ctl = 'Modules\\Docs\\Controllers\\';
$admin = env('ADMIN_PATH', 'admin');

$router->get('/documentation', $ctl . 'DocumentationController@index');
$router->get('/documentation/{*path}', $ctl . 'DocumentationController@showByPath');

$a = $ctl . 'AdminDocumentationController@';
$base = '/' . $admin . '/documentation-settings';
$router->get($base, $a . 'index');
$router->post($base . '/update', $a . 'update');
$router->post($base . '/sections/store', $a . 'storeSection');
$router->get($base . '/sections/edit/{id}', $a . 'editSection');
$router->post($base . '/sections/update/{id}', $a . 'updateSection');
$router->post($base . '/sections/delete/{id}', $a . 'deleteSection');
$router->post($base . '/sections/reorder', $a . 'reorderSections');
$router->post($base . '/pages/reorder', $a . 'reorderPages');
$router->post($base . '/pages/store', $a . 'storePage');
$router->get($base . '/pages/edit/{id}', $a . 'editPage');
$router->post($base . '/pages/update/{id}', $a . 'updatePage');
$router->post($base . '/pages/delete/{id}', $a . 'deletePage');
