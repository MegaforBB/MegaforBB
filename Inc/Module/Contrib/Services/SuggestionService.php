<?php

declare(strict_types=1);

namespace Modules\Contrib\Services;

use App\Models\Post;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Capsule\Manager as DB;
use Modules\Contrib\Models\Suggestion;
use Modules\Docs\Models\DocPage;

/**
 * Döküman sayfası (doc) ve makale (article) için düzenleme önerisi: yükle / gönder / uygula / diff.
 * Hedef her zaman sunucuda çözülür; istemciden yalnız (type, id) gelir.
 */
final class SuggestionService
{
    public const MAX_BYTES = 200000;
    public const MAX_PENDING_PER_USER = 5;
    public const MAX_PER_DAY = 20;

    /** @return array{title:string,body:string,url:string,label:string}|null  mevcut içerik; null = yok/erişilemez */
    public static function current(string $type, int $id, ?User $viewer): ?array
    {
        if ($type === 'doc') {
            if (DB::table('settings')->where('key', 'documentation_enabled')->value('value') !== '1') {
                return null;
            }
            $p = DocPage::with('section')->find($id);
            return $p ? ['title' => (string) $p->title, 'body' => (string) $p->content, 'url' => 'documentation/' . ($p->section?->slug ?? '') . '/' . $p->slug, 'label' => (string) $p->title] : null;
        }
        if ($type === 'article') {
            $isStaff = $viewer && $viewer->role && $viewer->role->is_staff;
            $t = Topic::visibleToUserWithPrivacy($viewer ? (int) $viewer->id : null, (bool) $isStaff)->where('type', 'article')->find($id);
            $post = $t ? Post::where('topic_id', $t->id)->where('is_first_post', 1)->first() : null;
            return $post ? ['title' => (string) $t->title, 'body' => (string) $post->body, 'url' => 'article/' . $t->id, 'label' => (string) $t->title] : null;
        }
        return null;
    }

    public static function hash(string $title, string $body): string
    {
        return sha1($title . "\0" . $body);
    }

    /** @return string|null hata anahtarı (null = başarılı) */
    public static function submit(User $u, string $type, int $id, string $title, string $body, string $note): ?string
    {
        $cur = self::current($type, $id, $u);
        if ($cur === null) {
            return 'contrib.err_not_found';
        }
        $title = trim(strip_tags($title));
        $body = str_replace("\r\n", "\n", $body);
        if ($title === '' || mb_strlen($title) > 255 || trim($body) === '' || strlen($body) > self::MAX_BYTES) {
            return 'contrib.err_invalid';
        }
        $body = core_sanitize_html($body); // editör HTML'i; her iki tür için kayıttan önce temizlenir
        if ($title === $cur['title'] && $body === str_replace("\r\n", "\n", $cur['body'])) {
            return 'contrib.err_no_change';
        }
        if (Suggestion::where('user_id', $u->id)->where('status', 'pending')->count() >= self::MAX_PENDING_PER_USER
            || Suggestion::where('user_id', $u->id)->where('created_at', '>=', date('Y-m-d H:i:s', time() - 86400))->count() >= self::MAX_PER_DAY) {
            return 'contrib.err_limit';
        }
        Suggestion::create([
            'target_type' => $type, 'target_id' => $id, 'user_id' => $u->id, 'title' => $title, 'body' => $body,
            'base_hash' => self::hash($cur['title'], $cur['body']), 'note' => mb_substr(trim(strip_tags($note)), 0, 500) ?: null,
            'status' => 'pending',
        ]);
        return null;
    }

    /** @return string|null hata anahtarı */
    public static function accept(Suggestion $s, User $by, bool $force): ?string
    {
        $cur = self::current($s->target_type, (int) $s->target_id, $by);
        if ($cur === null) {
            return 'contrib.err_not_found';
        }
        if (!$force && self::hash($cur['title'], $cur['body']) !== $s->base_hash) {
            return 'contrib.err_conflict';
        }
        DB::transaction(function () use ($s, $by) {
            if ($s->target_type === 'doc') {
                DocPage::whereKey($s->target_id)->update(['title' => $s->title, 'content' => $s->body]);
            } else {
                Topic::whereKey($s->target_id)->update(['title' => $s->title]);
                $html = core_body_to_html($s->body);
                Post::where('topic_id', $s->target_id)->where('is_first_post', 1)
                    ->update(['body' => $s->body, 'body_html' => $html, 'edited_at' => date('Y-m-d H:i:s')]);
            }
            $s->update(['status' => 'accepted', 'reviewed_by' => $by->id, 'reviewed_at' => date('Y-m-d H:i:s')]);
        });
        return null;
    }

    public static function reject(Suggestion $s, User $by, string $note): void
    {
        $s->update(['status' => 'rejected', 'reviewed_by' => $by->id, 'reviewed_at' => date('Y-m-d H:i:s'), 'review_note' => mb_substr(trim(strip_tags($note)), 0, 500) ?: null]);
    }

    /** Editör HTML'i tek satırlı gelir; fark okunabilsin diye blok etiketlerden sonra satır sonu ekle. */
    public static function pretty(string $html): string
    {
        $html = str_replace("
", "
", $html);
        return trim((string) preg_replace('#(</(?:p|div|li|h[1-6]|blockquote|pre|tr|table|ul|ol|details)>|<br\s*/?>)(?!
)#i', "$1
", $html));
    }

    /**
     * Satır bazlı diff (LCS). Dönüş: [['t'=>'=|+|-','l'=>satır], ...]. Çok büyük girdide (>1500 satır) basit karşılaştırma.
     * @return list<array{t:string,l:string}>
     */
    public static function diff(string $old, string $new): array
    {
        $a = explode("\n", str_replace("\r\n", "\n", $old));
        $b = explode("\n", str_replace("\r\n", "\n", $new));
        $n = count($a);
        $m = count($b);
        if ($n > 1500 || $m > 1500) {
            return array_merge(array_map(fn ($l) => ['t' => '-', 'l' => $l], $a), array_map(fn ($l) => ['t' => '+', 'l' => $l], $b));
        }
        $L = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $L[$i][$j] = $a[$i] === $b[$j] ? $L[$i + 1][$j + 1] + 1 : max($L[$i + 1][$j], $L[$i][$j + 1]);
            }
        }
        $out = [];
        $i = $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $out[] = ['t' => '=', 'l' => $a[$i]];
                $i++;
                $j++;
            } elseif ($L[$i + 1][$j] >= $L[$i][$j + 1]) {
                $out[] = ['t' => '-', 'l' => $a[$i++]];
            } else {
                $out[] = ['t' => '+', 'l' => $b[$j++]];
            }
        }
        for (; $i < $n; $i++) {
            $out[] = ['t' => '-', 'l' => $a[$i]];
        }
        for (; $j < $m; $j++) {
            $out[] = ['t' => '+', 'l' => $b[$j]];
        }
        return $out;
    }
}
