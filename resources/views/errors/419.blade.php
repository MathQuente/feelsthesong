@extends('errors::page')

@section('code', '419')
@section('title', 'A página ficou parada tempo demais')
@section('message', 'Recarregue e tente de novo.')

@section('actions')
    {{-- The same address, never another host as "//host" would be. What was sent cannot be sent again by a link. --}}
    <a class="primary" href="{{ request()->isMethod('GET') ? '/'.ltrim(request()->getRequestUri(), '/') : '/' }}">Recarregar</a>
    <a class="quiet" href="/">Voltar ao início</a>
@endsection
