@extends('layouts.admin')
@section('page-title', 'Edit Lead — ' . $lead->reference)
@section('content')
<form action="{{ route('admin.leads.update', $lead) }}" method="POST">
    @csrf
    @method('PUT')
    @include('admin.leads._form')
</form>
@endsection
