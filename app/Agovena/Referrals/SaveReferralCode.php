<?php

declare(strict_types=1);

namespace App\Agovena\Referrals;

use App\Models\Customer;
use App\Models\ReferralCode;
use Carbon\CarbonInterface;
use Illuminate\Validation\Rule;

/**
 * Staff management of referral codes, shared by Admin and the management API.
 * The code and its owner are fixed after creation; limits, expiry and reward can change.
 */
final class SaveReferralCode
{
    public const CODE_PATTERN = '/^[A-Z0-9][A-Z0-9_-]{2,63}$/';

    public function __construct(private readonly ReferralService $referrals) {}

    /**
     * Field names are configurable because the Admin form uses camelCase properties.
     *
     * @return array<string, mixed>
     */
    public function rules(
        ?int $ignoreCodeId = null,
        string $customerField = 'customer_id',
        string $codeField = 'code',
        string $maxUsesField = 'max_uses',
        string $expiresField = 'expires_at',
        string $rewardField = 'reward_percentage',
        string $windowField = 'window_days',
    ): array {
        $unique = Rule::unique('referral_codes', 'code');
        if ($ignoreCodeId !== null) {
            $unique->ignore($ignoreCodeId);
        }

        return [
            $customerField => ['required', 'integer', Rule::exists('customers', 'id')],
            $codeField => ['required', 'string', 'min:3', 'max:64', 'regex:'.self::CODE_PATTERN, $unique],
            ...$this->settingsRules($maxUsesField, $expiresField, $rewardField, $windowField),
        ];
    }

    /** @return array<string, mixed> */
    public function settingsRules(
        string $maxUsesField = 'max_uses',
        string $expiresField = 'expires_at',
        string $rewardField = 'reward_percentage',
        string $windowField = 'window_days',
    ): array {
        return [
            $maxUsesField => ['nullable', 'integer', 'min:1'],
            $expiresField => ['nullable', 'date', 'after:now'],
            $rewardField => ['nullable', 'integer', 'min:0', 'max:100'],
            $windowField => ['nullable', 'integer', 'min:1', 'max:365'],
        ];
    }

    public static function normaliseCode(string $code): string
    {
        return strtoupper(trim($code));
    }

    public function create(
        Customer $customer,
        string $code,
        ?int $maxUses,
        ?CarbonInterface $expiresAt,
        ?int $rewardPercentage,
        ?int $windowDays,
    ): ReferralCode {
        return $this->referrals->createCode($customer, self::normaliseCode($code), $maxUses, $expiresAt, $rewardPercentage, $windowDays);
    }

    public function update(
        ReferralCode $code,
        ?int $maxUses,
        ?CarbonInterface $expiresAt,
        ?int $rewardPercentage,
        ?int $windowDays,
    ): ReferralCode {
        return $this->referrals->updateCode($code, $maxUses, $expiresAt, $rewardPercentage, $windowDays);
    }

    public function setActive(ReferralCode $code, bool $active): ReferralCode
    {
        $code->forceFill(['is_active' => $active])->save();

        return $code;
    }
}
