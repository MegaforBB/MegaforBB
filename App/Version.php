<?php

declare(strict_types=1);

namespace App;

/**
 * Uygulama sürümü — tek kaynak (admin panelden değiştirilmez).
 * Sürüm yalnızca `tools/release.php publish` ile değişir (GUNCELLEME.md); elle düzenlemeyin.
 * Dosya doğrulama (file verification) bu sürüme göre manifest üretir.
 *
 * @version 1.12.16
 */
final class Version
{
    public const VERSION = '1.12.16';
}
