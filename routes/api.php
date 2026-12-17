<?php

declare(strict_types=1);

use App\Agovena\Api\ApiTokenAbilities;
use App\Agovena\Api\OpenApiDocument;
use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\Admin\ActivityController as AdminActivityController;
use App\Http\Controllers\Api\V1\Admin\CategoriesController as AdminCategoriesController;
use App\Http\Controllers\Api\V1\Admin\CreditNotesController as AdminCreditNotesController;
use App\Http\Controllers\Api\V1\Admin\CurrenciesController as AdminCurrenciesController;
use App\Http\Controllers\Api\V1\Admin\CustomerAccountController as AdminCustomerAccountController;
use App\Http\Controllers\Api\V1\Admin\CustomersController as AdminCustomersController;
use App\Http\Controllers\Api\V1\Admin\DebitNotesController as AdminDebitNotesController;
use App\Http\Controllers\Api\V1\Admin\DiscountsController as AdminDiscountsController;
use App\Http\Controllers\Api\V1\Admin\FulfilmentController as AdminFulfilmentController;
use App\Http\Controllers\Api\V1\Admin\InvoiceDocumentsController as AdminInvoiceDocumentsController;
use App\Http\Controllers\Api\V1\Admin\InvoicesController as AdminInvoicesController;
use App\Http\Controllers\Api\V1\Admin\MenusController as AdminMenusController;
use App\Http\Controllers\Api\V1\Admin\OrderInvoicesController as AdminOrderInvoicesController;
use App\Http\Controllers\Api\V1\Admin\OrdersController as AdminOrdersController;
use App\Http\Controllers\Api\V1\Admin\PagesController as AdminPagesController;
use App\Http\Controllers\Api\V1\Admin\PlanChangesController as AdminPlanChangesController;
use App\Http\Controllers\Api\V1\Admin\ProductCapabilitiesController as AdminProductCapabilitiesController;
use App\Http\Controllers\Api\V1\Admin\ProductMediaController as AdminProductMediaController;
use App\Http\Controllers\Api\V1\Admin\ProductsController as AdminProductsController;
use App\Http\Controllers\Api\V1\Admin\ReferralCodesController as AdminReferralCodesController;
use App\Http\Controllers\Api\V1\Admin\ReturnActionsController as AdminReturnActionsController;
use App\Http\Controllers\Api\V1\Admin\RolesController as AdminRolesController;
use App\Http\Controllers\Api\V1\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Api\V1\Admin\ShipmentActionsController as AdminShipmentActionsController;
use App\Http\Controllers\Api\V1\Admin\SubscriptionActionsController as AdminSubscriptionActionsController;
use App\Http\Controllers\Api\V1\Admin\SubscriptionsController as AdminSubscriptionsController;
use App\Http\Controllers\Api\V1\Admin\SupportTicketsController as AdminSupportTicketsController;
use App\Http\Controllers\Api\V1\Admin\TaxRatesController as AdminTaxRatesController;
use App\Http\Controllers\Api\V1\Admin\UsersController as AdminUsersController;
use App\Http\Controllers\Api\V1\Admin\WebhooksController as AdminWebhooksController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\CheckoutController;
use App\Http\Controllers\Api\V1\CommerceController;
use App\Http\Controllers\Api\V1\TokenController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('v1.')->group(function (): void {
    Route::get('/openapi.json', fn (OpenApiDocument $document) => response()->json($document->toArray()))
        ->name('openapi');

    Route::middleware('throttle:api-catalog')->group(function (): void {
        Route::get('/products', [CatalogController::class, 'products'])->name('products.index');
        Route::get('/products/{slug}', [CatalogController::class, 'product'])->name('products.show');
        Route::get('/categories', [CatalogController::class, 'categories'])->name('categories.index');
        Route::get('/categories/{slug}', [CatalogController::class, 'category'])->name('categories.show');
        Route::get('/search', [CatalogController::class, 'search'])->name('search');
    });

    Route::middleware('throttle:api-auth')->group(function (): void {
        Route::post('/auth/tokens', [TokenController::class, 'store'])->name('auth.tokens.store');
    });

    Route::middleware('throttle:api')->group(function (): void {
        Route::get('/cart', [AccountController::class, 'cart'])->name('cart.show');
        Route::post('/cart', [AccountController::class, 'addToCart'])->name('cart.add');
        Route::patch('/cart/{lineKey}', [AccountController::class, 'updateCartLine'])->name('cart.update');
        Route::delete('/cart/{lineKey}', [AccountController::class, 'removeCartLine'])->name('cart.remove');
        Route::get('/checkout/requirements', [CheckoutController::class, 'requirements'])->name('checkout.requirements');
    });

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
        Route::middleware('api.ability:'.ApiTokenAbilities::ACCOUNT_READ)->get('/me', [TokenController::class, 'me'])->name('me.show');
        Route::middleware('api.ability:'.ApiTokenAbilities::ACCOUNT_UPDATE)->patch('/me', [TokenController::class, 'updateMe'])->name('me.update');
        Route::middleware('api.ability:'.ApiTokenAbilities::TOKENS_REVOKE)->delete('/auth/tokens', [TokenController::class, 'destroy'])->name('auth.tokens.destroy');

        Route::middleware('api.ability:'.ApiTokenAbilities::ADDRESSES_READ)->get('/addresses', [AccountController::class, 'addresses'])->name('addresses.index');
        Route::middleware('api.ability:'.ApiTokenAbilities::ADDRESSES_CREATE)->post('/addresses', [AccountController::class, 'storeAddress'])->name('addresses.store');
        Route::middleware('api.ability:'.ApiTokenAbilities::ADDRESSES_UPDATE)->patch('/addresses/{address}', [AccountController::class, 'updateAddress'])->name('addresses.update');
        Route::middleware('api.ability:'.ApiTokenAbilities::ADDRESSES_DELETE)->delete('/addresses/{address}', [AccountController::class, 'destroyAddress'])->name('addresses.destroy');

        Route::middleware('api.ability:'.ApiTokenAbilities::ORDERS_READ)->get('/orders', [CommerceController::class, 'orders'])->name('orders.index');
        Route::middleware('api.ability:'.ApiTokenAbilities::ORDERS_READ)->get('/orders/{order}', [CommerceController::class, 'order'])->name('orders.show');
        Route::middleware('api.ability:'.ApiTokenAbilities::INVOICES_READ)->get('/invoices', [CommerceController::class, 'invoices'])->name('invoices.index');
        Route::middleware('api.ability:'.ApiTokenAbilities::INVOICES_READ)->get('/invoices/{invoice}', [CommerceController::class, 'invoice'])->name('invoices.show');
        Route::middleware('api.ability:'.ApiTokenAbilities::INVOICES_READ)->get('/invoices/{invoice}/pdf', [CommerceController::class, 'invoicePdf'])->name('invoices.pdf');
        Route::middleware('api.ability:'.ApiTokenAbilities::CREDIT_NOTES_READ)->get('/credit-notes', [CommerceController::class, 'creditNotes'])->name('credit-notes.index');
        Route::middleware('api.ability:'.ApiTokenAbilities::CREDIT_NOTES_READ)->get('/credit-notes/{creditNote}', [CommerceController::class, 'creditNote'])->name('credit-notes.show');
        Route::middleware('api.ability:'.ApiTokenAbilities::CREDIT_NOTES_READ)->get('/credit-notes/{creditNote}/pdf', [CommerceController::class, 'creditNotePdf'])->name('credit-notes.pdf');
        Route::middleware('api.ability:'.ApiTokenAbilities::TICKETS_READ)->get('/support-tickets', [CommerceController::class, 'tickets'])->name('support-tickets.index');
        Route::middleware('api.ability:'.ApiTokenAbilities::TICKETS_CREATE)->post('/support-tickets', [CommerceController::class, 'createTicket'])->name('support-tickets.store');
        Route::middleware('api.ability:'.ApiTokenAbilities::TICKETS_READ)->get('/support-tickets/{ticket}', [CommerceController::class, 'ticket'])->name('support-tickets.show');
        Route::middleware('api.ability:'.ApiTokenAbilities::TICKETS_REPLY)->post('/support-tickets/{ticket}/messages', [CommerceController::class, 'replyToTicket'])->name('support-tickets.reply');
    });

    Route::middleware(['auth:sanctum', 'throttle:api-sensitive'])->group(function (): void {
        Route::middleware('api.ability:'.ApiTokenAbilities::ORDERS_CREATE)->post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');
        Route::middleware('api.ability:'.ApiTokenAbilities::ORDERS_PAY)->post('/orders/{order}/pay', [CheckoutController::class, 'pay'])->name('orders.pay');
    });

    /*
     * Management API. Every route needs a staff token whose abilities include the
     * named permission AND a staff user who holds that permission (api.permission).
     */
    Route::prefix('admin')->name('admin.')->middleware(['auth:sanctum', 'api.admin-session', 'throttle:api-admin', 'api.audit-sensitive'])->group(function (): void {
        Route::middleware('api.permission:products.view')->group(function (): void {
            Route::get('/products', [AdminProductsController::class, 'index'])->name('products.index');
            Route::get('/products/{product}', [AdminProductsController::class, 'show'])->name('products.show');
        });
        Route::middleware('api.permission:products.create')->post('/products', [AdminProductsController::class, 'store'])->name('products.store');
        Route::middleware('api.permission:products.update')->group(function (): void {
            Route::patch('/products/{product}', [AdminProductsController::class, 'update'])->name('products.update');
            Route::patch('/products/{product}/status', [AdminProductsController::class, 'updateStatus'])->name('products.status');
            Route::patch('/products/{product}/prices', [AdminProductMediaController::class, 'updatePrices'])->name('products.prices');
            Route::post('/products/{product}/images', [AdminProductMediaController::class, 'storeImages'])->name('products.images.store');
            Route::patch('/products/{product}/images/{image}', [AdminProductMediaController::class, 'updateImage'])->whereNumber('image')->name('products.images.update');
            Route::delete('/products/{product}/images/{image}', [AdminProductMediaController::class, 'destroyImage'])->whereNumber('image')->name('products.images.destroy');
        });
        Route::middleware('api.permission:products.delete')->delete('/products/{product}', [AdminProductsController::class, 'destroy'])->name('products.destroy');

        Route::middleware('api.permission:categories.view')->group(function (): void {
            Route::get('/categories', [AdminCategoriesController::class, 'index'])->name('categories.index');
            Route::get('/categories/{category}', [AdminCategoriesController::class, 'show'])->name('categories.show');
        });
        Route::middleware('api.permission:categories.create')->post('/categories', [AdminCategoriesController::class, 'store'])->name('categories.store');
        Route::middleware('api.permission:categories.update')->patch('/categories/{category}', [AdminCategoriesController::class, 'update'])->name('categories.update');
        Route::middleware('api.permission:categories.delete')->delete('/categories/{category}', [AdminCategoriesController::class, 'destroy'])->name('categories.destroy');

        Route::middleware('api.permission:customers.view')->group(function (): void {
            Route::get('/customers', [AdminCustomersController::class, 'index'])->name('customers.index');
            Route::get('/customers/{customer}', [AdminCustomersController::class, 'show'])->name('customers.show');
        });
        Route::middleware('api.permission:customers.manage')->group(function (): void {
            Route::post('/customers', [AdminCustomersController::class, 'store'])->name('customers.store');
            Route::patch('/customers/{customer}', [AdminCustomersController::class, 'update'])->name('customers.update');
        });

        Route::middleware('api.permission:orders.view')->group(function (): void {
            Route::get('/orders', [AdminOrdersController::class, 'index'])->name('orders.index');
            Route::get('/orders/{order}', [AdminOrdersController::class, 'show'])->name('orders.show');
        });
        Route::middleware('api.permission:orders.create')->post('/orders', [AdminOrdersController::class, 'store'])->name('orders.store');
        Route::middleware('api.permission:orders.update')->group(function (): void {
            Route::patch('/orders/{order}', [AdminOrdersController::class, 'update'])->name('orders.update');
            Route::post('/orders/{order}/customer', [AdminOrdersController::class, 'changeCustomer'])->name('orders.customer');
        });
        Route::middleware('api.permission:payments.record')->post('/orders/{order}/payments', [AdminOrdersController::class, 'recordPayment'])->name('orders.payments.store');
        Route::middleware('api.permission:payments.refund')->post('/orders/{order}/refunds', [AdminOrdersController::class, 'refund'])->name('orders.refunds.store');
        Route::middleware('api.permission:invoices.manage')->group(function (): void {
            Route::post('/orders/{order}/invoice', [AdminOrderInvoicesController::class, 'issue'])->name('orders.invoice.issue');
            Route::post('/orders/{order}/invoice/reissue', [AdminOrderInvoicesController::class, 'reissue'])->name('orders.invoice.reissue');
            Route::post('/orders/{order}/invoices', [AdminOrderInvoicesController::class, 'link'])->name('orders.invoices.link');
            Route::delete('/orders/{order}/invoices/{invoice}', [AdminOrderInvoicesController::class, 'unlink'])->name('orders.invoices.unlink');
        });
        Route::middleware('api.permission:orders.cancel,invoices.void')->post('/orders/{order}/cancel', [AdminOrdersController::class, 'cancel'])->name('orders.cancel');
        Route::middleware('api.permission:orders.delete')->delete('/orders/{order}', [AdminOrdersController::class, 'destroy'])->name('orders.destroy');

        Route::middleware('api.permission:invoices.view')->group(function (): void {
            Route::get('/invoices', [AdminInvoicesController::class, 'index'])->name('invoices.index');
            Route::get('/invoices/{invoice}', [AdminInvoicesController::class, 'show'])->name('invoices.show');
            Route::get('/invoices/{invoice}/pdf', [AdminInvoicesController::class, 'pdf'])->name('invoices.pdf');
        });
        Route::middleware('api.permission:invoices.void')->post('/invoices/{invoice}/void', [AdminInvoicesController::class, 'void'])->name('invoices.void');
        Route::middleware('api.permission:invoices.delete')->delete('/invoices/{invoice}', [AdminInvoicesController::class, 'destroy'])->name('invoices.destroy');

        Route::middleware('api.permission:invoices.view')->group(function (): void {
            Route::get('/credit-notes', [AdminCreditNotesController::class, 'index'])->name('credit-notes.index');
            Route::get('/credit-notes/{creditNote}', [AdminCreditNotesController::class, 'show'])->name('credit-notes.show');
            Route::get('/credit-notes/{creditNote}/pdf', [AdminCreditNotesController::class, 'pdf'])->name('credit-notes.pdf');
        });
        Route::middleware('api.permission:invoices.credit')->post('/invoices/{invoice}/credit-notes', [AdminInvoiceDocumentsController::class, 'creditNote'])->name('invoices.credit-notes.store');
        Route::middleware('api.permission:invoices.debit')->post('/invoices/{invoice}/debit-notes', [AdminInvoiceDocumentsController::class, 'debitNote'])->name('invoices.debit-notes.store');
        Route::middleware('api.permission:invoices.view')->group(function (): void {
            Route::get('/debit-notes', [AdminDebitNotesController::class, 'index'])->name('debit-notes.index');
            Route::get('/debit-notes/{debitNote}', [AdminDebitNotesController::class, 'show'])->name('debit-notes.show');
            Route::get('/debit-notes/{debitNote}/pdf', [AdminDebitNotesController::class, 'pdf'])->name('debit-notes.pdf');
        });

        Route::middleware('api.permission:discounts.view')->group(function (): void {
            Route::get('/discounts', [AdminDiscountsController::class, 'index'])->name('discounts.index');
            Route::get('/discounts/{discount}', [AdminDiscountsController::class, 'show'])->name('discounts.show');
        });
        Route::middleware('api.permission:discounts.manage')->group(function (): void {
            Route::post('/discounts', [AdminDiscountsController::class, 'store'])->name('discounts.store');
            Route::patch('/discounts/{discount}', [AdminDiscountsController::class, 'update'])->name('discounts.update');
            Route::delete('/discounts/{discount}', [AdminDiscountsController::class, 'destroy'])->name('discounts.destroy');
        });

        Route::middleware('api.permission:tickets.view')->group(function (): void {
            Route::get('/support-tickets', [AdminSupportTicketsController::class, 'index'])->name('support-tickets.index');
            Route::get('/support-tickets/{ticket}', [AdminSupportTicketsController::class, 'show'])->name('support-tickets.show');
        });
        Route::middleware('api.permission:tickets.manage')->group(function (): void {
            Route::post('/support-tickets/{ticket}/messages', [AdminSupportTicketsController::class, 'reply'])->name('support-tickets.reply');
            Route::patch('/support-tickets/{ticket}', [AdminSupportTicketsController::class, 'update'])->name('support-tickets.update');
        });

        Route::middleware('api.permission:webhooks.view')->group(function (): void {
            Route::get('/webhooks', [AdminWebhooksController::class, 'index'])->name('webhooks.index');
            Route::get('/webhooks/events', [AdminWebhooksController::class, 'events'])->name('webhooks.events');
            Route::get('/webhooks/{webhook}', [AdminWebhooksController::class, 'show'])->name('webhooks.show');
            Route::get('/webhooks/{webhook}/deliveries', [AdminWebhooksController::class, 'deliveries'])->name('webhooks.deliveries');
        });
        Route::middleware('api.permission:webhooks.manage')->group(function (): void {
            Route::post('/webhooks', [AdminWebhooksController::class, 'store'])->name('webhooks.store');
            Route::patch('/webhooks/{webhook}', [AdminWebhooksController::class, 'update'])->name('webhooks.update');
            Route::delete('/webhooks/{webhook}', [AdminWebhooksController::class, 'destroy'])->name('webhooks.destroy');
            Route::post('/webhooks/{webhook}/test', [AdminWebhooksController::class, 'test'])->name('webhooks.test');
        });

        Route::middleware('api.permission:settings.view')->group(function (): void {
            Route::get('/settings/store', [AdminSettingsController::class, 'store'])->name('settings.store');
            Route::get('/settings/groups', [AdminSettingsController::class, 'groups'])->name('settings.groups.index');
            Route::get('/settings/groups/{group}', [AdminSettingsController::class, 'show'])->name('settings.groups.show');
        });
        Route::middleware('api.permission:settings.update')->patch('/settings/groups/{group}', [AdminSettingsController::class, 'update'])->name('settings.groups.update');

        Route::middleware('api.permission:currencies.view')->group(function (): void {
            Route::get('/currencies', [AdminCurrenciesController::class, 'index'])->name('currencies.index');
            Route::get('/currencies/{currency}', [AdminCurrenciesController::class, 'show'])->name('currencies.show');
        });
        Route::middleware('api.permission:currencies.create')->post('/currencies', [AdminCurrenciesController::class, 'store'])->name('currencies.store');
        Route::middleware('api.permission:currencies.update')->patch('/currencies/{currency}', [AdminCurrenciesController::class, 'update'])->name('currencies.update');

        Route::middleware('api.permission:taxes.view')->group(function (): void {
            Route::get('/tax-rates', [AdminTaxRatesController::class, 'index'])->name('tax-rates.index');
            Route::get('/tax-rates/{taxRate}', [AdminTaxRatesController::class, 'show'])->name('tax-rates.show');
        });
        Route::middleware('api.permission:taxes.manage')->group(function (): void {
            Route::post('/tax-rates', [AdminTaxRatesController::class, 'store'])->name('tax-rates.store');
            Route::patch('/tax-rates/{taxRate}', [AdminTaxRatesController::class, 'update'])->name('tax-rates.update');
            Route::delete('/tax-rates/{taxRate}', [AdminTaxRatesController::class, 'destroy'])->name('tax-rates.destroy');
        });

        /*
         * Content and configuration: pages, navigation menus, product capabilities and
         * currency actions. Each route reuses the Core action the Admin screen calls.
         */
        Route::middleware('api.permission:pages.view')->group(function (): void {
            Route::get('/pages', [AdminPagesController::class, 'index'])->name('pages.index');
            Route::get('/pages/{page}', [AdminPagesController::class, 'show'])->name('pages.show');
        });
        Route::middleware('api.permission:pages.manage')->group(function (): void {
            Route::post('/pages', [AdminPagesController::class, 'store'])->name('pages.store');
            Route::patch('/pages/{page}', [AdminPagesController::class, 'update'])->name('pages.update');
            Route::delete('/pages/{page}', [AdminPagesController::class, 'destroy'])->name('pages.destroy');
        });
        Route::middleware('api.permission:navigation.view')->group(function (): void {
            Route::get('/menus', [AdminMenusController::class, 'index'])->name('menus.index');
            Route::get('/menus/{handle}', [AdminMenusController::class, 'show'])->name('menus.show');
        });
        Route::middleware('api.permission:navigation.manage')->group(function (): void {
            Route::post('/menus/{handle}/items', [AdminMenusController::class, 'storeItem'])->name('menus.items.store');
            Route::post('/menus/{handle}/items/reorder', [AdminMenusController::class, 'reorder'])->name('menus.items.reorder');
            Route::patch('/menus/{handle}/items/{item}', [AdminMenusController::class, 'updateItem'])->whereNumber('item')->name('menus.items.update');
            Route::delete('/menus/{handle}/items/{item}', [AdminMenusController::class, 'destroyItem'])->whereNumber('item')->name('menus.items.destroy');
        });
        Route::middleware('api.permission:products.view')->get('/products/{product}/capabilities', [AdminProductCapabilitiesController::class, 'show'])->name('products.capabilities.show');
        Route::middleware('api.permission:products.update')->patch('/products/{product}/capabilities', [AdminProductCapabilitiesController::class, 'update'])->name('products.capabilities.update');
        Route::middleware('api.permission:currencies.update')->post('/currencies/sync-rates', [AdminCurrenciesController::class, 'syncRates'])->name('currencies.sync-rates');
        Route::middleware('api.permission:settings.update')->post('/currencies/{currency}/base', [AdminCurrenciesController::class, 'setAsBase'])->name('currencies.base');
        /* End of content and configuration routes. */

        Route::middleware('api.permission:users.view')->group(function (): void {
            Route::get('/users', [AdminUsersController::class, 'index'])->name('users.index');
            Route::get('/users/{user}', [AdminUsersController::class, 'show'])->name('users.show');
        });
        Route::middleware('api.permission:users.create')->post('/users', [AdminUsersController::class, 'store'])->name('users.store');
        Route::middleware('api.permission:users.update')->patch('/users/{user}', [AdminUsersController::class, 'update'])->name('users.update');

        Route::middleware('api.permission:roles.view')->group(function (): void {
            Route::get('/roles', [AdminRolesController::class, 'index'])->name('roles.index');
            Route::get('/roles/{role}', [AdminRolesController::class, 'show'])->whereNumber('role')->name('roles.show');
        });
        Route::middleware('api.permission:roles.create')->post('/roles', [AdminRolesController::class, 'store'])->name('roles.store');
        Route::middleware('api.permission:roles.update')->patch('/roles/{role}', [AdminRolesController::class, 'update'])->whereNumber('role')->name('roles.update');
        Route::middleware('api.permission:roles.delete')->delete('/roles/{role}', [AdminRolesController::class, 'destroy'])->whereNumber('role')->name('roles.destroy');

        Route::middleware('api.permission:subscriptions.view')->group(function (): void {
            Route::get('/subscriptions', [AdminSubscriptionsController::class, 'index'])->name('subscriptions.index');
            Route::get('/subscriptions/{subscription}', [AdminSubscriptionsController::class, 'show'])->name('subscriptions.show');
        });
        Route::middleware('api.permission:returns.view')->group(function (): void {
            Route::get('/returns', [AdminFulfilmentController::class, 'returns'])->name('returns.index');
            Route::get('/returns/{returnRequest}', [AdminFulfilmentController::class, 'showReturn'])->name('returns.show');
        });
        Route::middleware('api.permission:shipping.view')->group(function (): void {
            Route::get('/shipments', [AdminFulfilmentController::class, 'shipments'])->name('shipments.index');
            Route::get('/shipments/{shipment}', [AdminFulfilmentController::class, 'showShipment'])->name('shipments.show');
        });
        Route::middleware('api.permission:plan-changes.view')->get('/plan-changes', [AdminActivityController::class, 'planChanges'])->name('plan-changes.index');
        Route::middleware('api.permission:audit.view')->group(function (): void {
            Route::get('/audit-logs', [AdminActivityController::class, 'auditLogs'])->name('audit-logs.index');
            Route::get('/audit-logs/{auditLog}', [AdminActivityController::class, 'auditLog'])->name('audit-logs.show');
        });
        Route::middleware('api.permission:referrals.view')->group(function (): void {
            Route::get('/referrals', [AdminActivityController::class, 'referrals'])->name('referrals.index');
            Route::get('/referral-codes', [AdminActivityController::class, 'referralCodes'])->name('referral-codes.index');
        });

        /*
         * Commerce writes: returns, shipments, subscriptions, plan changes, referral codes,
         * customer account actions and invoice edits. Same Core actions as Admin.
         */
        Route::middleware('api.permission:returns.manage')->group(function (): void {
            Route::patch('/returns/{returnRequest}', [AdminReturnActionsController::class, 'update'])->name('returns.update');
            Route::post('/returns/{returnRequest}/approve', [AdminReturnActionsController::class, 'approve'])->name('returns.approve');
            Route::post('/returns/{returnRequest}/reject', [AdminReturnActionsController::class, 'reject'])->name('returns.reject');
            Route::post('/returns/{returnRequest}/receive', [AdminReturnActionsController::class, 'receive'])->name('returns.receive');
            Route::post('/returns/{returnRequest}/restock', [AdminReturnActionsController::class, 'restock'])->name('returns.restock');
            Route::post('/returns/{returnRequest}/complete', [AdminReturnActionsController::class, 'complete'])->name('returns.complete');
        });
        Route::middleware('api.permission:shipping.manage')->group(function (): void {
            Route::post('/shipments/{shipment}/process', [AdminShipmentActionsController::class, 'process'])->name('shipments.process');
            Route::post('/shipments/{shipment}/ship', [AdminShipmentActionsController::class, 'ship'])->name('shipments.ship');
            Route::post('/shipments/{shipment}/deliver', [AdminShipmentActionsController::class, 'deliver'])->name('shipments.deliver');
            Route::post('/shipments/{shipment}/cancel', [AdminShipmentActionsController::class, 'cancel'])->name('shipments.cancel');
            Route::patch('/shipments/{shipment}/tracking', [AdminShipmentActionsController::class, 'tracking'])->name('shipments.tracking');
            Route::post('/shipments/{shipment}/carrier-shipment', [AdminShipmentActionsController::class, 'carrierShipment'])->name('shipments.carrier');
            Route::post('/shipments/{shipment}/sync-tracking', [AdminShipmentActionsController::class, 'syncTracking'])->name('shipments.sync-tracking');
        });
        Route::middleware('api.permission:subscriptions.manage')->group(function (): void {
            Route::post('/subscriptions/{subscription}/cancel', [AdminSubscriptionActionsController::class, 'cancel'])->name('subscriptions.cancel');
            Route::post('/subscriptions/{subscription}/resume', [AdminSubscriptionActionsController::class, 'resume'])->name('subscriptions.resume');
            Route::post('/subscriptions/{subscription}/past-due', [AdminSubscriptionActionsController::class, 'markPastDue'])->name('subscriptions.past-due');
            Route::post('/subscriptions/{subscription}/renewals', [AdminSubscriptionActionsController::class, 'renew'])->name('subscriptions.renewals.store');
        });
        Route::middleware('api.permission:plan-changes.manage')->group(function (): void {
            Route::post('/plan-changes', [AdminPlanChangesController::class, 'store'])->name('plan-changes.store');
            Route::delete('/plan-changes/{planChange}', [AdminPlanChangesController::class, 'destroy'])->name('plan-changes.destroy');
        });
        Route::middleware('api.permission:referrals.manage')->group(function (): void {
            Route::post('/referral-codes', [AdminReferralCodesController::class, 'store'])->name('referral-codes.store');
            Route::patch('/referral-codes/{referralCode}', [AdminReferralCodesController::class, 'update'])->name('referral-codes.update');
            Route::post('/referrals/{referral}/approve', [AdminReferralCodesController::class, 'approve'])->name('referrals.approve');
            Route::post('/referrals/{referral}/reject', [AdminReferralCodesController::class, 'reject'])->name('referrals.reject');
        });
        Route::middleware('api.permission:customers.manage')->group(function (): void {
            Route::post('/customers/{customer}/credit-adjustments', [AdminCustomerAccountController::class, 'adjustCredit'])->name('customers.credit-adjustments.store');
            Route::post('/customers/{customer}/password-reset', [AdminCustomerAccountController::class, 'sendPasswordReset'])->name('customers.password-reset');
            Route::post('/customers/{customer}/two-factor/disable', [AdminCustomerAccountController::class, 'disableTwoFactor'])->name('customers.two-factor.disable');
            Route::post('/customers/{customer}/email-verification', [AdminCustomerAccountController::class, 'emailVerification'])->name('customers.email-verification');
            Route::post('/customers/{customer}/anonymize', [AdminCustomerAccountController::class, 'anonymize'])->name('customers.anonymize');
            Route::delete('/customers/{customer}', [AdminCustomerAccountController::class, 'destroy'])->name('customers.destroy');
        });
        Route::middleware('api.permission:invoices.update')->patch('/invoices/{invoice}', [AdminInvoicesController::class, 'update'])->name('invoices.update');
    });
});
