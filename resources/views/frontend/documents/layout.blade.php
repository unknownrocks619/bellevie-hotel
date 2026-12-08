<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Sign document') · {{ $brand['name'] }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Poppins:wght@400;500;600&family=Dancing+Script:wght@600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/documents.css') }}?v={{ @filemtime(public_path('css/documents.css')) }}">
    <style>
        :root { --navy: {{ $brand['navy'] }}; --gold: {{ $brand['gold'] }}; }
        body { background:#f4f2ec; font-family:'Poppins', 'Helvetica Neue', Arial, sans-serif; color:#1f2937; }
        .sg-top { background:var(--navy); color:#fff; padding:14px 16px; }
        .sg-top .sg-brand { font-family:'Cormorant Garamond', Georgia, serif; font-size:1.45rem; letter-spacing:.12em; color:var(--gold); text-decoration:none; }
        .sg-top img { max-height:40px; }
        .sg-wrap { max-width:980px; margin:0 auto; padding:20px 16px 120px; }
        .sg-card { background:#fff; border-radius:14px; box-shadow:0 2px 14px rgba(13,27,42,.08); padding:24px; }
        .sg-title { font-family:'Cormorant Garamond', Georgia, serif; font-size:1.8rem; font-weight:600; color:var(--navy); line-height:1.15; margin:0; }
        .sg-muted { color:#6b7280; }
        .btn-gold { background:var(--gold); color:#fff; border:none; font-weight:600; letter-spacing:.03em; }
        .btn-gold:hover, .btn-gold:focus { background:#b08d1f; color:#fff; }
        .sg-foot { text-align:center; font-size:.8rem; color:#6b7280; margin-top:24px; }
    </style>
    @stack('head')
</head>
<body>
<header class="sg-top">
    <div class="d-flex align-items-center justify-content-between" style="max-width:980px;margin:0 auto;">
        @if($brand['logo'])
            <img src="{{ $brand['logo'] }}" alt="{{ $brand['name'] }}">
        @else
            <span class="sg-brand">{{ $brand['wordmark'] }}</span>
        @endif
        <span class="small" style="opacity:.8;"><i class="bi bi-shield-lock me-1"></i>Secure signing</span>
    </div>
</header>
<main class="sg-wrap">
    @yield('content')
    <div class="sg-foot">
        {{ $brand['name'] }}@if($brand['phone']) · {{ $brand['phone'] }}@endif @if($brand['email']) · {{ $brand['email'] }}@endif
    </div>
</main>
@stack('scripts')
</body>
</html>
