<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\AdminOptions;

/**
 * Admin: Seçenekler hub'ı (XenForo "Options" benzeri). Yalnız yönlendirme/listeleme yapar;
 * ayarlar mevcut form sayfalarında kaydedilir (bkz. App\Config\AdminOptions).
 */
class AdminOptionsController extends AdminController
{
    /** GET /options — 13 grup kartı. */
    public function index(): string
    {
        $adminPath = env('ADMIN_PATH', 'admin');
        $cards = [];
        foreach (AdminOptions::groups() as $id => $g) {
            $tabs = [];
            foreach ($g['tabs'] as $tab) {
                $tabs[] = ['label' => lang($tab['label_key']), 'url' => core_url($adminPath . $tab['path'])];
            }
            $cards[] = [
                'id' => $id,
                'icon' => $g['icon'],
                'label' => lang($g['label_key']),
                'desc' => lang($g['desc_key']),
                'count' => AdminOptions::countForGroup($id),
                'url' => core_url($adminPath . '/options/' . $id),
                'tabs' => count($tabs) > 1 ? $tabs : [],
                'hay' => mb_strtolower(lang($g['label_key']) . ' ' . lang($g['desc_key']) . ' ' . implode(' ', array_column($tabs, 'label'))),
            ];
        }

        return $this->view('options/hub', [
            'pageTitle' => lang('admin.opt.hub.title'),
            'cards' => $cards,
        ]);
    }

    /** GET /options/{group} — grubun ilk sekmesine 302 (sekme çubuğunu o sayfanın kabuğu gösterir). */
    public function group(string $group = ''): void
    {
        $adminPath = env('ADMIN_PATH', 'admin');
        $g = AdminOptions::groups()[strtolower(trim($group))] ?? null;
        $target = $g !== null ? $g['tabs'][0]['path'] : '/options';
        $this->redirect(core_url($adminPath . $target));
    }
}
