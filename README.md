# focustracker

A PrestaShop 1.7 module written to **learn module development by reading it**.

It shows exit-intent popups ("campaigns"): a popup opens when the visitor moves the cursor out of the page
through the top edge. A popup can collect an email and give a discount voucher for it, and the module counts
views, signups and orders.

The feature set is chosen so that the module touches almost every PrestaShop mechanism. Whenever PrestaShop
offers **two ways** to do something, both are used, each in a different feature, placed next to each other,
and each comment points to its counterpart.

![alt text](readme_img/1.png)

## How to read it

Start with `src/focustracker/focustracker.php`. It is split into chapters, each building on the previous one:

| Chapter | What you learn |
|---|---|
| 1. Identity | how PrestaShop finds a module, the constructor, admin menu entries (`$tabs`) |
| 2. Install and uninstall | tables (SQL files, `Db`), configuration, menu tabs by hand (`Tab`), own hooks, `registerHook()` |
| 3. Front page | the request lifecycle, CSS/JS registration, passing data from PHP to JS, two kinds of cookies |
| 4. HTML in hooks | a `hook<Name>()` method vs a widget (`WidgetInterface`), Smarty templates, Smarty cache |
| 5. Reacting to events | `actionObject*` hooks of core and own ObjectModels, business hooks (`actionValidateOrder`…) |
| 6. Module logic | creating core objects (`CartRule`), `Mail::Send()`, firing own hooks, stats |
| 7. Back office | admin assets, the configuration page `getContent()` |

Then follow the references in the comments, e.g. from chapter 2 to `classes/FocusTrackerCampaign.php`,
from chapter 7 to `classes/FocusTrackerConfigForm.php` and its counterpart `src/Form/MailSettingsType.php`.

## Two ways of doing the same thing

| Mechanism | Way 1 | Way 2 |
|---|---|---|
| Mapping a table | `ObjectModel` – `classes/FocusTrackerCampaign.php` | Doctrine entity – `src/Entity/FocustrackerSubscriber.php` |
| Admin page | legacy `ModuleAdminController` + HelperList – `controllers/admin/AdminFocusTrackerCampaignsController.php` | Symfony controller + Grid + Twig – `src/Controller/Admin/SubscriberController.php` |
| Settings form | `HelperForm` in `getContent()` – `classes/FocusTrackerConfigForm.php` | Symfony form type + data provider – `src/Form/` |
| Configuration access | static `Configuration::get()` | injected `ConfigurationInterface` service – `src/Form/MailSettingsDataProvider.php` |
| Database access | `Db` / `DbQuery` (legacy, everywhere) | DBAL query builder and Doctrine ORM (Symfony side only) |
| Admin menu entry | `$this->tabs` (declarative) | `Tab` ObjectModel by hand – `installMenuTabs()` |
| Class loading | `require_once` (legacy classes) | Composer PSR-4 autoload (`src/`) |
| HTML in a hook | `hookDisplayBeforeBodyClosingTag()` | widget: `renderWidget()` / `getWidgetVariables()` |
| Firing a hook | `Hook::exec()` in PHP (`actionFocusTrackerSubscribe`) | `{hook h='...'}` in a template (`displayFocusTrackerPopupFooter`) |
| Cache | `Cache::store()` – one request | Smarty template cache – between requests, cleared by hooks |
| PHP → JS | `Media::addJsDef()` | `data-*` attributes (and a third: `fetch()` to a front controller) |
| Front controller | form POST + `redirectWithNotifications()` – `controllers/front/subscribe.php` | AJAX + JSON – `controllers/front/track.php` |
| Cookies | PrestaShop cookie (`$context->cookie`, encrypted, PHP) | plain browser cookie (`document.cookie`, JS) |
| Admin JS | `addJS()` in `hookActionAdminControllerSetMedia` | `{% block javascripts %}` in Twig |
| Scheduled job | cron URL with a token – `controllers/front/cron.php` | console command – `src/Command/PurgeStatsCommand.php` |
| Translations | `$this->l()` and `{l s=''}` (legacy) | `trans()` with domains `Modules.Focustracker.Admin` (Symfony, Twig) |

## Structure

```
focustracker/
├── focustracker.php                 # the book: chapters 1-7
├── composer.json, vendor/           # autoload for src/ (composer dump-autoload)
├── classes/
│   ├── FocusTrackerCampaign.php     # ObjectModel
│   └── FocusTrackerConfigForm.php   # configuration page (HelperForm)
├── controllers/
│   ├── admin/AdminFocusTrackerCampaignsController.php   # legacy admin page
│   └── front/subscribe.php, track.php, cron.php         # front controllers
├── src/                             # Symfony part (namespace PrestaShop\Module\FocusTracker)
│   ├── Entity/FocustrackerSubscriber.php
│   ├── Controller/Admin/SubscriberController.php
│   ├── Grid/                        # grid definition, query builder, filters
│   ├── Form/                        # mail settings form type + data provider
│   └── Command/PurgeStatsCommand.php
├── config/services.yml, routes.yml  # Symfony services and admin routes
├── install/install.sql, uninstall.sql
├── upgrade/upgrade-3.0.0.php        # 2.x -> 3.0 migration
├── mails/en/                        # email templates
└── views/
    ├── templates/hook/              # popup.tpl, product_banner.tpl (Smarty)
    ├── templates/admin/             # subscribers, mail settings (Twig)
    ├── js/front.js, js/admin.js
    ├── css/front.css
    └── img/                         # uploaded campaign backgrounds
```

## Running it locally

```sh
docker compose up -d        # PrestaShop 1.7.8 + MariaDB, first start takes a few minutes
docker compose exec -u www-data shop php bin/console prestashop:module install focustracker
```

Shop: http://localhost:8080, admin: http://localhost:8080/admin-dev (`demo@prestashop.com` / `prestashop_demo`).
The module folder is mounted, code changes are live. Reinstall only when `install()` changes.

**Tests:** `tests/run.sh` runs `tests/integration.php` in the shop container against the real shop:
install state, ObjectModel, front pages, front controllers, hooks, cron and console command,
legacy and Symfony admin pages, upgrade from 2.x, uninstall and install.

## Installation in a shop

Zip the `src/focustracker` folder (the zip must contain the `focustracker/` folder, including `vendor/`)
and upload it in *Modules > Module Manager > Upload a module*.
After adding a class to `src/`, run `composer dump-autoload` in the module folder.

Upgrading from 2.x: upload the new version and click *Upgrade*. `upgrade/upgrade-3.0.0.php` turns the old
popup settings into the first campaign. Upgrading from 1.x: uninstall the old version first.

## Gotchas found while writing it

Each one is explained in a comment where it happens:

- `$this->tabs` entries are installed after `install()`. A first child added to an empty parent makes
  PrestaShop copy the parent as `<parent>_MTR` – so the menu group gets its first child by hand.
- A Symfony annotation name with an at-sign inside any docblock of a controller is parsed as an annotation.
- In `services.yml` a service with `parent:` does not inherit `_defaults` – `public: true` must be repeated.
- A legacy admin controller is loaded before the module class – it has to `require_once` what it uses.
- `ObjectModel` already has `deleteImage()`, so our method is `removeBackgroundImage()`.
- In dev mode PrestaShop answers non-canonical URLs with a "this page has moved" page instead of a redirect.
- `setMedia` runs for AJAX requests of front controllers too (unless `content_only`).

## Database tables

| Table | Written by | What is stored |
|---|---|---|
| `ps_focustracker_campaign`, `_lang`, `_shop` | `FocusTrackerCampaign` (ObjectModel) | campaigns, per-language texts, shop association |
| `ps_focustracker_subscriber` | `FocusTracker::subscribe()` (Db), deleted by Doctrine in the admin | emails, voucher id, customer link, conversion |
| `ps_focustracker_stat` | `FocusTracker::trackEvent()` | counters per campaign, shop, day and event |

Core tables the module changes:

| When | Table | What |
|---|---|---|
| install – `parent::install()` | `ps_module`, `ps_module_shop`, `ps_module_group`, `ps_authorization_role`, `ps_module_access` | module row, shops, customer groups, admin permissions |
| install – `registerHook()`, `installOwnHooks()` | `ps_hook`, `ps_hook_module` | own hooks, links "hook → module" |
| install – tabs | `ps_tab`, `ps_tab_lang`, `ps_authorization_role` | menu entries and their permissions |
| install, settings pages | `ps_configuration` | `FOCUSTRACKER_*` keys |
| subscribe | `ps_cart_rule`, `ps_cart_rule_lang` | vouchers |
| admin grid filters | `ps_admin_filter` | last used filters per employee |

Uninstall removes all of it, except vouchers (they may still be in use) and saved grid filters.

## Hooks

| Hook | Kind | Method |
|---|---|---|
| `actionFrontControllerSetMedia` | action | adds CSS/JS and `window.focustracker` |
| `displayBeforeBodyClosingTag` | display | popup HTML |
| `displayProductAdditionalInfo` | display | banner – through the widget `renderWidget()` |
| `actionObjectProductDeleteAfter` | ObjectModel event | removes the product id from campaigns |
| `actionObjectFocusTrackerCampaign{Add,Update,Delete}After` | own ObjectModel event | clears the Smarty cache of the banner |
| `actionCustomerAccountAdd` | business event | links a subscriber to the new customer |
| `actionValidateOrder` | business event | counts orders made with our vouchers |
| `actionAdminControllerSetMedia` | action | `admin.js` on the campaign form |
| `actionFocusTrackerSubscribe` | **own**, fired with `Hook::exec()` | for other modules, after a signup |
| `displayFocusTrackerPopupFooter` | **own**, fired with `{hook}` in `popup.tpl` | for other modules, HTML in the popup |
