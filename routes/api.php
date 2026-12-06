<?php

declare(strict_types=1);

use App\Agovena\Api\ApiTokenAbilities;
use App\Agovena\Api\OpenApiDocument;
use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\Admin\CategoriesController as AdminCategoriesController;
use App\Http\Controllers\Api\V1\Admin\CreditNotesController as AdminCreditNotesController;
use App\Http\Controllers\Api\V1\Admin\CustomersController as AdminCustomersController;
use App\Http\Controllers\Api\V1\Admin\DiscountsController as AdminDiscountsController;
use App\Http\Controllers\Api\V1\Admin\InvoicesController as AdminInvoicesController;
use App\Http\Controllers\Api\V1\Admin\OrdersController as AdminOrdersController;
use App\Http\Controllers\Api\V1\Admin\ProductsController as AdminProductsController;
use App\Http\Controllers\Api\V1\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Api\V1\Admin\SupportTicketsController as AdminSupportTicketsController;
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
    Route::prefix('admin')->name('admin.')->middleware(['auth:sanctum', 'throttle:api-admin'])->group(function (): void {
        Route::middleware('api.permission:products.view')->group(function (): void {
            Route::get('/products', [AdminProductsController::class, 'index'])->name('products.index');
            Route::get('/products/{product}', [AdminProductsController::class, 'show'])->name('products.show');
        });
        Route::middleware('api.permission:products.create')->post('/products', [AdminProductsController::class, 'store'])->name('products.store');
        Route::middleware('api.permission:products.update')->group(function (): void {
            Route::patch('/products/{product}', [AdminProductsController::class, 'update'])->name('products.update');
            Route::patch('/products/{product}/status', [AdminProductsController::class, 'updateStatus'])->name('products.status');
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
        Route::middleware('api.permission:payments.record')->post('/orders/{order}/payments', [AdminOrdersController::class, 'recordPayment'])->name('orders.payments.store');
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
        });
        Route::middleware('api.permission:webhooks.manage')->group(function (): void {
            Route::post('/webhooks', [AdminWebhooksController::class, 'store'])->name('webhooks.store');
            Route::patch('/webhooks/{webhook}', [AdminWebhooksController::class, 'update'])->name('webhooks.update');
            Route::delete('/webhooks/{webhook}', [AdminWebhooksController::class, 'destroy'])->name('webhooks.destroy');
        });

        Route::middleware('api.permission:settings.view')->get('/settings/store', [AdminSettingsController::class, 'store'])->name('settings.store');
    });
});
