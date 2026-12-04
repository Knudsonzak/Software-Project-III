@extends('layout')

@section('title', 'Assign Shift')

@section('content')
    <div class="page-heading">
        <p class="eyebrow">Administration</p>
        <h1>Assign Shift</h1>
        <p class="page-description">Add a planned work shift to an employee's schedule.</p>
    </div>

    @include('admin.shifts.form', ['editing' => false])
@endsection
