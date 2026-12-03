@extends('layouts.app')

@section('title', 'Voluntarios')
@section('description', 'Inscríbase como voluntario y trabaje con la empresaria Laura Rivera por Villa del Rosario, Norte de Santander, desde su propio barrio o vereda.')

@section('content')
    <section class="page-hero container">
        <span class="eyebrow">Voluntariado</span>
        <h1 class="display-sm">Súmese como voluntario</h1>
        <p class="lead lead-lg">Llene el formulario y un coordinador le contactará en menos de 48 horas.</p>
    </section>
    @include('volunteers._section')
@endsection
