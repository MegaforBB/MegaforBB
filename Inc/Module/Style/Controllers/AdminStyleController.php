<?php

declare(strict_types=1);

namespace Modules\Style\Controllers;

use App\Controllers\AdminController;
use App\Models\Setting;
use Modules\Style\Services\StylePropertiesService as Svc;

/** Yönetim → Görünüm → Stil özellikleri: etkin ön yüz temasının renk/yarıçap/yazı tipi değişkenleri. */
class AdminStyleController extends AdminController
{
    private function theme(): string
    {
        return (string) Setting::getCached('active_frontend_theme', 'default');
    }

    public function index(): string
    {
        $theme = $this->theme();
        $defs = Svc::definitions($theme);
        $saved = Svc::saved($theme);
        $groups = [];
        foreach ($defs as $p) {
            $p['value'] = $saved[$p['var']] ?? $p['default'];
            $groups[$p['group']][] = $p;
        }
        return $this->view('@Style/admin/index', [
            'pageTitle' => lang('admin.style.title'),
            'adminPath' => env('ADMIN_PATH', 'admin'),
            'theme' => $theme,
            'groups' => $groups,
            'locale' => $this->locale(),
            'csrf' => core_csrf_field('admin_style'),
            'flashOk' => $this->app->session()->getFlashBag()->get('style_ok')[0] ?? null,
        ]);
    }

    public function save(): void
    {
        $back = core_url(env('ADMIN_PATH', 'admin') . '/themes/properties');
        if (!core_csrf_valid('admin_style', (string) ($_POST['_token'] ?? ''))) {
            $this->redirect($back);
        }
        $theme = $this->theme();
        $out = [];
        if (($_POST['action'] ?? '') !== 'reset') {
            $in = is_array($_POST['p'] ?? null) ? $_POST['p'] : [];
            foreach (Svc::definitions($theme) as $p) {
                $v = isset($in[$p['var']]) && is_string($in[$p['var']]) ? Svc::clean($p['type'], $in[$p['var']]) : null;
                if ($v !== null && strcasecmp($v, $p['default']) !== 0) {
                    $out[$p['var']] = $v;
                }
            }
        }
        Setting::setValue(Svc::key($theme), $out === [] ? '' : json_encode($out), 'forum');
        $this->app->session()->getFlashBag()->add('style_ok', lang('admin.common.saved'));
        $this->redirect($back);
    }
}
