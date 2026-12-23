@extends('errors::page')

@section('code', '503')
@section('title', 'Estamos afinando os instrumentos')
@section('message', 'O jogo está em manutenção e volta já.')

@section('actions')
    {{-- The same address, never another host as "//host" would be. What was sent cannot be sent again by a link. --}}
    <a class="primary" href="{{ request()->isMethod('GET') ? '/'.ltrim(request()->getRequestUri(), '/') : '/' }}">Tentar de novo</a>
@endsection
