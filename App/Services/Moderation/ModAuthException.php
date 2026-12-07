<?php

declare(strict_types=1);

namespace App\Services\Moderation;

/** ModPermissionService::assertCan reddi. getCode() = HTTP durumu (403 yetki yok, 404 hedef bulunamadı). */
class ModAuthException extends \RuntimeException
{
}
