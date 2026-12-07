<?php

declare(strict_types=1);

/**
 * Vitrin izinleri. permission_definitions.default_value tüm roller için varsayılandır; staff rollerine moderate/bypass verilir.
 * Tekrar çalıştırılabilir: INSERT IGNORE (yöneticinin elle değiştirdiği değer ezilmez).
 */
return [
    'up' => function (\PDO $pdo) {
        $g = 'Vitrin';
        // key => [açıklama, varsayılan(1=herkes), staff_seed]
        $defs = [
            'showcase.view'            => ['Vitrini görüntüleyebilir.', 1, 1],
            'showcase.submit'          => ['Vitrine kaynak (çekirdek/tema/eklenti) gönderebilir.', 1, 1],
            'showcase.sell'            => ['Ücretli kaynak yayınlayabilir.', 0, 1],
            'showcase.download'        => ['Kaynak indirebilir (indirme şartını sağlarsa).', 1, 1],
            'showcase.download_bypass' => ['İndirme şartlarını (tepki/yorum/satın alma) atlayabilir.', 0, 1],
            'showcase.review'          => ['Yorum, puan ve tepki verebilir.', 1, 1],
            'showcase.moderate'        => ['Onay kuyruğu, ret, gizleme ve rapor yönetimi.', 0, 1],
            'showcase.manage'          => ['Vitrin ayarları, kategoriler ve iade işlemleri.', 0, 1],
        ];
        $ins = $pdo->prepare('INSERT IGNORE INTO permission_definitions (`key`, `group`, description, default_value) VALUES (?, ?, ?, ?)');
        foreach ($defs as $key => $d) {
            $ins->execute([$key, $g, $d[0], $d[1]]);
        }
        $ids = [];
        foreach ($pdo->query('SELECT id, `key` FROM permission_definitions', \PDO::FETCH_ASSOC) as $r) {
            $ids[$r['key']] = (int) $r['id'];
        }
        $seed = $pdo->prepare('INSERT IGNORE INTO group_permissions (role_id, permission_id, value) VALUES (?, ?, 1)');
        foreach ($pdo->query('SELECT id FROM roles WHERE is_staff = 1')->fetchAll(\PDO::FETCH_COLUMN) as $roleId) {
            foreach ($defs as $key => $d) {
                if (isset($ids[$key]) && $d[2] === 1) {
                    $seed->execute([(int) $roleId, $ids[$key]]);
                }
            }
        }
    },
    'down' => function (\PDO $pdo) {
        $pdo->exec("DELETE FROM permission_definitions WHERE `key` LIKE 'showcase.%'");
    },
];
