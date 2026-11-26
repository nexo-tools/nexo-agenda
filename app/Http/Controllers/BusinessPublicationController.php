<?php

namespace App\Http\Controllers;

use App\Services\QrSvg;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * Publish, unpublish and delete the business page (H-nexoagenda-04): what is
 * published can be taken back from the UI. Unpublishing keeps every
 * appointment already booked — only the page and new bookings stop.
 */
class BusinessPublicationController extends Controller
{
    public function publish(Request $request): RedirectResponse
    {
        $request->user()->business->publish();

        return back()->with('status', __('Your booking page is published. Share the link with your clients.'));
    }

    public function unpublish(Request $request): RedirectResponse
    {
        $request->user()->business->unpublish();

        return back()->with('status', __('Your booking page is unpublished. Nobody else can see it or book; the appointments already booked stay as they are.'));
    }

    /**
     * The page's QR as a file to print for the counter or a flyer
     * (H-nexoagenda-15). An SVG scales to any size without blurring.
     */
    public function qr(Request $request, QrSvg $qr): Response
    {
        $business = $request->user()->business;

        return response('<?xml version="1.0" encoding="UTF-8"?>'."\n".$qr->forUrl(url('/'.$business->slug), 600))
            ->header('Content-Type', 'image/svg+xml')
            ->header('Content-Disposition', 'attachment; filename="'.$business->slug.'-qr.svg"');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $business = $request->user()->business;

        $upcoming = $business->upcomingBookingsCount();

        if ($upcoming > 0) {
            return redirect()->route('settings.edit')
                ->withErrors(['delete' => trans_choice(
                    'You have :count upcoming appointment. Cancel it from the schedule first (the client gets an email), or unpublish the page instead.|You have :count upcoming appointments. Cancel them from the schedule first (each client gets an email), or unpublish the page instead.',
                    $upcoming,
                )], 'delete');
        }

        $typed = mb_strtolower(trim((string) $request->input('confirm_name', '')));

        if ($typed !== mb_strtolower(trim($business->name))) {
            return redirect()->route('settings.edit')
                ->withErrors(['confirm_name' => __('Type the business name exactly as it is to confirm.')], 'delete');
        }

        if ($business->logo_path !== null) {
            Storage::disk('public')->delete($business->logo_path);
        }

        // Services, team, schedules, appointments, waitlist, reviews and visits
        // go with it (foreign keys cascade). The account stays: the owner lands
        // on onboarding and can start over, or leave.
        $business->delete();

        return redirect()->route('onboarding.create')
            ->with('status', __('Your business was deleted, with its page and all its data.'));
    }
}
