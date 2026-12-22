<?php

namespace App\Support;

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Str;

/**
 * Names shown in the UI.
 *
 *  - Platform name (HOTEL TANZANIA): the product, from APP_NAME.
 *  - Hotel name: the current organization, for documents and hotel pages.
 */
class Branding
{
    public static function platformName(): string
    {
        return (string) config('app.name', 'HOTEL TANZANIA');
    }

    /** wa.me link to platform support, or null when no number is set. */
    public static function supportWhatsappUrl(?string $message = null): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) config('saas.support_whatsapp'));

        return $digits === '' ? null : 'https://wa.me/'.$digits.($message ? '?text='.rawurlencode($message) : '');
    }

    /**
     * First word and the rest, for the two-line brand lockup.
     *
     * @return array{0: string, 1: string}
     */
    public static function lockup(?string $name = null): array
    {
        $words = preg_split('/\s+/', trim($name ?? self::platformName())) ?: [];

        return [Str::upper($words[0] ?? ''), Str::upper(implode(' ', array_slice($words, 1)))];
    }

    public static function initials(?string $name = null): string
    {
        $words = array_values(array_filter(
            preg_split('/[^\pL\pN]+/u', (string) ($name ?? self::platformName())) ?: [],
            fn (string $word) => $word !== ''
        ));

        return Str::upper(mb_substr($words[0] ?? 'H', 0, 1).mb_substr($words[1] ?? '', 0, 1));
    }

    /**
     * The current organization's name, or the platform name outside a tenant.
     */
    public static function hotelName(): string
    {
        return app(TenantContext::class)->tenant()?->name ?: self::platformName();
    }
}
