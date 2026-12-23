<!doctype html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="dark light">
    <link rel="icon" href="/admin/branding-assets/favicon">
    <title>Pikit Operations</title>
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])
</head>
<body class="min-h-full">
    <div
        id="admin-app"
        data-section="{{ $adminSection ?? 'login' }}"
        data-local="{{ app()->environment('local') ? '1' : '0' }}"
        data-project-icon-url="/admin/branding-assets/icon"
        data-user="{{ auth()->user() ? json_encode(auth()->user()->only(['id', 'name', 'email'])) : '' }}"
        data-errors="{{ json_encode($errors->all()) }}"
        data-demo-email="{{ app()->environment('local') ? (string) config('pikit.test_admin.email') : '' }}"
        data-demo-password="{{ app()->environment('local') ? (string) config('pikit.test_admin.password') : '' }}"
    ></div>
</body>
</html>
