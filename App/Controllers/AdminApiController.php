<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AdminSearchIndex;

/**
 * Admin panel AJAX API: arama vb. (sadece staff).
 * Header araması admin panel menü öğelerinde (sayfa linkleri) arama yapar.
 */
class AdminApiController extends AdminController
{
    /**
     * AJAX: GET q= -> {menu:[{title,url,group}], options:[{key,title,desc,group,url,also}]};
     * ?index=1 ekler: index = tüm seçenek + sayfa girdileri (istemci tarafı anlık filtre için, katlanmış alanlarla).
     */
    public function search(): string
    {
        $adminPath = (string) env('ADMIN_PATH', 'admin');
        $tabs = $this->getAdminNavData()['adminNavGroups'] ?? [];
        $locale = $this->locale();
        $opts = AdminSearchIndex::options($locale, static fn (string $k): string => lang($k));
        $pages = AdminSearchIndex::pages($tabs);
        $url = static fn (string $path): string => core_url($adminPath . $path);

        $hits = AdminSearchIndex::search($opts, $pages, (string) ($_GET['q'] ?? ''));
        $out = [
            'menu' => array_map(static fn ($p) => ['title' => $p['title'], 'url' => $p['url'], 'group' => $p['group']], $hits['menu']),
            'options' => array_map(static fn ($o) => [
                'key' => $o['key'], 'title' => $o['title'], 'desc' => $o['desc'], 'group' => $o['group'], 'also' => $o['also'],
                'url' => $url($o['path'] . (str_contains($o['path'], '?') ? '&' : '?') . 'hl=' . rawurlencode($o['key'])),
            ], $hits['options']),
        ];
        if (!empty($_GET['index'])) {
            $out['index'] = array_merge(
                array_map(static fn ($o) => [
                    'kind' => 'option', 'key' => $o['key'], 'title' => $o['title'], 'desc' => $o['desc'], 'group' => $o['group'], 'also' => $o['also'],
                    'url' => $url($o['path'] . (str_contains($o['path'], '?') ? '&' : '?') . 'hl=' . rawurlencode($o['key'])),
                    't' => $o['t'], 'k' => $o['k'], 'd' => $o['d'],
                ], $opts),
                array_map(static fn ($p) => ['kind' => 'page', 'title' => $p['title'], 'url' => $p['url'], 'group' => $p['group'], 't' => $p['t']], $pages)
            );
        }
        $this->json($out);
        return '';
    }

    protected function json(array $data, int $statusCode = 200): void
    {
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    }
}
