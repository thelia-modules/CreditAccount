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

use CreditAccount\CreditAccount;

/**
 * When a credit written now expires: the delay of the configuration, or never when expiration is off.
 */
final readonly class CreditExpiry
{
    public const ENABLED = 'expiration_enabled';
    public const DELAY_IN_MONTHS = 'expiration_delay';
    public const WARNING_DAYS = 'expiration_warning_days';
    public const DEFAULT_WARNING_DAYS = '30';

    public function isEnabled(): bool
    {
        return 'true' === (string) CreditAccount::getConfigValue(self::ENABLED, 'false');
    }

    /**
     * How many days before its expiry a customer is warned; 0 turns the warning off.
     */
    public function warningDays(): int
    {
        return max(0, (int) CreditAccount::getConfigValue(self::WARNING_DAYS, self::DEFAULT_WARNING_DAYS));
    }

    public function forACreditWrittenAt(\DateTimeImmutable $writtenAt): ?\DateTimeImmutable
    {
        if (!$this->isEnabled()) {
            return null;
        }

        $months = (int) CreditAccount::getConfigValue(self::DELAY_IN_MONTHS, '18');

        return $months > 0 ? $this->addMonthsWithinTheTargetMonth($writtenAt, $months) : null;
    }

    /**
     * A credit written on the 31st expires on the last day of a shorter target month, never in the month after it.
     */
    private function addMonthsWithinTheTargetMonth(\DateTimeImmutable $writtenAt, int $months): \DateTimeImmutable
    {
        $monthIndex = (int) $writtenAt->format('Y') * 12 + (int) $writtenAt->format('n') - 1 + $months;
        $year = intdiv($monthIndex, 12);
        $month = $monthIndex % 12 + 1;
        $daysInTargetMonth = (int) $writtenAt->setDate($year, $month, 1)->format('t');

        return $writtenAt->setDate($year, $month, min((int) $writtenAt->format('j'), $daysInTargetMonth));
    }
}
