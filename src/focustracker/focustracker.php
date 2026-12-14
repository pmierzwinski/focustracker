<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/FocusTrackerConfigForm.php';

class FocusTracker extends Module
{
    const PAGES = ['INDEX', 'CATEGORY', 'PRODUCT'];

    const IMG_DIR = 'views/img/';

    /*
     * Configuration keys (rows in the ps_configuration table). Form inputs use the same names,
     * so Tools::getValue(KEY) reads the submitted field and Configuration::get(KEY) the saved value.
     * Changing a value here orphans settings saved by an already installed module: reinstall after.
     */
    const KEY_TEXT = 'FOCUSTRACKER_TEXT'; // multilang: one value per language
    const KEY_PAGE = 'FOCUSTRACKER_PAGE'; // prefix: FOCUSTRACKER_PAGE_INDEX, ..._CATEGORY, ..._PRODUCT
    const KEY_CATEGORY_IDS = 'FOCUSTRACKER_CATEGORY_IDS';
    const KEY_PRODUCT_IDS = 'FOCUSTRACKER_PRODUCT_IDS';
    const KEY_ALWAYS = 'FOCUSTRACKER_ALWAYS';
    const KEY_DATE_FROM = 'FOCUSTRACKER_DATE_FROM';
    const KEY_DATE_TO = 'FOCUSTRACKER_DATE_TO';
    const KEY_BREAK = 'FOCUSTRACKER_BREAK';
    const KEY_BG_COLOR = 'FOCUSTRACKER_BG_COLOR';
    const KEY_BG_IMAGE = 'FOCUSTRACKER_BG_IMAGE';

    /* Form-only fields, never saved in configuration. */
    const FIELD_BG_IMAGE_PREVIEW = 'FOCUSTRACKER_BG_IMAGE_PREVIEW';
    const FIELD_BG_IMAGE_DELETE = 'FOCUSTRACKER_BG_IMAGE_DELETE';

    /** Settings saved on install and removed on uninstall (KEY_TEXT is multilang, handled separately). */
    const DEFAULTS = [
        self::KEY_PAGE . '_INDEX' => 1,
        self::KEY_PAGE . '_CATEGORY' => 0,
        self::KEY_PAGE . '_PRODUCT' => 0,
        self::KEY_CATEGORY_IDS => '',
        self::KEY_PRODUCT_IDS => '',
        self::KEY_ALWAYS => 1,
        self::KEY_DATE_FROM => '',
        self::KEY_DATE_TO => '',
        self::KEY_BREAK => 0,
        self::KEY_BG_COLOR => '#333333',
        self::KEY_BG_IMAGE => '',
    ];

    private $shouldDisplay;

    /**
     * module metadata (name, version, author, supported presta versions) shown on the modules list.
     * runs every time presta creates the module object - on the modules list and before each hook call
     */
    public function __construct()
    {
        $this->name = 'focustracker';
        $this->tab = 'front_office_features';
        $this->version = '2.0.0';
        $this->author = 'pmierzwinski';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => _PS_VERSION_];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Focus Tracker');
        $this->description = $this->l('Shows a popup when the visitor moves the cursor out of the page.');
        $this->confirmUninstall = $this->l('Are you sure you want to uninstall? All settings will be lost.');
    }

    public function install()
    {
        if (!parent::install()) {
            return false;
        }

        foreach (self::DEFAULTS as $key => $value) {
            Configuration::updateValue($key, $value);
        }

        $text = [];
        foreach (Language::getIDs(false) as $idLang) {
            $text[$idLang] = '<p>Wait! Before you go...</p>';
        }
        Configuration::updateValue(self::KEY_TEXT, $text, true);

        return $this->registerHook('actionFrontControllerSetMedia')
            && $this->registerHook('displayBeforeBodyClosingTag')
            && $this->registerHook('actionAdminControllerSetMedia');
    }

    public function uninstall()
    {
        $this->deleteImage();

        foreach (array_keys(self::DEFAULTS) as $key) {
            Configuration::deleteByName($key);
        }
        Configuration::deleteByName(self::KEY_TEXT);

        return parent::uninstall();
    }

    /**
     * presta handles every front page request in steps: init (cookies, cart, customer) -> setMedia -> content -> render.
     * this hook runs in setMedia - the place to add module css, js and js globals before the page <head> is rendered
     */
    public function hookActionFrontControllerSetMedia()
    {
        if (!$this->shouldDisplay()) {
            return;
        }

        $controller = $this->context->controller;
        $controller->registerStylesheet(
            'module-focustracker-style',
            'modules/' . $this->name . '/views/css/front.css',
            ['media' => 'all', 'priority' => 150]
        );
        $controller->registerJavascript(
            'module-focustracker-script',
            'modules/' . $this->name . '/views/js/front.js',
            ['position' => 'bottom', 'priority' => 150]
        );

        // Passing data from PHP to JS: PrestaShop prints <script>var focustracker = {...};</script>
        // before module scripts. A top-level var in a classic script becomes window.focustracker.
        Media::addJsDef(['focustracker' => [
            'breakMinutes' => (int) Configuration::get(self::KEY_BREAK),
        ]]);
    }

    /**
     * "display" hooks return html that presta puts in the place where the theme has {hook h='...'}.
     * this one is placed by the theme just before </body>, so we add the popup html there
     */
    public function hookDisplayBeforeBodyClosingTag()
    {
        if (!$this->shouldDisplay()) {
            return '';
        }

        $this->context->smarty->assign('focustracker', [
            'text' => Configuration::get(self::KEY_TEXT, $this->context->language->id),
            'style' => $this->getBackgroundStyle(),
        ]);

        return $this->fetch('module:' . $this->name . '/views/templates/hook/popup.tpl');
    }

    // --- helpers ---

    /**
     * both front hooks ask this, so the result is computed once per request
     */
    private function shouldDisplay()
    {
        if ($this->shouldDisplay === null) {
            $this->shouldDisplay = $this->isPageEnabled() && $this->isDateActive();
        }

        return $this->shouldDisplay;
    }

    private function isPageEnabled()
    {
        $page = strtoupper((string) $this->context->controller->php_self);

        if (!in_array($page, self::PAGES, true) || !Configuration::get(self::KEY_PAGE . '_' . $page)) {
            return false;
        }

        if ($page === 'CATEGORY') {
            return $this->matchesIds(self::KEY_CATEGORY_IDS, (int) Tools::getValue('id_category'));
        }
        if ($page === 'PRODUCT') {
            return $this->matchesIds(self::KEY_PRODUCT_IDS, (int) Tools::getValue('id_product'));
        }

        return true;
    }

    private function matchesIds($key, $id)
    {
        $ids = $this->parseIds(Configuration::get($key));

        return empty($ids) || in_array($id, $ids, true);
    }

    private function isDateActive()
    {
        if (Configuration::get(self::KEY_ALWAYS)) {
            return true;
        }

        $from = (string) Configuration::get(self::KEY_DATE_FROM);
        $to = (string) Configuration::get(self::KEY_DATE_TO);
        $today = date('Y-m-d');

        return $from !== '' && $to !== '' && $from <= $today && $today <= $to;
    }

    private function getBackgroundStyle()
    {
        $image = (string) Configuration::get(self::KEY_BG_IMAGE);
        if ($image !== '' && file_exists($this->getImageDir() . $image)) {
            return "background-image: url('" . $this->_path . self::IMG_DIR . $image . "')";
        }

        $color = (string) Configuration::get(self::KEY_BG_COLOR);

        return Validate::isColor($color) ? 'background-color: ' . $color : '';
    }


    /**
     * same setMedia step as on the front, but in the admin panel. it runs on every admin page,
     * so we add our js only on this module's configuration page (?configure=focustracker)
     */
    public function hookActionAdminControllerSetMedia()
    {
        if (Tools::getValue('configure') === $this->name) {
            $this->context->controller->addJS($this->_path . 'views/js/admin.js');
        }
    }

    /**
     * presta calls it when you click "configure" on the modules list - the returned html is the config page.
     * runs on GET (show form) and POST (save form, the form submits to the same url)
     */
    public function getContent()
    {
        $form = new FocusTrackerConfigForm($this);

        return $form->handle();
    }

    public function deleteImage()
    {
        $image = (string) Configuration::get(self::KEY_BG_IMAGE);
        // basename(): only ever touch files inside our own directory.
        if ($image !== '' && file_exists($this->getImageDir() . basename($image))) {
            unlink($this->getImageDir() . basename($image));
        }
        Configuration::updateValue(self::KEY_BG_IMAGE, '');
    }

    public function getImageDir()
    {
        return $this->getLocalPath() . self::IMG_DIR;
    }

    /** "3, 5,,12" -> [3, 5, 12] */
    public function parseIds($value)
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $value))));
    }
}
