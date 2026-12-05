@extends('layouts.app')
@section('title', 'Rate your stay — ' . \App\Models\Setting::get('hotel_name', 'Bellevie Hotel'))
@section('content')
@php
    $room  = $booking->room;
    $image = $room?->featuredImageUrl('') ?: '';
    $saved = session('review_saved');
    $editing = $errors->any() || request()->boolean('edit');
@endphp
<style>
    .rv-wrap { max-width: 640px; margin: 0 auto; }
    .rv-card { background:#fff; border-radius:16px; box-shadow:0 10px 40px rgba(13,27,42,.08); overflow:hidden; }
    .rv-room { display:flex; gap:1rem; align-items:center; padding:1.25rem 1.5rem; background:#F5F0E8; }
    .rv-room img { width:84px; height:64px; object-fit:cover; border-radius:8px; flex-shrink:0; }
    .rv-room .ph { width:84px; height:64px; border-radius:8px; background:#e9e2d3; display:flex; align-items:center; justify-content:center; color:#C9A227; font-size:1.6rem; flex-shrink:0; }
    .rv-body { padding:1.75rem 1.5rem 2rem; }
    .rv-stars { display:flex; flex-direction:row-reverse; justify-content:center; gap:.35rem; }
    .rv-stars input { position:absolute; opacity:0; pointer-events:none; }
    .rv-stars label { font-size:2.6rem; line-height:1; color:#ddd; cursor:pointer; transition:transform .1s, color .1s; }
    .rv-stars label:hover { transform:scale(1.12); }
    .rv-stars input:checked ~ label, .rv-stars label:hover, .rv-stars label:hover ~ label { color:#C9A227; }
    .rv-stars input:focus-visible + label { outline:2px solid #C9A227; outline-offset:3px; border-radius:4px; }
    .rv-hint { text-align:center; min-height:1.4em; color:#8a6d12; font-weight:600; font-size:.95rem; margin-top:.35rem; }
    .rv-done-stars { color:#C9A227; font-size:1.8rem; letter-spacing:.1em; }
</style>

@include('frontend.partials.page-hero', [
    'eyebrow'     => 'YOUR FEEDBACK',
    'title'       => ($review && !$editing) ? 'Thank you, ' . $booking->guest_first_name . '!' : 'How was your stay, ' . $booking->guest_first_name . '?',
    'subtitle'    => ($review && !$editing) ? 'Your feedback helps us and helps other guests choose with confidence.' : 'It only takes a minute — your feedback helps us get better.',
    'breadcrumbs' => [
        ['label' => 'Home', 'url' => route('home')],
        ['label' => 'Rate your stay'],
    ],
])

<div class="container py-5">
    <div class="rv-wrap">
        <div class="rv-card">
            <div class="rv-room">
                @if($image)<img src="{{ $image }}" alt="{{ $room->name }}">@else<div class="ph"><i class="bi bi-door-open"></i></div>@endif
                <div>
                    <div class="fw-semibold">{{ $room->name ?? 'Your stay' }}</div>
                    <div class="small text-muted">
                        {{ $booking->check_in?->format('d M Y') }} – {{ $booking->check_out?->format('d M Y') }}
                        · Ref {{ $booking->booking_reference }}
                    </div>
                </div>
            </div>

            <div class="rv-body">
                @if($review && !$editing)
                    <div class="text-center">
                        @if($saved)<div class="alert alert-success py-2"><i class="bi bi-check-circle me-1"></i> Your review has been received.</div>@endif
                        <div class="rv-done-stars" aria-label="{{ $review->rating }} out of 5 stars">{{ $review->stars }}</div>
                        @if($review->title)<h5 class="mt-2 mb-1">{{ $review->title }}</h5>@endif
                        @if($review->comment)<p class="text-muted" style="white-space:pre-line;">{{ $review->comment }}</p>@endif
                        <div class="small text-muted mb-3">— {{ $review->guest_name }}</div>
                        <a href="{{ route('review.show', ['token' => $booking->review_token, 'edit' => 1]) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil me-1"></i>Edit my review</a>
                        <a href="{{ route('home') }}" class="btn btn-sm text-white ms-1" style="background:#C9A227;border:none;">Back to website</a>
                    </div>
                @else
                    <form method="POST" action="{{ route('review.store', $booking->review_token) }}">
                        @csrf
                        <input type="hidden" name="via" value="{{ $via }}">

                        <div class="text-center mb-1 fw-semibold">Your overall rating</div>
                        @php $current = (int) old('rating', $review->rating ?? (in_array((int) request('rating'), [1, 2, 3, 4, 5], true) ? (int) request('rating') : 0)); @endphp {{-- ?rating= from the stars in the thank-you email --}}
                        <div class="rv-stars" role="radiogroup" aria-label="Star rating">
                            @foreach([5 => 'Excellent', 4 => 'Very good', 3 => 'Good', 2 => 'Fair', 1 => 'Poor'] as $n => $word)
                                <input type="radio" name="rating" id="star{{ $n }}" value="{{ $n }}" data-word="{{ $word }}" @checked($current === $n) required>
                                <label for="star{{ $n }}" title="{{ $word }}" aria-label="{{ $n }} star{{ $n > 1 ? 's' : '' }} — {{ $word }}">★</label>
                            @endforeach
                        </div>
                        <div class="rv-hint" id="rvHint">{{ [1 => 'Poor', 2 => 'Fair', 3 => 'Good', 4 => 'Very good', 5 => 'Excellent'][$current] ?? 'Tap a star' }}</div>
                        @error('rating')<div class="text-danger small text-center">{{ $message }}</div>@enderror

                        <div class="mt-4 mb-3">
                            <label class="form-label" for="rvTitle">Sum it up in a few words <span class="text-muted small">(optional)</span></label>
                            <input type="text" name="title" id="rvTitle" maxlength="120" class="form-control @error('title') is-invalid @enderror" value="{{ old('title', $review->title ?? '') }}" placeholder="e.g. Lovely room, wonderful staff">
                            @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="rvComment">Tell us more <span class="text-muted small">(optional)</span></label>
                            <textarea name="comment" id="rvComment" rows="4" maxlength="3000" class="form-control @error('comment') is-invalid @enderror" placeholder="What did you enjoy? What could we do better?">{{ old('comment', $review->comment ?? '') }}</textarea>
                            @error('comment')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-4">
                            <label class="form-label" for="rvName">Your name as shown with the review</label>
                            <input type="text" name="guest_name" id="rvName" maxlength="120" required class="form-control @error('guest_name') is-invalid @enderror" value="{{ old('guest_name', $review->guest_name ?? trim($booking->guest_first_name . ' ' . mb_substr((string) $booking->guest_last_name, 0, 1) . '.')) }}">
                            @error('guest_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <button type="submit" class="btn btn-lg w-100 text-white" style="background:#C9A227;border:none;">
                            <i class="bi bi-send me-1"></i> {{ $review ? 'Update my review' : 'Submit review' }}
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>

<script>
document.querySelectorAll('.rv-stars input').forEach(function (r) {
    r.addEventListener('change', function () { document.getElementById('rvHint').textContent = r.dataset.word; });
});
</script>
@endsection
