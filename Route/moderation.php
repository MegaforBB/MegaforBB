<?php

declare(strict_types=1);

/**
 * Ön yüz moderasyonu (Mod CP) route SÖZLEŞMESİ. public/index.php web/admin/api ile birlikte yükler.
 * Controller'lar çağrı anında çözülür (Application::dispatch class_exists); henüz yazılmamış olan yalnızca kendi
 * route'unda 500 verir, diğerlerini bozmaz.
 *
 * Zaten Route/web.php'de olan (ModerationController; WP5 uyumluluk/delege katmanı) — burada TEKRAR TANIMLANMAZ:
 *   GET  /moderation/reports                    GET  /moderation/approvals
 *   POST /moderation/reports/bulk-reviewed      POST /moderation/approvals/bulk-approve
 *   POST /moderation/reports/bulk-dismiss       POST /moderation/approvals/bulk-reject
 *   POST /moderation/reports/{id}/reviewed|dismiss   POST /moderation/approvals/{id}/approve
 * Mevcut tekil konu/mesaj uç noktaları (web.php) aynı adlarla kalır: topic/{id}/{delete,move,merge,toggle-lock,toggle-sticky,
 * posts-bulk,...}, post/{id}/{edit,report}. Hepsi POST + CSRF; GET durum değiştirmez.
 */
return function (\Forecor\Core\Router $router) {
    // Pano
    $router->get('/moderation', 'ModDashboardController@index');

    // Şikayet kuyruğu (liste: GET /moderation/reports -> web.php)
    $router->get('/moderation/reports/{id}', 'ModReportController@show');
    $router->post('/moderation/reports/bulk', 'ModReportController@bulk');
    $router->post('/moderation/reports/{id}/assign', 'ModReportController@assign');
    $router->post('/moderation/reports/{id}/resolve', 'ModReportController@resolve');

    // İçerik onay kuyruğu ({type} = topic|post)
    $router->get('/moderation/queue', 'ModQueueController@index');
    $router->post('/moderation/queue/bulk', 'ModQueueController@bulk');
    $router->post('/moderation/queue/{type}/{id}/approve', 'ModQueueController@approve');
    $router->post('/moderation/queue/{type}/{id}/reject', 'ModQueueController@reject');

    // Günlük
    $router->get('/moderation/log', 'ModLogController@index');

    // Uyarılar
    $router->get('/moderation/warnings', 'ModWarningController@index');
    $router->get('/moderation/warnings/new', 'ModWarningController@form');           // ?user_id=&post_id=
    $router->get('/moderation/warnings/user/{id}', 'ModWarningController@user');
    $router->post('/moderation/warnings/issue', 'ModWarningController@issue');
    $router->post('/moderation/warnings/{id}/revoke', 'ModWarningController@revoke');
    $router->post('/post/{id}/warn', 'ModWarningController@issueForPost');           // mesaj menüsünden hızlı uyarı

    // Banlar
    $router->get('/moderation/bans', 'ModBanController@index');
    $router->get('/moderation/bans/new', 'ModBanController@form');                   // ?user_id=
    $router->post('/moderation/bans/issue', 'ModBanController@issue');
    $router->post('/moderation/bans/{id}/edit', 'ModBanController@update');
    $router->post('/moderation/bans/{id}/lift', 'ModBanController@lift');

    // Kullanıcı arama / iç notlar
    $router->get('/moderation/users', 'ModUserController@search');
    $router->get('/moderation/users/{id}', 'ModUserController@show');
    $router->post('/moderation/users/{id}/notes', 'ModUserController@addNote');
    $router->post('/moderation/users/{id}/notes/{note_id}/delete', 'ModUserController@deleteNote');

    // Inline moderasyon (JSON, toplu; gövde: action, ids[], _token)
    $router->post('/moderation/inline', 'TopicModerationController@inline');

    // Mesaj eylemleri
    $router->post('/post/{id}/delete', 'TopicModerationController@deletePost');
    $router->post('/post/{id}/restore', 'TopicModerationController@restorePost');
    $router->post('/post/{id}/hard-delete', 'TopicModerationController@hardDeletePost');
    $router->post('/post/{id}/approve', 'TopicModerationController@approvePost');
    $router->post('/post/{id}/unapprove', 'TopicModerationController@unapprovePost');

    // Konu eylemleri
    $router->get('/topic/{id}/split', 'TopicModerationController@splitForm');
    $router->post('/topic/{id}/split', 'TopicModerationController@split');
    $router->post('/topic/{id}/approve', 'TopicModerationController@approveTopic');
    $router->post('/topic/{id}/unapprove', 'TopicModerationController@unapproveTopic');
    $router->post('/topic/{id}/restore', 'TopicModerationController@restoreTopic');
    $router->post('/topic/{id}/hard-delete', 'TopicModerationController@hardDeleteTopic');
};
