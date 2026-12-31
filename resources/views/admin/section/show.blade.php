@extends('layouts.admin')
@section('page-title', $group)
@section('content')
@include('admin.section._grid', ['cards' => collect($links)->map(fn ($l) => [
    'url' => $l['url'], 'icon' => $l['icon'], 'title' => $l['label'],
    'about' => App\Support\AdminNav::ABOUT[$l['route']] ?? ($l['title'] !== $l['label'] ? $l['title'] : null),
    'badge' => $l['badge'], 'badge_color' => $l['badge_color'], 'badge_title' => $l['badge_title'],
])->all()])
@endsection
