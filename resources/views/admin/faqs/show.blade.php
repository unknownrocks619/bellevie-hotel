@extends('layouts.admin')
@section('page-title', 'FAQ')
@section('page-actions')
    @canroute('admin.faqs.edit')
    <a href="{{ route('admin.faqs.edit', $faq) }}" class="btn btn-outline-primary">Edit</a>
    @endcanroute
    @canroute('admin.faqs.destroy')
    <form action="{{ route('admin.faqs.destroy', $faq) }}" method="POST" class="d-inline" data-confirm="Delete this FAQ?">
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
                <p style="white-space:pre-line;">{{ $faq->description }}</p>
                <table class="table table-sm mb-0">
                    <tr><td><strong>Category:</strong></td><td>{{ $faq->category_label }}</td></tr>
                    <tr><td><strong>Sort Order:</strong></td><td>{{ $faq->sort_order }}</td></tr>
                    <tr><td><strong>Active:</strong></td><td>{{ $faq->is_active ? 'Yes' : 'No' }}</td></tr>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
