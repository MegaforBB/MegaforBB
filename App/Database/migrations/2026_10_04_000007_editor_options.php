<?php

declare(strict_types=1);

/** TinyMCE/CKEditor kaldırıldı (Jodit/Summernote eklendi): bu editörleri seçmiş sitelerde etkin editör Toast UI'a döner. Idempotent. */
return [
    'up' => function (\PDO $pdo) {
        $pdo->exec("UPDATE settings SET `value` = 'toast_ui' WHERE `key` = 'post_editor' AND `value` IN ('tinymce', 'ckeditor')");
    },
    'down' => function (\PDO $pdo) {
        // Veri düzeltmesi; geri alınmaz.
    },
];
