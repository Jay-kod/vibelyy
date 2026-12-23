<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Riders\CreateRider;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CreateRiderRequest;
use App\Models\Rider;
use App\Services\Admin\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class AdminRiderController extends Controller
{
    public function store(CreateRiderRequest $request, CreateRider $action): JsonResponse
    {
        abort_unless(
            AdminTotpController::hasStepUp($request, 'admin-action:rider.create'),
            403,
            'Verify Google Authenticator before creating a rider account.',
        );

        $rider = $action->execute($request->user(), $request->validated());
        AdminTotpController::clearStepUp($request);

        return response()->json([
            'message' => 'Rider account created. A verification email has been sent.',
            'data' => [
                'id' => $rider->id,
                'user_id' => $rider->user_id,
                'status' => $rider->status->value,
                'available' => $rider->is_available,
            ],
        ], 201);
    }

    public function sendPasswordResetLink(Request $request, Rider $rider): JsonResponse
    {
        $status = Password::sendResetLink([
            'email' => $rider->user->email,
        ]);

        if ($status === Password::RESET_THROTTLED) {
            return response()->json([
                'message' => 'A reset link was recently sent. Please wait before requesting another.',
            ], 429);
        }

        if ($status !== Password::RESET_LINK_SENT) {
            throw ValidationException::withMessages([
                'email' => ['The password reset email could not be sent. Check the email configuration and try again.'],
            ]);
        }

        app(AuditLogger::class)->record(
            $request->user(),
            'rider.password_reset_requested',
            $rider,
            null,
            ['reset_email_sent' => true],
        );

        return response()->json([
            'message' => 'Password reset email sent to the rider.',
        ]);
    }
}
