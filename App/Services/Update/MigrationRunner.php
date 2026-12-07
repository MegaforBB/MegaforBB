<?php

declare(strict_types=1);

namespace App\Services\Update;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Bekleyen veritabanı migrasyonlarını çalıştırır (Forecor/bin/migrate.php ile aynı kurallar: App/Database/migrations/*.php,
 * her dosya ['up' => callable|sql] döner, `migrations` tablosuna işlenir). Hata fırlatırsa çağıran geri alır.
 */
final class MigrationRunner
{
    public static function dir(): string
    {
        return UpdateService::root() . '/App/Database/migrations';
    }

    /** @return list<string> henüz çalışmamış migrasyon adları */
    public static function pending(): array
    {
        $ran = [];
        try {
            $ran = DB::table('migrations')->pluck('migration')->all();
        } catch (\Throwable) {
            // tablo henüz yok: hepsi bekliyor
        }
        $names = array_map(static fn ($f) => basename($f, '.php'), glob(self::dir() . '/*.php') ?: []);
        sort($names);

        return array_values(array_diff($names, $ran));
    }

    /** @return string kısa çıktı özeti */
    public static function run(): string
    {
        $pdo = DB::connection()->getPdo();
        DB::statement('CREATE TABLE IF NOT EXISTS migrations (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, migration VARCHAR(255) NOT NULL, batch INT UNSIGNED NOT NULL DEFAULT 1,
            ran_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_migration (migration)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $pending = self::pending();
        if ($pending === []) {
            return 'Bekleyen migrasyon yok.';
        }
        $batch = (int) DB::table('migrations')->max('batch') + 1;
        $skipped = 0;
        foreach ($pending as $name) {
            $m = (static fn (string $f) => require $f)(self::dir() . '/' . $name . '.php');
            $up = is_array($m) ? ($m['up'] ?? null) : null;
            if (empty($up)) { // up() tanımsız/nesne biçimli dosya: çalıştırılamaz; "bekliyor" kalmasın diye işlenir (CLI migrate.php da atlar)
                DB::table('migrations')->insert(['migration' => $name, 'batch' => $batch, 'ran_at' => date('Y-m-d H:i:s')]);
                continue;
            }
            try {
                if (is_callable($up)) {
                    $up($pdo);
                } else {
                    foreach (array_filter(array_map('trim', explode(';', (string) $up))) as $stmt) {
                        $pdo->exec($stmt);
                    }
                }
            } catch (\PDOException $e) {
                // Yapı zaten var (ör. megaforbb.sql ile kurulmuş, `migrations` kaydı eksik veritabanı): bu migrasyon uygulanmış sayılır.
                // 1050 tablo, 1060 sütun, 1061 indeks, 1062 tekrar eden kayıt, 1091 silinecek yok, 1826 kısıt zaten var.
                if (!in_array((int) ($e->errorInfo[1] ?? 0), [1050, 1060, 1061, 1062, 1091, 1826], true)) {
                    throw $e;
                }
                $skipped++;
            }
            DB::table('migrations')->insert(['migration' => $name, 'batch' => $batch, 'ran_at' => date('Y-m-d H:i:s')]);
        }

        return count($pending) . ' migrasyon uygulandı' . ($skipped > 0 ? " ({$skipped} tanesi zaten var olan yapı olduğu için atlandı)" : '') . '.';
    }
}
