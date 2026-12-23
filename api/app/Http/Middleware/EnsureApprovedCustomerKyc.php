<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApprovedCustomerKyc
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->hasApprovedKyc()) {
            return response()->json([
                'code' => 'kyc_required',
                'kyc_status' => $user->latestKycStatus(),
                'message' => 'Government ID verification must be approved before requesting a delivery.',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
