<div class="store-account">
    @include('theme::account.partials.nav', ['accountSection' => 'profile'])

    <section class="store-account__main store-account-panel">
        @include('theme::account.partials.page-header', [
            'trail' => [['label' => __('customer.addresses.heading')]],
            'title' => __('customer.addresses.heading'),
            'lede' => __('customer.addresses.lede'),
            'icon' => 'map-pin',
        ])

        <x-ag.card id="addresses">
            <x-ag.card.content>
                @include('theme::account.partials.addresses-panel')
            </x-ag.card.content>
        </x-ag.card>
    </section>
</div>
