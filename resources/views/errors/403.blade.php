@extends('errors::page')

@section('code', '403')
@section('title', 'Essa área é fechada')
@section('message', 'Só quem administra o jogo entra aqui.')

@section('actions')
    <a class="primary" href="/">Voltar ao início</a>
@endsection
