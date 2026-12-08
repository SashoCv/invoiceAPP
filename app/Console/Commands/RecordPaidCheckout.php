<?php

namespace App\Console\Commands;

use App\Models\ShopifyOrder;
use App\Models\ShopifyOrderItem;
use App\Models\ShopifyProductMapping;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * A customer who paid with an offsite gateway (NLB) but never returned to the shop leaves
 * only an abandoned checkout in Shopify — the money is at the bank, but there is no order, so
 * the program never got it. This enters such a checkout as a paid Shopify order in the
 * program, on the day and time of the checkout, and takes the goods out of stock the same
 * way an order from Shopify does. Nothing is changed in Shopify.
 *
 * The checkout's id is used as the order's Shopify id (checkout ids are longer than order
 * ids, so they cannot collide), which also stops the same checkout from being entered twice.
 *
 * Runs as a dry run unless --apply is given.
 */
class RecordPaidCheckout extends Command
{
    protected $signature = 'shopify:record-paid-checkout
        {email : The shop owner}
        {checkout : Abandoned checkout number, e.g. 66850008858945}
        {--at= : When the customer paid, shop local time, e.g. "2026-10-07 17:10"}
        {--customer= : Customer name}
        {--customer-email= : Customer email}
        {--item=* : SKU:quantity:unit price:line discount, e.g. 47:1:3250:1300}
        {--shipping=0 : Shipping charged}
        {--total= : Total the customer paid (checked against the lines + shipping)}
        {--currency=MKD}
        {--apply : Write the order and the stock movements (otherwise only shows them)}';

    protected $description = 'Enter a paid abandoned Shopify checkout as an order in the program and deduct its stock';

    private const RETAIL_VAT = 18;

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (!$user) {
            $this->error('No user with that email.');
            return self::FAILURE;
        }

        $checkoutId = (int) ltrim($this->argument('checkout'), '#');
        if ($checkoutId <= 0 || !$this->option('at') || !$this->option('item') || $this->option('total') === null) {
            $this->error('Give the checkout number, --at, at least one --item and --total.');
            return self::FAILURE;
        }

        if (ShopifyOrder::where('user_id', $user->id)->where('shopify_order_id', $checkoutId)->exists()) {
            $this->error("Checkout #{$checkoutId} is already in the program.");
            return self::FAILURE;
        }

        // Shop local wall-clock time, stored as is (like orders from Shopify)
        $at = Carbon::parse($this->option('at'))->format('Y-m-d H:i:s');

        $lines = [];
        foreach ($this->option('item') as $spec) {
            $parts = explode(':', $spec);
            if (count($parts) !== 4) {
                $this->error("Bad --item \"{$spec}\": use SKU:quantity:unit price:line discount.");
                return self::FAILURE;
            }
            [$sku, $qty, $price, $discount] = $parts;

            $mappings = ShopifyProductMapping::where('user_id', $user->id)->where('shopify_sku', $sku)->get();
            if ($mappings->count() !== 1) {
                $this->error("SKU {$sku}: " . ($mappings->isEmpty() ? 'no Shopify product is linked to it.' : 'more than one Shopify variant has it.'));
                return self::FAILURE;
            }
            $mapping = $mappings->first();
            if (!$mapping->article_id && !$mapping->bundle_id) {
                $this->error("SKU {$sku} is not linked to an article or a bundle.");
                return self::FAILURE;
            }

            $lines[] = [
                'mapping' => $mapping,
                'title' => $mapping->shopify_product_title,
                'variant' => $mapping->shopify_variant_title,
                'quantity' => (int) $qty,
                'price' => round((float) $price, 2),
                'discount' => round((float) $discount, 2),
            ];
        }

        $subtotal = round(array_sum(array_map(fn ($l) => $l['quantity'] * $l['price'] - $l['discount'], $lines)), 2);
        $shipping = round((float) $this->option('shipping'), 2);
        $total = round((float) $this->option('total'), 2);
        if (abs($subtotal + $shipping - $total) > 0.009) {
            $this->error("The lines ({$subtotal}) + shipping ({$shipping}) do not add up to the total ({$total}).");
            return self::FAILURE;
        }
        // VAT included in the goods (shipping excluded, as Shopify reports it)
        $tax = round($subtotal * self::RETAIL_VAT / (100 + self::RETAIL_VAT), 2);

        // Stock that will go out: articles directly, bundles through their components
        $moves = [];
        foreach ($lines as $l) {
            $m = $l['mapping'];
            if ($m->bundle_id) {
                foreach ($m->bundle?->bundleItems()->with('article')->get() ?? [] as $bi) {
                    if ($bi->article && $bi->article->track_inventory) {
                        $moves[] = [$bi->article, $bi->quantity * $l['quantity'], "Bundle: {$m->bundle->name} (x{$l['quantity']})"];
                    }
                }
            } elseif ($m->article && $m->article->track_inventory) {
                $moves[] = [$m->article, $l['quantity'], null];
            }
        }

        $this->info("Checkout #{$checkoutId} — {$at} — " . ($this->option('customer') ?: '-') . ' — ' . ($this->option('customer-email') ?: '-'));
        $this->table(['SKU', 'Product', 'Qty', 'Price', 'Discount', 'Line'], array_map(fn ($l) => [
            $l['mapping']->shopify_sku, trim($l['title'] . ' / ' . $l['variant'], ' /'), $l['quantity'],
            number_format($l['price'], 2), number_format($l['discount'], 2), number_format($l['quantity'] * $l['price'] - $l['discount'], 2),
        ], $lines));
        $this->line("Subtotal {$subtotal} + shipping {$shipping} = total {$total} {$this->option('currency')} (VAT incl. {$tax})");
        $this->table(['Article', 'Stock now', 'Out', 'Stock after'], array_map(fn ($mv) => [
            "{$mv[0]->code} {$mv[0]->name}", (float) $mv[0]->stock_quantity, $mv[1], (float) $mv[0]->stock_quantity - $mv[1],
        ], $moves));

        if (!$this->option('apply')) {
            $this->warn('Dry run — nothing was written. Add --apply to enter the order.');
            return self::SUCCESS;
        }

        $order = DB::transaction(function () use ($user, $checkoutId, $at, $lines, $subtotal, $tax, $total, $moves) {
            $order = ShopifyOrder::create([
                'user_id' => $user->id,
                'shopify_order_id' => $checkoutId,
                'order_number' => "#{$checkoutId}",
                'customer_name' => $this->option('customer') ?: null,
                'customer_email' => $this->option('customer-email') ?: null,
                'financial_status' => 'paid',
                'fulfillment_status' => null,
                'currency' => $this->option('currency'),
                'subtotal_price' => $subtotal,
                'total_tax' => $tax,
                'total_price' => $total,
                'ordered_at' => $at,
            ]);

            foreach ($lines as $l) {
                ShopifyOrderItem::create([
                    'shopify_order_id' => $order->id,
                    'article_id' => $l['mapping']->article_id,
                    'bundle_id' => $l['mapping']->bundle_id,
                    'shopify_product_id' => $l['mapping']->shopify_product_id,
                    'shopify_variant_id' => $l['mapping']->shopify_variant_id,
                    'title' => $l['title'],
                    'quantity' => $l['quantity'],
                    'price' => $l['price'],
                    'total_discount' => $l['discount'],
                ]);
            }

            // Dated on the checkout's day, so the article history shows it there
            foreach ($moves as [$article, $qty, $note]) {
                $article->refresh()->deductStock($qty, 'shopify_order', $order->id,
                    $note ?? "Shopify order #{$checkoutId} (платена напуштена кошничка)",
                    ['document_date' => substr($at, 0, 10)]);
            }

            return $order;
        });

        $this->info("Entered as Shopify order id {$order->id} ({$order->order_number}).");
        return self::SUCCESS;
    }
}
