# 4.0.0

Rewrite of the module around a journal of movements, with the loyalty of the Loyalty module, the expiry warning, the back-office screens and the API. Requires Thelia 3.3. See "Updating from 3.x" in the README for the update itself.

- The balance is the sum of the movements of the customer. The `amount` of `credit_account` is kept as a cache that `credit-account:recalculate` checks and rewrites.
- The credit is spent as a payment part of the order (`InstantPaymentModuleInterface`), no longer as a discount of the cart: the invoice keeps its full total, the credit paid gets its own line.
- The credit is kept in the default currency. On a cart or an order in another currency, what it pays and what an order earns are converted with the rate of the currency.
- A debit capped at the balance (an earning taken back, an expiry) writes nothing on a balance at zero or below. A balance carried over below zero from 3.x is left as it is.

## Breaking changes

For a project that extends the module or calls it from its own code.

- The module class extends `Thelia\Module\AbstractPaymentModule` and implements `Thelia\Module\InstantPaymentModuleInterface` (it extended `BaseModule`). The module becomes a payment module when the shop refreshes its modules.
- Removed classes, with what replaces them:
  - `CreditAccount\CreditAccountManager`: `CreditAccount\Ledger\CreditLedger` writes a movement, `CreditAccount\Ledger\CreditBalance` reads a balance;
  - `CreditAccount\EventListeners\CreditEventListener`: `CreditAccount\EventListener\OrderStatusListener` and `LegacyCreditListener`;
  - `CreditAccount\Hook\HookManager` (hooks `customer.edit`, `module.configuration`, `order-edit.after-order-product-list`): `CreditAccount\Hook\BackOfficeHook` and the theme hooks of `CreditAccount\Hook\Theme`;
  - `CreditAccount\Form\ConfigurationForm`, `CreditAccountForm`, `CreditAccountAmountForm`: the configuration page and the manual movement form of the back-office;
  - `CreditAccount\Model\CreditAmountHistory`, `CreditAccountExpiration`, `CreditAmountHistoryQuery` and `CreditAccountExpirationQuery`: `CreditAccount\Model\CreditMovement` and `CreditMovementQuery`. The 3.x tables are kept and read once by the update, never written;
  - the Twig components `CreditAccount:Balance` and `CreditAccount:CreditForm` (`CreditAccount\Twig\Components`): the theme hooks `account.bottom`, `checkout.payment.parts` and `checkout.summary.bottom`, and the live component `CreditAccount:CheckoutCredit`;
  - the controllers `Controller\Admin\CreditAccountAdminController`, `Controller\Front\CreditAccountFrontController` and `Controller\Front\FrontApiController`, with their routes `/admin/creditAccount/add`, `/creditAccount/use`, `/creditAccount/cancel`, `/creditAccount/cart/add`, `/creditAccount/cart/remove` and `/open_api/creditaccount/*`: the API resources of the module (see "API" in the README);
  - the command class `CreditAccount\Command\CreditExpiration`: `credit-account:expire`.
- `CreditAccount\Model\CreditAccount::addAmount()` and its `postSave()` are removed: a balance is no longer written apart from the journal.
- The constant `CreditAccount::CREDIT_ACCOUNT_USED` (`creditAccount.used.change`) is removed, and that event is no longer dispatched. `CREDIT_ACCOUNT_ADD_AMOUNT` (`creditAccount.addAccount`) is still accepted.
- `CreditAccount\Event\CreditAccountEvent` gains return types: `getAmount(): mixed`, `setCreditAccount(): void`, `getCreditAccount(): mixed`. A subclass that overrides them must declare the same types.
- `CreditAccount\Controller\Admin\ConfigurationController` is a `final readonly` class that no longer extends `BaseAdminController`; `saveAction()` becomes `save(Request): Response`. The route `creditaccount_config_save` keeps its path.
