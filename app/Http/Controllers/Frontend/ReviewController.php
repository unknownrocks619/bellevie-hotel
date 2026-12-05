<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Review;
use Illuminate\Http\Request;

/** Public "rate your stay" page, opened from the thank-you email, a QR code or a shared link. */
class ReviewController extends Controller
{
    public function show(Request $request, string $token)
    {
        $booking = $this->booking($token);

        return view('frontend.review.show', [
            'booking' => $booking,
            'review'  => $booking->review,
            'via'     => array_key_exists($request->query('via'), Review::VIA) ? $request->query('via') : 'link',
        ]);
    }

    public function store(Request $request, string $token)
    {
        $booking = $this->booking($token);

        $data = $request->validate([
            'rating'     => 'required|integer|min:1|max:5',
            'title'      => 'nullable|string|max:120',
            'comment'    => 'nullable|string|max:3000',
            'guest_name' => 'required|string|max:120',
            'via'        => 'nullable|in:' . implode(',', array_keys(Review::VIA)),
        ], [], ['rating' => 'star rating']);

        $isNew = !$booking->review;

        $review = Review::updateOrCreate(['booking_id' => $booking->id], [
            'room_id'     => $booking->room_id,
            'guest_id'    => $booking->guest_id,
            'guest_name'  => $data['guest_name'],
            'guest_email' => $booking->guest_email,
            'rating'      => $data['rating'],
            'title'       => $data['title'] ?? null,
            'comment'     => $data['comment'] ?? null,
            'via'         => $isNew ? ($data['via'] ?? 'link') : $booking->review->via,
            // Editing a published review sends it back for approval.
            'status'      => 'pending',
        ]);

        $booking->logToLeads('review',
            ($isNew ? 'Guest reviewed ' : 'Guest updated their review of ') . ($booking->room->name ?? 'their stay')
            . ' — ' . $review->stars . ($review->title ? " “{$review->title}”" : '')
            . ($review->comment ? "\n" . \Illuminate\Support\Str::limit($review->comment, 300) : ''),
            ['review_id' => $review->id, 'rating' => $review->rating]
        );

        return redirect()->route('review.show', $token)->with('review_saved', true);
    }

    private function booking(string $token): Booking
    {
        abort_if(strlen($token) < 20, 404);

        $booking = Booking::with(['room', 'review'])->where('review_token', $token)->firstOrFail();
        abort_if(in_array($booking->status, ['cancelled', 'no_show'], true), 404);

        return $booking;
    }
}
