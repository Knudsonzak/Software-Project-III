@extends('layout')

@section('title', 'Edit Shift')

@section('content')
    <div class="page-heading shift-page-heading shift-edit-page-heading">
        <div>
            <p class="eyebrow">Administration</p>
            <h1>Edit shift</h1>
            <p class="page-description">Update the name, employees, or weekly schedule.</p>
        </div>
        <a class="button button-outline" href="{{ route('admin.shifts.index') }}">Back to shifts</a>
    </div>

    @include('admin.shifts.form', ['editing' => true])
@endsection
