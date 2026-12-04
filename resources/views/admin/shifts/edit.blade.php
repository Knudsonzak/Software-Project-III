@extends('layout')

@section('title', 'Edit Shift')

@section('content')
    <div class="page-heading">
        <p class="eyebrow">Administration</p>
        <h1>Edit Shift</h1>
        <p class="page-description">Update the employee or hours for this scheduled shift.</p>
    </div>

    @include('admin.shifts.form', ['editing' => true])
@endsection
