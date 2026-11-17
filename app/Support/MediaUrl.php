<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

final class MediaUrl
{
    /**
     * Resolve a public disk path using the active HTTP host when stored locally.
     */
    public static function publicDisk(?string $path): ?string
    {
        if (! is_string($path) || $path === '') {
            return null;
        }

        if (config('filesystems.disks.public.driver') === 'local') {
            return url('/storage/'.ltrim($path, '/'));
        }

        return Storage::disk('public')->url($path);
    }
}
