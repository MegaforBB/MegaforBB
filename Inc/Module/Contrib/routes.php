<?php

declare(strict_types=1);

/**
 * Katkı (düzenleme önerisi) rotaları. Not: /contribute/mine, /contribute/{type}/{id}'den önce tanımlanır.
 *
 * @var \Forecor\Core\Router $router
 */

$c = 'Modules\\Contrib\\Controllers\\SuggestionController@';

$router->get('/contribute/mine', $c . 'mine');
$router->get('/contribute/{type}/{id}', $c . 'form');
$router->post('/contribute/{type}/{id}', $c . 'submit');

$router->get('/moderation/suggestions', $c . 'queue');
$router->get('/moderation/suggestions/{id}', $c . 'show');
$router->post('/moderation/suggestions/{id}', $c . 'decide');
