<?php

declare(strict_types=1);

/**
 * Ön yüz moderasyonu: izin tanımları (mod.* / admin.access_panel) + geriye uyumluluk seed'i.
 * Tekrar çalıştırılabilir: tanımlar INSERT IGNORE (key UNIQUE), rol izinleri INSERT IGNORE (role_id+permission_id UNIQUE);
 * yöneticinin elle değiştirdiği değerlerin üzerine yazılmaz.
 */
return [
    'up' => function (\PDO $pdo) {
        $mod = 'Forum Moderasyon';
        $usr = 'Kullanıcı Moderasyonu';
        $adm = 'Yönetim (Admin)';
        // key => [group, description, staff_seed]. staff_seed=1: is_staff olan (Yönetici dışı) rollere bugünkü yetkileriyle uyumlu olarak verilir.
        $defs = [
            'mod.access_cp'          => [$mod, 'Moderatör kontrol paneline girebilir.', 1],
            'mod.view_deleted'       => [$mod, 'Silinmiş konu/mesajları görebilir.', 1],
            'mod.view_moderated'     => [$mod, 'Onay bekleyen içerikleri görebilir.', 1],
            'mod.approve_thread'     => [$mod, 'Konuları onaylayabilir / onayı kaldırabilir.', 1],
            'mod.approve_post'       => [$mod, 'Mesajları onaylayabilir / onayı kaldırabilir.', 1],
            'mod.edit_post'          => [$mod, 'Başkalarının mesajlarını düzenleyebilir.', 1],
            'mod.edit_thread'        => [$mod, 'Başkalarının konu başlığı/ön ek/etiketlerini düzenleyebilir.', 1],
            'mod.edit_bypass_timeout' => [$mod, 'Mesaj düzenleme süre sınırını aşabilir.', 1],
            'mod.delete_post'        => [$mod, 'Başkalarının mesajlarını silebilir.', 1],
            'mod.hard_delete_post'   => [$mod, 'Mesajları kalıcı olarak silebilir.', 0],
            'mod.undelete_post'      => [$mod, 'Silinmiş mesajları geri alabilir.', 1],
            'mod.delete_thread'      => [$mod, 'Konuları silebilir.', 1],
            'mod.hard_delete_thread' => [$mod, 'Konuları kalıcı olarak silebilir.', 0],
            'mod.undelete_thread'    => [$mod, 'Silinmiş konuları geri alabilir.', 1],
            'mod.lock_thread'        => [$mod, 'Konuları kilitleyebilir / açabilir.', 1],
            'mod.reply_locked'       => [$mod, 'Kilitli konulara yanıt yazabilir.', 1],
            'mod.stick_thread'       => [$mod, 'Konuları sabitleyebilir.', 1],
            'mod.move_thread'        => [$mod, 'Konuları başka foruma taşıyabilir.', 1],
            'mod.merge_thread'       => [$mod, 'Konuları birleştirebilir.', 1],
            'mod.merge_post'         => [$mod, 'Mesajları birleştirebilir.', 1],
            'mod.split_thread'       => [$mod, 'Konuyu bölebilir / mesajları yeni konuya taşıyabilir.', 0],
            'mod.change_author'      => [$mod, 'Konu/mesaj yazarını değiştirebilir.', 0],
            'mod.hide_thread'        => [$mod, 'Konuları gizleyebilir / gösterebilir.', 1],
            'mod.manage_thread_meta' => [$mod, 'Başkalarının konularında anket/etiket/ön ek yönetebilir.', 1],
            'mod.manage_attachments' => [$mod, 'Başkalarının eklerini yönetebilir.', 1],
            'mod.convert_thread'     => [$mod, 'Konuyu makaleye dönüştürebilir / yukarı çıkarabilir.', 1],
            'mod.view_edit_history'  => [$mod, 'Mesaj düzenleme geçmişini görebilir.', 1],
            'mod.bypass_flood'       => [$mod, 'Flood sınırlarını aşabilir.', 0],
            'mod.view_reports'       => [$usr, 'Şikayetleri görebilir.', 1],
            'mod.handle_reports'     => [$usr, 'Şikayetleri atayabilir ve çözebilir.', 1],
            'mod.warn'               => [$usr, 'Kullanıcılara uyarı verebilir.', 0],
            'mod.manage_warnings'    => [$usr, 'Uyarıları düzenleyebilir / iptal edebilir.', 0],
            'mod.ban_user'           => [$usr, 'Kullanıcıları yasaklayabilir.', 0],
            'mod.edit_ban'           => [$usr, 'Yasakları düzenleyebilir / kaldırabilir.', 0],
            'mod.edit_user'          => [$usr, 'Kullanıcının imza/özel unvan/avatarını kısıtlı düzenleyebilir.', 0],
            'mod.approve_user'       => [$usr, 'Üye kayıtlarını onaylayabilir / reddedebilir.', 1],
            'mod.view_ip'            => [$usr, 'IP adreslerini görebilir.', 1],
            'mod.user_notes'         => [$usr, 'Kullanıcılara iç moderatör notu ekleyebilir.', 0],
            'mod.view_log'           => [$usr, 'Moderasyon günlüğünü (kendi eylemleri) görebilir.', 0],
            'mod.view_log_all'       => [$usr, 'Tüm moderatörlerin günlük kayıtlarını görebilir.', 0],
            'mod.spam_cleaner'       => [$usr, 'Spam temizleyiciyi kullanabilir.', 0],
            'mod.moderate_profile_posts' => [$usr, 'Profil yorumlarını modere edebilir.', 0],
            'admin.access_panel'     => [$adm, 'Yönetim paneline girebilir.', 0],
        ];

        $ins = $pdo->prepare('INSERT IGNORE INTO permission_definitions (`key`, `group`, description, default_value) VALUES (?, ?, ?, 0)');
        foreach ($defs as $key => $d) {
            $ins->execute([$key, $d[0], $d[1]]);
        }

        $ids = [];
        // FETCH_ASSOC zorunlu: bağlantının varsayılan fetch modu OBJ olabilir (stdClass dizi erişimi hata verir).
        foreach ($pdo->query('SELECT id, `key` FROM permission_definitions', \PDO::FETCH_ASSOC) as $r) {
            $ids[$r['key']] = (int) $r['id'];
        }
        $seed = $pdo->prepare('INSERT IGNORE INTO group_permissions (role_id, permission_id, value) VALUES (?, ?, 1)');
        $roles = $pdo->query('SELECT id FROM roles WHERE is_staff = 1')->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($roles as $roleId) {
            $roleId = (int) $roleId;
            foreach ($defs as $key => $d) {
                if (isset($ids[$key]) && ($roleId === 1 || $d[2] === 1)) {
                    $seed->execute([$roleId, $ids[$key]]);
                }
            }
        }
    },
    'down' => function (\PDO $pdo) {
        // group_permissions satırları FK ON DELETE CASCADE ile gider; ilk 6 mod.* anahtarına dokunulmaz.
        $pdo->exec("DELETE FROM permission_definitions WHERE `key` LIKE 'mod.%' AND `key` NOT IN ('mod.edit_post','mod.delete_post','mod.delete_thread','mod.lock_thread','mod.move_thread','mod.stick_thread')");
        $pdo->exec("DELETE FROM permission_definitions WHERE `key` = 'admin.access_panel'");
    },
];
