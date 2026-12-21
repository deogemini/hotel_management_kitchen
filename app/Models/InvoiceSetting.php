<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\TracksPerformer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class InvoiceSetting extends Model
{
    use BelongsToTenant;
    use TracksPerformer;

    protected $fillable = ['details'];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    public static function details(): array
    {
        // Neutral defaults from the active organization. The original hotel's
        // former hard-coded values were stored on its own row by the
        // 2026_12_21_000100 tenancy migration.
        $tenant = app(TenantContext::class)->tenant();

        return array_replace([
            'logo_path' => null,
            'name' => $tenant?->name ?? '', 'tin' => '',
            'phone' => $tenant?->phone ?? '', 'email' => $tenant?->email ?? '',
            'address' => $tenant?->address ?? '', 'currency' => $tenant?->currency ?? 'TZS',
            'payment_name' => $tenant?->name ?? '', 'merchant_number' => '',
            'payment_provider' => '', 'bank_name' => '', 'account_name' => '',
            'account_number' => '', 'swift_code' => '',
            'terms' => 'Payment is due within 7 days of receiving this invoice. We sincerely appreciate your business.',
        ], static::query()->first()?->details ?? []);
    }

    public static function logoUrl(?string $path): ?string
    {
        if (! $path || ! preg_match('/\Ainvoice-logos\/[a-zA-Z0-9]+\.(png|jpg|jpeg|webp)\z/', $path, $matches)) {
            return null;
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($path)) {
            return null;
        }

        $type = in_array($matches[1], ['jpg', 'jpeg']) ? 'jpeg' : $matches[1];

        return 'data:image/'.$type.';base64,'.base64_encode($disk->get($path));
    }
}
