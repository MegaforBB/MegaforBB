<?php

declare(strict_types=1);

/**
 * Makale modülü rotaları (çekirdek modül; eklenti değil). Yükleyici: PluginLoader::loadModuleRoutes.
 * Not: /articles/{kategori}/{slug} genel /{...} rotalarından önce yüklenir (modüller eklentilerden önce).
 *
 * @var \Forecor\Core\Router $router
 */

$a = 'Modules\Articles\Controllers\ArticleController@';

$router->get('/articles', $a . 'index');
$router->get('/articles/new', $a . 'create');
$router->post('/articles/store', $a . 'store');
$router->get('/articles/{categorySlug}/{articleSlug}', $a . 'showByCategoryAndSlug');
$router->get('/article/{id}', $a . 'show');
$router->get('/' . env('ADMIN_PATH', 'admin') . '/articles-admin', 'Modules\\Articles\\Controllers\\AdminArticleController@index');
$router->post('/' . env('ADMIN_PATH', 'admin') . '/articles-admin/update', 'Modules\Articles\Controllers\AdminArticleController@update');
$router->post('/' . env('ADMIN_PATH', 'admin') . '/articles-admin/bulk', 'Modules\Articles\Controllers\AdminArticleController@bulk');
