<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>@yield('title', 'Two-factor sign-in') - Bellevie Hotel</title>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;700&family=Lato:wght@400;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body { background:#0D1B2A; font-family:'Lato',sans-serif; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:1.5rem; }
        .tf-card { width:100%; max-width:@yield('width', '440px'); background:#fff; border-radius:10px; box-shadow:0 10px 40px rgba(0,0,0,.3); padding:2.5rem 2rem; }
        .tf-brand { font-family:'Playfair Display',serif; font-size:1.6rem; font-weight:700; text-align:center; }
        .tf-brand span { color:#C9A227; }
        .tf-icon { width:56px; height:56px; border-radius:50%; background:#C9A22718; color:#C9A227; display:flex; align-items:center; justify-content:center; font-size:1.6rem; margin:1.25rem auto .75rem; }
        .tf-title { text-align:center; font-weight:700; font-size:1.15rem; color:#0D1B2A; margin-bottom:.35rem; }
        .tf-lead { text-align:center; color:#6b7280; font-size:.92rem; margin-bottom:1.5rem; }
        .tf-code { font-size:1.6rem; letter-spacing:.5em; text-align:center; font-weight:700; padding:.6rem 1rem .6rem 1.5rem; font-variant-numeric:tabular-nums; }
        .form-control:focus { border-color:#C9A227; box-shadow:0 0 0 .2rem rgba(201,162,39,.25); }
        .form-check-input:checked { background-color:#C9A227; border-color:#C9A227; }
        .btn-gold { background:#C9A227; color:#fff; border:none; font-weight:600; padding:.7rem 1rem; }
        .btn-gold:hover, .btn-gold:focus { background:#b8911d; color:#fff; }
        .tf-link { color:#8A6D12; text-decoration:none; background:none; border:none; padding:0; font-size:.88rem; }
        .tf-link:hover { text-decoration:underline; color:#8A6D12; }
        .tf-foot { display:flex; justify-content:space-between; align-items:center; margin-top:1.75rem; padding-top:1rem; border-top:1px solid #eee; font-size:.85rem; color:#9ca3af; }
        .tf-step { display:flex; gap:.85rem; margin-bottom:1.25rem; }
        .tf-step-n { flex:0 0 26px; height:26px; border-radius:50%; background:#0D1B2A; color:#fff; font-size:.8rem; font-weight:700; display:flex; align-items:center; justify-content:center; margin-top:2px; }
        .tf-step h6 { font-weight:700; margin-bottom:.2rem; color:#0D1B2A; }
        .tf-step p { color:#6b7280; font-size:.88rem; margin-bottom:0; }
        .tf-qr { width:180px; height:180px; padding:6px; border:1px solid #e5e7eb; border-radius:8px; background:#fff; }
        .tf-qr svg { width:100%; height:100%; display:block; }
        .tf-key { font-family:ui-monospace,SFMono-Regular,Menlo,monospace; font-size:.9rem; background:#f8f6ef; border:1px dashed #C9A22770; border-radius:6px; padding:.5rem .75rem; word-break:break-all; user-select:all; }
        .tf-codes { display:grid; grid-template-columns:1fr 1fr; gap:.5rem; font-family:ui-monospace,SFMono-Regular,Menlo,monospace; font-size:1.02rem; background:#f8f6ef; border:1px solid #C9A22740; border-radius:8px; padding:1rem 1.25rem; }
        .alert { font-size:.9rem; }
    </style>
</head>
<body>
    <div class="tf-card">
        <div class="tf-brand">Belle<span>vie</span></div>

        @if(session('success'))
            <div class="alert alert-success mt-3 mb-0">{{ session('success') }}</div>
        @endif

        @yield('content')

        <div class="tf-foot">
            <span><i class="bi bi-person-circle me-1"></i>{{ $user->name }}</span>
            <form action="{{ route('admin.logout') }}" method="POST" class="m-0">
                @csrf
                <button type="submit" class="tf-link">Sign out</button>
            </form>
        </div>
    </div>
    @stack('scripts')
</body>
</html>
