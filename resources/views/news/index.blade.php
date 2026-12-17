@extends('layouts.app')

@section('title', 'Новости | '.config('app.name'))

@section('seo')

    <meta name="description" content="Новости, новинки и полезная информация от {{ config('app.name') }}.">
    <meta name="keywords" content="новости, новинки, информация, {{ config('app.name') }}">
    <link rel="canonical" href="{{ url('/news') }}">

@endsection

@push('schema')

    @php
        $siteName = config('app.name');
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => 'Новости | '.$siteName,
            'description' => 'Новости, новинки и полезная информация от '.$siteName.'.',
            'url' => url('/news'),
            'publisher' => [
                '@type' => 'Organization',
                'name' => $siteName,
            ],
            'mainEntity' => [
                '@type' => 'ItemList',
                'itemListElement' => $news->values()->map(function ($new, $index) {
                    return [
                        '@type' => 'ListItem',
                        'position' => $index + 1,
                        'url' => route('news.show', $new),
                        'name' => $new->title,
                    ];
                })->values()->toArray(),
            ],
        ];
    @endphp

    <script type="application/ld+json">
        {!! json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
    </script>

@endpush

@section('content')

    <main class="news-page">
        @include('components.breadcrumbs')

        <div class="news-container">



            <!-- ЗАГОЛОВОК -->

            <h1 class="news-title">Новости</h1>


            <!-- ФИЛЬТРЫ -->

            <div class="news-filters">

                <button type="button" class="news-filter active">Все новости</button>

                <button type="button" class="news-filter">Новинки</button>

                <button type="button" class="news-filter">Информация</button>

                <button type="button" class="news-filter">Факты</button>

            </div>


            <!-- НОВОСТИ -->

            <div class="news-grid">

                @foreach($news as $new)

                    @php
                        $newsCategoryLabels = [
                            'new' => [
                                'name' => 'Новинки',
                                'class' => 'category-new',
                            ],
                            'info' => [
                                'name' => 'Информация',
                                'class' => 'category-info',
                            ],
                            'facts' => [
                                'name' => 'Факты',
                                'class' => 'category-facts',
                            ],
                        ];

                        $newsCategory = $newsCategoryLabels[$new->category] ?? $newsCategoryLabels['info'];
                    @endphp

                    <article class="news-card">

                        <!-- КАРТИНКА -->

                        <a href="{{ route('news.show', $new) }}" class="news-card-image">
                            <img src="{{ asset('storage/' . $new->image) }}" alt="{{ $new->title }}">
                        </a>


                        <!-- META -->

                        <div class="news-card-meta">

                            <span class="news-card-category {{ $newsCategory['class'] }}">{{ $newsCategory['name'] }}</span>

                            <time class="news-card-date" datetime="{{ $new->published_at?->format('Y-m-d') }}">{{ $new->formatted_date }}</time>

                        </div>

                        <h2 class="news-card-title">{{ $new->title }}</h2>

                        <p class="news-card-text">{{ $new->excerpt }}</p>

                        <a href="{{ route('news.show', $new) }}" class="news-card-link">Читать далее</a>

                    </article>

                @endforeach

            </div>

        </div>

    </main>

@endsection
