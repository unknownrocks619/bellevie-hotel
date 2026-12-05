{{-- Initials avatar for admin screens: <x-admin-avatar :name="$user->name" :seed="'user'.$user->id" size="sm|lg" /> --}}
@props(['name' => null, 'seed' => null, 'size' => ''])
@php
    $__palette = [['#E0E7FF', '#3730A3'], ['#FCE7F3', '#9D174D'], ['#DCFCE7', '#166534'], ['#FEF3C7', '#92400E'], ['#E0F2FE', '#075985'], ['#F3E8FF', '#6B21A8']];
    [$__bg, $__fg] = $__palette[abs(crc32((string) ($seed ?? $name))) % count($__palette)];
    $__initials = collect(preg_split('/\s+/', trim((string) $name)))->filter()->take(2)
        ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('') ?: '?';
    $__px = ['sm' => [24, '.6rem'], 'lg' => [52, '1.05rem']][$size] ?? [30, '.68rem'];
@endphp
<span {{ $attributes->merge(['class' => 'lx-avatar']) }} title="{{ $name }}" style="width:{{ $__px[0] }}px;height:{{ $__px[0] }}px;font-size:{{ $__px[1] }};background:{{ $__bg }};color:{{ $__fg }};border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-weight:600;flex:none;">{{ $__initials }}</span>
