<?php

declare(strict_types=1);

namespace Modules\Editor\Controllers;

use App\Controllers\AdminController;
use Modules\Editor\Services\EditorConfigService as Cfg;

/** Yönetim → Editör seçenekleri: etkin editör + her editörün düğme listesi/sırası. */
class AdminEditorController extends AdminController
{
    private function back(string $editor): void
    {
        $this->redirect(core_url(env('ADMIN_PATH', 'admin') . '/editor-options?editor=' . $editor));
    }

    public function index(): string
    {
        $active = Cfg::normalizeEditor((string) $this->getSetting('post_editor', 'toast_ui'));
        $tab = Cfg::normalizeEditor((string) ($_GET['editor'] ?? $active));
        return $this->view('@Editor/admin/index', [
            'pageTitle' => lang('admin.editor.title'),
            'adminPath' => env('ADMIN_PATH', 'admin'),
            'editors' => Cfg::EDITORS,
            'active' => $active,
            'tab' => $tab,
            'rows' => Cfg::rows($tab, $this->getSetting(Cfg::settingKey($tab), '')),
            'custom' => Cfg::CUSTOM,
            'csrf' => core_csrf_field('admin_editor'),
            'flashOk' => $this->app->session()->getFlashBag()->get('editor_ok')[0] ?? null,
        ]);
    }

    private function guard(): string
    {
        $editor = Cfg::normalizeEditor((string) ($_POST['editor'] ?? 'toast_ui'));
        if (!core_csrf_valid('admin_editor', (string) ($_POST['_token'] ?? ''))) {
            $this->back($editor);
        }
        return $editor;
    }

    public function activate(): void
    {
        $editor = $this->guard();
        $this->setSetting('post_editor', $editor, 'topic_post');
        $this->app->session()->getFlashBag()->add('editor_ok', lang('admin.common.saved'));
        $this->back($editor);
    }

    public function save(): void
    {
        $editor = $this->guard();
        $order = is_array($_POST['order'] ?? null) ? $_POST['order'] : [];
        $on = is_array($_POST['on'] ?? null) ? $_POST['on'] : [];
        $ids = [];
        foreach ($order as $i => $id) {
            // sep satırları "sepN" anahtarıyla gelir; açık/kapalı yalnızca gerçek düğmeler için
            if ($id === 'sep' || isset($on[$i])) {
                $ids[] = (string) $id;
            }
        }
        $this->setSetting(Cfg::settingKey($editor), json_encode(Cfg::clean($editor, $ids)), 'editor');
        $this->app->session()->getFlashBag()->add('editor_ok', lang('admin.common.saved'));
        $this->back($editor);
    }

    public function reset(): void
    {
        $editor = $this->guard();
        $this->setSetting(Cfg::settingKey($editor), '', 'editor');
        $this->app->session()->getFlashBag()->add('editor_ok', lang('admin.editor.reset_done'));
        $this->back($editor);
    }
}
