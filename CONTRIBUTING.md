# Katkı / Contributing

Her değişiklik bir issue ve ona bağlı bir pull request ile yürür. *Every change goes through an issue and a pull request that closes it.*

1. Issue açın (hata ya da özellik). *Open an issue.*
2. `main`'den dal açın: `fix/...`, `feat/...`, `docs/...`.
3. Değişikliği test edin:
   - `php -d extension=pdo_sqlite tools/regression-selftest.php`
   - `php tools/twig-lint.php`
4. Pull request açıklamasına `Closes #N` yazın.

Veritabanı değişikliği her zaman **yeni ve tekrar çalıştırılabilir** bir migrasyon dosyasıdır (`App/Database/migrations/`); mevcut dosyalar değiştirilmez.

Temalar [MegaforBB/themes](https://github.com/MegaforBB/themes), eklentiler [MegaforBB/plugins](https://github.com/MegaforBB/plugins) deposundadır.
