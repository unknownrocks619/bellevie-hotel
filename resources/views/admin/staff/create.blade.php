@extends('layouts.admin')
@section('page-title', 'Add Staff')
@section('content')
<form action="{{ route('admin.staff.store') }}" method="POST" autocomplete="off">
    @csrf
    @include('admin.staff._form')
</form>
@endsection
