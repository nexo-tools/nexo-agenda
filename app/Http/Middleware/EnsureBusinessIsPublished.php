<?php

namespace App\Http\Middleware;

use App\Models\Business;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The storefront and the booking funnel of a draft business answer 404 —
 * the same answer a slug nobody took gets, so a draft is indistinguishable
 * from no page at all (H-nexoagenda-04). Its owner is the exception: they
 * walk the whole funnel as a preview before publishing.
 */
class EnsureBusinessIsPublished
{
    public function handle(Request $request, Closure $next): Response
    {
        $business = $request->route('business');

        if ($business instanceof Business && ! $business->isPublished()
            && $request->user()?->getKey() !== $business->user_id) {
            abort(404);
        }

        return $next($request);
    }
}
