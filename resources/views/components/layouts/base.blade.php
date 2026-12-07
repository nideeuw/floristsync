@props(['title' => null, 'suffix' => null, 'description' => null, 'robots' => null])

@php
    $staffArea = request()->is('admin', 'admin/*', 'pos', 'pos/*') && ! request()->is('admin/login', 'pos/login');
    $metaDescription = $description ?: 'Fresh bouquets, flower boxes and standing flowers made by hand. Order online for pickup or delivery from ' . config('app.name') . '.';
    $metaRobots = $robots ?: ($staffArea ? 'noindex, nofollow' : null);
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ collect([$title, $suffix ?? config('app.name')])->filter()->implode(' - ') }}</title>
    @unless ($staffArea)
    <meta name="description" content="{{ $metaDescription }}">
    @endunless
    @if ($metaRobots)
    <meta name="robots" content="{{ $metaRobots }}">
    @endif
    <x-font-links />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="icon" type="image/png" href="{{ asset('images/logo.png') }}">
</head>

<body {{ $attributes->merge(['class' => 'bg-cream font-sans text-ink antialiased']) }}>
    {{ $slot }}

    <x-ui.confirm-modal />
</body>

</html>
