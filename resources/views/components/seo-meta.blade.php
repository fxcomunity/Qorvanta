@props([
    'title' => 'Qorvanta Hermes — Your Personal AI Agent Platform',
    'description' => 'Qorvanta Hermes adalah platform AI Agent mandiri berbasis Laravel: Chat AI gaya ChatGPT, AgentLoop multi-step, balas email otomatis, backup Google Drive, notifikasi HP & WhatsApp.',
    'robots' => 'index, follow',
])
@php
    $appUrl = rtrim(config('app.url', 'https://qorvanta.my.id'), '/');
    $currentUrl = url()->current();
    $faviconUrl = asset('images/qh-favicon.png');
    $ogImageUrl = asset('images/qorvanta-hermes-logo.png');
    $schemaData = [
        '@context' => 'https://schema.org',
        '@type' => 'SoftwareApplication',
        'name' => 'Qorvanta Hermes',
        'alternateName' => 'Hermes AI Agent Platform',
        'applicationCategory' => 'BusinessApplication',
        'operatingSystem' => 'Web, Android',
        'url' => $appUrl,
        'image' => $ogImageUrl,
        'description' => $description,
        'offers' => [
            '@type' => 'Offer',
            'price' => '0',
            'priceCurrency' => 'IDR',
        ],
    ];
@endphp
<meta name="description" content="{{ $description }}">
<meta name="keywords" content="Qorvanta Hermes, Hermes AI Agent, AI Agent Indonesia, Chat AI, OpenRouter, DeepSeek, 100MilionSeek, Otomatisasi Email, Backup Google Drive, Notifikasi WhatsApp">
<meta name="robots" content="{{ $robots }}">
<meta name="author" content="Qorvanta Hermes">
<link rel="canonical" href="{{ $currentUrl }}">

<link rel="icon" type="image/png" href="{{ $faviconUrl }}">
<link rel="shortcut icon" type="image/png" href="{{ $faviconUrl }}">
<link rel="apple-touch-icon" href="{{ $faviconUrl }}">
<link rel="manifest" href="{{ asset('manifest.webmanifest') }}">

<!-- Open Graph / Facebook / WhatsApp Preview -->
<meta property="og:type" content="website">
<meta property="og:site_name" content="Qorvanta Hermes">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:url" content="{{ $currentUrl }}">
<meta property="og:image" content="{{ $ogImageUrl }}">
<meta property="og:image:alt" content="Qorvanta Hermes — Build • Automate • Grow">

<!-- Twitter Card -->
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $title }}">
<meta name="twitter:description" content="{{ $description }}">
<meta name="twitter:image" content="{{ $ogImageUrl }}">

<!-- Google Search Structured Data -->
<script type="application/ld+json">{!! json_encode($schemaData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
