<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace CreditAccount\Ledger;

use Thelia\Model\Cart;
use Thelia\Model\Currency;
use Thelia\Model\Order;

/**
 * The credit is kept in the default currency of the shop; a cart and an order are totalled in their own. Every
 * amount that crosses between the two goes through here, with the factor of the core (rate / default rate): the
 * rate of the currency for a cart, the rate written on the order for an order.
 */
final readonly class CreditCurrency
{
    /**
     * The credit as an amount of the currency of the cart, as the core reads a payment share: 6 decimals in another
     * currency, the credit as it is in the default one.
     *
     * @throws \DomainException the currency of the cart has no usable rate
     */
    public function inCartCurrency(CreditAmount $credit, Cart $cart): string
    {
        $currency = $cart->getCurrency();

        if (null === $currency || (int) $currency->getId() === (int) Currency::getDefaultCurrency()->getId()) {
            return $credit->toDecimal();
        }

        return number_format($credit->toFloat() * $this->factor((int) $currency->getId(), (float) $currency->getRate()), 6, '.', '');
    }

    /**
     * An amount of the order, in its currency, as an amount of the default currency (not rounded).
     *
     * @throws \DomainException the order was placed in another currency without a usable rate
     */
    public function inDefaultCurrency(float $amount, Order $order): float
    {
        return $amount / $this->factor((int) $order->getCurrencyId(), (float) $order->getCurrencyRate());
    }

    /**
     * The credit a payment part of the order spends: the amount of the part, converted back. The core rounds the
     * part to the cent of the order currency, so converted back it may land a cent above what the buyer chose: when
     * the part is that choice, what was chosen is spent, never more. A choice changed after the order was placed
     * is not the part any more and changes nothing to what the part spends.
     *
     * @param CreditAmount $chosen what the buyer chose to spend on the cart of the order, zero when it is gone
     */
    public function creditPaidBy(string $partAmount, Order $order, CreditAmount $chosen): CreditAmount
    {
        $credit = CreditAmount::ofFloat($this->inDefaultCurrency((float) $partAmount, $order));

        if (!$chosen->isPositive()) {
            return $credit;
        }

        $chosenInOrderCurrency = CreditAmount::ofFloat($chosen->toFloat() * $this->factor((int) $order->getCurrencyId(), (float) $order->getCurrencyRate()));

        return $chosenInOrderCurrency->equals(CreditAmount::ofFloat((float) $partAmount)) ? CreditAmount::min($credit, $chosen) : $credit;
    }

    private function factor(int $currencyId, float $rate): float
    {
        $default = Currency::getDefaultCurrency();

        if ($currencyId === (int) $default->getId()) {
            return 1.0;
        }

        $defaultRate = (float) $default->getRate();

        if ($rate <= 0.0 || $defaultRate <= 0.0) {
            throw new \DomainException(\sprintf('The currency %d has no exchange rate: the credit cannot be converted.', $currencyId));
        }

        return $rate / $defaultRate;
    }
}
