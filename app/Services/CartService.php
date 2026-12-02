<?php

namespace App\Services;

use App\Models\ProductVariant;

class CartService
{
    /**
     * Получить корзину из сессии.
     */
    public function get(): array
    {
        return session()->get('cart', []);
    }

    /**
     * Добавить вариант товара в корзину.
     */
    public function add(ProductVariant $variant, int $quantity = 1): array
    {
        $cart = $this->get();

        $variantId = $variant->id;

        // Если товара ещё нет в корзине
        if (!isset($cart[$variantId])) {
            $cart[$variantId] = [
                'product_id' => $variant->product_id,
                'variant_id' => $variant->id,
                'sku' => $variant->sku,
                'quantity' => 0,
                'price' => $variant->price,
            ];
        }

        $cart[$variantId]['quantity'] = $cart[$variantId]['quantity'] + $quantity;

        session()->put('cart', $cart);
        $this->rememberSelectedVariant($variantId);

        return $cart;
    }

    /**
     * Изменить количество.
     */
    public function update(ProductVariant $variant, int $quantity): array
    {
        $cart = $this->get();

        if ($quantity <= 0) {
            unset($cart[$variant->id]);
        } else {
            $cart[$variant->id] = [
                'product_id' => $variant->product_id,
                'variant_id' => $variant->id,
                'sku' => $variant->sku,
                'quantity' => $quantity,
                'price' => $variant->price,
            ];
        }

        session()->put('cart', $cart);

        if ($quantity > 0) {
            $this->rememberSelectedVariant($variant->id);
        } else {
            $this->forgetSelectedVariant($variant->id);
        }

        // Если корзина стала пустой — очищаем выбор бонусов и промокод
        if (empty($cart)) {
            session()->forget('bonuses');
            session()->forget('promo_code');
            session()->forget('cart_selected');
        }

        return $cart;
    }

    /**
     * Удалить товар из корзины.
     */
    public function remove(int $variantId): array
    {
        $cart = $this->get();

        unset($cart[$variantId]);

        session()->put('cart', $cart);
        $this->forgetSelectedVariant($variantId);

        // Если корзина стала пустой — очищаем выбор бонусов и промокод
        if (empty($cart)) {
            session()->forget('bonuses');
            session()->forget('promo_code');
            session()->forget('cart_selected');
        }

        return $cart;
    }

    /**
     * Очистить корзину.
     */
    public function clear(): void
    {
        session()->forget('cart');
        session()->forget('bonuses');
        session()->forget('promo_code');
        session()->forget('cart_selected');
    }

    private function rememberSelectedVariant(int $variantId): void
    {
        $selected = session('cart_selected', []);

        if (! is_array($selected)) {
            $selected = [];
        }

        $selected = array_map('intval', $selected);

        if (! in_array($variantId, $selected, true)) {
            $selected[] = $variantId;
        }

        session()->put('cart_selected', array_values($selected));
    }

    private function forgetSelectedVariant(int $variantId): void
    {
        $selected = session('cart_selected', []);

        if (! is_array($selected)) {
            return;
        }

        session()->put(
            'cart_selected',
            array_values(array_filter(
                array_map('intval', $selected),
                fn (int $id) => $id !== $variantId
            ))
        );
    }

    /**
     * Общее количество товаров.
     */
    public function count(): int
    {
        return collect($this->get())->sum('quantity');
    }

    /**
     * Общая стоимость корзины.
     */
    public function total(): float
    {
        return collect($this->get())->sum(function ($item) {
            return $item['price'] * $item['quantity'];
        });
    }
}
