<?php

namespace App\Services\Security;

use App\Models\AdminWebauthnCredential;
use App\Models\User;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Symfony\Component\Serializer\SerializerInterface;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

class AdminWebAuthnService
{
    public function allowedOrigins(): array
    {
        return array_values(array_filter(config('services.webauthn.admin_origins', [])));
    }

    public function originFor(string $origin): string
    {
        $host = parse_url($origin, PHP_URL_HOST);
        abort_unless(is_string($host) && $host !== '', 500, 'The WebAuthn relying party is not configured.');
        abort_if(
            filter_var($host, FILTER_VALIDATE_IP) !== false,
            403,
            'Passkeys require a hostname. Open the dashboard at http://localhost:8001.',
        );
        abort_unless(in_array($origin, $this->allowedOrigins(), true), 403, 'This admin origin is not configured for passkeys.');

        return $host;
    }

    public function createOptions(string $origin, User $admin, string $challenge): PublicKeyCredentialCreationOptions
    {
        $rpId = $this->originFor($origin);
        $userHandle = hash_hmac('sha256', 'admin-user:'.$admin->id, (string) config('app.key'), true);

        return PublicKeyCredentialCreationOptions::create(
            PublicKeyCredentialRpEntity::create('Pikit Operations', $rpId),
            PublicKeyCredentialUserEntity::create($admin->email, $userHandle, $admin->name),
            $challenge,
            [
                PublicKeyCredentialParameters::createPk(-7),
                PublicKeyCredentialParameters::createPk(-257),
            ],
            AuthenticatorSelectionCriteria::create(
                AuthenticatorSelectionCriteria::AUTHENTICATOR_ATTACHMENT_PLATFORM,
                AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            ),
            PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
            $admin->webauthnCredentials()
                ->get()
                ->map(fn (AdminWebauthnCredential $credential) => $this->credentialRecord($credential)->getPublicKeyCredentialDescriptor())
                ->all(),
            60000,
        );
    }

    public function requestOptions(string $origin, User $admin, string $challenge): PublicKeyCredentialRequestOptions
    {
        $rpId = $this->originFor($origin);

        return PublicKeyCredentialRequestOptions::create(
            $challenge,
            $rpId,
            $admin->webauthnCredentials()
                ->get()
                ->map(fn (AdminWebauthnCredential $credential) => $this->credentialRecord($credential)->getPublicKeyCredentialDescriptor())
                ->all(),
            PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            60000,
        );
    }

    public function serializer(): SerializerInterface
    {
        return (new WebauthnSerializerFactory(AttestationStatementSupportManager::create()))->create();
    }

    public function verifyRegistration(
        array $response,
        string $serializedOptions,
        string $host,
    ): CredentialRecord {
        $serializer = $this->serializer();
        $credential = $serializer->deserialize(
            json_encode($response, JSON_THROW_ON_ERROR),
            PublicKeyCredential::class,
            'json',
        );
        $options = $serializer->deserialize($serializedOptions, PublicKeyCredentialCreationOptions::class, 'json');

        if (! $credential->response instanceof AuthenticatorAttestationResponse) {
            throw new \InvalidArgumentException('A registration response is required.');
        }

        $factory = new CeremonyStepManagerFactory;
        $factory->setAllowedOrigins($this->allowedOrigins());

        return AuthenticatorAttestationResponseValidator::create($factory->creationCeremony())
            ->check($credential->response, $options, $host);
    }

    public function verifyAssertion(
        array $response,
        string $serializedOptions,
        AdminWebauthnCredential $storedCredential,
        string $host,
    ): CredentialRecord {
        $serializer = $this->serializer();
        $credential = $serializer->deserialize(
            json_encode($response, JSON_THROW_ON_ERROR),
            PublicKeyCredential::class,
            'json',
        );
        $options = $serializer->deserialize($serializedOptions, PublicKeyCredentialRequestOptions::class, 'json');

        if (! $credential->response instanceof AuthenticatorAssertionResponse) {
            throw new \InvalidArgumentException('An authentication assertion is required.');
        }

        $factory = new CeremonyStepManagerFactory;
        $factory->setAllowedOrigins($this->allowedOrigins());

        $record = $this->credentialRecord($storedCredential);

        return AuthenticatorAssertionResponseValidator::create($factory->requestCeremony())
            ->check($record, $credential->response, $options, $host, $record->userHandle);
    }

    public function storeCredential(User $admin, CredentialRecord $record): AdminWebauthnCredential
    {
        $serializer = $this->serializer();
        $credentialId = Base64UrlSafe::encodeUnpadded($record->publicKeyCredentialId);

        return $admin->webauthnCredentials()->create([
            'credential_id' => $credentialId,
            'credential_record' => $serializer->serialize($record, 'json'),
        ]);
    }

    public function persistCredential(AdminWebauthnCredential $credential, CredentialRecord $record): void
    {
        $credential->update([
            'credential_record' => $this->serializer()->serialize($record, 'json'),
            'last_used_at' => now(),
        ]);
    }

    private function credentialRecord(AdminWebauthnCredential $credential): CredentialRecord
    {
        return $this->serializer()->deserialize(
            $credential->credential_record,
            CredentialRecord::class,
            'json',
        );
    }
}
