<?php

declare(strict_types=1);

namespace App\Services\Moderation;

use App\Models\User;
use App\Models\UserBan;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Ban için TEK yazma noktası. users.is_banned türetilmiş bayraktır (giriş kontrolü AuthService); yalnız burada yazılır.
 * Admin panelindeki eski "is_banned" tik kutusu satırsız (legacy) ban üretir; refresh() ona asla dokunmaz.
 */
final class BanService
{
    /** @throws \DomainException 'already_banned' */
    public static function ban(User $target, User $actor, string $reason, ?string $publicReason, ?\DateTimeInterface $expires): UserBan
    {
        if (self::active((int) $target->id) !== null) {
            throw new \DomainException('already_banned');
        }
        $ban = DB::connection()->transaction(function () use ($target, $actor, $reason, $publicReason, $expires) {
            $ban = UserBan::create([
                'user_id' => (int) $target->id,
                'banned_by' => (int) $actor->id,
                'reason' => mb_substr(trim(strip_tags($reason)), 0, 500),
                'public_reason' => $publicReason !== null && trim($publicReason) !== '' ? mb_substr(trim(strip_tags($publicReason)), 0, 255) : null,
                'expires_at' => $expires?->format('Y-m-d H:i:s'),
            ]);
            DB::table('users')->where('id', $target->id)->update(['is_banned' => 1]);
            ModLogService::record($actor, 'ban_issue', 'user', (int) $target->id, null, null, (int) $target->id, $reason, [
                'ban_id' => (int) $ban->id, 'expires_at' => $expires?->format('Y-m-d H:i:s'),
            ]);
            return $ban;
        });
        $target->is_banned = true;
        try {
            \App\Services\WebhookService::notifyUserBanned([(int) $target->id], (string) $actor->username);
        } catch (\Throwable $e) {
        }
        return $ban;
    }

    /** $expires: null = kalıcı. Gerekçe alanları güncellenir. */
    public static function update(UserBan $ban, User $actor, string $reason, ?string $publicReason, ?\DateTimeInterface $expires): void
    {
        DB::connection()->transaction(function () use ($ban, $actor, $reason, $publicReason, $expires) {
            $old = ['expires_at' => $ban->expires_at?->format('Y-m-d H:i:s'), 'reason' => $ban->reason];
            $ban->update([
                'reason' => mb_substr(trim(strip_tags($reason)), 0, 500),
                'public_reason' => $publicReason !== null && trim($publicReason) !== '' ? mb_substr(trim(strip_tags($publicReason)), 0, 255) : null,
                'expires_at' => $expires?->format('Y-m-d H:i:s'),
            ]);
            ModLogService::record($actor, 'ban_edit', 'user', (int) $ban->user_id, null, null, (int) $ban->user_id, $reason, [
                'ban_id' => (int) $ban->id, 'old' => $old, 'expires_at' => $expires?->format('Y-m-d H:i:s'),
            ]);
        });
    }

    public static function lift(UserBan $ban, User $actor, ?string $reason = null): void
    {
        DB::connection()->transaction(function () use ($ban, $actor, $reason) {
            $ban->update(['lifted_at' => date('Y-m-d H:i:s'), 'lifted_by' => (int) $actor->id]);
            // Başka etkin ban kalmadıysa bayrağı düşür.
            if (!UserBan::active()->where('user_id', $ban->user_id)->exists()) {
                DB::table('users')->where('id', $ban->user_id)->update(['is_banned' => 0]);
            }
            ModLogService::record($actor, 'ban_lift', 'user', (int) $ban->user_id, null, null, (int) $ban->user_id, $reason, ['ban_id' => (int) $ban->id]);
        });
    }

    public static function active(int $userId): ?UserBan
    {
        return UserBan::active()->where('user_id', $userId)->orderByDesc('id')->first();
    }

    /**
     * Giriş/oturum anında çağrılır. Süresi dolmuş (kaldırılmamış) ban satırı varsa ve etkin ban yoksa yasağı otomatik kaldırır.
     * @return bool kullanıcı hâlâ yasaklı mı
     */
    public static function refresh(User $user): bool
    {
        if (!$user->is_banned) {
            return false;
        }
        $uid = (int) $user->id;
        $now = date('Y-m-d H:i:s');
        $expired = UserBan::query()->where('user_id', $uid)->whereNull('lifted_at')->whereNotNull('expires_at')->where('expires_at', '<=', $now);
        if (!$expired->exists() || UserBan::active()->where('user_id', $uid)->exists()) {
            return true; // legacy bayrak (satırsız) veya etkin ban sürüyor
        }
        DB::connection()->transaction(function () use ($uid, $now) {
            UserBan::query()->where('user_id', $uid)->whereNull('lifted_at')->whereNotNull('expires_at')->where('expires_at', '<=', $now)
                ->update(['lifted_at' => DB::raw('expires_at')]);
            DB::table('users')->where('id', $uid)->update(['is_banned' => 0]);
            ModLogService::record(null, 'ban_expire', 'user', $uid, null, null, $uid);
        });
        $user->is_banned = false;
        return false;
    }

    /** Cron kancası: süresi dolan tüm banları kaldır. @return int kaldırılan kullanıcı sayısı */
    public static function expireDue(): int
    {
        $n = 0;
        $ids = UserBan::query()->whereNull('lifted_at')->whereNotNull('expires_at')->where('expires_at', '<=', date('Y-m-d H:i:s'))
            ->distinct()->pluck('user_id');
        foreach (User::query()->whereIn('id', $ids)->where('is_banned', 1)->get() as $u) {
            if (!self::refresh($u)) {
                $n++;
            }
        }
        return $n;
    }
}
