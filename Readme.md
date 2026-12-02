# Credit account

Store credit for the customers of a Thelia 3 shop. Version 4.0 requires Thelia 3.3.

## What it does

- Every customer has a credit account. Its balance is the sum of a journal of movements: a credit and a debit are movements, never a value written apart.
- A customer earns credit on orders (loyalty), by a percentage of the order or from a grid of tiers. The earning is taken back when the order is canceled or refunded.
- A credit can expire after a delay, with a warning email before it does.
- An administrator can credit or debit a customer by hand, with a reason that is always recorded in the journal and in the administration log.
- The customer can read the balance and the journal through the API, and the journal is part of the personal data export and of the anonymization.

- The customer chooses how much credit to spend on a cart. The module is a payment module (Thelia 3.3, payment in several parts): that amount pays its share of the order, instantly and inside the shop, and a payment provider takes the rest. See "Spending the credit" below.

## Spending the credit

- The customer chooses an amount for a cart (API below). Nothing is written in the journal then: the amount is kept with the cart and checked against the balance read at that moment, never cut down to fit.
- When the order is paid, the core settles the credit part: the module writes the spending in the journal, under a lock on the account. If the balance no longer covers it (another order spent it meanwhile), the payment is refused and nothing is spent.
- The part never exceeds the total of the order. When it covers the whole order, no provider is asked.
- When the credit covers only part of the order, the payment provider chosen must charge the balance left (`Thelia\Module\BalanceChargingPaymentModuleInterface`). A provider that charges the whole total cannot be combined with the credit: the order is refused instead of being paid twice.
- When the order is canceled, the core gives the part back: exactly what it spent is credited again, once, with the expiry of a credit written now.
- When the order is refunded, the core leaves the part `settled`: the module gives the spending back itself, in full, by the same write as a release. A cancellation after the refund credits nothing a second time.
- The credit spent on an order is deducted from the amount the order earns on (loyalty), like a discount, in proportion of the lines that are not excluded: 100 of goods and 30 paid with credit earn on 70.
- In Flexy, the payment step offers the credit in the `checkout.payment.parts` hook, and the summary says under its total, in `checkout.summary.bottom`, what the credit pays and what is left to pay once every means paying inside the shop took its part. The total itself does not change.
- The credit is kept in the default currency, and so is the amount chosen. On a cart in another currency, the part is that amount at the rate of the currency, and what the order earns is converted back the same way.
- The amount chosen is forgotten when the order is paid; until then it stays on the cart, so an unpaid order can be presented to the payment again.

## Credit account or credit note

A credit note (CreditNote module) belongs to an order and to an accounting document: use it to give back what is owed on an order (a returned item, a price error), when the accounts must show it against that sale. The credit account belongs to no order and to no document: use it for what the customer earns (loyalty) and for commercial gestures, to be spent on a later order. Both modules can be installed together, and both pay their share of an order as a payment part.

## Installation

```
cd local/modules
git clone https://github.com/thelia-modules/CreditAccount
```

Then activate the module in the back-office, or with `php Thelia module:refresh && php Thelia module:activate CreditAccount`.

## Configuration

Open the module in the back-office (Modules, then Configure). Every setting is on that page:

- **Expiration**: on or off, delay in months, and how many days before the expiry the customer is warned (0 for no warning). A credit expires from the day it is written; turning expiration off does not change the date of the credits already written.
- **Retention**: after how many years (default 10, 0 for never) the movements already detached from a customer by anonymization are deleted by `php Thelia maintenance:purge`. A movement of an existing customer is never deleted, so no balance changes.
- **Loyalty**: the order status from which an order earns, then the mode:
  - none: nothing is earned;
  - percentage: a percentage of the eligible amount of the order;
  - grid: an order whose eligible amount is from the minimum of a tier (included) up to its maximum (excluded) earns the amount of that tier. The tiers must not overlap and only the last one may have no maximum. A single tier with no maximum is a valid grid of one line.
- **Exclusions**: categories and products (by reference) whose lines do not count in the eligible amount of an order.

The module is in the `module.configuration` hook for its configuration page, in `customer.edit` for the customer sheet (balance, paginated journal, manual movement) and in `order-edit.after-order-product-list` for the credit movements of an order. Its script is published with `module_asset()`.

## Commands

| Command | What it does |
|---|---|
| `php Thelia credit-account:expire [--limit=200]` | Warns the customers whose credit is about to expire and expires the credit that reached its date unspent. Does nothing while expiration is off. **Schedule it every day** (cron): nothing else triggers the expiration. |
| `php Thelia credit-account:recalculate [--fix]` | Compares the balance each account keeps in cache with the sum of its movements, the one that counts. Exits with a failure when they differ; `--fix` rewrites the cache. |

Example of a crontab line:

```
15 3 * * * cd /path/to/shop && php Thelia credit-account:expire
```

## Rights

A manual movement (back-office or API) needs a dedicated administrator right, `module.creditaccount.manual-credit`, granted apart from the customer rights. Reading the balance or the journal of a customer needs the `admin.customer` right. Changing the configuration needs the update right on the module.

## API

Amounts are decimal strings with two decimals (`"12.50"`); a credit is positive, a debit negative.

| Method and path | Who | What |
|---|---|---|
| `GET /api/front/account/credit/balance` | the signed-in customer | their balance |
| `GET /api/front/account/credit/movements` | the signed-in customer | their journal, newest first, paginated |
| `GET /api/admin/credit_account/customers/{customerId}/balance` | administrator, customer right | the balance of that customer |
| `GET /api/admin/credit_account/customers/{customerId}/movements` | administrator, customer right | their journal, with who wrote each movement |
| `GET /api/front/account/credit/carts/{cartId}/spending` | the signed-in customer | the amount chosen for one of their carts, and the balance |
| `PUT /api/front/account/credit/carts/{cartId}/spending` | the signed-in customer | chooses the amount: `{"amount": "30.00"}` |
| `DELETE /api/front/account/credit/carts/{cartId}/spending` | the signed-in customer | withdraws it |
| `POST /api/admin/credit_account/customers/{customerId}/adjustments` | administrator, manual credit right | writes a movement: `{"amount": "-3", "reason": "Goodwill"}` |

The reason is required. A debit larger than the balance is refused with a 422: the balance never goes negative. The same goes for an amount to spend above the balance. The cart of another customer answers 404.

## Events

`creditAccount.addAccount` is still accepted, for the modules written for 3.x (sponsorship, gift card). Dispatch a `CreditAccount\Event\CreditAccountEvent` with the customer and the amount (negative to debit); it is written in the journal as a manual movement, with the reason and the name set on the event if any.

```php
$event = new \CreditAccount\Event\CreditAccountEvent($customer, 10);
$dispatcher->dispatch($event, \CreditAccount\CreditAccount::CREDIT_ACCOUNT_ADD_AMOUNT);
```

## Updating from 3.x

Install the new version, let Thelia run the update of the module, then rebuild the cache and the Propel models: 4.0 adds tables, and the models generated for 3.x stay in `var/propel/<env>` until it is removed (any call to the new tables fails with a missing `CreditMovementTableMap` class until then).

```bash
composer update thelia/creditaccount-module
php Thelia module:refresh
rm -rf var/cache/prod var/propel/prod
php Thelia cache:warmup --env=prod
```

`module:refresh` runs the update:

- the history of 3.x is copied into the journal, once; when the balance a 3.x account showed differs from the sum of its history, a carry movement closes the gap, so each customer keeps the amount they saw;
- the expiry date of a 3.x account is moved onto its credits;
- an account is now unique per customer;
- the grid of the Loyalty module is copied into the loyalty grid (only if the grid is empty, the mode only if none was chosen; a grid that is not valid here is left out and logged). Its maxima were included, they become excluded by one cent; its single slice mode becomes the percentage of its credit over its slice (2.50 for each 50.00 is 5 %; a cart of 120.00 then earns 6.00 where Loyalty gave 5.00), set only if no mode was chosen. **Deactivate the Loyalty module**: while it is active it credits the orders itself and the earning of this module stays paused, so that an order never earns twice;
- the 3.x tables are read and kept, never written.

Then check the result with `php Thelia credit-account:recalculate`, and schedule `credit-account:expire`.

The Smarty loops, the `/creditAccount/use` and `/creditAccount/cancel` routes and the Open API controller of 3.x are gone, as is the Smarty back-office. The classes, routes and events removed from 3.x, with what replaces them, are listed in `CHANGELOG.md`.

---

# Compte crédit

Crédit client pour une boutique Thelia 3. La version 4.0 demande Thelia 3.3.

## Ce que fait le module

- Chaque client a un compte crédit. Son solde est la somme d'un journal de mouvements : un crédit et un débit sont des mouvements, jamais une valeur écrite à part.
- Un client gagne du crédit sur ses commandes (fidélité), par un pourcentage de la commande ou selon une grille de tranches. Le gain est repris si la commande est annulée ou remboursée.
- Un crédit peut expirer après un délai, avec un e-mail d'avertissement avant.
- Un administrateur peut créditer ou débiter un client à la main, avec un motif toujours consigné dans le journal et dans le journal d'administration.
- Le client lit son solde et son journal par l'API ; le journal fait partie de l'export des données personnelles et de l'anonymisation.

- Le client choisit combien de crédit dépenser sur un panier. Le module est un module de paiement (Thelia 3.3, paiement en plusieurs parts) : ce montant règle sa part de la commande, immédiatement et dans la boutique, un prestataire de paiement encaisse le reste.

## Dépense du crédit

- Le montant choisi (API) n'écrit rien dans le journal : il est gardé avec le panier et contrôlé contre le solde, jamais rabaissé.
- Au paiement de la commande, le cœur règle la part crédit : la dépense est écrite dans le journal sous verrou du compte. Si le solde ne couvre plus la part, le paiement est refusé et rien n'est dépensé.
- Si le crédit ne couvre qu'une partie de la commande, le prestataire choisi doit encaisser le solde restant (`Thelia\Module\BalanceChargingPaymentModuleInterface`), sinon la commande est refusée.
- À l'annulation de la commande, le cœur rend la part : exactement ce qu'elle a dépensé est recrédité, une seule fois. Au remboursement, le cœur laisse la part réglée : le module restitue lui-même la dépense en entier, par la même écriture ; une annulation ensuite ne recrédite rien.
- Dans Flexy, l'étape de paiement propose le crédit (point `checkout.payment.parts`) et le récapitulatif affiche sous son total, sans le changer, la part payée en crédit et le reste à payer (point `checkout.summary.bottom`).
- Le crédit est tenu dans la devise par défaut, comme le montant choisi. Sur un panier dans une autre devise, la part vaut ce montant au taux de la devise, et le gain de la commande est reconverti de la même façon.
- La part payée en crédit est déduite de la base du gain de fidélité, comme une remise (100 d'articles dont 30 payés en crédit : gain calculé sur 70).

## Compte crédit ou avoir

Un avoir (module CreditNote) appartient à une commande et à un document comptable : il sert à rendre ce qui est dû sur une commande (article retourné, erreur de prix), quand la comptabilité doit le rattacher à cette vente. Le compte crédit n'appartient à aucune commande ni à aucun document : il sert à ce que le client gagne (fidélité) et aux gestes commerciaux, à dépenser sur une commande suivante. Les deux modules peuvent être installés ensemble, et chacun règle sa part d'une commande comme une part de paiement.

## Configuration

Page de configuration du module dans le back-office (Modules, puis Configurer) : expiration (activation, délai en mois, jours d'avertissement), fidélité (statut déclencheur, mode aucun, pourcentage ou grille de tranches min/max/montant, une tranche unique sans maximum étant une grille d'une ligne) et exclusions par catégorie et par référence de produit.

## Commandes

- `php Thelia credit-account:expire` : avertit et fait expirer les crédits. **À planifier chaque jour (cron)**.
- `php Thelia credit-account:recalculate [--fix]` : compare le solde en cache à la somme des mouvements ; `--fix` le réécrit.

## Droits et API

Un mouvement manuel (back-office ou API) demande le droit dédié `module.creditaccount.manual-credit`, accordé à part des droits client. Les points d'accès de l'API sont listés dans la partie anglaise.

## Mise à jour depuis la 3.x

Après `composer update thelia/creditaccount-module`, `php Thelia module:refresh` lance la migration ; supprimez ensuite `var/cache/<env>` et `var/propel/<env>` puis lancez `php Thelia cache:warmup --env=<env>`, sans quoi les modèles Propel de la 3.x restent en place et les nouvelles tables sont introuvables. La migration : l'historique 3.x est copié dans le journal, un mouvement de report comble l'écart éventuel avec le solde affiché, la date d'expiration passe sur les crédits, la grille du module Loyalty est reprise dans la grille de fidélité (si elle est vide ; son mode « tranche unique » devient un pourcentage, crédit ÷ tranche arrondi à deux décimales, si aucun mode n'était choisi ; **désactivez ensuite le module Loyalty** : tant qu'il est actif, il crédite lui-même et le gain de ce module reste suspendu, pour éviter le double gain), et les tables 3.x sont conservées. L'ancien événement `creditAccount.addAccount` reste accepté. Les boucles Smarty, les routes `/creditAccount/use` et `/creditAccount/cancel` et le back-office Smarty ont disparu. Les classes, routes et événements retirés de la 3.x, avec ce qui les remplace, sont listés dans `CHANGELOG.md`.
