@extends('layouts.landing')

@section('title', 'لنیا | مدیریت یکپارچه امور مالی و کسب‌وکار')

@section('description', 'از امور مالی شخصی تا عملیات کسب‌وکار؛ فضای کاری، تیم، فروش، موجودی و گزارش‌ها را در تجربه‌ای منسجم مدیریت کن.')

@section('content')
    @include('landing.partials.hero')
    @include('landing.partials.stats')
    @include('landing.partials.ecosystem')
    @include('landing.partials.features')
    @include('landing.partials.solutions')
    @include('landing.partials.flow-demo')
    @include('landing.partials.architecture')
    @include('landing.partials.steps')
    @include('landing.partials.faq')
    @include('landing.partials.cta')
@endsection
