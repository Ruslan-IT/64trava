@extends('layouts.app')

@section('title', 'Корзина | '.config('app.name'))

@section('seo')

    <meta name="description" content="Корзина">
    <meta name="keywords" content="Корзина {{ config('app.name') }}">
    {{--<link rel="canonical" href="{{ url('/news') }}">
--}}
@endsection



@section('content')



    <livewire:cart-page />

@endsection
