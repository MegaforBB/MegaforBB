<?php

declare(strict_types=1);

namespace App\Services\Moderation;

use App\Models\Post;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserWarning;
use App\Services\Alerts\UserAlertService;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Uyarı için TEK yazma noktası. users.warning_points = etkin (iptal edilmemiş, süresi dolmamış) uyarıların toplamı (türetilmiş).
 * Otomatik eylem (opsiyonel, varsayılan kapalı): ayar warning_auto_ban_points > 0 ve toplam >= eşik ise ban; warning_auto_ban_days (0 = kalıcı).
 */
final class WarningService
{
    public static function issue(User $target, User $actor, int $points, string $title, ?string $note, int $days, ?Post $post = null): UserWarning
    {
        $post?->loadMissing('topic');
        $title = mb_substr(trim(strip_tags($title)), 0, 160);
        $note = $note !== null && trim($note) !== '' ? mb_substr(trim(strip_tags($note)), 0, 2000) : null;
        $expires = $days > 0 ? new \DateTimeImmutable("+{$days} days") : null;

        $w = DB::connection()->transaction(function () use ($target, $actor, $points, $title, $note, $expires, $post) {
            $w = UserWarning::create([
                'user_id' => (int) $target->id,
                'issued_by' => (int) $actor->id,
                'post_id' => $post?->id,
                'topic_id' => $post ? (int) $post->topic_id : null,
                'forum_id' => $post && $post->topic ? (int) $post->topic->forum_id : null,
                'points' => $points,
                'title' => $title,
                'note' => $note,
                'expires_at' => $expires?->format('Y-m-d H:i:s'),
            ]);
            self::recalc((int) $target->id);
            ModLogService::record($actor, 'warn_issue', $post ? 'post' : 'user', $post ? (int) $post->id : (int) $target->id,
                $w->forum_id, $w->topic_id, (int) $target->id, $title, ['warning_id' => (int) $w->id, 'points' => $points, 'expires_at' => $expires?->format('Y-m-d H:i:s')]);
            return $w;
        });

        self::notify($target, $w, $expires);
        self::autoAction($target, $actor);
        return $w;
    }

    public static function revoke(UserWarning $w, User $actor, ?string $reason): void
    {
        DB::connection()->transaction(function () use ($w, $actor, $reason) {
            $w->update([
                'revoked_at' => date('Y-m-d H:i:s'),
                'revoked_by' => (int) $actor->id,
                'revoke_reason' => $reason !== null && trim($reason) !== '' ? mb_substr(trim(strip_tags($reason)), 0, 500) : null,
            ]);
            self::recalc((int) $w->user_id);
            ModLogService::record($actor, 'warn_revoke', 'user', (int) $w->user_id, $w->forum_id, $w->topic_id, (int) $w->user_id, $reason, ['warning_id' => (int) $w->id]);
        });
    }

    /** warning_points'i etkin uyarılardan yeniden hesapla (tek yazma yeri). */
    public static function recalc(int $userId): int
    {
        $sum = (int) UserWarning::active()->where('user_id', $userId)->sum('points');
        DB::table('users')->where('id', $userId)->update(['warning_points' => $sum]);
        return $sum;
    }

    private static function notify(User $target, UserWarning $w, ?\DateTimeInterface $expires): void
    {
        $loc = in_array((string) $target->locale, ['tr', 'en'], true) ? (string) $target->locale : null;
        try {
            (new UserAlertService())->insert((int) $target->id, 'mod_warning', [
                'message' => core__('mw.alert_warning', ['points' => $w->points, 'title' => $w->title], $loc),
                'warning_id' => (int) $w->id,
                'post_id' => $w->post_id,
                'topic_id' => $w->topic_id,
            ], true);
        } catch (\Throwable $e) {
        }
        try {
            $site = (string) core_config('app.name', 'MegaforBB');
            $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
            $html = '<p>' . $e(core__('mw.mail_warn_hello', ['user' => $target->username], $loc)) . '</p>'
                . '<p>' . $e(core__('mw.mail_warn_body', ['title' => $w->title, 'points' => $w->points], $loc)) . '</p>'
                . ($w->note ? '<p>' . nl2br($e($w->note)) . '</p>' : '')
                . '<p>' . $e($expires ? core__('mw.mail_warn_expires', ['date' => $expires->format('Y-m-d')], $loc) : core__('mw.mail_warn_permanent', [], $loc)) . '</p>';
            app()->mail()->send((string) $target->email, core__('mw.mail_warn_subject', ['site' => $site], $loc), $html);
        } catch (\Throwable $e) {
        }
    }

    private static function autoAction(User $target, User $actor): void
    {
        $limit = (int) Setting::getValue('warning_auto_ban_points', '0');
        if ($limit <= 0 || BanService::active((int) $target->id) !== null) {
            return;
        }
        $total = (int) UserWarning::active()->where('user_id', $target->id)->sum('points');
        if ($total < $limit) {
            return;
        }
        $days = (int) Setting::getValue('warning_auto_ban_days', '0');
        try {
            BanService::ban($target, $actor, core__('mw.auto_ban_reason', ['points' => $total]), null, $days > 0 ? new \DateTimeImmutable("+{$days} days") : null);
            ModLogService::record($actor, 'warn_auto_ban', 'user', (int) $target->id, null, null, (int) $target->id, null, ['points' => $total, 'limit' => $limit]);
        } catch (\Throwable $e) {
        }
    }
}
