@extends('errors::page')

@section('code', '429')
@section('title', 'Calma, foram muitas tentativas')
@section('message', 'Espere um minuto e tente outra vez.')

@section('actions')
    {{-- The same address, never another host as "//host" would be. What was sent cannot be sent again by a link. --}}
    <a class="primary" href="{{ request()->isMethod('GET') ? '/'.ltrim(request()->getRequestUri(), '/') : '/' }}">Tentar de novo</a>
    <a class="quiet" href="/">Voltar ao início</a>
@endsection
