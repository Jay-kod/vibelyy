<?php

namespace App\Services\Security;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class KycDocumentIntegrityService
{
    public function checksumUploadedFile(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        $checksum = $path ? hash_file('sha256', $path) : false;

        if (! is_string($checksum)) {
            throw new RuntimeException('The uploaded KYC document could not be verified.');
        }

        return $checksum;
    }

    public function checksumStoredFile(string $path): ?string
    {
        $stream = Storage::disk('private')->readStream($path);
        if (! is_resource($stream)) {
            return null;
        }

        try {
            $context = hash_init('sha256');

            return hash_update_stream($context, $stream) === false
                ? null
                : hash_final($context);
        } finally {
            fclose($stream);
        }
    }
}
