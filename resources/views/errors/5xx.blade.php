@extends('errors::page')

@section('code', $exception->getStatusCode())
@section('title', 'Algo desafinou do nosso lado')
@section('message', 'Não foi nada que você fez. Tente de novo daqui a pouco.')

@section('actions')
    {{-- The same address, never another host as "//host" would be. What was sent cannot be sent again by a link. --}}
    <a class="primary" href="{{ request()->isMethod('GET') ? '/'.ltrim(request()->getRequestUri(), '/') : '/' }}">Tentar de novo</a>
    <a class="quiet" href="/">Voltar ao início</a>
@endsection
