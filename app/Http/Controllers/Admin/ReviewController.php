<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Models\Room;
use Illuminate\Http\Request;

/** Guest reviews left from the thank-you email / QR code. Approved reviews show on the room page. */
class ReviewController extends Controller
{
    public function index(Request $request)
    {
        $query = Review::with(['room', 'booking'])
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))
            ->when($request->room, fn ($q, $v) => $q->where('room_id', $v))
            ->when($request->rating, fn ($q, $v) => $q->where('rating', $v))
            ->when($request->search, function ($q, $v) {
                $q->where(fn ($q) => $q->where('guest_name', 'like', "%{$v}%")
                    ->orWhere(fn ($e) => \App\Support\Contact::orWhereEmail($e, 'guest_email', $v))
                    ->orWhere('comment', 'like', "%{$v}%")
                    ->orWhereHas('booking', fn ($b) => $b->where('booking_reference', 'like', "%{$v}%")));
            });

        $reviews = $query->latest()->paginate(20)->withQueryString();

        $stats = Review::selectRaw('COUNT(*) as total, AVG(rating) as average, SUM(status = "pending") as pending, SUM(status = "approved") as approved')->first();
        $distribution = Review::selectRaw('rating, COUNT(*) as c')->groupBy('rating')->pluck('c', 'rating');
        $rooms = Room::orderBy('name')->get(['id', 'name']);

        return view('admin.reviews.index', compact('reviews', 'stats', 'distribution', 'rooms'));
    }

    public function updateStatus(Request $request, Review $review)
    {
        $request->validate(['status' => 'required|in:' . implode(',', array_keys(Review::STATUSES))]);
        $review->update(['status' => $request->status]);

        return back()->with('success', 'Review ' . strtolower(Review::STATUSES[$request->status]['label']) . '.');
    }

    public function destroy(Review $review)
    {
        $review->delete();

        return back()->with('success', 'Review deleted.');
    }
}
