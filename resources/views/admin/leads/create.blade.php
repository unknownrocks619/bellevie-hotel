@extends('layouts.admin')
@section('page-title', 'New Lead / Enquiry')
@section('content')
<form action="{{ route('admin.leads.store') }}" method="POST">
    @csrf
    @include('admin.leads._form')
</form>
@endsection
