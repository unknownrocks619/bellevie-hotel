<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BookingAlert;
use App\Models\Setting;
use Illuminate\Http\Request;

/** Super admin only (Permissions::SUPER_ADMIN_ONLY): money changes made on bookings. */
class AmountAlertController extends Controller
{
    public function index(Request $request)
    {
        $show = $request->get('show') === 'all' ? 'all' : 'new';

        return view('admin.amount-alerts.index', [
            'show'     => $show,
            'alerts'   => BookingAlert::with(['user:id,name', 'reviewer:id,name'])
                ->when($show === 'new', fn ($q) => $q->unreviewed())
                ->latest('id')->paginate(25)->withQueryString(),
            'unread'   => BookingAlert::unreviewed()->count(),
            'currency' => Setting::get('currency_symbol', '$'),
        ]);
    }

    /** Mark one alert (id), one booking's alerts (booking_id) or everything up to what was on screen (up_to). */
    public function review(Request $request)
    {
        $data = $request->validate([
            'id'         => 'nullable|integer',
            'booking_id' => 'nullable|integer',
            'up_to'      => 'nullable|integer',
        ]);
        if (!array_filter($data)) {
            return back();
        }

        BookingAlert::unreviewed()
            ->when($data['id'] ?? null, fn ($q, $v) => $q->whereKey($v))
            ->when($data['booking_id'] ?? null, fn ($q, $v) => $q->where('booking_id', $v))
            ->when($data['up_to'] ?? null, fn ($q, $v) => $q->where('id', '<=', $v))
            ->update(['reviewed_at' => now(), 'reviewed_by' => auth()->id()]);

        return back()->with('success', 'Marked as reviewed.');
    }
}
