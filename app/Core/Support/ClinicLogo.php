<?php

namespace App\Core\Support;

use App\Platform\Tenancy\Storage\TenantStorageManager;

class ClinicLogo
{
    private const PATH = 'branding/clinic-logo';

    public function __construct(private TenantStorageManager $storage) {}

    public function save(string $contents): bool
    {
        return $this->storage->put(self::PATH, $contents);
    }

    public function dataUrl(): ?string
    {
        if (! $this->storage->exists(self::PATH)) {
            return null;
        }

        $contents = $this->storage->get(self::PATH);
        if ($contents === null || $contents === '') {
            return null;
        }

        $image = @getimagesizefromstring($contents);
        $mime = $image['mime'] ?? null;

        return in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)
            ? 'data:'.$mime.';base64,'.base64_encode($contents)
            : null;
    }
}
