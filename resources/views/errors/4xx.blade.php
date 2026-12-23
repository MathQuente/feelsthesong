@extends('errors::page')

@section('code', $exception->getStatusCode())
@section('title', 'Essa faixa não tocou')
@section('message', 'Não deu para atender esse pedido.')

@section('actions')
    <a class="primary" href="/">Voltar ao início</a>
@endsection
