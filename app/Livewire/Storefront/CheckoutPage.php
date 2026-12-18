<?php

declare(strict_types=1);

namespace App\Livewire\Storefront;

use App\Agovena\Cart\CartService;
use App\Agovena\Checkout\AddressAutocomplete\AddressAutocomplete;
use App\Agovena\Checkout\AddressAutocomplete\AddressSuggestion;
use App\Agovena\Checkout\AddressAutocomplete\ResolvedAddress;
use App\Agovena\Checkout\CartRequirement;
use App\Agovena\Checkout\CartRequirementComposer;
use App\Agovena\Checkout\CartRequirements;
use App\Agovena\Checkout\CheckoutAddressFields;
use App\Agovena\Checkout\CheckoutCountries;
use App\Agovena\Checkout\CheckoutFlow;
use App\Agovena\Checkout\CheckoutGuards;
use App\Agovena\Checkout\CheckoutPaymentChoice;
use App\Agovena\Checkout\CheckoutPaymentStart;
use App\Agovena\Checkout\CheckoutProgress;
use App\Agovena\Checkout\CheckoutShippingQuotes;
use App\Agovena\Checkout\CheckoutStep;
use App\Agovena\Checkout\CheckoutTotalsCalculator;
use App\Agovena\Checkout\CheckoutValidation;
use App\Agovena\Checkout\PlaceOrder;
use App\Agovena\Customer\CustomerRegistration;
use App\Agovena\Customer\Properties\CustomerPropertyService;
use App\Agovena\Customer\SaveCustomerAddress;
use App\Agovena\Discounts\DiscountApplicator;
use App\Agovena\Payments\AvailablePaymentMethods;
use App\Agovena\Referrals\ReferralService;
use App\Agovena\Theme\ThemeManager;
use App\Livewire\Concerns\SuggestsAddresses;
use App\Models\Customer;
use App\Models\CustomerAddress;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Component;

final class CheckoutPage extends Component
{
    use SuggestsAddresses;

    public string $customer_name = '';

    public string $customer_email = '';

    public string $idempotency_key = '';

    #[Url(as: 'step', history: true)]
    public string $step = 'details';

    /** @var list<string> */
    public array $completedSteps = [];

    public string $payment_method = '';

    public string $renewal_mode = 'automatic';

    public ?int $shipping_method_id = null;

    public string $shipping_quote_key = '';

    public string $billing_name = '';

    public string $billing_company = '';

    public string $billing_line1 = '';

    public string $billing_line2 = '';

    public string $billing_city = '';

    public string $billing_region = '';

    public string $billing_postal_code = '';

    public string $billing_country = '';

    public string $billing_phone = '';

    public bool $shipping_same_as_billing = true;

    public string $shipping_name = '';

    public string $shipping_company = '';

    public string $shipping_line1 = '';

    public string $shipping_line2 = '';

    public string $shipping_city = '';

    public string $shipping_region = '';

    public string $shipping_postal_code = '';

    public string $shipping_country = '';

    public string $shipping_phone = '';

    public bool $save_billing_address = false;

    public string $coupon_code = '';

    public string $applied_coupon_code = '';

    public bool $apply_credit = false;

    /** @var array<string, mixed> */
    public array $propertyValues = [];

    public function mount(
        CartService $cart,
        CustomerRegistration $registration,
        CustomerPropertyService $properties,
        CartRequirementComposer $composer,
        CheckoutFlow $flow,
    ): void {
        if ($cart->isEmpty()) {
            throw new HttpResponseException(new RedirectResponse(route('storefront.cart')));
        }

        if ($registration->requiresAccountForCheckout() && ! Auth::check()) {
            session()->put('url.intended', route('storefront.checkout'));
            throw new HttpResponseException(new RedirectResponse(route('login')));
        }

        $this->idempotency_key = (string) Str::uuid();

        /** @var Customer|null $customer */
        $customer = current_customer();
        if ($customer !== null) {
            $this->customer_name = $customer->name;
            $this->customer_email = $customer->email;

            $propertyAddress = $properties->addressFromProperties($customer);
            if ($propertyAddress !== null) {
                $this->assign(CheckoutAddressFields::billingFromData($propertyAddress));
            } else {
                /** @var CustomerAddress|null $defaultBilling */
                $defaultBilling = $customer->addresses()
                    ->where('is_default_billing', true)
                    ->first()
                    ?? $customer->addresses()->latest('id')->first();

                if ($defaultBilling !== null) {
                    $this->assign(CheckoutAddressFields::billingFromAddress($defaultBilling));
                } else {
                    $this->billing_name = $customer->name;
                }
            }
        }

        $initial = app(CheckoutPaymentChoice::class)->initial($customer, $this->billing_country);
        $this->payment_method = $initial['method'];
        if ($initial['applyCredit']) {
            $this->apply_credit = true;
        }

        $this->propertyValues = $properties->emptyValues($properties->definitionsFor('checkout'), $customer);

        $this->settleRequestedStep($cart, $composer, $flow, $properties);
    }

    /**
     * A full page load starts without the steps the visitor completed earlier, so a step
     * taken from the URL (a refresh on ?step=payment) has to be checked against the details
     * the component now holds. Steps before the requested one that are valid count as
     * completed; the first one that is not sends the visitor there with a clean URL.
     */
    private function settleRequestedStep(
        CartService $cart,
        CartRequirementComposer $composer,
        CheckoutFlow $flow,
        CustomerPropertyService $properties,
    ): void {
        if ($this->step === CheckoutStep::Details->value) {
            return;
        }

        $requirements = $composer->compose($cart);
        $target = $flow->resolve($requirements, $this->step);
        if ($target === CheckoutStep::Review) {
            // The finish step is only reached through payment, never by URL.
            $target = CheckoutStep::Payment;
        }

        $landing = $target;
        foreach ($flow->stepsFor($requirements) as $step) {
            if ($step === $target) {
                break;
            }

            $rules = $this->rulesForStep($step, $properties);
            if ($rules !== [] && validator($this->all(), $rules, [], CheckoutValidation::attributes())->fails()) {
                $landing = $step;
                break;
            }

            $this->completedSteps = CheckoutProgress::markCompleted($this->completedSteps, $step);
        }

        if ($landing->value === $this->step) {
            return;
        }

        $query = $landing === CheckoutStep::Details ? [] : ['step' => $landing->value];

        throw new HttpResponseException(new RedirectResponse(route('storefront.checkout', $query)));
    }

    public function updatedPaymentMethod(string $value): void
    {
        if ($value === CheckoutPaymentChoice::ACCOUNT_BALANCE) {
            $this->apply_credit = true;
        }
    }

    public function applySavedAddress(int $addressId): void
    {
        $customer = current_customer();
        if ($customer === null) {
            return;
        }

        $address = $customer->addresses()->whereKey($addressId)->first();
        if ($address === null) {
            return;
        }

        $this->assign(CheckoutAddressFields::billingFromAddress($address));
        $this->synchronizePaymentMethodWithBillingCountry();
    }

    public function updatedBillingLine1(string $value): void
    {
        $this->refreshAddressSuggestions(
            'billing',
            $value,
            $this->billing_country !== '' ? $this->billing_country : null,
            app(AddressAutocomplete::class),
            current_customer(),
        );
    }

    public function updatedShippingLine1(string $value): void
    {
        $this->refreshAddressSuggestions(
            'shipping',
            $value,
            $this->shipping_country !== '' ? $this->shipping_country : $this->billing_country,
            app(AddressAutocomplete::class),
            current_customer(),
        );
    }

    public function applyAddressSuggestion(int $index): void
    {
        $scope = $this->addressSuggestScope;
        $autocomplete = app(AddressAutocomplete::class);
        $result = $this->resolveSuggestion($index, $autocomplete);
        if ($result instanceof AddressSuggestion && $result->savedAddressId !== null) {
            if ($scope === 'shipping') {
                $this->applySavedAddressToShipping($result->savedAddressId);
            } else {
                $this->applySavedAddress($result->savedAddressId);
            }
            $this->clearAddressSuggestions();

            return;
        }

        if (! $result instanceof ResolvedAddress) {
            return;
        }

        $this->assign($scope === 'shipping'
            ? CheckoutAddressFields::shippingFromResolved($result)
            : CheckoutAddressFields::billingFromResolved($result));
    }

    public function continueStep(CartService $cart, CartRequirementComposer $composer, CustomerPropertyService $properties, CheckoutFlow $flow): void
    {
        $requirements = $composer->compose($cart);
        $current = $this->resolvedStep($flow, $requirements);
        $rules = $this->rulesForStep($current, $properties);
        if ($rules !== []) {
            $this->validate($rules, [], CheckoutValidation::attributes());
        }
        $this->completedSteps = CheckoutProgress::markCompleted($this->completedSteps, $current);
        $next = $flow->next($requirements, $current);
        if ($next === null) {
            return;
        }
        $this->step = $next->value;
    }

    public function goToStep(string $step, CartService $cart, CartRequirementComposer $composer, CheckoutFlow $flow): void
    {
        $requirements = $composer->compose($cart);
        $target = $flow->resolve($requirements, $step);
        if (! $flow->canVisit($requirements, $target, $this->completedSteps) && $target !== CheckoutStep::Details) {
            return;
        }
        $this->step = $target->value;
    }

    public function back(CartService $cart, CartRequirementComposer $composer, CheckoutFlow $flow): void
    {
        $requirements = $composer->compose($cart);
        $previous = $flow->previous($requirements, $this->resolvedStep($flow, $requirements));
        if ($previous !== null) {
            $this->step = $previous->value;
        }
    }

    public function updatedBillingCountry(): void
    {
        $this->synchronizePaymentMethodWithBillingCountry();
        $this->completedSteps = CheckoutProgress::invalidateFrom($this->completedSteps, CheckoutStep::Delivery);
        $this->shipping_quote_key = '';
        $this->shipping_method_id = null;
    }

    public function updatedShippingCountry(): void
    {
        $this->completedSteps = CheckoutProgress::invalidateFrom($this->completedSteps, CheckoutStep::Delivery);
        $this->shipping_quote_key = '';
        $this->shipping_method_id = null;
    }

    public function updatedShippingSameAsBilling(): void
    {
        $this->completedSteps = CheckoutProgress::invalidateFrom($this->completedSteps, CheckoutStep::Delivery);
        $this->shipping_quote_key = '';
        $this->shipping_method_id = null;
    }

    public function placeOrder(
        PlaceOrder $placeOrder,
        CustomerRegistration $registration,
        CartService $cart,
        SaveCustomerAddress $saveAddress,
        CustomerPropertyService $properties,
        CartRequirementComposer $composer,
        CheckoutPaymentChoice $payments,
        CheckoutTotalsCalculator $totals,
        CheckoutValidation $validation,
    ): void {
        // Guest orders send mail to any address and open payment sessions, so every attempt counts.
        if ($this->throttled('place_order', [
            'checkout-place:'.CheckoutGuards::visitorKey() => [10, 60],
            'checkout-place-ip:'.request()->ip() => [max(1, (int) config('agovena.security.checkout_ip_limit_per_hour', 60)), 3600],
        ])) {
            return;
        }

        if ($registration->requiresAccountForCheckout() && ! Auth::check()) {
            session()->put('url.intended', route('storefront.checkout'));
            $this->redirect(route('login'), navigate: true);

            return;
        }

        if ($this->shipping_quote_key === '' && $this->shipping_method_id !== null && $this->shipping_method_id > 0) {
            $this->shipping_quote_key = 'method:'.$this->shipping_method_id;
        }

        $allowed = $payments->allowed($this->billing_country);
        $usingBalance = $this->payment_method === CheckoutPaymentChoice::ACCOUNT_BALANCE;
        if ($usingBalance) {
            $this->apply_credit = true;
        }

        $requirements = $composer->compose($cart);
        $requiresShipping = $requirements->requiresShipping();
        $requiresRenewalMode = $payments->requiresRenewalMode($cart);
        $checkoutProperties = $properties->nonAddressDefinitionsFor('checkout');
        $amountDue = $totals->estimatedAmountDue($cart->subtotal(), current_customer(), $this->apply_credit || $usingBalance);

        $refusal = $payments->refusal($usingBalance, $amountDue, $allowed);
        if ($refusal !== null) {
            $this->addError('payment_method', $refusal);

            return;
        }

        if ($requiresRenewalMode && $payments->refusesAutomaticRenewal($this->renewal_mode, $usingBalance, $this->payment_method)) {
            $this->addError('renewal_mode', __('storefront.errors.automatic_renewal_unavailable'));

            return;
        }

        $data = $this->validate($validation->placeOrderRules(
            $payments->rules($usingBalance, $amountDue, $allowed),
            $checkoutProperties,
            $requiresRenewalMode,
            $requiresShipping,
            $this->shipping_same_as_billing,
        ), [], CheckoutValidation::attributes());

        $billing = CheckoutAddressFields::billingData($data);

        $shipping = null;
        $shippingSame = true;
        if ($requiresShipping) {
            $shippingSame = (bool) ($data['shipping_same_as_billing'] ?? true);
            if (! $shippingSame) {
                $shipping = CheckoutAddressFields::shippingData($data);
            }
        }

        /** @var Customer|null $customer */
        $customer = current_customer();
        if ($customer !== null && ($data['save_billing_address'] ?? false)) {
            $saveAddress->handle($customer, $billing, [
                'label' => __('customer.addresses.checkout_saved_label'),
                'is_default_billing' => true,
            ]);
        }

        $referralVisit = app(ReferralService::class)->visitFromCookie(
            request()->cookie(ReferralService::TRACKING_COOKIE),
        );

        $order = $placeOrder->handle([
            'customer_name' => $data['customer_name'],
            'customer_email' => $data['customer_email'],
            'idempotency_key' => $data['idempotency_key'],
            'payment_method' => $amountDue > 0 ? ($data['payment_method'] ?? $this->payment_method) : ($usingBalance ? CheckoutPaymentChoice::ACCOUNT_BALANCE : null),
            'customer_id' => current_customer()?->id,
            'billing' => $billing,
            'shipping' => $shipping,
            'shipping_same_as_billing' => $shippingSame,
            'shipping_method_id' => $requiresShipping ? $this->shipping_method_id : null,
            'shipping_quote_key' => $requiresShipping ? ($data['shipping_quote_key'] ?? $this->shipping_quote_key) : null,
            'discount_code' => $this->applied_coupon_code !== '' ? $this->applied_coupon_code : null,
            'apply_credit' => $usingBalance || (bool) ($data['apply_credit'] ?? false),
            'custom_properties' => [
                ...($data['propertyValues'] ?? $this->propertyValues),
                ...($requiresRenewalMode ? ['_agovena_renewal_mode' => $data['renewal_mode']] : []),
            ],
            'referral_code' => $referralVisit?->code?->code,
            'referral_visit_id' => $referralVisit?->id,
        ]);

        $next = app(CheckoutPaymentStart::class)->handle($order, (string) ($data['payment_method'] ?? $this->payment_method));
        if ($next['navigate']) {
            $this->redirect($next['url'], navigate: true);
        } else {
            $this->redirect($next['url']);
        }
    }

    public function applyCoupon(CartService $cart, DiscountApplicator $discounts): void
    {
        // Distinct refusal reasons make the coupon form an oracle for valid codes.
        if ($this->throttled('discount_code', ['checkout-coupon:'.CheckoutGuards::visitorKey() => [10, 60]])) {
            return;
        }

        $subtotal = $cart->subtotal();
        if ($subtotal === null) {
            return;
        }

        $applied = $discounts->apply($this->coupon_code, $subtotal, current_customer()?->id);
        $this->applied_coupon_code = $applied?->code->code ?? '';
        $this->coupon_code = $this->applied_coupon_code;
        $this->resetErrorBag('discount_code');
    }

    public function removeCoupon(): void
    {
        $this->coupon_code = '';
        $this->applied_coupon_code = '';
        $this->resetErrorBag('discount_code');
    }

    public function render(
        CartService $cart,
        ThemeManager $themes,
        CustomerRegistration $registration,
        CheckoutShippingQuotes $shippingQuotes,
        CheckoutTotalsCalculator $calculator,
        CheckoutPaymentChoice $payments,
        CartRequirementComposer $composer,
        CustomerPropertyService $properties,
        CheckoutFlow $flow,
    ): View {
        $theme = $themes->active();
        $lines = $cart->pricedLines();
        $automaticRenewalAvailable = $this->automaticRenewalAvailable($payments);
        $subtotal = $cart->subtotalOf($lines);
        $requirements = $composer->compose($cart);
        $requiresShipping = $requirements->requiresShipping();
        /** @var Customer|null $customer */
        $customer = current_customer();
        $creditBalance = $calculator->creditBalance($customer, $subtotal);

        $quotes = [];
        $shippingTotal = null;
        if ($requiresShipping && $subtotal !== null) {
            $quotes = $shippingQuotes->quotes($cart, CheckoutAddressFields::destination($this->all()), $subtotal);
            $selected = CheckoutShippingQuotes::select($quotes, $this->shipping_quote_key, $this->shipping_method_id);
            if ($selected !== null) {
                $this->shipping_quote_key = $selected->key();
                $shippingTotal = $selected->amount;
                $this->shipping_method_id = $selected->isCarrierQuote() ? null : $selected->methodId;
            }
        }

        $totals = $calculator->calculate(
            $subtotal,
            $shippingTotal,
            $this->applied_coupon_code,
            current_customer()?->id,
            $requiresShipping && ! $this->shipping_same_as_billing ? $this->shipping_country : $this->billing_country,
            $this->apply_credit || $this->payment_method === CheckoutPaymentChoice::ACCOUNT_BALANCE,
            $creditBalance,
        );

        $currentStep = $this->resolvedStep($flow, $requirements);
        if ($this->step !== $currentStep->value) {
            $this->step = $currentStep->value;
        }
        if (! $flow->canVisit($requirements, $currentStep, $this->completedSteps) && $currentStep !== CheckoutStep::Details) {
            $currentStep = CheckoutProgress::firstOpenStep($flow, $requirements, $this->completedSteps);
            $this->step = $currentStep->value;
        }

        $nextStep = $flow->next($requirements, $currentStep);

        return view($theme->view('checkout.index'), [
            'lines' => $lines,
            'subtotal' => $subtotal,
            'shippingQuotes' => $quotes,
            'shippingTotal' => $shippingTotal,
            'discountTotal' => $totals->discountTotal,
            'taxTotal' => $totals->taxTotal,
            'orderTotal' => $totals->orderTotal,
            'creditTotal' => $totals->creditTotal,
            'amountDue' => $totals->amountDue,
            'theme' => $theme,
            'paymentOptions' => app(AvailablePaymentMethods::class)->options($this->billing_country),

            'customerLoggedIn' => Auth::check(),
            'registrationEnabled' => $registration->allowsRegistration(),
            'requiresShipping' => $requiresShipping,
            'requiresRenewalMode' => $payments->requiresRenewalMode($cart),
            'automaticRenewalAvailable' => $automaticRenewalAvailable,
            'requiresCustomProperties' => $requirements->has(CartRequirement::CustomProperties),
            'propertyDefinitions' => $properties->nonAddressDefinitionsFor('checkout'),
            'actor' => 'customer',
            'pricesIncludeTax' => $totals->pricesIncludeTax,
            'creditBalance' => $creditBalance,
            'currentStep' => $currentStep,
            'orderErrors' => CheckoutGuards::unattachedErrors($this->getErrorBag()),
            'progressItems' => $flow->progress($requirements, $currentStep, $this->completedSteps),
            'nextStep' => $nextStep,
            'countryOptions' => CheckoutCountries::options(),
            'primaryActionLabel' => $payments->primaryActionLabel($currentStep, $nextStep, $totals->amountDue, $this->payment_method),
            'savedAddresses' => $customer?->addresses()->orderByDesc('is_default_billing')->orderBy('id')->get() ?? collect(),
            'addressAutocompleteEnabled' => app(AddressAutocomplete::class)->enabled() || ($customer !== null && $customer->addresses()->exists()),
        ])->layout($theme->view('layouts.checkout'), [
            'title' => __('storefront.checkout.title'),
            'theme' => $theme,
        ]);
    }

    /**
     * Automatic renewal is only offered while the chosen payment method can charge again (or
     * manages the subscription itself). Otherwise the choice falls back to manual, so a store
     * whose methods cannot recur never shows an option the customer has to undo.
     */
    private function automaticRenewalAvailable(CheckoutPaymentChoice $payments): bool
    {
        $usingBalance = $this->payment_method === CheckoutPaymentChoice::ACCOUNT_BALANCE;
        $available = ! $payments->refusesAutomaticRenewal('automatic', $usingBalance, $this->payment_method);
        if (! $available && $this->renewal_mode === 'automatic') {
            $this->renewal_mode = 'manual';
        }

        return $available;
    }

    /**
     * Counts one attempt against every limiter, or refuses it with a visible error when
     * one of them is exhausted.
     *
     * @param  array<string, array{int, int}>  $limits  key => [max attempts, decay seconds]
     */
    private function throttled(string $errorKey, array $limits): bool
    {
        $refusal = CheckoutGuards::throttle($limits);
        if ($refusal === null) {
            return false;
        }

        $this->addError($errorKey, $refusal);

        return true;
    }

    /**
     * Writes billing_* and shipping_* fields in the given order.
     *
     * @param  array<string, string|bool>  $fields
     */
    private function assign(array $fields): void
    {
        foreach ($fields as $property => $value) {
            $this->{$property} = $value;
        }
    }

    private function synchronizePaymentMethodWithBillingCountry(): void
    {
        $this->payment_method = app(CheckoutPaymentChoice::class)->forBillingCountry($this->payment_method, $this->billing_country);
    }

    private function applySavedAddressToShipping(int $addressId): void
    {
        $customer = current_customer();
        if ($customer === null) {
            return;
        }

        $address = $customer->addresses()->whereKey($addressId)->first();
        if ($address === null) {
            return;
        }

        $this->assign(CheckoutAddressFields::shippingFromAddress($address));
    }

    private function resolvedStep(CheckoutFlow $flow, CartRequirements $requirements): CheckoutStep
    {
        return $flow->resolve($requirements, $this->step);
    }

    /**
     * @return array<string, mixed>
     */
    private function rulesForStep(CheckoutStep $step, CustomerPropertyService $properties): array
    {
        return (new CheckoutValidation($properties))->rulesForStep($step, $this->shipping_same_as_billing);
    }
}
