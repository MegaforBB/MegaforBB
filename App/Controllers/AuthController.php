<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use App\Models\UserCustomField;
use App\Models\UserFieldDefinition;

/**
 * Login, register, logout. CSRF, validasyon, session.
 */
class AuthController extends BaseController
{
    /** Doğrulama e-postası tekrar gönderme: e-posta başına bekleme (sn) ve IP başına saatlik üst sınır. */
    private const RESEND_COOLDOWN_SECONDS = 60;
    private const RESEND_MAX_PER_IP_HOUR = 5;

    /** `notice` sorgu parametresi için izinli (sabit) bilgi mesajları: anahtar => dil anahtarı. */
    private const NOTICES = [
        'like' => 'auth.notice_like',
        'reply' => 'auth.notice_reply',
        'login_required' => 'auth.notice_login_required',
    ];

    /**
     * Giriş/kayıt sonrası dönülecek adresi güvenle çözer (open redirect yok).
     * Yalnızca site içi yol (/...) veya aynı-origin mutlak URL kabul edilir; `//host`, `\`, `javascript:`,
     * başka host, kontrol karakteri ve auth sayfaları (döngü) reddedilir. Geçersizse '' döner (=> ana sayfa).
     */
    private function safeReturnUrl($raw): string
    {
        $raw = trim((string) $raw);
        if ($raw === '' || strlen($raw) > 2048 || preg_match('/[\x00-\x1F\x7F\\\\]/', $raw)) {
            return '';
        }
        if (strpos($raw, '//') === 0) {
            return '';
        }
        if ($raw[0] !== '/') {
            // Mutlak URL: yalnızca ayrıştırılabilen, kullanıcı-bilgisi (user:pass@) içermeyen http(s) adresleri; host eşleşmesini core_redirect_url_safe yapar.
            $parts = preg_match('#^https?://#i', $raw) ? parse_url($raw) : false;
            if ($parts === false || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
                return '';
            }
        }
        $safe = core_redirect_url_safe($raw);
        $path = (string) (parse_url($safe, PHP_URL_PATH) ?? '');
        if (preg_match('#/(login|register|logout|forgot-password|reset-password|verify-email|reactivate-account|security-check)(/|$)#', $path)) {
            return '';
        }
        return $safe === core_url('') ? '' : $safe;
    }

    /** `?return=...&notice=...` sorgu dizesi üretir (boşsa ''). */
    private function authQuery(string $returnUrl, string $notice = ''): string
    {
        $q = [];
        if ($returnUrl !== '') {
            $q['return'] = $returnUrl;
        }
        if ($notice !== '' && isset(self::NOTICES[$notice])) {
            $q['notice'] = $notice;
        }
        return $q ? '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986) : '';
    }

    /** İstekten (GET ya da POST) güvenli dönüş adresi + izinli bildirim anahtarı. */
    private function requestReturn(): array
    {
        $src = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? $_POST : $_GET;
        $notice = (string) ($src['notice'] ?? '');
        return [$this->safeReturnUrl($src['return'] ?? ''), isset(self::NOTICES[$notice]) ? $notice : ''];
    }

    private function flashFirst(string $key): string
    {
        $v = $this->app->session()->getFlashBag()->get($key);
        return is_array($v) ? (string) ($v[0] ?? '') : (string) ($v ?? '');
    }

    /** E-postayı maskele: ab***@example.com */
    private function maskEmail(string $email): string
    {
        $at = strrpos($email, '@');
        if ($at === false || $at < 1) {
            return '';
        }
        return mb_substr($email, 0, min(2, $at)) . '***' . substr($email, $at);
    }

    public function loginForm(): string
    {
        if ($this->app->auth()->user()) {
            $this->redirect(core_url(''));
            return '';
        }
        $this->disableBrowserCacheForHtml();
        $bag = $this->app->session()->getFlashBag();
        $error = $bag->get('auth_error');
        $error = is_array($error) ? ($error[0] ?? '') : $error;
        $success = $bag->get('register_success');
        $success = is_array($success) ? ($success[0] ?? '') : ($success ?? '');
        $old = $this->flashFirst('login_old');
        $showResend = $this->flashFirst('auth_show_resend') !== '';
        [$returnUrl, $notice] = $this->requestReturn();
        $captcha = $this->app->captcha();
        $captchaConfig = $captcha->getWidgetConfig();
        return $this->layout('login', [
            'pageTitle' => core__('auth.login_title'),
            'error'     => $error,
            'success'   => $success,
            'old_login' => $old,
            'show_resend' => $showResend,
            'return_url' => $returnUrl,
            'auth_query' => $this->authQuery($returnUrl, $notice),
            'notice' => $notice,
            'notice_text' => $notice !== '' ? lang(self::NOTICES[$notice]) : '',
            'captcha_show' => $captcha->enabledOnLogin(),
            'captcha_provider' => $captchaConfig['provider'],
            'captcha_site_key' => $captchaConfig['site_key'],
            'recaptcha_version' => $captchaConfig['recaptcha_version'],
        ], false);
    }

    public function login(): string
    {
        $ip = \App\Services\SecurityService::clientIp();
        [$returnUrl, $notice] = $this->requestReturn();
        $loginUrl = core_url('login') . $this->authQuery($returnUrl, $notice);
        // Hata sonrası kullanıcı adı/e-posta alanı korunur (şifre asla geri verilmez).
        $typedLogin = trim((string) ($_POST['login'] ?? ''));
        if ($typedLogin !== '') {
            $this->app->session()->getFlashBag()->add('login_old', mb_substr($typedLogin, 0, 255));
        }
        $captcha = $this->app->captcha();
        if ($captcha->enabledOnLogin()) {
            $token = trim((string) ($_POST[$captcha->getResponseFieldName()] ?? ''));
            if (!$captcha->verify($token, $ip)) {
                $this->flashError('auth_error', lang('auth.captcha_failed'));
                $this->redirect($loginUrl);
                return '';
            }
        }
        $r = $this->app->security()->checkAndRecordViolationOnFail(\App\Services\SecurityService::ACTION_LOGIN, null, $ip);
        if (!$r['allowed']) {
            $this->flashError('auth_error', $r['message']);
            $this->redirect($loginUrl);
            return '';
        }
        if ($this->app->auth()->user()) {
            $this->redirect(core_url(''));
            return '';
        }
        if (!$this->validateCsrf('login', (string) ($_POST['_token'] ?? ''))) {
            $this->flashError('auth_error', lang('auth.invalid_csrf'));
            $this->redirect($loginUrl);
            return '';
        }
        $login = trim((string) ($_POST['login'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if ($login === '' || $password === '') {
            $this->flashError('auth_error', lang('auth.credentials_required'));
            $this->redirect($loginUrl);
            return '';
        }
        $loginResult = $this->app->auth()->login($login, $password);
        if ($loginResult === 'pending_approval') {
            $this->flashError('auth_error', lang('auth.not_approved'));
            $this->redirect($loginUrl);
            return '';
        }
        if ($loginResult === 'closed') {
            $this->flashError('auth_error', lang('auth.account_closed'));
            $this->redirect($loginUrl);
            return '';
        }
        if ($loginResult === 'suspended') {
            $this->flashError('auth_error', lang('auth.account_suspended'));
            $this->app->session()->getFlashBag()->add('auth_show_reactivate', '1');
            $this->redirect($loginUrl);
            return '';
        }
        if ($loginResult === 'email_not_verified') {
            $this->flashError('auth_error', lang('auth.verify_email'));
            $this->app->session()->getFlashBag()->add('auth_show_resend', '1');
            $this->redirect($loginUrl);
            return '';
        }
        if ($loginResult === 'rtbh_blocked') {
            $this->flashError('auth_error', lang('auth.rtbh_login_blocked'));
            $this->redirect($loginUrl);
            return '';
        }
        if ($loginResult === 'require_email_code') {
            $user = User::where('username', $login)->orWhere('email', $login)->first(['id', 'email', 'username']);
            if (!$user) {
                $this->flashError('auth_error', lang('auth.wrong_credentials'));
                $this->redirect($loginUrl);
                return '';
            }
            $code = (string) random_int(100000, 999999);
            $expiresAt = time() + 600; // 10 dakika
            $session = $this->app->session();
            $session->set('login_2fa_user_id', (int) $user->id);
            $session->set('login_2fa_code', $code);
            $session->set('login_2fa_expires_at', $expiresAt);
            $session->set('login_2fa_tries', 0);
            $session->set('login_return_url', $returnUrl);
            $this->app->auth()->sendLoginCodeEmail($user->email, $user->username, $code);
            $this->app->session()->getFlashBag()->add('login_code_sent', lang('auth.login_code_sent'));
            $this->redirect(core_url('login/verify'));
            return '';
        }
        if ($loginResult !== true) {
            \App\Services\SecurityLogger::log('login_failed', ['ip' => $ip, 'login' => $login]);
            // Başarısız her deneme ihlal sayılır: eşik aşılınca IP geçici engellenir (checkAction bir sonraki denemeyi reddeder).
            $this->app->security()->recordViolation(null, $ip);
            $this->flashError('auth_error', lang('auth.wrong_credentials'));
            $this->redirect($loginUrl);
            return '';
        }
        $this->app->security()->recordAction(\App\Services\SecurityService::ACTION_LOGIN, null, $ip);
        $user = User::where('username', $login)->orWhere('email', $login)->first(['id', 'email', 'username']);
        if ($user && class_exists(\App\Services\SecurityNotificationService::class)) {
            try {
                $svc = new \App\Services\SecurityNotificationService($this->app);
                $svc->sendLoginNotification($user, $ip);
            } catch (\Throwable $e) {
            }
        }
        $session = $this->app->session();
        if (method_exists($session, 'migrate')) {
            $session->migrate(true);
        }
        // Başarılı girişte hata sonrası saklanan alan değerleri temizlenir; geldiği sayfaya dönülür.
        $this->app->session()->getFlashBag()->get('login_old');
        $this->redirect($returnUrl !== '' ? $returnUrl : core_url(''));
        return '';
    }

    /** Giriş 2FA: e-postaya giden kodu girme sayfası. */
    public function loginVerifyForm(): string
    {
        if ($this->app->auth()->user()) {
            $this->redirect(core_url(''));
            return '';
        }
        $session = $this->app->session();
        $userId = $session->get('login_2fa_user_id');
        $expiresAt = (int) $session->get('login_2fa_expires_at', 0);
        if (!$userId || $expiresAt < time()) {
            $this->flashError('auth_error', lang('auth.login_code_invalid'));
            $this->redirect(core_url('login'));
            return '';
        }
        $success = $this->app->session()->getFlashBag()->get('login_code_sent');
        $success = is_array($success) ? ($success[0] ?? '') : (string) ($success ?? '');
        $error = $this->app->session()->getFlashBag()->get('auth_error');
        $error = is_array($error) ? ($error[0] ?? '') : (string) ($error ?? '');
        return $this->layout('login_verify', [
            'pageTitle' => lang('auth.login_verify_title'),
            'success' => $success,
            'error' => $error,
        ], false);
    }

    /** Giriş 2FA: kod doğrula, session set et, giriş tamamla. */
    public function loginVerify(): string
    {
        if ($this->app->auth()->user()) {
            $this->redirect(core_url(''));
            return '';
        }
        if (!$this->validateCsrf('login_verify', (string) ($_POST['_token'] ?? ''))) {
            $this->flashError('auth_error', lang('auth.invalid_csrf'));
            $this->redirect(core_url('login/verify'));
            return '';
        }
        $session = $this->app->session();
        $userId = (int) $session->get('login_2fa_user_id', 0);
        $storedCode = (string) $session->get('login_2fa_code', '');
        $expiresAt = (int) $session->get('login_2fa_expires_at', 0);
        $code = trim((string) ($_POST['code'] ?? ''));
        if (!$userId || $expiresAt < time() || $code === '' || $storedCode === '' || !hash_equals($storedCode, $code)) {
            // 5 yanlış denemeden sonra kod geçersiz kılınır; her yanlış deneme IP ihlali sayılır.
            $this->app->security()->recordViolation(null, \App\Services\SecurityService::clientIp());
            $tries = (int) $session->get('login_2fa_tries', 0) + 1;
            $session->set('login_2fa_tries', $tries);
            if ($tries >= 5) {
                foreach (['login_2fa_user_id', 'login_2fa_code', 'login_2fa_expires_at', 'login_2fa_tries'] as $k) {
                    $session->remove($k);
                }
            }
            $this->flashError('auth_error', lang('auth.login_code_invalid'));
            $this->redirect(core_url('login/verify'));
            return '';
        }
        $session->remove('login_2fa_user_id');
        $session->remove('login_2fa_code');
        $session->remove('login_2fa_expires_at');
        $returnAfter = $this->safeReturnUrl((string) $session->get('login_return_url', ''));
        $session->remove('login_return_url');
        $session->getFlashBag()->get('login_old');
        if (method_exists($session, 'migrate')) {
            $session->migrate(true);
        }
        $this->app->auth()->completeLogin($userId);
        $this->app->security()->recordAction(\App\Services\SecurityService::ACTION_LOGIN, null, \App\Services\SecurityService::clientIp());
        $user = $this->app->auth()->user();
        if ($user) {
            if (class_exists(\App\Services\SecurityNotificationService::class)) {
                try {
                    $svc = new \App\Services\SecurityNotificationService($this->app);
                    $svc->sendLoginNotification($user, \App\Services\SecurityService::clientIp());
                } catch (\Throwable $e) {
                }
            }
            try {
                $this->app->event()->dispatch(new \App\Events\UserLogin($user), \App\Events\UserLogin::NAME);
            } catch (\Throwable $e) {
            }
            if (!empty($user->locale) && in_array($user->locale, ['tr', 'en'], true)) {
                $secure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
                setcookie('locale', $user->locale, time() + (365 * 24 * 3600), '/', '', $secure, true);
            }
            if (class_exists(\App\Services\AnalyticsLogger::class) && \App\Services\AnalyticsLogger::isEnabled()) {
                \App\Services\AnalyticsLogger::log('login', ['ip' => \App\Services\SecurityService::clientIp(), 'user_id' => $user->id, 'username' => $user->username]);
            }
        }
        $this->redirect($returnAfter !== '' ? $returnAfter : core_url(''));
        return '';
    }

    public function registerForm(): string
    {
        if ($this->app->auth()->user()) {
            $this->redirect(core_url(''));
            return '';
        }
        $this->disableBrowserCacheForHtml();
        $captcha = $this->app->captcha();
        $captchaConfig = $captcha->getWidgetConfig();
        $error = $this->app->session()->getFlashBag()->get('register_error');
        $error = is_array($error) ? ($error[0] ?? '') : $error;
        $old = json_decode($this->flashFirst('register_old'), true);
        $old = is_array($old) ? $old : [];
        $errorFields = json_decode($this->flashFirst('register_error_fields'), true);
        $errorFields = is_array($errorFields) ? $errorFields : [];
        [$returnUrl, $notice] = $this->requestReturn();
        $customDefinitions = $this->getRegistrationCustomFields();
        $requireInvite = $this->getSetting('registration_requires_invite', '0') === '1';
        $showFirstName = $this->getSetting('registration_show_first_name', '1');
        $showLastName = $this->getSetting('registration_show_last_name', '1');
        return $this->layout('register', [
            'pageTitle' => core__('auth.register_title'),
            'error'     => $error,
            'old'       => $old,
            'error_fields' => $errorFields,
            'return_url' => $returnUrl,
            'auth_query' => $this->authQuery($returnUrl, $notice),
            'notice' => $notice,
            'notice_text' => $notice !== '' ? lang(self::NOTICES[$notice]) : '',
            'requireInvite' => $requireInvite,
            'registration_show_first_name' => $showFirstName,
            'registration_show_last_name' => $showLastName,
            'customDefinitions' => $customDefinitions,
            'captcha_show' => $captcha->enabledOnRegister(),
            'captcha_provider' => $captchaConfig['provider'],
            'captcha_site_key' => $captchaConfig['site_key'],
            'recaptcha_version' => $captchaConfig['recaptcha_version'],
        ], false);
    }

    public function register(): string
    {
        if ($this->app->auth()->user()) {
            $this->redirect(core_url(''));
            return '';
        }
        [$returnUrl, $notice] = $this->requestReturn();
        $registerUrl = core_url('register') . $this->authQuery($returnUrl, $notice);
        // Hata olursa girilen değerler (şifreler HARİÇ) bir sonraki GET'te forma geri verilir.
        $this->flashRegisterOld();
        if (!$this->validateCsrf('register', (string) ($_POST['_token'] ?? ''))) {
            $this->flashError('register_error', lang('auth.register_csrf_invalid'));
            $this->redirect($registerUrl);
            return '';
        }
        $ip = \App\Services\SecurityService::clientIp();
        $captcha = $this->app->captcha();
        if ($captcha->enabledOnRegister()) {
            $token = trim((string) ($_POST[$captcha->getResponseFieldName()] ?? ''));
            if (!$captcha->verify($token, $ip)) {
                $this->flashError('register_error', lang('auth.register_captcha_failed'));
            $this->flashRegisterErrorFields(['captcha']);
                $this->redirect($registerUrl);
                return '';
            }
        }
        $r = $this->app->security()->checkAndRecordViolationOnFail(\App\Services\SecurityService::ACTION_REGISTER, null, $ip);
        if (!$r['allowed']) {
            $this->flashError('register_error', $r['message']);
            $this->redirect($registerUrl);
            return '';
        }
        $username = trim((string) ($_POST['username'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');
        $locale = trim((string) ($_POST['locale'] ?? 'tr'));
        $inviteCode = trim((string) ($_POST['invite_code'] ?? ''));
        $firstName = trim((string) ($_POST['first_name'] ?? ''));
        $lastName = trim((string) ($_POST['last_name'] ?? ''));
        if (!in_array($locale, ['tr', 'en'], true)) {
            $locale = 'tr';
        }
        $requireInvite = $this->getSetting('registration_requires_invite', '0') === '1';
        if ($requireInvite && $inviteCode === '') {
            $this->flashError('register_error', lang('auth.invite_code_required'));
            $this->flashRegisterErrorFields(['invite_code']);
            $this->redirect($registerUrl);
            return '';
        }
        if ($password !== $confirm) {
            $this->flashError('register_error', lang('auth.password_mismatch'));
            $this->flashRegisterErrorFields(['password_confirm']);
            $this->redirect($registerUrl);
            return '';
        }
        $err = $this->app->auth()->register($username, $email, $password, $locale, $requireInvite ? $inviteCode : null, $firstName !== '' ? $firstName : null, $lastName !== '' ? $lastName : null);
        if ($err !== null) {
            $this->flashError('register_error', $err);
            $this->flashRegisterErrorFields($this->registerErrorFields($err));
            $this->redirect($registerUrl);
            return '';
        }
        $this->app->security()->recordAction(\App\Services\SecurityService::ACTION_REGISTER, null, $ip);
        $this->saveRegistrationCustomFields($username);
        $registeredUser = User::where('username', $username)->first();
        if ($registeredUser) {
            try {
                $this->app->event()->dispatch(new \App\Events\UserRegistered($registeredUser), \App\Events\UserRegistered::NAME);
            } catch (\Throwable $e) {
                // Eklenti hatası kayıt akışını bozmasın
            }
        }
        if (class_exists(\App\Services\AnalyticsLogger::class) && \App\Services\AnalyticsLogger::isEnabled()) {
            \App\Services\AnalyticsLogger::log('register', ['ip' => $ip, 'username' => $username]);
        }
        $requiresApproval = $this->getSetting('registration_requires_approval') === '1';
        $requireEmailVerification = $this->getSetting('registration_require_email_verification') === '1';
        $pendingApproval = $registeredUser && ($registeredUser->approved_at === null);
        $this->app->session()->getFlashBag()->get('register_old');
        $this->app->session()->getFlashBag()->get('register_error_fields');
        if ($requireEmailVerification || $requiresApproval || $pendingApproval) {
            if ($requireEmailVerification) {
                // Bekleme sayfasında "tekrar gönder" için (yalnızca bu oturumda tutulur; maskelenmiş gösterilir).
                $this->app->session()->set('pending_verification_email', $email);
            }
            $this->redirect(core_url('register/pending') . $this->authQuery($returnUrl));
            return '';
        }
        $this->app->session()->getFlashBag()->add('register_success', lang('auth.register_success'));
        $this->app->session()->getFlashBag()->add('login_old', $username);
        $this->redirect(core_url('login') . $this->authQuery($returnUrl));
        return '';
    }

    /** Hatada forma geri verilecek alanlar: şifreler ve CAPTCHA yanıtı asla saklanmaz. */
    private function flashRegisterOld(): void
    {
        $old = [];
        foreach (['username', 'email', 'first_name', 'last_name', 'locale', 'invite_code'] as $k) {
            $v = trim((string) ($_POST[$k] ?? ''));
            if ($v !== '') {
                $old[$k] = mb_substr($v, 0, 255);
            }
        }
        foreach ($_POST as $k => $v) {
            if (is_string($k) && strpos($k, 'custom_') === 0 && is_string($v) && trim($v) !== '') {
                $old[$k] = mb_substr(trim($v), 0, 1000);
            }
        }
        $this->app->session()->getFlashBag()->add('register_old', json_encode($old, JSON_UNESCAPED_UNICODE));
    }

    private function flashRegisterErrorFields(array $fields): void
    {
        $this->app->session()->getFlashBag()->add('register_error_fields', json_encode(array_values(array_unique($fields))));
    }

    /** Hizmet katmanının döndürdüğü hata metnini, ilgili form alanlarına eşler (aria-invalid için). */
    private function registerErrorFields(string $err): array
    {
        $map = [
            'username' => ['auth.username_min', 'auth.username_invalid', 'auth.username_format_invalid'],
            'email' => ['auth.valid_email', 'auth.email_invalid'],
            'password' => ['auth.password_min'],
            'invite_code' => ['auth.invite_code_invalid', 'auth.invite_code_expired', 'auth.invite_code_email_mismatch'],
            'first_name' => ['auth.first_name_required'],
            'last_name' => ['auth.last_name_required'],
        ];
        $out = [];
        foreach ($map as $field => $keys) {
            foreach ($keys as $key) {
                if ($err === lang($key)) {
                    $out[] = $field;
                }
            }
        }
        if ($err === lang('auth.username_email_taken')) {
            $out = ['username', 'email'];
        }
        if ($out === [] && $err === lang('auth.invite_code_email_mismatch')) {
            $out = ['invite_code', 'email'];
        }
        return $out;
    }

    private function getRegistrationCustomFields(): array
    {
        try {
            return UserFieldDefinition::where('show_on_registration', 1)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['id', 'name', 'field_key', 'field_type', 'field_options', 'is_required'])
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function saveRegistrationCustomFields(string $username): void
    {
        try {
            $user = User::where('username', $username)->first(['id']);
            if (!$user) {
                return;
            }
            $defs = UserFieldDefinition::where('show_on_registration', 1)->get(['id', 'field_key']);
            foreach ($defs as $def) {
                $value = trim((string)($_POST['custom_' . $def->field_key] ?? ''));
                UserCustomField::updateOrInsert(
                    ['user_id' => $user->id, 'field_key' => $def->field_key],
                    ['field_value' => $value ?: null]
                );
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }

    /** Bekleme salonu: e-posta doğrulama ve/veya yönetici onayı bekleyen kullanıcıya gösterilir. */
    public function registerPending(): string
    {
        if ($this->app->auth()->user()) {
            $this->redirect(core_url(''));
            return '';
        }
        $this->disableBrowserCacheForHtml();
        $requireEmail = $this->getSetting('registration_require_email_verification') === '1';
        $requireApproval = $this->getSetting('registration_requires_approval') === '1';
        $pendingEmail = (string) $this->app->session()->get('pending_verification_email', '');
        [$returnUrl, $notice] = $this->requestReturn();
        return $this->layout('register_pending', [
            'pageTitle' => lang('auth.pending_title'),
            'require_email_verification' => $requireEmail,
            'require_approval' => $requireApproval,
            'masked_email' => $pendingEmail !== '' ? $this->maskEmail($pendingEmail) : '',
            'can_resend' => $requireEmail,
            'resend_success' => $this->flashFirst('resend_success'),
            'resend_error' => $this->flashFirst('resend_error'),
            'return_url' => $returnUrl,
            'auth_query' => $this->authQuery($returnUrl, $notice),
        ], false);
    }

    /** Doğrulama e-postasını tekrar gönderme formu (e-posta adresi istenir). */
    public function resendVerificationForm(): string
    {
        if ($this->app->auth()->user()) {
            $this->redirect(core_url(''));
            return '';
        }
        $this->disableBrowserCacheForHtml();
        return $this->layout('resend_verification', [
            'pageTitle' => lang('auth.resend_title'),
            'error' => $this->flashFirst('resend_error'),
            'success' => $this->flashFirst('resend_success'),
            'old_email' => $this->flashFirst('resend_old_email'),
            'masked_email' => $this->maskEmail((string) $this->app->session()->get('pending_verification_email', '')),
        ], false);
    }

    /**
     * Doğrulama e-postasını tekrar gönder. Kullanıcı numaralandırmayı sızdırmaz: adres kayıtlı/doğrulanmış/yok fark etmeksizin
     * aynı nötr mesaj gösterilir. Oran sınırı e-posta hash'i ve IP üzerinden, adresin var olup olmadığından bağımsız uygulanır.
     */
    public function resendVerification(): string
    {
        if ($this->app->auth()->user()) {
            $this->redirect(core_url(''));
            return '';
        }
        $back = core_url('register/resend-verification');
        if (!$this->validateCsrf('resend_verification', (string) ($_POST['_token'] ?? ''))) {
            $this->flashError('resend_error', lang('auth.invalid_csrf'));
            $this->redirect($back);
            return '';
        }
        $email = trim((string) ($_POST['email'] ?? ''));
        if ($email === '') {
            $email = (string) $this->app->session()->get('pending_verification_email', '');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->flashError('resend_error', lang('auth.valid_email'));
            $this->redirect($back);
            return '';
        }
        $ip = \App\Services\SecurityService::clientIp();
        $cache = $this->app->cache();
        $now = time();
        $ipKey = 'resend_verify:ip:' . md5($ip);
        $mailKey = 'resend_verify:mail:' . md5(strtolower($email));
        $ipHits = $cache->get($ipKey);
        $ipHits = is_array($ipHits) ? array_values(array_filter($ipHits, static fn ($t) => (int) $t > $now - 3600)) : [];
        $last = (int) ($cache->get($mailKey) ?? 0);
        if (count($ipHits) >= self::RESEND_MAX_PER_IP_HOUR) {
            $this->flashError('resend_error', lang('auth.resend_rate_limited'));
            $this->redirect($back);
            return '';
        }
        if ($last > 0 && $now - $last < self::RESEND_COOLDOWN_SECONDS) {
            $this->flashError('resend_error', lang('auth.resend_wait', ['seconds' => self::RESEND_COOLDOWN_SECONDS - ($now - $last)]));
            $this->redirect($back);
            return '';
        }
        $ipHits[] = $now;
        $cache->set($ipKey, $ipHits, 3600);
        $cache->set($mailKey, $now, self::RESEND_COOLDOWN_SECONDS);

        try {
            $user = User::where('email', $email)->whereNull('email_verified_at')->first(['id', 'email', 'username', 'email_verification_token']);
            if ($user) {
                $token = (string) ($user->email_verification_token ?? '');
                if ($token === '') {
                    $token = bin2hex(random_bytes(32));
                    User::where('id', $user->id)->update(['email_verification_token' => $token]);
                }
                $this->app->auth()->sendVerificationEmail((string) $user->email, (string) $user->username, $token);
            }
        } catch (\Throwable $e) {
            // Gönderim hatası kullanıcıya sızdırılmaz (adres varlığı bilgisi vermemek için); günlüğe yazılır.
            \App\Services\SecurityLogger::log('resend_verification_failed', ['ip' => $ip]);
        }
        $this->app->session()->set('pending_verification_email', $email);
        $this->app->session()->getFlashBag()->add('resend_success', lang('auth.resend_neutral'));
        $this->redirect(core_url('register/pending'));
        return '';
    }

    /** E-posta doğrulama linki (token ile). */
    public function verifyEmail(): string
    {
        $token = trim((string) ($_GET['token'] ?? ''));
        $user = $token !== '' ? User::where('email_verification_token', $token)->first(['id', 'email', 'username', 'approved_at']) : null;
        if (!$user) {
            // Geçersiz / kullanılmış / eksik bağlantı: açıklayıcı mesaj + yeni bağlantı isteme formu.
            $this->app->session()->getFlashBag()->add('resend_error', lang($token === '' ? 'auth.invalid_verify_link' : 'auth.expired_verify_link'));
            $this->redirect(core_url('register/resend-verification'));
            return '';
        }
        User::where('id', $user->id)->update(['email_verified_at' => \now(), 'email_verification_token' => null]);
        $this->app->session()->remove('pending_verification_email');
        // Otomatik giriş yapılmaz (güvenlik); kullanıcı giriş sayfasında "doğrulandı" mesajı ve ön dolu kullanıcı adıyla karşılanır.
        $this->app->session()->getFlashBag()->add('register_success', lang($user->approved_at === null ? 'auth.email_verified_pending_approval' : 'auth.email_verified'));
        $this->app->session()->getFlashBag()->add('login_old', (string) $user->username);
        $this->redirect(core_url('login'));
        return '';
    }

    /** Askıya alınmış hesabı tekrar açma formu */
    public function reactivateForm(): string
    {
        if ($this->app->auth()->user()) {
            $this->redirect(core_url(''));
            return '';
        }
        $error = $this->app->session()->getFlashBag()->get('reactivate_error');
        $error = is_array($error) ? ($error[0] ?? '') : $error;
        return $this->layout('reactivate-account', [
            'pageTitle' => lang('auth.reactivate_title'),
            'error' => $error,
        ], false);
    }

    /** Askıya alınmış hesabı tekrar aç: login + şifre ile doğrula, askıyı kaldır, giriş yap */
    public function reactivate(): string
    {
        if ($this->app->auth()->user()) {
            $this->redirect(core_url(''));
            return '';
        }
        if (!$this->validateCsrf('reactivate', (string) ($_POST['_token'] ?? ''))) {
            $this->flashError('reactivate_error', lang('auth.invalid_csrf'));
            $this->redirect(core_url('reactivate-account'));
            return '';
        }
        $login = trim((string) ($_POST['login'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if ($login === '' || $password === '') {
            $this->flashError('reactivate_error', lang('auth.credentials_required'));
            $this->redirect(core_url('reactivate-account'));
            return '';
        }
        $result = $this->app->auth()->reactivateAccount($login, $password);
        if ($result === 'closed') {
            $this->flashError('reactivate_error', lang('auth.account_closed'));
            $this->redirect(core_url('reactivate-account'));
            return '';
        }
        if ($result === 'not_suspended') {
            $this->flashError('reactivate_error', lang('auth.reactivate_not_suspended'));
            $this->redirect(core_url('reactivate-account'));
            return '';
        }
        if ($result !== true) {
            $this->flashError('reactivate_error', lang('auth.wrong_credentials'));
            $this->redirect(core_url('reactivate-account'));
            return '';
        }
        $this->app->session()->getFlashBag()->add('auth_success', lang('auth.reactivate_success'));
        $this->redirect(core_url(''));
        return '';
    }

    public function logout(): string
    {
        $user = $this->app->auth()->user();
        $this->app->auth()->logout();
        if (class_exists(\App\Services\AnalyticsLogger::class) && \App\Services\AnalyticsLogger::isEnabled() && $user) {
            \App\Services\AnalyticsLogger::log('logout', ['user_id' => $user->id, 'username' => $user->username]);
        }
        $this->redirect(core_url(''));
        return '';
    }

    protected function validateCsrf(string $tokenId, string $value): bool
    {
        return core_csrf_valid($tokenId, $value);
    }

    protected function flashError(string $key, string $message): void
    {
        $this->app->session()->getFlashBag()->add($key, $message);
    }
}
