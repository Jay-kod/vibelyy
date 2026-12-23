<?php

namespace App\Services;

class FirebaseConfiguration
{
    public function credentialsPath(): ?string
    {
        $credentials = config('services.firebase.credentials');
        if (! is_string($credentials) || trim($credentials) === '') {
            return null;
        }

        $path = str_starts_with($credentials, DIRECTORY_SEPARATOR)
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $credentials) === 1
            ? $credentials
            : base_path($credentials);

        return is_file($path) && is_readable($path) ? $path : null;
    }
}
