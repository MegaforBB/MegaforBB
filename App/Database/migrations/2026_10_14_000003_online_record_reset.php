<?php

declare(strict_types=1);

/**
 * Çevrimiçi "rekor" eskiden botları da sayıyordu (bot IP sıçramaları sahte rekor bırakıyordu). Artık yalnızca üye + ziyaretçi sayılır;
 * şişmiş eski rekor BİR KEZ sıfırlanır ve gerçek rakamlarla yeniden oluşur.
 * Tekrar çalıştırılabilir: işaret ayarı (settings) varsa rekor bir daha silinmez.
 */
return [
    'up' => function (\PDO $pdo) {
        $mark = $pdo->prepare("INSERT IGNORE INTO settings (`key`, `value`, `group`) VALUES ('online_record_reset_v2', '1', 'system')");
        $mark->execute();
        if ($mark->rowCount() !== 1) {
            return; // daha önce yapıldı
        }
        $has = $pdo->query("SHOW COLUMNS FROM forum_stats LIKE 'record_online_users'")->fetch();
        if ($has) {
            $pdo->exec('UPDATE forum_stats SET record_online_users = 0, record_online_date = NULL WHERE id = 1');
        }
    },
    'down' => function (\PDO $pdo) {
        // Sıfırlanan rekor geri getirilemez; geri alma işaret ayarına dokunmaz.
    },
];
