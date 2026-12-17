<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform\Writers;

use App\Agovena\Customer\Properties\ReservedCustomerPropertyKeys;
use App\Agovena\Imports\Platform\ImportConflict;
use App\Agovena\Imports\Platform\WriteContext;
use App\Agovena\Imports\Platform\WrittenRecord;
use App\Agovena\Imports\Sources\SourceRecord;
use App\Enums\ProductOptionType;
use App\Enums\ProductStatus;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductCapability;
use App\Models\ProductCurrencyPrice;
use App\Models\ProductOption;
use App\Models\ProductOptionChoice;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Products arrive as drafts. A source product the merchant mapped to an existing Agovena product
 * links to it instead and is never touched by a rollback.
 */
final class ProductWriter implements RecordWriter
{
    private const INTERVALS = ['day', 'week', 'month', 'year'];

    public function entity(): string
    {
        return 'product';
    }

    public function write(SourceRecord $record, WriteContext $context): WrittenRecord
    {
        $links = $context->option('product_links', []);
        $linkedId = is_array($links) ? filter_var($links[$record->id] ?? null, FILTER_VALIDATE_INT) : false;
        if (is_int($linkedId) && $linkedId > 0) {
            if (! Product::query()->whereKey($linkedId)->exists()) {
                throw new InvalidArgumentException('The mapped Agovena product no longer exists.');
            }

            return new WrittenRecord(Product::class, $linkedId, linked: true);
        }

        $data = $record->data;
        $name = RecordValues::string($data, 'name', 'Product name');
        $price = RecordValues::int($data, 'price', 'Product price');
        $currency = RecordValues::currency($data, 'currency', 'Product currency');
        $sku = RecordValues::optionalString($data, 'sku');
        if ($sku !== null && Product::query()->where('sku', $sku)->exists()) {
            throw new ImportConflict('sku', 'A product with this SKU already exists.');
        }
        $categoryId = null;
        if ($context->references->filled($data['category'] ?? null)) {
            [, $categoryId] = $context->references->require('category', $data['category']);
        }

        $product = Product::query()->create([
            'name' => $name,
            'slug' => CategoryWriter::uniqueSlug('products', $name),
            'sku' => $sku,
            'description' => RecordValues::optionalString($data, 'description', 65535),
            'status' => ProductStatus::Draft,
            'price_amount' => $price,
            'currency' => $currency,
            'category_id' => $categoryId,
        ]);

        $warnings = [];
        foreach (RecordValues::list($data, 'prices', 'Product prices') as $row) {
            $rowCurrency = RecordValues::currency($row, 'currency', 'Product price currency');
            if ($rowCurrency === $currency) {
                continue;
            }
            ProductCurrencyPrice::query()->create([
                'product_id' => $product->id,
                'currency' => $rowCurrency,
                'price_amount' => RecordValues::int($row, 'amount', 'Product price'),
            ]);
        }

        if (($data['billing'] ?? 'one_time') === 'recurring') {
            $interval = strtolower((string) ($data['interval'] ?? ''));
            if (in_array($interval, self::INTERVALS, true)) {
                ProductCapability::query()->create([
                    'product_id' => $product->id,
                    'capability' => 'subscribable',
                    'config' => [
                        'interval' => $interval,
                        'interval_count' => RecordValues::int($data, 'interval_count', 'Billing interval', 1, 1000),
                        'trial_days' => 0,
                    ],
                ]);
            } else {
                $warnings[] = 'unsupported_interval';
            }
        }

        $this->writeOptions($product, RecordValues::list($data, 'options', 'Product options'));

        return new WrittenRecord(Product::class, (int) $product->id, warnings: $warnings);
    }

    public function rollback(string $modelType, int $modelId, DateTimeInterface $importedAt): void
    {
        $product = Product::query()->find($modelId);
        if ($product === null) {
            return;
        }
        if (! RecordValues::unchangedSince($product, $importedAt)
            || OrderItem::query()->where('product_id', $product->id)->exists()
            || $product->images()->exists()
            || DB::table('subscriptions')->where('product_id', $product->id)->exists()
            || DB::table('product_plan_changes')->where('from_product_id', $product->id)->orWhere('to_product_id', $product->id)->exists()
            || DB::table('product_plan_change_requests')->where('from_product_id', $product->id)->orWhere('to_product_id', $product->id)->exists()) {
            RecordValues::refuse('Product '.$product->name);
        }

        $optionIds = $product->purchaseOptions()->pluck('id');
        ProductOptionChoice::query()->whereIn('product_option_id', $optionIds)->delete();
        ProductOption::query()->whereIn('id', $optionIds)->delete();
        $product->capabilities()->get()->each->delete();
        $product->currencyPrices()->delete();
        $product->delete();
    }

    /** @param  list<array<string, mixed>>  $options */
    private function writeOptions(Product $product, array $options): void
    {
        $used = [];
        foreach ($options as $sort => $option) {
            $type = ProductOptionType::tryFrom((string) ($option['type'] ?? ''));
            if ($type === null) {
                throw new InvalidArgumentException('Product option type is invalid.');
            }
            $label = RecordValues::string($option, 'label', 'Product option label');
            $key = $this->optionKey((string) ($option['key'] ?? $label), $used);
            $used[] = $key;

            $created = ProductOption::query()->create([
                'product_id' => $product->id,
                'key' => $key,
                'label' => $label,
                'type' => $type,
                'is_required' => RecordValues::bool($option, 'required', false),
                'is_active' => true,
                'sort' => $sort,
                'price_adjustment_amount' => RecordValues::optionalInt($option, 'price', 'Product option price') ?? 0,
                'constraints' => null,
            ]);

            if (! $type->hasChoices()) {
                continue;
            }
            foreach (RecordValues::list($option, 'choices', 'Product option choices', required: true) as $choiceSort => $choice) {
                ProductOptionChoice::query()->create([
                    'product_option_id' => $created->id,
                    'value' => RecordValues::string($choice, 'value', 'Product option choice'),
                    'label' => RecordValues::string($choice, 'label', 'Product option choice label'),
                    'price_adjustment_amount' => RecordValues::optionalInt($choice, 'price', 'Product option choice price') ?? 0,
                    'sort' => $choiceSort,
                    'is_active' => true,
                ]);
            }
        }
    }

    /** @param  list<string>  $used */
    private function optionKey(string $value, array $used): string
    {
        $base = Str::limit(trim((string) preg_replace('/[^a-z0-9_]+/', '_', strtolower(Str::ascii($value))), '_'), 56, '');
        if ($base === '' || preg_match('/\A[a-z]/', $base) !== 1) {
            $base = 'option_'.$base;
        }
        if (ReservedCustomerPropertyKeys::contains($base)) {
            $base .= '_option';
        }
        $key = $base;
        $suffix = 2;
        while (in_array($key, $used, true)) {
            $key = $base.'_'.$suffix;
            $suffix++;
        }

        return $key;
    }
}
