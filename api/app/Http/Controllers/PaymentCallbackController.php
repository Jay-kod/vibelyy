<?php

namespace App\Http\Controllers;

use App\Actions\Payments\VerifyPaystackCallback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PaymentCallbackController extends Controller
{
    public function __invoke(Request $request, VerifyPaystackCallback $action): RedirectResponse
    {
        $reference = $request->query('reference') ?? $request->query('trxref');

        if (! is_string($reference) || trim($reference) === '') {
            return redirect()->away($this->frontendUrl('/jobs/create', [
                'payment' => 'invalid',
            ]));
        }

        try {
            $result = $action->execute(trim($reference));
        } catch (ValidationException) {
            return redirect()->away($this->frontendUrl('/jobs/create', [
                'payment' => 'invalid',
            ]));
        }

        $jobId = $result['job_id'];
        $path = $jobId ? "/jobs/{$jobId}" : '/jobs/create';
        $status = in_array($result['status'], ['success', 'duplicate'], true)
            ? 'success'
            : $result['status'];

        return redirect()->away($this->frontendUrl($path, [
            'payment' => $status,
        ]));
    }

    private function frontendUrl(string $path, array $query): string
    {
        return rtrim((string) config('app.frontend_url'), '/')
            .$path
            .'?'.http_build_query($query);
    }
}
