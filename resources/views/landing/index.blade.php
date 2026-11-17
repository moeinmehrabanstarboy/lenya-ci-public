@extends('layouts.landing')

@section('title', 'لنیا | صفحه اصلی')

@section('content')
    @include('landing.partials.hero')
    @include('landing.partials.stats')
    @include('landing.partials.features')
    @include('landing.partials.steps')
    @include('landing.partials.faq')
    @include('landing.partials.cta')
@endsection