<?php

declare(strict_types=1);

/**
 * 000001 seed'i bazı kurulumlarda is_staff rollerine (Moderatör) uygulanmamıştı: mod.access_cp yok → Mod CP görünmüyor.
 * Eksik satırları ekler (INSERT IGNORE). Eski kurulumdan kalan açık 0 satırı yalnız mod.delete_post / mod.delete_thread için 1'e
 * çevrilir (eski kod bu işlemleri is_staff ile açıyordu; 0 değeri sistem seed'inden kalmaydı, yönetici tercihi değil).
 * Tekrar çalıştırılabilir. Yönetici (role_id=1) zaten tüm izinlere sahiptir; admin.access_panel buraya dahil DEĞİLDİR.
 */
return [
    'up' => function (\PDO $pdo) {
        $keys = [
            'mod.access_cp', 'mod.view_deleted', 'mod.view_moderated', 'mod.approve_thread', 'mod.approve_post',
            'mod.edit_post', 'mod.edit_thread', 'mod.edit_bypass_timeout', 'mod.delete_post', 'mod.undelete_post',
            'mod.delete_thread', 'mod.undelete_thread', 'mod.lock_thread', 'mod.reply_locked', 'mod.stick_thread',
            'mod.move_thread', 'mod.merge_thread', 'mod.merge_post', 'mod.hide_thread', 'mod.manage_thread_meta',
            'mod.manage_attachments', 'mod.convert_thread', 'mod.view_edit_history', 'mod.view_reports',
            'mod.handle_reports', 'mod.approve_user', 'mod.view_ip',
        ];
        $ids = [];
        foreach ($pdo->query('SELECT id, `key` FROM permission_definitions', \PDO::FETCH_ASSOC) as $r) {
            $ids[$r['key']] = (int) $r['id'];
        }
        $roles = $pdo->query('SELECT id FROM roles WHERE is_staff = 1 AND id <> 1')->fetchAll(\PDO::FETCH_COLUMN);
        $seed = $pdo->prepare('INSERT IGNORE INTO group_permissions (role_id, permission_id, value) VALUES (?, ?, 1)');
        $fix = $pdo->prepare('UPDATE group_permissions SET value = 1 WHERE role_id = ? AND permission_id = ? AND value = 0');
        foreach ($roles as $roleId) {
            foreach ($keys as $key) {
                if (!isset($ids[$key])) {
                    continue;
                }
                $seed->execute([(int) $roleId, $ids[$key]]);
                if ($key === 'mod.delete_post' || $key === 'mod.delete_thread') {
                    $fix->execute([(int) $roleId, $ids[$key]]);
                }
            }
        }
    },
    'down' => function (\PDO $pdo) {
        // Veri onarımı; geri alınmaz.
    },
];
