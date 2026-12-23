<?php

namespace App\Actions\Riders;

use App\Enums\RiderStatus;
use App\Enums\VehicleType;
use App\Models\Rider;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class ApplyAsRider
{
    /**
     * Submit an application to become a Pikit delivery rider.
     *
     * @param  array{vehicle_type: string, guarantor_name: string, guarantor_phone: string}  $data
     * @throws ValidationException
     */
    public function execute(User $user, array $data, ?UploadedFile $idDocument = null): Rider
    {
        // Check if user has already applied
        if ($user->riderProfile()->exists()) {
            throw ValidationException::withMessages([
                'rider' => ['You have already submitted a rider application.'],
            ]);
        }

        $idDocumentPath = null;
        if ($idDocument) {
            $idDocumentPath = $idDocument->store('rider-documents', 'private');
        }

        $rider = new Rider([
            'user_id' => $user->id,
            'is_available' => false,
            'vehicle_type' => VehicleType::from($data['vehicle_type']),
            'id_document_path' => $idDocumentPath,
            'guarantor_name' => $data['guarantor_name'],
            'guarantor_phone' => $data['guarantor_phone'],
        ]);

        $rider->status = RiderStatus::PENDING;
        $rider->save();

        return $rider;
    }
}
