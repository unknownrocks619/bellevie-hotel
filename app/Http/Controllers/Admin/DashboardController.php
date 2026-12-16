<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\DashboardInsights;
use App\Services\Sheet\DayCloser;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $insights = new DashboardInsights($user);
        $period = $insights->period($request->query('period'));
        $now = DayCloser::clock();   // the hotel's own clock, for the greeting and the dates shown

        return view('admin.dashboard', [
            'period'    => $period,
            'attention' => $insights->attention(),
            'right'     => $insights->rightNow(),
            'money'     => $insights->money($period),
            'sales'     => $insights->sales($period),
            'waiting'   => $insights->waiting(),
            'activity'  => $insights->activity(),
            'myDay'     => $insights->myDay(),
            'now'       => $now,
            'greeting'  => $now->hour < 12 ? 'Good morning' : ($now->hour < 18 ? 'Good afternoon' : 'Good evening'),
            'cur'       => Setting::get('currency_symbol', '$'),
        ]);
    }
}
