<?php
/**
 * Focus Tracker - an example module that teaches how PrestaShop 1.7 modules work.
 *
 * read it top to bottom like a book: every chapter builds on the previous one.
 * when presta lets you do something in two ways, both ways are used here, in two different features,
 * one right under the other, and each comment points to its counterpart.
 *
 * what the module does: exit-intent popups ("campaigns"). a popup opens when the visitor moves the cursor
 * out of the page through the top edge. it can collect an email and give a discount voucher for it.
 *
 * where things are:
 *   focustracker.php                 this file: identity, install, hooks (the chapters below)
 *   classes/FocusTrackerCampaign.php ObjectModel - legacy ORM (counterpart: src/Entity, Doctrine)
 *   classes/FocusTrackerConfigForm   module configuration page built with HelperForm (counterpart: src/Form, symfony form)
 *   controllers/admin/               legacy admin page: campaign list + form (counterpart: src/Controller, symfony page)
 *   controllers/front/               front office pages and ajax endpoints of the module
 *   src/                             symfony part: entity, admin controller, grid, form, console command
 *   config/services.yml, routes.yml  symfony service and route definitions for src/
 *   install/*.sql, upgrade/          database tables and version upgrades
 *   mails/, views/                   email templates, smarty/twig templates, js, css
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// two ways to load classes:
// legacy classes (no namespace) are loaded by hand with require_once - presta's own autoloader only knows core classes and overrides.
// symfony classes in src/ (namespace PrestaShop\Module\FocusTracker) are loaded by composer: presta includes
// vendor/autoload.php of every module before booting symfony (app/AppKernel.php), and we include it here for the front office.
require_once __DIR__ . '/classes/FocusTrackerCampaign.php';
require_once __DIR__ . '/classes/FocusTrackerConfigForm.php';
require_once __DIR__ . '/vendor/autoload.php';

use PrestaShop\PrestaShop\Core\Module\WidgetInterface;

class FocusTracker extends Module implements WidgetInterface
{
    /*
     * configuration keys (rows in ps_configuration, read with Configuration::get()).
     * campaign data lives in our own tables - configuration is only for module-wide settings.
     */
    const KEY_ENABLED = 'FOCUSTRACKER_ENABLED';           // general settings page (HelperForm)
    const KEY_STATS_DAYS = 'FOCUSTRACKER_STATS_DAYS';     // general settings page (HelperForm)
    const KEY_CRON_TOKEN = 'FOCUSTRACKER_CRON_TOKEN';     // generated on install
    const KEY_MAIL_ENABLED = 'FOCUSTRACKER_MAIL_ENABLED'; // mail settings page (symfony form)
    const KEY_VOUCHER_DAYS = 'FOCUSTRACKER_VOUCHER_DAYS'; // mail settings page (symfony form)

    const DEFAULTS = [
        self::KEY_ENABLED => 1,
        self::KEY_STATS_DAYS => 90,
        self::KEY_MAIL_ENABLED => 1,
        self::KEY_VOUCHER_DAYS => 30,
    ];

    /* hooks created by this module, so that other modules and themes can plug into it (chapter 6) */
    const HOOK_SUBSCRIBE = 'actionFocusTrackerSubscribe';
    const HOOK_POPUP_FOOTER = 'displayFocusTrackerPopupFooter';

    /* events counted in the focustracker_stat table */
    const EVENT_VIEW = 'view';
    const EVENT_CLOSE = 'close';
    const EVENT_SUBSCRIBE = 'subscribe';
    const EVENT_ORDER = 'order';

    /* cookie set by front.js after closing the popup - see chapter 3 for the two kinds of cookies */
    const BREAK_COOKIE = 'focustracker_break';

    const WIDGET_TEMPLATE = 'module:focustracker/views/templates/hook/product_banner.tpl';

    // ====================================================================================================
    // CHAPTER 1 - IDENTITY
    // ====================================================================================================

    /**
     * module metadata shown on the modules list (name, version, author, supported presta versions).
     *
     * presta finds a module by convention only: folder modules/focustracker/, file focustracker.php,
     * class FocusTracker (php class names are case insensitive). there is no registry file.
     * the object is created many times - on the modules list, before every hook call, by admin controllers -
     * so the constructor only sets fields and never queries anything heavy.
     *
     * $this->tabs is one of two ways to add admin menu entries; the other is installMenuTab() in chapter 2.
     */
    public function __construct()
    {
        $this->name = 'focustracker';
        $this->tab = 'front_office_features';
        $this->version = '3.0.0';
        $this->author = 'pmierzwinski';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '1.7.8.0', 'max' => '1.7.8.99'];
        $this->bootstrap = true;

        /*
         * admin menu entries, way 1 of 2: declarative.
         * after a successful install presta reads this array and creates the ps_tab rows itself
         * (and removes them on uninstall). it happens in an event listener of the module manager,
         * so it works when installing from the admin or with bin/console, not when calling install() by hand.
         *   class_name  - legacy admin controller (controllers/admin/<class_name>Controller.php)
         *   route_name  - or a symfony route (config/routes.yml); class_name then only names the tab for permissions
         *   parent_class_name - menu group; AdminFocusTracker is created by hand in installMenuTabs() (way 2)
         * way 2 creates the group and the Campaigns entry, see installMenuTabs() for why.
         */
        $this->tabs = [
            [
                'class_name' => 'AdminFocusTrackerSubscribers',
                'route_name' => 'focustracker_subscriber_list',
                'parent_class_name' => 'AdminFocusTracker',
                'name' => 'Subscribers',
                'visible' => true,
            ],
        ];

        // reads the module row from ps_module (id, active, installed version) and sets
        // $this->context, $this->_path, translations. $this->l() works only after this call.
        parent::__construct();

        $this->displayName = $this->l('Focus Tracker');
        $this->description = $this->l('Exit-intent popups with email signup, vouchers and stats. An example module to learn from.');
        $this->confirmUninstall = $this->l('All campaigns, subscribers and stats will be deleted. Continue?');

        FocusTrackerCampaign::registerShopAssociation();
    }

    // ====================================================================================================
    // CHAPTER 2 - INSTALL AND UNINSTALL
    // ====================================================================================================

    /**
     * runs once, when the merchant clicks "install" (or: bin/console prestashop:module install focustracker).
     *
     * parent::install() creates the module row (ps_module, ps_module_shop, permissions for admin roles),
     * everything after it is ours: tables, settings, menu, hooks. each step returns bool,
     * and a false anywhere makes presta show "install failed" - the && chain stops at the first failure.
     *
     * the uploaded module keeps working after a code change without reinstalling. reinstall only when
     * something stored by install changes: tables, hooks, tabs, default settings - or write an upgrade
     * script (upgrade/upgrade-3.0.0.php) so existing shops get the change without losing data.
     */
    public function install()
    {
        return parent::install()
            && $this->runSqlFile('install.sql')
            && $this->installConfiguration()
            && $this->installMenuTabs()
            && $this->installOwnHooks()
            && $this->registerHook([
                // chapter 3 - front page
                'actionFrontControllerSetMedia',
                // chapter 4 - html in hooks
                'displayBeforeBodyClosingTag',
                'displayProductAdditionalInfo',
                // chapter 5 - reacting to events
                'actionObjectProductDeleteAfter',
                'actionCustomerAccountAdd',
                'actionValidateOrder',
                'actionObjectFocusTrackerCampaignAddAfter',
                'actionObjectFocusTrackerCampaignUpdateAfter',
                'actionObjectFocusTrackerCampaignDeleteAfter',
                // chapter 7 - back office
                'actionAdminControllerSetMedia',
            ]);
    }

    /**
     * the mirror of install(). parent::uninstall() removes the module row, its hook links and permissions;
     * the $this->tabs entries are removed by presta after this method, like they were added after install().
     */
    public function uninstall()
    {
        foreach ($this->getCampaignImages() as $file) {
            @unlink($file);
        }

        foreach (array_merge(array_keys(self::DEFAULTS), [self::KEY_CRON_TOKEN]) as $key) {
            Configuration::deleteByName($key);
        }

        return $this->uninstallMenuTabs()
            && $this->uninstallOwnHooks()
            && $this->runSqlFile('uninstall.sql')
            && parent::uninstall();
    }

    /**
     * tables: presta has no schema tool for modules in 1.7, so they are plain SQL files.
     * PREFIX_ is replaced with _DB_PREFIX_ (shops can use another prefix than ps_).
     * Db::getInstance() is the legacy database layer: one shared connection, execute() for writes,
     * executeS() for selects returning rows, getValue() / getRow() for one value / one row.
     */
    public function runSqlFile($file)
    {
        $sql = str_replace(
            ['PREFIX_', 'ENGINE_TYPE'],
            [_DB_PREFIX_, _MYSQL_ENGINE_],
            file_get_contents(__DIR__ . '/install/' . $file)
        );

        foreach (array_filter(array_map('trim', explode(';', $sql))) as $query) {
            // skip comment-only chunks
            if (trim(preg_replace('/^--.*$/m', '', $query)) === '') {
                continue;
            }
            if (!Db::getInstance()->execute($query)) {
                return false;
            }
        }

        return true;
    }

    public function installConfiguration()
    {
        foreach (self::DEFAULTS as $key => $value) {
            Configuration::updateValue($key, $value);
        }

        // random secret for the cron url (chapter 6), so nobody else can trigger it
        return Configuration::updateValue(self::KEY_CRON_TOKEN, Tools::passwdGen(32));
    }

    /**
     * admin menu entries, way 2 of 2: by hand, with the Tab ObjectModel. the counterpart of $this->tabs in __construct().
     * creates the "Focus Tracker" menu group under SELL and its first entry, Campaigns.
     *
     * why the first entry is made here and not in $this->tabs: when presta adds a $this->tabs entry to a parent
     * that has no children yet, it assumes the parent is a page and copies it as "<parent>_MTR" to keep its link
     * (ModuleTabRegister::duplicateParentIfAlone()). our group is not a page, so the copy would be a dead link.
     * install() runs before $this->tabs are registered - so the group already has a child when they are.
     */
    public function installMenuTabs()
    {
        return $this->addTab('AdminFocusTracker', 'Focus Tracker', 'SELL', 'campaign')
            && $this->addTab('AdminFocusTrackerCampaigns', 'Campaigns', 'AdminFocusTracker');
    }

    /** removes every tab of the module: the ones from installMenuTabs() and from $this->tabs */
    private function uninstallMenuTabs()
    {
        foreach (Tab::getCollectionFromModule($this->name) as $tab) {
            $tab->delete();
        }

        return true;
    }

    /**
     * a tab is a core ObjectModel, like CartRule in chapter 6: new, set fields, add().
     * name is multilang: [id_lang => text].
     */
    private function addTab($className, $name, $parentClassName, $icon = '')
    {
        if (Tab::getIdFromClassName($className)) {
            return true;
        }

        $tab = new Tab();
        $tab->class_name = $className;
        $tab->module = $this->name;
        $tab->id_parent = (int) Tab::getIdFromClassName($parentClassName);
        $tab->icon = $icon;
        $tab->active = 1;
        foreach (Language::getLanguages(false) as $lang) {
            $tab->name[$lang['id_lang']] = $name;
        }

        return $tab->add();
    }

    /**
     * a hook is just a row in ps_hook. registerHook() would create a missing one too,
     * but creating it explicitly gives it a title and description, shown in Design > Positions,
     * and lets other modules hook into it even before we register anything there.
     */
    public function installOwnHooks()
    {
        $hooks = [
            self::HOOK_SUBSCRIBE => ['Focus Tracker: after subscribe', 'Called after a visitor leaves an email in a popup. Params: email, id_campaign, id_cart_rule'],
            self::HOOK_POPUP_FOOTER => ['Focus Tracker: popup footer', 'Extra html at the bottom of the popup. Params: campaign'],
        ];

        foreach ($hooks as $name => list($title, $description)) {
            if (Hook::getIdByName($name)) {
                continue;
            }
            $hook = new Hook();
            $hook->name = $name;
            $hook->title = $title;
            $hook->description = $description;
            if (!$hook->add()) {
                return false;
            }
        }

        return true;
    }

    private function uninstallOwnHooks()
    {
        foreach ([self::HOOK_SUBSCRIBE, self::HOOK_POPUP_FOOTER] as $name) {
            $id = (int) Hook::getIdByName($name);
            if ($id) {
                (new Hook($id))->delete();
            }
        }

        return true;
    }

    // ====================================================================================================
    // CHAPTER 3 - FRONT PAGE: CSS, JS AND DATA FOR JS
    // ====================================================================================================

    /**
     * presta handles every front page request in steps (Controller::run()):
     *   init (cookie, cart, customer) -> setMedia -> postProcess -> initContent (display hooks) -> render.
     * this hook runs in setMedia - the place to add css, js and js variables before the <head> is rendered.
     * hooks starting with "action" do something and return nothing; "display" hooks return html (chapter 4).
     *
     * registerStylesheet / registerJavascript add files to the theme's asset list (with CCC on, presta merges them).
     * the counterpart for the admin is addJS() in hookActionAdminControllerSetMedia() (chapter 7).
     *
     * passing data from php to js, way 1 of 3: Media::addJsDef().
     * presta prints <script>var focustracker = {...};</script> before module scripts,
     * a top-level var in a classic script becomes window.focustracker.
     * way 2: data-* attributes (renderWidget(), chapter 4). way 3: fetch() to a front controller (track.php).
     */
    public function hookActionFrontControllerSetMedia()
    {
        $campaign = $this->getCampaignForCurrentPage();
        if (!$campaign) {
            return;
        }

        $this->context->controller->registerStylesheet(
            'module-focustracker-front',
            'modules/' . $this->name . '/views/css/front.css',
            ['media' => 'all', 'priority' => 150]
        );
        $this->context->controller->registerJavascript(
            'module-focustracker-front',
            'modules/' . $this->name . '/views/js/front.js',
            ['position' => 'bottom', 'priority' => 150]
        );

        Media::addJsDef(['focustracker' => [
            'campaignId' => (int) $campaign->id,
            'breakMinutes' => (int) $campaign->break_minutes,
            'breakCookie' => self::BREAK_COOKIE,
            // getModuleLink() builds the url of a module front controller (controllers/front/track.php),
            // friendly (/module/focustracker/track) or not (?fc=module&module=...), depending on shop settings
            'trackUrl' => $this->context->link->getModuleLink($this->name, 'track', [], true),
            'token' => Tools::getToken(false),
        ]]);
    }

    /**
     * the campaign for the page being displayed, or null when nothing should show.
     *
     * two kinds of cookies, two jobs:
     *   - the presta cookie ($this->context->cookie) is encrypted and read by php. we store "already subscribed"
     *     there (controllers/front/subscribe.php): the visitor can't fake it and php stops rendering the popup at all.
     *   - a plain browser cookie (BREAK_COOKIE) is set by front.js after closing. php doesn't need it:
     *     the popup html is sent anyway and js decides whether to open it, so full page caches still work.
     */
    private function getCampaignForCurrentPage()
    {
        if (!Configuration::get(self::KEY_ENABLED) || $this->context->cookie->focustracker_subscribed) {
            return null;
        }

        // php_self: page name declared by the front controller class (IndexController -> 'index')
        $page = (string) $this->context->controller->php_self;
        if (!in_array($page, FocusTrackerCampaign::PAGES, true)) {
            return null;
        }

        // the result is cached for the request inside findForPage() - see Cache::store there
        return FocusTrackerCampaign::findForPage(
            (int) $this->context->shop->id,
            (int) $this->context->language->id,
            $page,
            (int) Tools::getValue('id_category'),
            (int) Tools::getValue('id_product')
        );
    }

    // ====================================================================================================
    // CHAPTER 4 - HTML IN HOOKS, TWO WAYS: HOOK METHOD AND WIDGET
    // ====================================================================================================

    /**
     * html in a hook, way 1 of 2: a hook<Name> method.
     *
     * the theme template contains {hook h='displayBeforeBodyClosingTag'}. presta looks up the modules
     * registered to that hook (ps_hook_module), calls hookDisplayBeforeBodyClosingTag() on each one
     * and glues the returned strings together at that place - here, right before </body>.
     *
     * $this->fetch('module:...') renders a smarty template. the 'module:' prefix first looks for
     * themes/<theme>/modules/focustracker/views/templates/hook/popup.tpl, so a theme can restyle
     * the popup without touching the module.
     */
    public function hookDisplayBeforeBodyClosingTag()
    {
        $campaign = $this->getCampaignForCurrentPage();
        if (!$campaign) {
            return '';
        }

        $this->context->smarty->assign('focustracker', [
            'campaign' => $campaign,
            'style' => $campaign->getBackgroundStyle($this->_path),
            'subscribeUrl' => $this->context->link->getModuleLink($this->name, 'subscribe', [], true),
        ]);

        return $this->fetch('module:' . $this->name . '/views/templates/hook/popup.tpl');
    }

    /**
     * html in a hook, way 2 of 2: a widget (the module implements WidgetInterface).
     * the counterpart of hookDisplayBeforeBodyClosingTag() above.
     *
     * when a display hook has no hook<Name> method, presta calls renderWidget($hookName, $params) instead.
     * we have no hookDisplayProductAdditionalInfo(), so the product page lands here.
     * a widget can also be placed by the theme anywhere, without any hook: {widget name='focustracker'}.
     * so one method serves many places - use $hookName when they need different html.
     *
     * the result is cached by smarty between requests (counterpart of Cache::store in FocusTrackerCampaign):
     * isCached() checks for a saved html for this cache id; if there is one, we skip the database completely.
     * the cache is cleared when a campaign changes - see hookActionObjectFocusTrackerCampaignUpdateAfter() in chapter 5.
     * it only works when smarty cache is on (Advanced Parameters > Performance).
     */
    public function renderWidget($hookName, array $configuration)
    {
        // checked before the cache: the cached html is the same for everyone, the cookie is per visitor
        if ($this->context->cookie->focustracker_subscribed) {
            return '';
        }

        $cacheId = $this->getCacheId('focustracker|' . (int) Tools::getValue('id_product') . '|' . (int) Tools::getValue('id_category'));

        if (!$this->isCached(self::WIDGET_TEMPLATE, $cacheId)) {
            $variables = $this->getWidgetVariables($hookName, $configuration);
            if (empty($variables)) {
                return '';
            }
            $this->smarty->assign('focustrackerBanner', $variables);
        }

        return $this->fetch(self::WIDGET_TEMPLATE, $cacheId);
    }

    /**
     * the second method of WidgetInterface: only the data, without html.
     * renderWidget() uses it, and a theme can use it too, to build its own html:
     * {widget_block name='focustracker'} ... {$discountPercent} ... {/widget_block}
     *
     * passing data from php to js, way 2 of 3: the banner template puts these values in data-* attributes
     * of its button, front.js reads them from the element. counterpart of Media::addJsDef() in chapter 3:
     * data-* belongs to one element, no global variable, works for many banners on one page.
     */
    public function getWidgetVariables($hookName, array $configuration)
    {
        $campaign = $this->getCampaignForCurrentPage();
        if (!$campaign || !$campaign->subscribe_enabled || !$campaign->discount_percent) {
            return [];
        }

        return [
            'campaignId' => (int) $campaign->id,
            'discountPercent' => (int) $campaign->discount_percent,
        ];
    }

    // ====================================================================================================
    // CHAPTER 5 - REACTING TO WHAT HAPPENS IN THE SHOP
    // ====================================================================================================

    /**
     * every ObjectModel fires hooks around its writes: actionObject<ClassName><Add|Update|Delete><Before|After>,
     * plus generic ones without the class name (actionObjectAddAfter...). $params['object'] is the object.
     * this is how modules react to core data without overriding core classes.
     *
     * here: a product was deleted - remove its id from campaign rules, so no rule points to a missing product.
     */
    public function hookActionObjectProductDeleteAfter(array $params)
    {
        FocusTrackerCampaign::removeProductId((int) $params['object']->id);
    }

    /**
     * the same mechanism as above, but for our own ObjectModel: FocusTrackerCampaign fires
     * actionObjectFocusTrackerCampaign*After too, without any code on our side.
     * we use it to drop the widget html cached by smarty (chapter 4) whenever a campaign changes.
     * _clearCache($template) removes every cached version of the template (all cache ids).
     */
    public function hookActionObjectFocusTrackerCampaignAddAfter()
    {
        $this->_clearCache(self::WIDGET_TEMPLATE);
    }

    /** see hookActionObjectFocusTrackerCampaignAddAfter() */
    public function hookActionObjectFocusTrackerCampaignUpdateAfter()
    {
        $this->_clearCache(self::WIDGET_TEMPLATE);
    }

    /** see hookActionObjectFocusTrackerCampaignAddAfter() */
    public function hookActionObjectFocusTrackerCampaignDeleteAfter()
    {
        $this->_clearCache(self::WIDGET_TEMPLATE);
    }

    /**
     * business events: core code calls Hook::exec('actionCustomerAccountAdd', ['newCustomer' => $customer])
     * right after a customer registers. the params differ per hook - check the core code that calls it
     * (search for the hook name) or the hook list in the devdocs.
     *
     * here: a visitor who subscribed earlier just created an account - link the subscriber to the customer.
     */
    public function hookActionCustomerAccountAdd(array $params)
    {
        $customer = $params['newCustomer'];

        Db::getInstance()->update(
            'focustracker_subscriber',
            ['id_customer' => (int) $customer->id],
            'email = "' . pSQL($customer->email) . '" AND id_shop = ' . (int) $customer->id_shop
        );
    }

    /**
     * called when an order is created (PaymentModule::validateOrder()). params: order, cart, customer, currency, orderStatus.
     *
     * here: if the order used a voucher we gave to a subscriber, count it as a conversion of that campaign.
     */
    public function hookActionValidateOrder(array $params)
    {
        $cartRuleIds = array_map('intval', array_column($params['order']->getCartRules(), 'id_cart_rule'));
        if (empty($cartRuleIds)) {
            return;
        }

        $subscribers = Db::getInstance()->executeS(
            'SELECT id_focustracker_subscriber, id_focustracker_campaign FROM `' . _DB_PREFIX_ . 'focustracker_subscriber`'
            . ' WHERE converted = 0 AND id_cart_rule IN (' . implode(',', $cartRuleIds) . ')'
        );

        foreach ($subscribers as $subscriber) {
            Db::getInstance()->update(
                'focustracker_subscriber',
                ['converted' => 1],
                'id_focustracker_subscriber = ' . (int) $subscriber['id_focustracker_subscriber']
            );
            $this->trackEvent((int) $subscriber['id_focustracker_campaign'], self::EVENT_ORDER);
        }
    }

    // ====================================================================================================
    // CHAPTER 6 - MODULE LOGIC USED BY FRONT CONTROLLERS AND CRON
    // ====================================================================================================

    /**
     * saves a subscriber, creates the voucher, sends the email and announces it with our own hook.
     * called by controllers/front/subscribe.php, which handles the request (token, validation, redirect).
     *
     * written with Db, not Doctrine: in 1.7 the front office doesn't run symfony, so there is no
     * entity manager here. the admin reads the same table with Doctrine (src/Entity/FocustrackerSubscriber.php).
     *
     * @return string[] errors, empty on success
     */
    public function subscribe(FocusTrackerCampaign $campaign, $email)
    {
        $db = Db::getInstance();
        $idShop = (int) $this->context->shop->id;

        $exists = $db->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . 'focustracker_subscriber`'
            . ' WHERE email = "' . pSQL($email) . '" AND id_shop = ' . $idShop
        );
        if ($exists) {
            return [$this->l('This email is already subscribed.')];
        }

        $cartRule = $campaign->discount_percent ? $this->createVoucher($campaign) : null;

        $db->insert('focustracker_subscriber', [
            'email' => pSQL($email),
            'id_focustracker_campaign' => (int) $campaign->id,
            'id_shop' => $idShop,
            'id_lang' => (int) $this->context->language->id,
            'id_customer' => $this->context->customer->isLogged() ? (int) $this->context->customer->id : null,
            'id_cart_rule' => $cartRule ? (int) $cartRule->id : null,
            'date_add' => date('Y-m-d H:i:s'),
        ], true); // true = write NULL for null values

        $this->trackEvent((int) $campaign->id, self::EVENT_SUBSCRIBE);

        if (Configuration::get(self::KEY_MAIL_ENABLED)) {
            $this->sendWelcomeMail($email, $cartRule);
        }

        /*
         * firing a hook, way 1 of 2: Hook::exec() from php - typical for "action" hooks.
         * any module registered to actionFocusTrackerSubscribe gets hookActionFocusTrackerSubscribe($params) called,
         * e.g. to push the email to a newsletter service. this is how a module offers extension points.
         * way 2: {hook h='displayFocusTrackerPopupFooter'} in a template - see popup.tpl.
         */
        Hook::exec(self::HOOK_SUBSCRIBE, [
            'email' => $email,
            'id_campaign' => (int) $campaign->id,
            'id_cart_rule' => $cartRule ? (int) $cartRule->id : 0,
        ]);

        return [];
    }

    /**
     * a voucher is a core ObjectModel - CartRule. modules create core objects the same way as their own:
     * new, set fields, add(). multilang fields take [id_lang => value].
     */
    private function createVoucher(FocusTrackerCampaign $campaign)
    {
        $cartRule = new CartRule();
        $cartRule->code = 'FT' . Tools::strtoupper(Tools::passwdGen(8));
        $cartRule->reduction_percent = (float) $campaign->discount_percent;
        $cartRule->quantity = 1;
        $cartRule->quantity_per_user = 1;
        $cartRule->date_from = date('Y-m-d H:i:s');
        $cartRule->date_to = date('Y-m-d H:i:s', strtotime('+' . (int) Configuration::get(self::KEY_VOUCHER_DAYS) . ' days'));
        $cartRule->active = 1;
        foreach (Language::getIDs(false) as $idLang) {
            $cartRule->name[$idLang] = 'Focus Tracker: ' . $campaign->name;
        }

        return $cartRule->add() ? $cartRule : null;
    }

    /**
     * Mail::Send() renders mails/<language iso>/<template>.html and .txt from the given folder,
     * replaces {variables} and sends with the shop's email settings (Advanced Parameters > E-mail).
     * a missing language folder means no email in that language - add mails/<iso>/ per shop language.
     */
    private function sendWelcomeMail($email, CartRule $cartRule = null)
    {
        return Mail::Send(
            (int) $this->context->language->id,
            'focustracker_welcome',
            $this->l('Thanks for subscribing'),
            [
                '{voucher_code}' => $cartRule ? $cartRule->code : '',
                '{voucher_percent}' => $cartRule ? (int) $cartRule->reduction_percent : 0,
                '{voucher_date_to}' => $cartRule ? Tools::displayDate($cartRule->date_to) : '',
            ],
            $email,
            null,
            null,
            null,
            null,
            null,
            __DIR__ . '/mails/'
        );
    }

    /**
     * +1 for an event of a campaign today. INSERT ... ON DUPLICATE KEY UPDATE keeps one row per day,
     * so the table doesn't grow with every visit.
     */
    public function trackEvent($idCampaign, $event)
    {
        return Db::getInstance()->execute(
            'INSERT INTO `' . _DB_PREFIX_ . 'focustracker_stat` (id_focustracker_campaign, id_shop, `date`, event, `count`)'
            . ' VALUES (' . (int) $idCampaign . ', ' . (int) $this->context->shop->id . ', CURDATE(), "' . pSQL($event) . '", 1)'
            . ' ON DUPLICATE KEY UPDATE `count` = `count` + 1'
        );
    }

    /**
     * deletes stats older than the retention set on the configuration page.
     * one job, two ways to run it - see controllers/front/cron.php (url + token, legacy)
     * and src/Command/PurgeStatsCommand.php (bin/console, symfony).
     *
     * @return int deleted rows
     */
    public function purgeStats()
    {
        $days = (int) Configuration::get(self::KEY_STATS_DAYS);
        Db::getInstance()->delete('focustracker_stat', '`date` < DATE_SUB(CURDATE(), INTERVAL ' . $days . ' DAY)');

        return (int) Db::getInstance()->Affected_Rows();
    }

    // ====================================================================================================
    // CHAPTER 7 - BACK OFFICE
    // ====================================================================================================

    /**
     * the same setMedia step as on the front (chapter 3), but for admin pages. it runs on every admin page,
     * so we add our js only on our campaign form. addJS() is the admin api, the counterpart of registerJavascript().
     * symfony admin pages load their js differently: in the twig template (views/templates/admin/subscribers.html.twig).
     */
    public function hookActionAdminControllerSetMedia()
    {
        if ($this->context->controller instanceof AdminFocusTrackerCampaignsController) {
            $this->context->controller->addJS($this->_path . 'views/js/admin.js');
        }
    }

    /**
     * the module configuration page. presta calls it when you click "configure" on the modules list,
     * the returned html becomes the page. without this method there is no "configure" button.
     * runs on GET (show the form) and on POST (the form submits to the same url).
     *
     * module settings, way 1 of 2: HelperForm (legacy) - see classes/FocusTrackerConfigForm.php.
     * way 2: a symfony form on its own admin page - src/Form/MailSettingsType.php.
     */
    public function getContent()
    {
        $form = new FocusTrackerConfigForm($this);

        return $form->handle();
    }

    // ====================================================================================================
    // HELPERS
    // ====================================================================================================

    /** cron url shown on the configuration page */
    public function getCronUrl()
    {
        return $this->context->link->getModuleLink($this->name, 'cron', ['token' => Configuration::get(self::KEY_CRON_TOKEN)], true);
    }

    private function getCampaignImages()
    {
        return array_filter(
            (array) glob(FocusTrackerCampaign::getImageDir() . '*'),
            function ($file) {
                return basename($file) !== 'index.php';
            }
        );
    }
}
