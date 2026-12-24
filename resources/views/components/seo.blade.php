@php
    $seoTitle = trim($__env->yieldContent('title'));
    $seoDescription = trim($__env->yieldContent('meta_description'));
    $seoKeywords = trim($__env->yieldContent('meta_keywords'));
    $seoCanonical = trim($__env->yieldContent('canonical')) ?: url()->current();
    $seoCanonical = \App\Support\Seo::absoluteUrl($seoCanonical);
    $seoRobots = trim($__env->yieldContent('robots'));
    if ($seoRobots === '') {
        $seoRobots = \App\Support\Seo::shouldNoindex() ? 'noindex, nofollow' : 'index, follow';
    }
    $seoType = trim($__env->yieldContent('og_type')) ?: 'website';
    $ogTitle = trim($__env->yieldContent('og_title')) ?: $seoTitle;
    $ogDescription = trim($__env->yieldContent('og_description')) ?: $seoDescription;
    $preferredImage = trim($__env->yieldContent('og_image'));
    $imageAlt = trim($__env->yieldContent('og_image_alt')) ?: $ogTitle;
    $preview = \App\Support\Seo::previewImage($preferredImage !== '' ? $preferredImage : null, $imageAlt);
    $noindex = str_contains($seoRobots, 'noindex');
@endphp

@if($seoDescription !== '')
    <meta name="description" content="{{ $seoDescription }}">
@endif
@if($seoKeywords !== '')
    <meta name="keywords" content="{{ $seoKeywords }}">
@endif
<meta name="robots" content="{{ $seoRobots }}">
@unless($noindex)
    <link rel="canonical" href="{{ $seoCanonical }}">
@endunless

<meta property="og:locale" content="ru_RU">
<meta property="og:site_name" content="{{ \App\Support\Seo::siteName() }}">
<meta property="og:type" content="{{ $seoType }}">
<meta property="og:title" content="{{ $ogTitle }}">
@if($ogDescription !== '')
    <meta property="og:description" content="{{ $ogDescription }}">
@endif
<meta property="og:url" content="{{ $seoCanonical }}">
@if($preview['url'] !== '')
    <meta property="og:image" content="{{ $preview['url'] }}">
    @if($preview['width'])
        <meta property="og:image:width" content="{{ $preview['width'] }}">
    @endif
    @if($preview['height'])
        <meta property="og:image:height" content="{{ $preview['height'] }}">
    @endif
    <meta property="og:image:alt" content="{{ $preview['alt'] }}">
    @if($preview['type'])
        <meta property="og:image:type" content="{{ $preview['type'] }}">
    @endif
@endif

<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $ogTitle }}">
@if($ogDescription !== '')
    <meta name="twitter:description" content="{{ $ogDescription }}">
@endif
@if($preview['url'] !== '')
    <meta name="twitter:image" content="{{ $preview['url'] }}">
    <meta name="twitter:image:alt" content="{{ $preview['alt'] }}">
@endif
