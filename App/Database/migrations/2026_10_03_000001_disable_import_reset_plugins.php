<?php

declare(strict_types=1);

/**
 * Veri aktarımı ve Sistem sıfırlama artık eklenti (Inc/Plugin/Import, Inc/Plugin/Reset).
 * Tek seferlik/tehlikeli araçlar olduğu için varsayılan KAPALI gelir; Yönetim → Araçlar → Eklentiler'den etkinleştirilir.
 * Tekrar çalıştırılabilir: zaten listede olanı yeniden eklemez.
 */
return [
    'up' => function () {
        $raw = (string) \App\Models\Setting::getValue('disabled_plugins', '');
        $list = $raw !== '' && is_array(json_decode($raw, true)) ? json_decode($raw, true) : [];
        foreach (['Import', 'Reset'] as $p) {
            if (!in_array($p, $list, true)) {
                $list[] = $p;
            }
        }
        \App\Models\Setting::setValue('disabled_plugins', json_encode(array_values($list), JSON_UNESCAPED_UNICODE), 'forum');
    },
];
