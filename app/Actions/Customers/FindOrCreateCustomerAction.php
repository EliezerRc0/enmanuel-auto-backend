<?php

declare(strict_types=1);

namespace App\Actions\Customers;

use App\Models\Customer;
use App\Support\EmailAddress;
use App\Support\PhoneNumber;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class FindOrCreateCustomerAction
{
    /**
     * Resolve the customer of a contact request, creating it when it is new.
     *
     * The lookup is performed with the normalized email and the normalized
     * phone. When the two contacts identify two different customers the
     * request is rejected instead of merging the identities: the message is
     * generic so that the endpoint does not reveal which contact matched.
     *
     * A reused customer keeps the data it already has. Only a missing contact
     * method is filled in and an explicit marketing consent can be granted.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): Customer
    {
        $email = EmailAddress::normalize($data['email'] ?? null);
        $phone = PhoneNumber::normalize($data['phone'] ?? null);

        $byEmail = $email === null ? null : Customer::where('email', $email)->first();
        $byPhone = $phone === null ? null : Customer::where('phone', $phone)->first();

        if ($byEmail !== null && $byPhone !== null && ! $byEmail->is($byPhone)) {
            throw new ConflictHttpException(
                'The provided contact information could not be matched to a single customer. Please contact the dealership directly.'
            );
        }

        $customer = $byEmail ?? $byPhone;

        if ($customer === null) {
            $consent = (bool) ($data['marketing_consent'] ?? false);

            return Customer::create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $email,
                'phone' => $phone,
                'preferred_language' => $data['preferred_language'] ?? null,
                'preferred_contact_method' => $data['preferred_contact_method'] ?? null,
                'marketing_consent' => $consent,
                'consent_at' => $consent ? now() : null,
            ]);
        }

        $changes = [];

        if ($customer->email === null && $email !== null) {
            $changes['email'] = $email;
        }

        if ($customer->phone === null && $phone !== null) {
            $changes['phone'] = $phone;
        }

        if ($customer->preferred_language === null && isset($data['preferred_language'])) {
            $changes['preferred_language'] = $data['preferred_language'];
        }

        if ($customer->preferred_contact_method === null && isset($data['preferred_contact_method'])) {
            $changes['preferred_contact_method'] = $data['preferred_contact_method'];
        }

        if (! $customer->marketing_consent && (bool) ($data['marketing_consent'] ?? false)) {
            $changes['marketing_consent'] = true;
            $changes['consent_at'] = now();
        }

        if ($changes !== []) {
            $customer->update($changes);
        }

        return $customer;
    }
}
