<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * Commerce profile for a User. Not an authentication identity.
 *
 * @property int $id
 * @property int|null $user_id Null only on installs upgraded from the separate customer login table, until the profile is linked to a user.
 * @property string $name
 * @property string $email
 * @property Carbon|null $anonymized_at
 * @property Carbon|null $deletion_requested_at
 */
#[Fillable(['user_id', 'name', 'email'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    use Notifiable;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Mail goes to the login identity when there is one. A profile without a user
     * (possible on upgraded installs) falls back to its own contact address.
     */
    public function routeNotificationForMail(): string
    {
        return $this->user->email ?? $this->email;
    }

    /** A profile without a user has no login identity, so no address counts as verified. */
    public function hasVerifiedEmail(): bool
    {
        return $this->user?->hasVerifiedEmail() ?? false;
    }

    /** @return Attribute<Carbon|null, mixed> */
    protected function anonymizedAt(): Attribute
    {
        return Attribute::get(fn (): ?Carbon => $this->user?->anonymized_at);
    }

    /** @return Attribute<Carbon|null, mixed> */
    protected function deletionRequestedAt(): Attribute
    {
        return Attribute::get(fn (): ?Carbon => $this->user?->deletion_requested_at);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return HasMany<CustomerAddress, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    /** @return HasMany<ReferralCode, $this> */
    public function referralCodes(): HasMany
    {
        return $this->hasMany(ReferralCode::class);
    }

    /** @return HasMany<ReferralAttribution, $this> */
    public function referralAttributions(): HasMany
    {
        return $this->hasMany(ReferralAttribution::class, 'referrer_customer_id');
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** @return HasMany<CreditNote, $this> */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    /**
     * @return HasMany<Ticket, $this>
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /**
     * @return HasMany<CustomerCreditEntry, $this>
     */
    public function creditEntries(): HasMany
    {
        return $this->hasMany(CustomerCreditEntry::class);
    }

    /**
     * @return HasOne<CustomerCreditAccount, $this>
     */
    public function creditAccount(): HasOne
    {
        return $this->hasOne(CustomerCreditAccount::class);
    }

    /** @return HasMany<CustomerPropertyValue, $this> */
    public function propertyValues(): HasMany
    {
        return $this->hasMany(CustomerPropertyValue::class);
    }
}
