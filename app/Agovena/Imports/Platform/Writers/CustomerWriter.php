<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform\Writers;

use App\Agovena\Customer\AddressData;
use App\Agovena\Customer\Properties\CustomerAddressProperties;
use App\Agovena\Customer\Properties\CustomerPropertyService;
use App\Agovena\Customer\Properties\CustomerPropertyValidator;
use App\Agovena\Customer\SaveCustomerAddress;
use App\Agovena\Imports\Platform\ImportConflict;
use App\Agovena\Imports\Platform\WriteContext;
use App\Agovena\Imports\Platform\WrittenRecord;
use App\Agovena\Imports\Sources\SourceRecord;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\CustomerPropertyDefinition;
use App\Models\CustomerPropertyValue;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Customers become a storefront account (never staff). A password hash is only kept when it is
 * a bcrypt hash this store can verify; every other customer gets a random password and signs
 * in through "Forgot password". An e-mail address Agovena already has is a conflict, unless the
 * merchant chose to link and the existing account is a verified customer account.
 */
final class CustomerWriter implements RecordWriter
{
    /** bcrypt in any of its PHP prefixes, with the cost in the range PHP and Laravel accept. */
    private const BCRYPT = '/\A\$2[aby]\$(1[0-5])\$[.\/A-Za-z0-9]{53}\z/';

    public function __construct(
        private readonly CustomerPropertyService $properties,
        private readonly CustomerPropertyValidator $propertyRules,
        private readonly SaveCustomerAddress $addresses,
    ) {}

    public function entity(): string
    {
        return 'customer';
    }

    public function write(SourceRecord $record, WriteContext $context): WrittenRecord
    {
        $data = $record->data;
        $email = strtolower(RecordValues::string($data, 'email', 'Customer e-mail'));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Customer e-mail is invalid.');
        }
        $name = RecordValues::string($data, 'name', 'Customer name');

        $existing = User::query()->where('email', $email)->first();
        if ($existing !== null) {
            return $this->linkExisting($existing, $context);
        }

        $warnings = [];
        $hash = RecordValues::optionalString($data, 'password_hash', 255);
        $usableHash = $hash !== null && $this->isTransferableHash($hash);
        if (! $usableHash) {
            $warnings[] = 'password_reset_required';
        }

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => Str::random(64),
        ]);
        if ($usableHash) {
            // Stored as is: the model cast would refuse a hash with a higher cost than this
            // store's, which Laravel verifies fine and rehashes at the next sign-in.
            DB::table('users')->where('id', $user->id)->update(['password' => $hash]);
        }
        $createdAt = RecordValues::date($data, 'created_at', 'Customer creation date');
        $user->forceFill(array_filter([
            'email_verified_at' => RecordValues::date($data, 'email_verified_at', 'Customer verification date'),
            'created_at' => $createdAt,
        ]))->saveQuietly();

        $customer = $user->customer ?? $user->ensureCustomer();
        if ($createdAt !== null) {
            $customer->forceFill(['created_at' => $createdAt])->saveQuietly();
        }

        $warnings = [...$warnings, ...$this->writeAddress($customer, $name, RecordValues::map($data, 'address'))];
        foreach (RecordValues::list($data, 'addresses', 'Customer addresses') as $address) {
            $addressName = RecordValues::optionalString($address, 'name') ?? $name;
            $warnings = [...$warnings, ...$this->writeAddress(
                $customer,
                $addressName,
                $address,
                RecordValues::optionalString($address, 'label', 64) ?? mb_substr($addressName, 0, 64),
            )];
        }
        $warnings = [...$warnings, ...$this->writeProperties($customer, RecordValues::map($data, 'properties'))];

        return new WrittenRecord(User::class, (int) $user->id, warnings: $warnings);
    }

    public function rollback(string $modelType, int $modelId, DateTimeInterface $importedAt): void
    {
        $user = User::query()->find($modelId);
        if ($user === null) {
            return;
        }
        $customer = $user->customer;
        if (! RecordValues::unchangedSince($user, $importedAt)
            || $user->canAccessAdmin()
            || (Schema::hasTable('sessions') && DB::table('sessions')->where('user_id', $user->id)->exists())
            || ($customer instanceof Customer && (
                ! RecordValues::unchangedSince($customer, $importedAt)
                || $customer->orders()->exists()
                || $customer->invoices()->exists()
                || $customer->tickets()->exists()
                || $customer->creditEntries()->exists()
                || $customer->creditNotes()->exists()
                || $customer->referralCodes()->exists()
                || $customer->referralAttributions()->exists()
                || DB::table('subscriptions')->where('customer_id', $customer->id)->exists()
                || $customer->addresses()->where('updated_at', '>', $importedAt)->exists()
                || $customer->propertyValues()->where('updated_at', '>', $importedAt)->exists()
            ))) {
            RecordValues::refuse('Customer '.$user->email);
        }

        if ($customer instanceof Customer) {
            CustomerPropertyValue::query()->where('customer_id', $customer->id)->delete();
            CustomerAddress::query()->where('customer_id', $customer->id)->delete();
            $customer->creditAccount()->delete();
            $customer->delete();
        }
        $user->delete();
    }

    private function linkExisting(User $existing, WriteContext $context): WrittenRecord
    {
        if ($context->option('existing_customers', 'skip') !== 'link') {
            throw new ImportConflict('email', 'A customer with this e-mail address already exists.');
        }
        if ($existing->canAccessAdmin()) {
            throw new ImportConflict('email', 'This e-mail address belongs to a staff account and is never linked.');
        }
        if ($existing->email_verified_at === null) {
            throw new ImportConflict('email', 'An unverified account with this e-mail address exists and is not linked.');
        }
        $existing->ensureCustomer();

        return new WrittenRecord(User::class, (int) $existing->id, linked: true);
    }

    private function isTransferableHash(string $hash): bool
    {
        if (preg_match(self::BCRYPT, $hash) !== 1) {
            return false;
        }

        // The cost may differ from this store's: Laravel verifies any bcrypt cost and rehashes
        // with the configured one at the next sign-in.
        return password_get_info($hash)['algoName'] === 'bcrypt';
    }

    /**
     * The default address (no label), or one more address book entry under its label.
     *
     * @param  array<string, mixed>  $address
     * @return list<string>
     */
    private function writeAddress(Customer $customer, string $name, array $address, ?string $label = null): array
    {
        if ($address === []) {
            return [];
        }
        $line1 = RecordValues::optionalString($address, 'line1');
        $city = RecordValues::optionalString($address, 'city');
        $postalCode = RecordValues::optionalString($address, 'postal_code', 32);
        $country = strtoupper((string) RecordValues::optionalString($address, 'country', 2));
        if ($line1 === null || $city === null || $postalCode === null || preg_match('/\A[A-Z]{2}\z/', $country) !== 1) {
            return ['address_incomplete'];
        }

        $data = new AddressData(
            name: $name,
            line1: $line1,
            city: $city,
            postalCode: $postalCode,
            country: $country,
            company: RecordValues::optionalString($address, 'company'),
            line2: RecordValues::optionalString($address, 'line2'),
            region: RecordValues::optionalString($address, 'region'),
            phone: RecordValues::optionalString($address, 'phone', 32),
        );
        if ($label !== null) {
            $this->addresses->handle($customer, $data, [
                'label' => $label,
                'is_default_billing' => false,
                'is_default_shipping' => false,
            ]);

            return [];
        }

        $this->addresses->handle($customer, $data, [
            'label' => __('customer.addresses.default_label'),
            'is_default_billing' => true,
            'is_default_shipping' => true,
        ]);
        $this->properties->saveAddressProperties($customer, $data, 'import');

        return [];
    }

    /**
     * Values for the store's own (non-address) customer properties with the same key.
     *
     * @param  array<array-key, mixed>  $values  keys can be integers when the source key is numeric
     * @return list<string>
     */
    private function writeProperties(Customer $customer, array $values): array
    {
        $values = array_filter($values, static fn (mixed $value, mixed $key): bool => is_string($key)
            && ! CustomerAddressProperties::isAddressKey($key)
            && is_scalar($value) && trim((string) $value) !== '', ARRAY_FILTER_USE_BOTH);
        if ($values === []) {
            return [];
        }

        $warnings = [];
        $definitions = CustomerPropertyDefinition::query()->active()->whereIn('key', array_keys($values))->get();
        foreach ($definitions as $definition) {
            $value = trim((string) $values[$definition->key]);
            $validator = Validator::make(['value' => $value], ['value' => $this->propertyRules->rulesFor($definition)]);
            if ($validator->fails()) {
                $warnings[] = 'property_invalid';

                continue;
            }
            $this->properties->save($customer, [$definition], [$definition->key => $value], 'import');
        }

        return $warnings;
    }
}
