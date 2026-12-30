<?php

declare(strict_types=1);

namespace App\Services\Update;

/**
 * Güncelleme anahtarları. PUBLIC_KEY: manifest imza doğrulama (gizli eşi yalnızca yayıncıda). PACKAGE_KEY: paket şifresi.
 * Bu değerler DEĞİŞTİRİLİRSE kurulu forumlar güncelleme alamaz (bkz. GUNCELLEME.md).
 */
final class UpdateKeys
{
    public const PUBLIC_KEY = '/IA+c/zzbjIxG6nL1I09rho2WZBptlW2cVNxVPFxLzk=';
    public const PACKAGE_KEY = 'Zaf7MAU6hUnGk6a/i3fNf3vNnGieN4ymUW/Mm05VVZQ=';
}
