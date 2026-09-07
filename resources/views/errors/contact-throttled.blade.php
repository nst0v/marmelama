@extends('layouts.site')

@section('title', 'Повторите отправку позже — МарМелАма')

@section('content')
<section class="section">
    <div class="container">
        <div class="contact-card card">
            <h1>Слишком много отправок</h1>
            <p>Пожалуйста, подождите {{ $retryMinutes }} мин. перед следующей попыткой. Если вы уже отправили заявку, повторять её не нужно.</p>
            <a class="button" href="{{ $contactUrl }}#contact-form">Вернуться к форме</a>
        </div>
    </div>
</section>
@endsection
