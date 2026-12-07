<?php

declare(strict_types=1);

/**
 * Web routes. Loaded by public/index.php and passed to Application router.
 */

return function (\Forecor\Core\Router $router) {
    $router->get('/uploads/{*path}', 'UploadsServeController@serve');
    $router->get('/theme-assets/{*path}', 'ThemeAssetController@serve');
    $router->get('/ui-vendor/toastui-editor/{*path}', 'ToastUIAssetController@serve');
    $router->get('/toastui-editor/{*path}', 'ToastUIAssetController@serve');
    $router->get('/', 'HomeController@index');
    $router->get('/sitemap.xml', 'SitemapController@sitemap');
    $router->get('/robots.txt', 'SitemapController@robots');
    $router->get('/manifest.json', 'PwaController@manifest');
    $router->get('/forum', 'HomeController@forumIndex');
    $router->get('/security-check', 'SecurityCheckController@show');
    $router->post('/security-check', 'SecurityCheckController@verify');
    $router->get('/login', 'AuthController@loginForm');
    $router->post('/login', 'AuthController@login');
    $router->get('/login/verify', 'AuthController@loginVerifyForm');
    $router->post('/login/verify', 'AuthController@loginVerify');
    $router->get('/reactivate-account', 'AuthController@reactivateForm');
    $router->post('/reactivate-account', 'AuthController@reactivate');
    $router->get('/register', 'AuthController@registerForm');
    $router->post('/register', 'AuthController@register');
    $router->get('/register/pending', 'AuthController@registerPending');
    $router->get('/verify-email', 'AuthController@verifyEmail');
    $router->get('/register/resend-verification', 'AuthController@resendVerificationForm');
    $router->post('/register/resend-verification', 'AuthController@resendVerification');
    $router->get('/logout', 'AuthController@logout');
    $router->post('/logout', 'AuthController@logout');
    $router->get('/forgot-password', 'PasswordResetController@forgotForm');
    $router->post('/forgot-password', 'PasswordResetController@forgot');
    $router->get('/reset-password', 'PasswordResetController@resetForm');
    $router->post('/reset-password', 'PasswordResetController@reset');
    $router->post('/mark-all-read', 'ForumController@markAllRead');
    // new-topic route'ları forum gösterim route'larından ÖNCE olmalı; yoksa /forum/ana-forum-slug/new-topic
    // 3 segment olunca {parentSlug}/{childSlug} ile eşleşip childSlug=new-topic sanılıyor ve 404 veriyor
    $router->get('/forum/{slug}/new-topic', 'ForumController@createTopic');
    $router->post('/forum/{slug}/new-topic', 'ForumController@storeTopic');
    $router->get('/forum/{parentSlug}/{childSlug}/new-topic', 'ForumController@createTopicSubforum');
    $router->post('/forum/{parentSlug}/{childSlug}/new-topic', 'ForumController@storeTopicSubforum');
    $router->get('/forum/{parentSlug}/{childSlug}', 'ForumController@showSubforum');
    $router->post('/forum/{id}/bulk', 'ForumController@bulk');
    $router->get('/forum/{slug}', 'ForumController@show');
    $router->get('/topic/{id}', 'TopicController@show');
    $router->get('/search', 'SearchController@index');
    $router->get('/members', 'MemberController@index');
    $router->get('/online', 'OnlineController@index');
    $router->get('/member/{username}', 'MemberController@profile');
    $router->get('/member/{username}/about', 'MemberController@about');
    $router->get('/member/{username}/stats', 'MemberController@stats');
    $router->get('/member/{username}/activity', 'MemberController@activityAjax');
    $router->get('/member/{username}/viewers', 'MemberController@viewersAjax');
    $router->get('/member/{username}/forum', 'MemberController@forum');
    $router->get('/member/{username}/topics', 'MemberController@topics');
    $router->get('/member/{username}/posts', 'MemberController@posts');
    $router->get('/member/{username}/articles', 'MemberController@articles');
    $router->get('/member/{username}/likes', 'MemberController@likes');
    $router->get('/member/{username}/reputation', 'MemberController@reputation');
    $router->get('/member/{username}/subscriptions', 'MemberController@subscriptions');
    $router->post('/member/{username}/give-rep', 'MemberController@giveRep');
    $router->post('/member/{username}/block', 'MemberController@block');
    $router->post('/member/{username}/unblock', 'MemberController@unblock');
    $router->post('/member/{username}/profile-comments', 'MemberController@addProfileComment');
    $router->post('/member/{username}/profile-comments/{id}/delete', 'MemberController@deleteProfileComment');
    $router->get('/conversations', 'ConversationController@index');
    $router->get('/conversations/new', 'ConversationController@createForm');
    $router->get('/conversations/new/{username}', 'ConversationController@createForm');
    $router->post('/conversations', 'ConversationController@store');
    $router->post('/conversations/purge', 'ConversationController@purgeInbox');
    $router->post('/conversations/{id}/hide', 'ConversationController@hideConversation');
    $router->post('/conversations/{id}/messages/delete', 'ConversationController@deleteMessages');
    $router->post('/conversations/{id}/messages/purge-thread', 'ConversationController@purgeThreadMessages');
    $router->get('/conversations/{id}', 'ConversationController@show');
    $router->post('/conversations/{id}/reply', 'ConversationController@storeReply');

    $router->get('/notifications', 'NotificationController@index');
    $router->get('/notifications/{id}/read', 'NotificationController@markRead');
    $router->post('/notifications/read-all', 'NotificationController@markAllRead');

    $router->get('/profile/edit', 'ProfileController@editForm');
    $router->post('/profile/update', 'ProfileController@update');
    $router->get('/profile/account', 'ProfileController@accountForm');
    $router->post('/profile/suspend-account', 'ProfileController@suspendAccount');
    $router->post('/profile/close-account', 'ProfileController@closeAccount');
    $router->get('/profile/preferences', 'ProfileController@preferencesForm');
    $router->post('/profile/preferences', 'ProfileController@preferencesUpdate');
    $router->get('/profile/password', 'ProfileController@passwordForm');
    $router->post('/profile/password', 'ProfileController@passwordUpdate');
    $router->post('/profile/cover-upload', 'ProfileController@coverUpload');
    $router->post('/profile/avatar-upload', 'ProfileController@avatarUpload');
    $router->get('/page/{slug}', 'PageController@show');


    // Admin Panel (Dynamic Route)

    // Admin: Category & Forum Management



    // Admin: RSS → konu içe aktarma

    // Admin: Sayfalar (statik sayfalar CRUD)

    // Admin: Widget - Sidebar yönetimi

    // Admin: Eklentiler (plugins)

    // Admin: User Management

    // Admin: Invitations

    // Admin: User Policies (Bans & Warnings)

    // Admin: Prefixes Management

    // Admin: Tags (Etiket) Management

    // Admin: Role (Group) Management


    // Admin: Permission Definitions (CRUD) + Group Permissions (ACL Mapping)


    // Admin: Kullanıcı özel alanları

    // Admin: Reputation

    // Admin: Konu ve Post Ayarları

    // Admin: Konu Ayarları (tüm konu işlemleri: listeleme, filtreleme, düzenleme, toplu işlemler)

    // Admin: Portal ve Makaleler

    // Admin: Son Olaylar Kartı

    // Admin: Hero / Giriş kartı

    // Admin: Sistem Ayarları (logo, admin URL, üst menü, mail)

    // Admin: Duyurular

    // Admin: Reklamlar

    // Admin: 2FA (panele giriş soru-cevap)

    // Admin: Sansür koruma (yasak kelimeler, yasak kullanıcı adları, temp mail)

    // Admin: Güvenlik (merkezi anti-bump, cooldown, geçici engel)

    // Admin: Canlı trafik / sistem günlüğü (ziyaretçi, bot, giriş/çıkış, güvenlik olayları)

    // Admin: Spam & Zombie (kısa mesaj engeli, pasif kullanıcı askıya alma)

    // Admin: Performans (cache, Redis, minify, CDN, lazy load)

    // Admin: Cronjobs (Araçlar)

    // Admin: Sistem Rebuild

    // Admin: Mesaj ve Bildirim Ayarları

    // Admin: Ödül Seviyeleri

    // Frontend Topic/Post Actions
    $router->get('/topic/{id}/edit', 'TopicController@edit');
    $router->post('/topic/{id}/edit', 'TopicController@update');
    $router->post('/topic/{id}/delete', 'TopicController@delete');

    $router->get('/topic/{id}/move', 'TopicController@moveForm');
    $router->post('/topic/{id}/move', 'TopicController@move');

    $router->get('/topic/{id}/merge', 'TopicController@mergeForm');
    $router->post('/topic/{id}/merge', 'TopicController@merge');

    $router->post('/topic/{id}/toggle-lock', 'TopicController@toggleLock');
    $router->post('/topic/{id}/toggle-sticky', 'TopicController@toggleSticky');
    $router->post('/topic/{id}/bump', 'TopicController@bump');
    $router->post('/topic/{id}/convert-to-article', 'TopicController@convertToArticle');
    $router->post('/article/{id}/convert-to-forum', 'TopicController@convertToForum');

    // Mesaj toplu işlem (birleştir / sil / raporla) — sadece moderatör/admin
    $router->post('/topic/{id}/posts-bulk', 'TopicController@postsBulk');
    $router->post('/topic/{id}/posts-bulk-report', 'TopicController@postsBulkReport');

    // Konu abonelik
    $router->post('/topic/{id}/subscribe', 'TopicController@subscribe');
    $router->post('/topic/{id}/unsubscribe', 'TopicController@unsubscribe');

    // Frontend Reply
    $router->post('/topic/{id}/reply', 'TopicController@storeReply');

    // Mesaj (cevap) düzenleme — yazar veya admin/moderatör
    $router->get('/post/{id}/edit', 'TopicController@editPost');
    $router->post('/post/{id}/edit', 'TopicController@updatePost');

    // Mesaj beğeni (toggle)
    $router->post('/post/{id}/like', 'TopicController@togglePostLike');

    // Soru/çözüm: mesaja yukarı-aşağı oy
    $router->post('/post/{id}/vote', 'TopicController@votePost');
    // Soru/çözüm: konu sahibi çözüm kabul eder / çözümü kaldırır
    $router->post('/topic/{id}/accept-solution', 'TopicController@acceptSolution');
    $router->post('/topic/{id}/remove-solution', 'TopicController@removeSolution');

    // Mesaj raporlama
    $router->post('/post/{id}/report', 'TopicController@reportPost');

    // Moderasyon (admin/moderatör) — şikayet kuyruğu Mod CP'ye delege; onay kuyruğu eski controller'da (WP5)
    $router->get('/moderation/reports', 'ModReportController@index');
    $router->post('/moderation/reports/bulk-reviewed', 'ModReportController@bulkReviewed');
    $router->post('/moderation/reports/bulk-dismiss', 'ModReportController@bulkDismiss');
    $router->post('/moderation/reports/{id}/reviewed', 'ModReportController@reviewed');
    $router->post('/moderation/reports/{id}/dismiss', 'ModReportController@dismiss');
    $router->get('/moderation/approvals', 'ModerationController@approvals');
    $router->post('/moderation/approvals/bulk-approve', 'ModerationController@approvalsBulkApprove');
    $router->post('/moderation/approvals/bulk-reject', 'ModerationController@approvalsBulkReject');
    $router->post('/moderation/approvals/{id}/approve', 'ModerationController@approveUser');

    // Editör resim yükleme (giriş gerekli)
    $router->post('/upload/image', 'UploadController@image');

    // Attachments
    $router->post('/upload/attachment', 'AttachmentController@upload');
    $router->get('/attachment/{id}/download', 'AttachmentController@download');
    $router->post('/attachment/{id}/delete', 'AttachmentController@delete');

    // Polls
    $router->post('/topic/{id}/poll/vote', 'PollController@vote');

    // Post edit history
    $router->get('/post/{id}/edit-history', 'TopicController@editHistory');

    // Admin: soft-delete trash management



    // Admin: Gelen İletişim Mesajları

    // Timeline and Contact Features
    $router->get('/timeline', 'TimelineController@index');
    $router->get('/iletisim', 'ContactController@index');
    $router->post('/iletisim', 'ContactController@submit');

    // Admin: Dil Yönetimi

    // Locale Switch (kullanıcı dil değiştirme) — GET misafir için (sadece session), POST CSRF ile kalıcı
    $router->get('/set-locale', 'LocaleController@switchGet');
    $router->post('/set-locale', 'LocaleController@switch');

};
