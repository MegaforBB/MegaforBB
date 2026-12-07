<?php

declare(strict_types=1);

/**
 * Vitrin: MegaforBB ile birlikte eklenen eklenti ve temaların hepsi aynı günü gösteriyordu. Yayın tarihlerini
 * en yeniden en eskiye, aralarında 3-4 gün olacak biçimde geriye dağıtır (öğe, sürümü ve güncelleme tarihi birlikte).
 * Yalnız burada adı geçen, var olan kayıtlara dokunur. Bir kez çalışır; ASLA exception fırlatmaz.
 */
return [
    'up' => function (\PDO $pdo) {
        try {
            if ($pdo->query("SHOW TABLES LIKE 'showcase_items'")->fetchColumn() === false) {
                return;
            }
            // en yeni → en eski
            $order = [
                'blog-eklentisi', 'seo-pro', 'vitrin-eklentisi', 'forum-2014-tema', 'megaforbb-default-tema', 'idea-panosu',
                'ai-otomatik-yanit', 'veri-aktarimi', 'sistem-sifirlama', 'retrodsg-tema', 'humanizer-tema', 'admin-default-tema',
            ];
            $days = 0;
            $upItem = $pdo->prepare('UPDATE showcase_items SET published_at = DATE_SUB(NOW(), INTERVAL ? DAY), created_at = DATE_SUB(NOW(), INTERVAL ? DAY), updated_at = DATE_SUB(NOW(), INTERVAL ? DAY) WHERE slug = ?');
            $upVer = $pdo->prepare('UPDATE showcase_versions SET created_at = DATE_SUB(NOW(), INTERVAL ? DAY), updated_at = DATE_SUB(NOW(), INTERVAL ? DAY) WHERE item_id = (SELECT id FROM showcase_items WHERE slug = ?)');
            foreach ($order as $i => $slug) {
                if ($i > 0) {
                    $days += $i % 2 === 1 ? 3 : 4; // 3, 4, 3, 4 …
                }
                $upItem->execute([$days, $days, $days, $slug]);
                $upVer->execute([$days, $days, $slug]);
            }
        } catch (\Throwable $e) {
            error_log('[showcase dates] ' . $e->getMessage());
        }
    },
    'down' => function (\PDO $pdo) {
        // Geri alınamaz; kasıtlı olarak boş.
    },
];
