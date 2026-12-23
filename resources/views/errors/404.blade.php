@extends('errors::page')

@section('code', '404')
@section('title', 'Essa faixa não existe')
@section('message', 'O endereço pode estar errado, ou a página saiu do ar.')

@section('actions')
    <a class="primary" href="/play">Jogar o desafio de hoje</a>
    <a class="quiet" href="/">Voltar ao início</a>
@endsection
