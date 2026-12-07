<?php

declare(strict_types=1);

namespace Modules\Editor\Services;

/**
 * Editör seçenekleri: hangi düğme hangi editörde, hangi sırada. Tek kaynak (XenForo "BB code buttons" benzeri).
 * Saklama: settings 'editor_toolbar_<editor>' = JSON sıralı id listesi ('sep' = ayırıcı). Boş/bozuksa varsayılan.
 * Düğme kimlikleri editörden bağımsızdır; her editör adaptörü (main.js = Toast UI, editor-adapters.js = Jodit/Summernote) kendi karşılığına eşler.
 */
final class EditorConfigService
{
    public const EDITORS = ['toast_ui', 'jodit', 'summernote'];

    /** id => desteklenen editörler. 'custom' olanlar MegaforBB'ye özel (üç editörde de aynı davranır). */
    public const FEATURES = [
        'undo' => ['jodit', 'summernote'], 'redo' => ['jodit', 'summernote'],
        'heading' => self::EDITORS, 'format' => ['toast_ui'],
        'bold' => self::EDITORS, 'italic' => self::EDITORS, 'underline' => ['jodit', 'summernote'], 'strike' => self::EDITORS,
        'color' => self::EDITORS, 'align' => self::EDITORS,
        'ul' => self::EDITORS, 'ol' => self::EDITORS, 'task' => ['toast_ui'], 'indent' => self::EDITORS, 'outdent' => self::EDITORS,
        'quote' => self::EDITORS, 'code' => self::EDITORS, 'codeblock' => self::EDITORS, 'hr' => self::EDITORS,
        'table' => self::EDITORS, 'link' => self::EDITORS, 'image' => self::EDITORS,
        'media' => self::EDITORS, 'smileys' => self::EDITORS, 'spoiler' => self::EDITORS, 'secret' => self::EDITORS,
        'removeformat' => ['jodit', 'summernote'], 'source' => ['jodit', 'summernote'], 'fullscreen' => ['jodit', 'summernote'],
    ];

    /** MegaforBB'ye özel düğmeler (arayüzde rozetle gösterilir). */
    public const CUSTOM = ['media', 'smileys', 'spoiler', 'secret'];

    private const DEFAULTS = [
        'toast_ui' => ['heading', 'bold', 'italic', 'format', 'strike', 'sep', 'hr', 'quote', 'sep', 'ul', 'ol', 'task', 'indent', 'outdent', 'sep', 'table', 'image', 'link', 'media', 'sep', 'code', 'codeblock', 'sep', 'color', 'align', 'smileys', 'secret', 'spoiler'],
        'jodit' => ['undo', 'redo', 'sep', 'heading', 'bold', 'italic', 'underline', 'strike', 'sep', 'color', 'align', 'sep', 'ul', 'ol', 'indent', 'outdent', 'sep', 'quote', 'hr', 'table', 'link', 'image', 'media', 'sep', 'code', 'codeblock', 'sep', 'smileys', 'secret', 'spoiler', 'sep', 'removeformat', 'source', 'fullscreen'],
        'summernote' => ['undo', 'redo', 'sep', 'heading', 'bold', 'italic', 'underline', 'strike', 'sep', 'color', 'align', 'sep', 'ul', 'ol', 'indent', 'outdent', 'sep', 'quote', 'hr', 'table', 'link', 'image', 'media', 'sep', 'code', 'codeblock', 'sep', 'smileys', 'secret', 'spoiler', 'sep', 'removeformat', 'source', 'fullscreen'],
    ];

    public static function normalizeEditor(string $e): string
    {
        return in_array($e, self::EDITORS, true) ? $e : 'toast_ui';
    }

    public static function defaults(string $editor): array
    {
        return self::DEFAULTS[self::normalizeEditor($editor)];
    }

    /** Listeyi editöre göre doğrula: bilinmeyen/desteklenmeyen id atılır, tekrarlar atılır (sep hariç), ardışık/uç sep temizlenir. */
    public static function clean(string $editor, array $ids): array
    {
        $editor = self::normalizeEditor($editor);
        $out = [];
        $seen = [];
        foreach ($ids as $id) {
            $id = (string) $id;
            if ($id === 'sep') {
                if ($out !== [] && end($out) !== 'sep') {
                    $out[] = 'sep';
                }
                continue;
            }
            if (isset(self::FEATURES[$id]) && in_array($editor, self::FEATURES[$id], true) && !isset($seen[$id])) {
                $out[] = $id;
                $seen[$id] = true;
            }
        }
        while ($out !== [] && end($out) === 'sep') {
            array_pop($out);
        }
        return $out;
    }

    /** Kayıtlı (yoksa varsayılan) sıralı liste. $raw = settings'ten gelen JSON metni. */
    public static function toolbar(string $editor, ?string $raw): array
    {
        $list = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        $list = is_array($list) ? self::clean($editor, $list) : [];
        return $list !== [] ? $list : self::defaults($editor);
    }

    public static function settingKey(string $editor): string
    {
        return 'editor_toolbar_' . self::normalizeEditor($editor);
    }

    /** Yönetim ekranı: etkin olanlar kayıtlı sırada, ardından kapalı olan desteklenen düğmeler. @return list<array{id:string,on:bool}> */
    public static function rows(string $editor, ?string $raw): array
    {
        $editor = self::normalizeEditor($editor);
        $active = self::toolbar($editor, $raw);
        $rows = array_map(static fn (string $id) => ['id' => $id, 'on' => true], $active);
        foreach (self::FEATURES as $id => $eds) {
            if (in_array($editor, $eds, true) && !in_array($id, $active, true)) {
                $rows[] = ['id' => $id, 'on' => false];
            }
        }
        return $rows;
    }
}
