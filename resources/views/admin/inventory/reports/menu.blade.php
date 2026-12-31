@extends('layouts.admin')
@section('page-title', 'Inventory Reports')
@section('page-heading', 'Inventory reports')
@section('page-sub', 'Choose a report.')
@section('content')
@include('admin.section._grid', ['cards' => $cards])
@endsection
