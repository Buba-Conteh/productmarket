<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PlatformEarningsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AdminEarningsController extends Controller
{
    public function index(Request $request, PlatformEarningsService $earnings): Response
    {
        return Inertia::render('admin/earnings/index', $earnings->dashboard([
            'status' => $request->query('status'),
            'range' => $request->query('range'),
            'search' => $request->query('search'),
        ]));
    }

    /** Clear cached Stripe figures and reload live platform balance and subscription totals. */
    public function refresh(PlatformEarningsService $earnings): RedirectResponse
    {
        $earnings->refreshStripeData();

        return back()->with('success', 'Stripe balance and subscription revenue refreshed.');
    }
}
