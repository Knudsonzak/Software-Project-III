@extends('layout')

@section('title', 'Assign Shift')

@section('content')
    <div class="page-heading shift-page-heading">
        <div>
            <p class="eyebrow">Administration</p>
            <h1>Create a shift</h1>
            <p class="page-description">Set up a named weekly schedule for an employee.</p>
        </div>
        <a class="button button-outline" href="{{ route('admin.shifts.index') }}">Back to shifts</a>
    </div>

    @include('admin.shifts.form', ['editing' => false])
@endsection
