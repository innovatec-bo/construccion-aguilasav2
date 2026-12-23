@extends('layouts.dashboard-layout')

@section('title', 'Registrar movimiento')

@section('content')
    @livewire('admin.material-summary-create')
@stop

@section('css')
    <link rel="stylesheet" href="{{ asset('admin-theme/css/select2.css') }}">
    <link rel="stylesheet" href="{{asset('admin-theme/vendor/libs/flatpickr/flatpickr.css')}}" />
@stop

@section('js')
    <script src="{{asset('admin-theme/vendor/libs/flatpickr/flatpickr.js')}}"></script>
    <script type="module" src="{{asset('admin-theme/js/select2.js')}}"></script>
    <script type="module" src="{{asset('admin-theme/vendor/libs/select2/i18n/es.js')}}"></script>
@stop
