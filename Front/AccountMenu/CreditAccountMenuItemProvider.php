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

namespace CreditAccount\Front\AccountMenu;

use CreditAccount\CreditAccount;
use FlexyBundle\AccountMenu\AccountMenuItem;
use FlexyBundle\AccountMenu\AccountMenuItemProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * "My credit account" in the account navigation of Flexy 1.4 or later, between the addresses and the
 * payment methods. The balance and its history are a block of the account page (`account.bottom`),
 * so the entry leads to that block. The class is only loaded when Flexy provides the interface
 * (see CreditAccount::configureServices()).
 */
final readonly class CreditAccountMenuItemProvider implements AccountMenuItemProviderInterface
{
    public const SLUG = 'credit-account';
    public const POSITION = 350;

    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        #[Autowire(service: 'translator')]
        private TranslatorInterface $translator,
    ) {
    }

    public function getItems(): iterable
    {
        return [
            new AccountMenuItem(
                self::SLUG,
                $this->translator->trans('My credit account', [], CreditAccount::DOMAIN),
                $this->urlGenerator->generate('account_index').'#credit-account',
                self::POSITION,
            ),
        ];
    }
}
