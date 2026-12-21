<?php

use App\Agovena\Content\PageSlug;
use App\Http\Controllers\Admin\AuditExportController;
use App\Http\Controllers\Admin\DataExportController;
use App\Http\Controllers\Admin\PackageArtworkController;
use App\Http\Controllers\Admin\ThemePreviewController;
use App\Http\Controllers\Auth\OAuthController;
use App\Http\Controllers\CreditNoteDocumentController;
use App\Http\Controllers\Customer\EmailVerificationController;
use App\Http\Controllers\Customer\PushSubscriptionController;
use App\Http\Controllers\DebitNoteDocumentController;
use App\Http\Controllers\InvoiceDocumentController;
use App\Http\Controllers\Privacy\CookieConsentController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\Storefront\PreferencesController;
use App\Http\Controllers\Storefront\ReferralVisitController;
use App\Http\Controllers\Storefront\SearchSuggestController;
use App\Http\Controllers\Storefront\UnmatchedPathController;
use App\Http\Controllers\Support\TicketAttachmentDownloadController;
use App\Http\Controllers\Webhooks\PaymentWebhookController;
use App\Http\Middleware\RedirectIfInstalled;
use App\Http\Middleware\RequireSetupToken;
use App\Http\Middleware\SyncStaffPermissions;
use App\Livewire\Admin\Appearance\Customize as AppearanceCustomize;
use App\Livewire\Admin\Appearance\ThemesIndex as AppearanceThemes;
use App\Livewire\Admin\Audit\Index as AuditIndex;
use App\Livewire\Admin\Audit\Show as AuditShow;
use App\Livewire\Admin\Categories\Index as CategoriesIndex;
use App\Livewire\Admin\Content\PageForm as ContentPageForm;
use App\Livewire\Admin\Content\PagesIndex as ContentPages;
use App\Livewire\Admin\CreditNotes\Create as CreditNotesCreate;
use App\Livewire\Admin\CreditNotes\Show as CreditNotesShow;
use App\Livewire\Admin\Currencies\Index as CurrenciesIndex;
use App\Livewire\Admin\Customers\Index as CustomersIndex;
use App\Livewire\Admin\Customers\Properties as CustomerProperties;
use App\Livewire\Admin\Customers\Show as CustomersShow;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\DebitNotes\Create as DebitNotesCreate;
use App\Livewire\Admin\DebitNotes\Show as DebitNotesShow;
use App\Livewire\Admin\Discounts\Index as DiscountsIndex;
use App\Livewire\Admin\Exports\Index as ExportsIndex;
use App\Livewire\Admin\Extensions\Index as ExtensionsIndex;
use App\Livewire\Admin\Imports\Index as ImportsIndex;
use App\Livewire\Admin\Imports\Show as ImportsShow;
use App\Livewire\Admin\Invoices\Design as InvoicesDesign;
use App\Livewire\Admin\Invoices\Index as InvoicesIndex;
use App\Livewire\Admin\Invoices\Show as InvoicesShow;
use App\Livewire\Admin\Modules\Index as ModulesIndex;
use App\Livewire\Admin\Notifications\EmailLogIndex as NotificationsEmailLog;
use App\Livewire\Admin\Notifications\Index as NotificationTemplatesIndex;
use App\Livewire\Admin\Notifications\Templates as NotificationTemplatesForm;
use App\Livewire\Admin\Orders\Index as OrdersIndex;
use App\Livewire\Admin\Orders\Show as OrdersShow;
use App\Livewire\Admin\PlanChanges\Index as PlanChangesIndex;
use App\Livewire\Admin\Products\Create as ProductsCreate;
use App\Livewire\Admin\Products\Edit as ProductsEdit;
use App\Livewire\Admin\Products\Index as ProductsIndex;
use App\Livewire\Admin\Referrals\Index as AdminReferralsIndex;
use App\Livewire\Admin\Roles\Index as RolesIndex;
use App\Livewire\Admin\Settings\EditGroup as SettingsEditGroup;
use App\Livewire\Admin\Settings\Hub as SettingsHub;
use App\Livewire\Admin\System\ApiTokens as SystemApiTokens;
use App\Livewire\Admin\System\Backups as SystemBackups;
use App\Livewire\Admin\System\CronStatistics as SystemCronStatistics;
use App\Livewire\Admin\System\FailedJobs as SystemFailedJobs;
use App\Livewire\Admin\System\Maintenance as SystemMaintenance;
use App\Livewire\Admin\System\Updates as SystemUpdates;
use App\Livewire\Admin\Taxes\Index as TaxesIndex;
use App\Livewire\Admin\Tickets\Index as TicketsIndex;
use App\Livewire\Admin\Tickets\Show as TicketsShow;
use App\Livewire\Admin\Webhooks\Index as WebhooksIndex;
use App\Livewire\Auth\TwoFactorChallenge;
use App\Livewire\Customer\Account\Addresses as CustomerAddresses;
use App\Livewire\Customer\Account\CreditNoteShow as CustomerCreditNoteShow;
use App\Livewire\Customer\Account\Credits as CustomerCredits;
use App\Livewire\Customer\Account\Dashboard as CustomerDashboard;
use App\Livewire\Customer\Account\InvoiceShow as CustomerInvoiceShow;
use App\Livewire\Customer\Account\InvoicesIndex as CustomerInvoicesIndex;
use App\Livewire\Customer\Account\Notifications as CustomerNotifications;
use App\Livewire\Customer\Account\NotificationSettings as CustomerNotificationSettings;
use App\Livewire\Customer\Account\OrderShow as CustomerOrderShow;
use App\Livewire\Customer\Account\OrdersIndex as CustomerOrdersIndex;
use App\Livewire\Customer\Account\Profile as CustomerProfile;
use App\Livewire\Customer\Account\Security as CustomerSecurity;
use App\Livewire\Customer\Account\TicketCreate as CustomerTicketCreate;
use App\Livewire\Customer\Account\TicketShow as CustomerTicketShow;
use App\Livewire\Customer\Account\TicketsIndex as CustomerTicketsIndex;
use App\Livewire\Customer\Auth\ForgotPassword as CustomerForgotPassword;
use App\Livewire\Customer\Auth\Login as CustomerLogin;
use App\Livewire\Customer\Auth\Logout as CustomerLogout;
use App\Livewire\Customer\Auth\Register as CustomerRegister;
use App\Livewire\Customer\Auth\ResetPassword as CustomerResetPassword;
use App\Livewire\Customer\Auth\VerifyEmail as CustomerVerifyEmail;
use App\Livewire\Customer\Referrals\Index as CustomerReferralsIndex;
use App\Livewire\Installer\Wizard as InstallerWizard;
use App\Livewire\Storefront\CartPage;
use App\Livewire\Storefront\CatalogIndex;
use App\Livewire\Storefront\CategoriesIndex as StorefrontCategoriesIndex;
use App\Livewire\Storefront\CategoryShow;
use App\Livewire\Storefront\CheckoutPage;
use App\Livewire\Storefront\ContentPage;
use App\Livewire\Storefront\CookiePolicy;
use App\Livewire\Storefront\OrderConfirmation;
use App\Livewire\Storefront\PaymentStatusPage;
use App\Livewire\Storefront\ProductConfigure;
use App\Livewire\Storefront\ProductShow;
use Illuminate\Support\Facades\Route;

Route::middleware([RedirectIfInstalled::class, RequireSetupToken::class])->group(function (): void {
    Route::get('/install', InstallerWizard::class)->name('install');
});

Route::post('/preferences/consent', CookieConsentController::class)->name('privacy.consent');

Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');

Route::get('/sw.js', static function () {
    return response((string) file_get_contents(public_path('sw.js')), 200, [
        'Content-Type' => 'application/javascript',
        'Cache-Control' => 'no-cache',
    ]);
})->name('notifications.service-worker');

Route::get('/r/{code}', ReferralVisitController::class)
    ->where('code', '[A-Za-z0-9][A-Za-z0-9_-]{2,63}')
    ->name('referrals.visit');

Route::get('/cookies', CookiePolicy::class)->name('privacy.cookies');
Route::get('/', CatalogIndex::class)->name('storefront.home');
Route::post('/install/preferences/locale', [PreferencesController::class, 'installerLocale'])->name('installer.preferences.locale');
Route::post('/preferences/locale', [PreferencesController::class, 'locale'])->name('storefront.preferences.locale');
Route::post('/preferences/currency', [PreferencesController::class, 'currency'])->name('storefront.preferences.currency');
Route::get('/search/suggest', SearchSuggestController::class)
    ->name('storefront.search.suggest');
Route::get('/products/{slug}', ProductShow::class)->name('storefront.product');
Route::get('/products/{slug}/configure', ProductConfigure::class)->name('storefront.product.configure');
Route::get('/categories', StorefrontCategoriesIndex::class)->name('storefront.categories');
// {slug} holds the full category path (`parent/child`); the name stays `slug` so existing
// route('storefront.category', ['slug' => ...]) calls keep working. Older paths answer with a 301.
Route::get('/categories/{slug}', CategoryShow::class)->where('slug', '.+')->name('storefront.category');
Route::get('/cart', CartPage::class)->name('storefront.cart');
Route::get('/checkout', CheckoutPage::class)
    ->middleware(['abuse', 'throttle:checkout'])
    ->name('storefront.checkout');
Route::get('/orders/{order}/confirmation', OrderConfirmation::class)->name('storefront.order.confirmation');
Route::get('/orders/{order}/payment', PaymentStatusPage::class)->name('storefront.payment.status');

Route::post('/webhooks/payments/{gateway}', PaymentWebhookController::class)
    ->name('webhooks.payments');

Route::get('/oauth/{provider}/redirect', [OAuthController::class, 'redirect'])
    ->middleware(['abuse', 'throttle:oauth'])
    ->whereIn('provider', ['google', 'discord'])
    ->name('oauth.redirect');
Route::get('/oauth/{provider}/callback', [OAuthController::class, 'callback'])
    ->middleware(['abuse', 'throttle:oauth'])
    ->whereIn('provider', ['google', 'discord'])
    ->name('oauth.callback');

Route::middleware(['guest', 'abuse'])->group(function (): void {
    Route::get('/login', CustomerLogin::class)->name('login');
    Route::get('/login/two-factor', TwoFactorChallenge::class)->name('two-factor.challenge');
    Route::get('/register', CustomerRegister::class)->name('register');
    Route::get('/forgot-password', CustomerForgotPassword::class)->name('password.request');
    Route::get('/reset-password/{token}', CustomerResetPassword::class)->name('password.reset');

    Route::redirect('/account/login', '/login')->name('customer.login');
    Route::redirect('/account/register', '/register')->name('customer.register');
    Route::redirect('/account/forgot-password', '/forgot-password')->name('customer.password.request');
    Route::get('/account/reset-password/{token}', function (string $token) {
        return redirect()->route('password.reset', ['token' => $token, 'email' => request('email')]);
    })->name('customer.password.reset');
    Route::redirect('/admin/login', '/login')->name('admin.login');
});

Route::middleware(['auth', 'abuse'])->prefix('account')->name('customer.')->group(function (): void {
    Route::post('/logout', CustomerLogout::class)->name('logout');
    Route::get('/verify-email', CustomerVerifyEmail::class)->name('verification.notice');
    Route::get('/verify-email/{id}/{hash}', EmailVerificationController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::middleware('customer.verified')->group(function (): void {
        Route::get('/', CustomerDashboard::class)->name('account');
        Route::get('/orders', CustomerOrdersIndex::class)->name('orders.index');
        Route::get('/orders/{order}', CustomerOrderShow::class)->name('orders.show');
        Route::get('/invoices', CustomerInvoicesIndex::class)->name('invoices.index');
        Route::get('/invoices/{invoice}', CustomerInvoiceShow::class)->name('invoices.show');
        Route::get('/invoices/{invoice}/print', [InvoiceDocumentController::class, 'print'])->name('invoices.print');
        Route::get('/invoices/{invoice}/pdf', [InvoiceDocumentController::class, 'pdf'])->name('invoices.pdf');
        Route::get('/credit-notes/{creditNote}', CustomerCreditNoteShow::class)->name('credit-notes.show');
        Route::get('/credit-notes/{creditNote}/print', [CreditNoteDocumentController::class, 'print'])->name('credit-notes.print');
        Route::get('/credit-notes/{creditNote}/pdf', [CreditNoteDocumentController::class, 'pdf'])->name('credit-notes.pdf');
        Route::get('/addresses', CustomerAddresses::class)->name('addresses');
        Route::get('/profile', CustomerProfile::class)->name('profile');
        Route::get('/security', CustomerSecurity::class)->name('security');
        Route::get('/tickets', CustomerTicketsIndex::class)->name('tickets.index');
        Route::get('/tickets/create', CustomerTicketCreate::class)->name('tickets.create');
        Route::get('/tickets/{ticket}', CustomerTicketShow::class)->name('tickets.show');
        Route::get('/ticket-attachments/{attachment}', TicketAttachmentDownloadController::class)->name('ticket-attachments.download');
        Route::get('/credits', CustomerCredits::class)->name('credits');
        Route::get('/referrals', CustomerReferralsIndex::class)->name('referrals');
        Route::get('/notifications', CustomerNotifications::class)->name('notifications');
        Route::get('/settings/notifications', CustomerNotificationSettings::class)->name('notification-settings');
        Route::get('/notifications/push-config', [PushSubscriptionController::class, 'config'])->name('notifications.push-config');
        Route::post('/notifications/push-subscription', [PushSubscriptionController::class, 'store'])->name('notifications.push-subscription');
        Route::delete('/notifications/push-subscription', [PushSubscriptionController::class, 'destroy']);
    });
});

Route::middleware(['auth', 'abuse', SyncStaffPermissions::class, 'admin.access', 'admin.2fa'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/', Dashboard::class)->name('dashboard');
    Route::get('/products', ProductsIndex::class)->name('products.index');
    Route::get('/products/create', ProductsCreate::class)->name('products.create');
    Route::get('/products/{product}/edit', ProductsEdit::class)->name('products.edit');
    Route::get('/categories', CategoriesIndex::class)->name('categories.index');
    Route::get('/currencies', CurrenciesIndex::class)->name('currencies.index');
    Route::redirect('/users', '/admin/customers')->name('users.index');
    Route::get('/roles', RolesIndex::class)->name('roles.index');
    Route::redirect('/staff', '/admin/customers')->name('staff.index');
    Route::get('/orders', OrdersIndex::class)->name('orders.index');
    // Orders are edited on the order page; the old edit URL keeps working as a redirect.
    Route::redirect('/orders/{order}/edit', '/admin/orders/{order}')->name('orders.edit');
    Route::get('/orders/{order}', OrdersShow::class)->name('orders.show');
    Route::get('/invoices', InvoicesIndex::class)->name('invoices.index');
    Route::get('/invoices/design', InvoicesDesign::class)->name('invoices.design');
    // Invoices are corrected on the invoice page; the old edit URL keeps working as a redirect.
    Route::redirect('/invoices/{invoice}/edit', '/admin/invoices/{invoice}')->name('invoices.edit');
    Route::get('/invoices/{invoice}', InvoicesShow::class)->name('invoices.show');
    Route::get('/invoices/{invoice}/credit', CreditNotesCreate::class)->name('invoices.credit');
    Route::get('/invoices/{invoice}/print', [InvoiceDocumentController::class, 'print'])->name('invoices.print');
    Route::get('/invoices/{invoice}/pdf', [InvoiceDocumentController::class, 'pdf'])->name('invoices.pdf');
    Route::get('/credit-notes/{creditNote}', CreditNotesShow::class)->name('credit-notes.show');
    Route::get('/credit-notes/{creditNote}/print', [CreditNoteDocumentController::class, 'print'])->name('credit-notes.print');
    Route::get('/credit-notes/{creditNote}/pdf', [CreditNoteDocumentController::class, 'pdf'])->name('credit-notes.pdf');
    Route::get('/invoices/{invoice}/debit', DebitNotesCreate::class)->name('invoices.debit');
    Route::get('/debit-notes/{debitNote}', DebitNotesShow::class)->name('debit-notes.show');
    Route::get('/debit-notes/{debitNote}/print', [DebitNoteDocumentController::class, 'print'])->name('debit-notes.print');
    Route::get('/debit-notes/{debitNote}/pdf', [DebitNoteDocumentController::class, 'pdf'])->name('debit-notes.pdf');
    Route::get('/discounts', DiscountsIndex::class)->name('discounts.index');
    Route::get('/taxes', TaxesIndex::class)->name('taxes.index');
    Route::get('/plan-changes', PlanChangesIndex::class)->name('plan-changes.index');
    Route::get('/customers', CustomersIndex::class)->name('customers.index');
    Route::get('/customers/properties', CustomerProperties::class)->name('customers.properties');
    Route::get('/customers/{customer}', CustomersShow::class)->name('customers.show');
    Route::get('/tickets', TicketsIndex::class)->name('tickets.index');
    Route::get('/tickets/{ticket}', TicketsShow::class)->name('tickets.show');
    Route::get('/ticket-attachments/{attachment}', TicketAttachmentDownloadController::class)->name('ticket-attachments.download');
    Route::get('/audit', AuditIndex::class)->name('audit.index');
    Route::get('/audit/export', AuditExportController::class)->name('audit.export');
    Route::get('/audit/{auditLog}', AuditShow::class)->name('audit.show');
    Route::get('/email-log', NotificationsEmailLog::class)->name('email-log');
    Route::get('/failed-jobs', SystemFailedJobs::class)->name('failed-jobs');
    Route::get('/webhooks', WebhooksIndex::class)->name('webhooks.index');
    Route::get('/referrals', AdminReferralsIndex::class)->name('referrals.index');
    Route::get('/cron-statistics', SystemCronStatistics::class)->name('cron-statistics');
    Route::get('/backups', SystemBackups::class)->name('backups');
    Route::get('/exports', ExportsIndex::class)->name('exports.index');
    Route::get('/imports', ImportsIndex::class)->name('imports.index');
    Route::get('/imports/{import}', ImportsShow::class)->name('imports.show');
    Route::get('/exports/download', DataExportController::class)->name('exports.download');
    Route::get('/maintenance', SystemMaintenance::class)->name('maintenance');
    Route::get('/updates', SystemUpdates::class)->name('updates');
    Route::get('/api-tokens', SystemApiTokens::class)->name('api-tokens');
    Route::get('/notifications', NotificationTemplatesIndex::class)->name('notifications');
    Route::get('/notifications/create', NotificationTemplatesForm::class)->name('notifications.create');
    Route::get('/notifications/{key}/edit', NotificationTemplatesForm::class)->name('notifications.edit');
    Route::get('/modules', ModulesIndex::class)->name('modules.index');
    Route::get('/extensions', ExtensionsIndex::class)->name('extensions.index');
    Route::get('/packages/artwork/{kind}/{id}', PackageArtworkController::class)
        ->whereIn('kind', ['module', 'extension'])
        ->where('id', '[A-Za-z0-9][A-Za-z0-9._-]{0,127}')
        ->name('packages.artwork');
    Route::get('/settings', SettingsHub::class)->name('settings.index');
    Route::get('/settings/{group}', SettingsEditGroup::class)->name('settings.edit');
    Route::get('/appearance/themes', AppearanceThemes::class)->name('appearance.themes');
    Route::get('/appearance/themes/{id}/preview', ThemePreviewController::class)
        ->where('id', '[A-Za-z0-9][A-Za-z0-9._-]{0,127}')
        ->name('appearance.themes.preview');
    Route::get('/appearance/customize', AppearanceCustomize::class)->name('appearance.customize');
    Route::get('/appearance/pages', ContentPages::class)->name('appearance.pages');
    Route::get('/appearance/pages/create', ContentPageForm::class)->name('appearance.pages.create');
    Route::get('/appearance/pages/{page}/edit', ContentPageForm::class)->name('appearance.pages.edit');
    // Menus are edited inside the customizer's Header and Footer tabs; old links still arrive there.
    Route::permanentRedirect('/appearance/navigation', '/admin/appearance/customize?tab=header')->name('appearance.navigation');
});

Route::get('/{slug}', ContentPage::class)
    ->where('slug', PageSlug::ROUTE_PATTERN)
    ->name('storefront.page');

// Unmatched multi-segment paths never reach the web middleware otherwise, so their 404 would ignore the visitor's language.
Route::fallback(UnmatchedPathController::class)
    ->where('fallbackPlaceholder', '^(?!api(?:/|$)).*');
