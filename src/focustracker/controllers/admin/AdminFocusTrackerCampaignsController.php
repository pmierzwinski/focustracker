<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

// presta loads this file before the module class (the module is created inside parent::__construct()),
// and our constructor uses FocusTrackerCampaign before that call - so we load it ourselves
require_once _PS_MODULE_DIR_ . 'focustracker/classes/FocusTrackerCampaign.php';

/**
 * admin page "Focus Tracker > Campaigns": list + add/edit form for FocusTrackerCampaign.
 *
 * admin page, way 1 of 2: a legacy admin controller (ModuleAdminController).
 * the class name is the tab's class_name + "Controller", the file lives in controllers/admin/.
 * you describe the list ($this->fields_list) and the form ($this->fields_form) as arrays,
 * AdminController does the rest: list with filters, sorting, pagination, bulk actions,
 * status toggle, drag & drop positions, and saving the ObjectModel (processSave -> copyFromPost -> add/update).
 * you change its behaviour by overriding the small methods it calls on the way (template method pattern):
 * copyFromPost(), _childValidation(), postImage(), renderForm()...
 *
 * way 2 is src/Controller/Admin/SubscriberController.php: a symfony controller with a grid and twig.
 */
class AdminFocusTrackerCampaignsController extends ModuleAdminController
{
    /** @var FocusTrackerCampaign */
    protected $object;

    public function __construct()
    {
        // everything AdminController needs to map the list and the form to the ObjectModel
        $this->bootstrap = true;
        $this->table = FocusTrackerCampaign::$definition['table'];
        $this->className = 'FocusTrackerCampaign';
        $this->identifier = FocusTrackerCampaign::$definition['primary'];
        $this->lang = true; // the list joins the _lang table as "b" (in the language of the employee)
        $this->position_identifier = $this->identifier; // enables drag & drop of rows
        $this->_defaultOrderBy = 'position';
        $this->_defaultOrderWay = 'ASC';

        // sets $this->module (from the tab), $this->context, translations
        parent::__construct();

        $this->addRowAction('edit');
        $this->addRowAction('delete');
        $this->bulk_actions = [
            'delete' => [
                'text' => $this->l('Delete selected'),
                'icon' => 'icon-trash',
                'confirm' => $this->l('Delete selected campaigns?'),
            ],
        ];

        // the list query is built by AdminController from $this->table as "a";
        // _select and _join add our own columns - here the stats summed per campaign
        $this->_select = 'IFNULL(st.views, 0) AS views, IFNULL(st.subscribes, 0) AS subscribes, IFNULL(st.orders, 0) AS orders';
        $this->_join = 'LEFT JOIN (
                SELECT id_focustracker_campaign,
                    SUM(IF(event = "' . FocusTracker::EVENT_VIEW . '", `count`, 0)) AS views,
                    SUM(IF(event = "' . FocusTracker::EVENT_SUBSCRIBE . '", `count`, 0)) AS subscribes,
                    SUM(IF(event = "' . FocusTracker::EVENT_ORDER . '", `count`, 0)) AS orders
                FROM `' . _DB_PREFIX_ . 'focustracker_stat`
                WHERE id_shop = ' . (int) $this->context->shop->id . '
                GROUP BY id_focustracker_campaign
            ) st ON st.id_focustracker_campaign = a.id_focustracker_campaign';

        $this->fields_list = [
            'id_focustracker_campaign' => ['title' => $this->l('ID'), 'align' => 'center', 'class' => 'fixed-width-xs'],
            'name' => ['title' => $this->l('Name')],
            // filter_key: which table alias to filter on - b is the _lang table
            'title' => ['title' => $this->l('Popup title'), 'filter_key' => 'b!title'],
            'pages' => ['title' => $this->l('Pages')],
            'date_to' => ['title' => $this->l('Ends'), 'type' => 'date'],
            // computed columns can't be filtered in WHERE, so filters are off for them
            'views' => ['title' => $this->l('Views'), 'search' => false, 'align' => 'center'],
            'subscribes' => ['title' => $this->l('Signups'), 'search' => false, 'align' => 'center'],
            'orders' => ['title' => $this->l('Orders'), 'search' => false, 'align' => 'center'],
            'position' => ['title' => $this->l('Position'), 'filter_key' => 'a!position', 'position' => 'position', 'align' => 'center'],
            // 'active' => 'status' gives a clickable toggle handled by AdminController::processStatus()
            'active' => ['title' => $this->l('Active'), 'active' => 'status', 'type' => 'bool', 'align' => 'center'],
        ];
    }

    /**
     * the add/edit form. $this->fields_form uses the same array format as HelperForm in FocusTrackerConfigForm.
     * AdminController fills field values from the loaded object ($this->object) by field name,
     * so only fields that don't map 1:1 to an object property are set by hand in $this->fields_value.
     */
    public function renderForm()
    {
        $campaign = $this->loadObject(true);

        $this->fields_form = [
            'legend' => ['title' => $this->l('Campaign'), 'icon' => 'icon-bullhorn'],
            'input' => [
                ['type' => 'text', 'label' => $this->l('Name'), 'name' => 'name', 'required' => true, 'desc' => $this->l('Only for you, visitors never see it.')],
                ['type' => 'switch', 'label' => $this->l('Active'), 'name' => 'active', 'is_bool' => true, 'values' => $this->yesNo('active')],
                ['type' => 'text', 'label' => $this->l('Popup title'), 'name' => 'title', 'lang' => true],
                ['type' => 'textarea', 'label' => $this->l('Popup content'), 'name' => 'content', 'lang' => true, 'autoload_rte' => true],
                [
                    'type' => 'checkbox',
                    'label' => $this->l('Show on pages'),
                    'name' => 'pages', // inputs: pages_index, pages_category, pages_product
                    'values' => [
                        'query' => [
                            ['id' => 'index', 'name' => $this->l('Home page')],
                            ['id' => 'category', 'name' => $this->l('Category page')],
                            ['id' => 'product', 'name' => $this->l('Product page')],
                        ],
                        'id' => 'id',
                        'name' => 'name',
                    ],
                ],
                ['type' => 'text', 'label' => $this->l('Category IDs'), 'name' => 'category_ids', 'form_group_class' => 'focustracker-category-ids', 'desc' => $this->l('Comma separated, empty = every category.')],
                ['type' => 'text', 'label' => $this->l('Product IDs'), 'name' => 'product_ids', 'form_group_class' => 'focustracker-product-ids', 'desc' => $this->l('Comma separated, empty = every product.')],
                ['type' => 'date', 'label' => $this->l('Starts'), 'name' => 'date_from', 'desc' => $this->l('Empty = already running.')],
                ['type' => 'date', 'label' => $this->l('Ends'), 'name' => 'date_to', 'desc' => $this->l('Empty = never ends.')],
                ['type' => 'text', 'label' => $this->l('Break after closing'), 'name' => 'break_minutes', 'suffix' => $this->l('minutes'), 'class' => 'fixed-width-sm'],
                ['type' => 'color', 'label' => $this->l('Background color'), 'name' => 'bg_color'],
                [
                    'type' => 'file',
                    'label' => $this->l('Background image'),
                    'name' => 'bg_image',
                    'desc' => $this->l('JPG, PNG or GIF. Replaces the color.'),
                    // the file field can show the current image and a delete link
                    'display_image' => true,
                    'image' => $campaign->bg_image ? '<img src="' . $this->module->getPathUri() . FocusTrackerCampaign::IMG_DIR . $campaign->bg_image . '" style="max-width:250px">' : false,
                ],
                ['type' => 'switch', 'label' => $this->l('Remove image'), 'name' => 'bg_image_delete', 'is_bool' => true, 'values' => $this->yesNo('bg_image_delete')],
                ['type' => 'switch', 'label' => $this->l('Email form'), 'name' => 'subscribe_enabled', 'is_bool' => true, 'values' => $this->yesNo('subscribe'), 'desc' => $this->l('Shows an email field in the popup.')],
                ['type' => 'text', 'label' => $this->l('Voucher for subscribers'), 'name' => 'discount_percent', 'suffix' => '%', 'class' => 'fixed-width-sm', 'form_group_class' => 'focustracker-discount', 'desc' => $this->l('0 = no voucher.')],
            ],
            'submit' => ['title' => $this->l('Save')],
        ];

        // multistore: a shop tree to choose shops - shown only when multistore is on
        if (Shop::isFeatureActive()) {
            $this->fields_form['input'][] = ['type' => 'shop', 'label' => $this->l('Shops'), 'name' => 'checkBoxShopAsso'];
        }

        foreach (FocusTrackerCampaign::PAGES as $page) {
            $this->fields_value['pages_' . $page] = Tools::getValue('pages_' . $page, in_array($page, explode(',', (string) $campaign->pages), true));
        }
        $this->fields_value['bg_image_delete'] = 0;

        return parent::renderForm();
    }

    /**
     * AdminController copies every POST field with the same name as an object property into the object.
     * we fix what doesn't map 1:1: checkboxes -> "index,product", empty dates -> NULL, id lists -> "3,5".
     */
    protected function copyFromPost(&$object, $table)
    {
        parent::copyFromPost($object, $table);

        $object->pages = implode(',', array_filter(FocusTrackerCampaign::PAGES, function ($page) {
            return (bool) Tools::getValue('pages_' . $page);
        }));
        $object->category_ids = implode(',', FocusTrackerCampaign::parseIds($object->category_ids));
        $object->product_ids = implode(',', FocusTrackerCampaign::parseIds($object->product_ids));
        $object->date_from = $object->date_from ?: null;
        $object->date_to = $object->date_to ?: null;
        $object->bg_color = trim((string) $object->bg_color);

        if (Tools::getValue('bg_image_delete')) {
            $object->removeBackgroundImage();
        }
    }

    /**
     * extra validation, called by validateRules() after the checks from FocusTrackerCampaign::$definition.
     * anything added to $this->errors stops the save and shows the form again with the posted values.
     */
    protected function _childValidation()
    {
        foreach (['category_ids' => $this->l('Category IDs'), 'product_ids' => $this->l('Product IDs')] as $field => $label) {
            if (!FocusTrackerCampaign::isIdList(Tools::getValue($field))) {
                $this->errors[] = sprintf($this->l('%s must be numbers separated by commas.'), $label);
            }
        }

        $from = Tools::getValue('date_from');
        $to = Tools::getValue('date_to');
        if ($from && $to && $from > $to) {
            $this->errors[] = $this->l('The start date must be before the end date.');
        }

        if ((int) Tools::getValue('discount_percent') > 100) {
            $this->errors[] = $this->l('The voucher can be at most 100%.');
        }
    }

    /**
     * called by AdminController after add() / update() with the saved id. by default it handles core
     * image types; we replace it with our upload. returning false (or adding errors) keeps the form open.
     * uploaded files are in $_FILES, not in Tools::getValue().
     */
    protected function postImage($id)
    {
        $file = isset($_FILES['bg_image']) ? $_FILES['bg_image'] : null;
        if (!$file || empty($file['name']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return true;
        }

        // upload errors, size, extension and that the file really is an image
        $error = ImageManager::validateUpload($file, Tools::getMaxUploadSize());
        if ($error) {
            $this->errors[] = $error;

            return false;
        }

        // random name: no collisions, no user-controlled names on disk
        $name = sha1(uniqid('', true)) . '.' . strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!move_uploaded_file($file['tmp_name'], FocusTrackerCampaign::getImageDir() . $name)) {
            $this->errors[] = $this->l('Could not save the uploaded image.');

            return false;
        }

        $campaign = new FocusTrackerCampaign((int) $id);
        $campaign->removeBackgroundImage();
        $campaign->bg_image = $name;

        return $campaign->update();
    }

    /**
     * drag & drop in the list sends the new order by ajax: ajax=1&action=updatePositions.
     * AdminController routes it to ajaxProcess<Action>(). $_POST[<table>] holds the rows in the new order,
     * each as "tr_<group>_<id>_<old position>".
     */
    public function ajaxProcessUpdatePositions()
    {
        $ids = [];
        foreach ((array) Tools::getValue($this->table) as $row) {
            $parts = explode('_', $row);
            if (isset($parts[2])) {
                $ids[] = (int) $parts[2];
            }
        }

        $ok = FocusTrackerCampaign::cleanPositions($ids);
        // position changes don't go through ObjectModel::update(), so clear the widget cache ourselves
        $this->module->hookActionObjectFocusTrackerCampaignUpdateAfter();

        $this->ajaxRender(json_encode(['hasError' => !$ok]));
    }

    private function yesNo($prefix)
    {
        return [
            ['id' => $prefix . '_on', 'value' => 1, 'label' => $this->l('Yes')],
            ['id' => $prefix . '_off', 'value' => 0, 'label' => $this->l('No')],
        ];
    }
}
