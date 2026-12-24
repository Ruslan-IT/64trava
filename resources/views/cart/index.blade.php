@extends('layouts.app')

@section('title', 'Корзина | '.config('app.name'))
@section('meta_description', 'Корзина покупателя '.config('app.name').'.')
@section('robots', 'noindex, nofollow')



@section('content')



    <livewire:cart-page />

@endsection
