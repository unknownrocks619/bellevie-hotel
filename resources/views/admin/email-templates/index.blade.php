@extends('layouts.admin')
@section('page-title', 'Email Templates')
@section('page-actions')
    @canroute('admin.email-design.index')<a href="{{ route('admin.email-design.index') }}" class="btn btn-outline-secondary"><i class="bi bi-palette me-1"></i>Email design &amp; previews</a>@endcanroute
@endsection
@section('content')


<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center"><span><i class="bi bi-envelope-paper me-2"></i>Email Templates</span>
    </div>
    <div class="card-body p-0">
        <table class="table table-hover mb-0">
            <thead style="background:#f8f9fa;">
                <tr>
                    <th>Name</th>
                    <th>Subject</th>
                    <th style="width:120px;">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($templates as $template)
                <tr>
                    <td>{{ $template->name }}</td>
                    <td class="text-muted">{{ $template->subject }}</td>
                    <td>
                        @canroute('admin.email-templates.edit')
                        <a href="{{ route('admin.email-templates.edit', $template) }}" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-pencil me-1"></i>Edit
                        </a>
                        @endcanroute
                    </td>
                </tr>
                @empty
                <tr><td colspan="3" class="text-center text-muted py-4">No email templates found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@endsection
