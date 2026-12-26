@extends('layouts.admin')
@section('page-title', 'Menu Item Details')
@section('page-actions')
    @canroute('admin.menus.edit')
    <a href="{{ route('admin.menus.edit',$item) }}" class="btn btn-outline-primary">Edit</a>
    @endcanroute
    @canroute('admin.menus.destroy')
    <form action="{{ route('admin.menus.destroy',$item) }}" method="POST" class="d-inline" data-confirm="Delete this item?">
        @csrf @method('DELETE')
        <button class="btn btn-outline-danger">Delete</button>
    </form>
    @endcanroute
@endsection
@section('content')
<div class="row">
    <div class="col-lg-8 offset-lg-2">
        <div class="card">
            <div class="card-header">Details</div>
            <div class="card-body">
                <table class="table table-sm">
                    <tr><td><strong>Title:</strong></td><td>{{ $item->title }}</td></tr>
                    <tr><td><strong>Menu:</strong></td><td>{{ ucfirst($item->menu_id) }}</td></tr>
                    <tr><td><strong>Route:</strong></td><td><code>{{ $item->route_name ?? '-' }}</code></td></tr>
                    <tr><td><strong>URL:</strong></td><td><code>{{ $item->url ?? '-' }}</code></td></tr>
                    <tr><td><strong>Sort Order:</strong></td><td>{{ $item->sort_order }}</td></tr>
                    <tr><td><strong>Active:</strong></td><td>{{ $item->is_active ? 'Yes' : 'No' }}</td></tr>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
