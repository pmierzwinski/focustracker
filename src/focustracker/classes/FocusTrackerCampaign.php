<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * one campaign = one popup and the rules saying where and when it shows.
 *
 * ObjectModel is presta's legacy ORM: one php class = one database row. you describe the table in
 * static $definition (fields, types, validation), and the parent class gives you for free:
 *   new FocusTrackerCampaign($id, $idLang)  loads the row (and its _lang row if $idLang is given)
 *   ->add(), ->update(), ->delete()          writes the row, the _lang rows (one per language) and the _shop rows
 *   ->validateFields()                       checks every field against 'validate' (a Validate:: method name)
 *   hooks actionObject<Class><Action>Before/After, e.g. actionObjectFocusTrackerCampaignUpdateAfter,
 *   that other modules (and we, see FocusTracker::hookActionObjectFocusTrackerCampaignUpdateAfter) can listen to.
 * most core entities are ObjectModels: Product, Category, Customer, CartRule...
 *
 * the counterpart is the Doctrine entity src/Entity/FocustrackerSubscriber.php - the symfony way to map a table.
 * ObjectModel works everywhere (front and admin), Doctrine only where symfony runs (in 1.7: admin pages, console).
 *
 * the table itself is not generated from $definition - it's created by install/install.sql.
 */
class FocusTrackerCampaign extends ObjectModel
{
    const IMG_DIR = 'views/img/';

    /** values stored in the comma separated 'pages' field; the same names as FrontController::$php_self */
    const PAGES = ['index', 'category', 'product'];

    /** @var string internal name, shown only in the admin */
    public $name;
    /** @var bool */
    public $active = true;
    /** @var int order in the admin list; when several campaigns match a page, the lowest position wins */
    public $position = 0;
    /** @var string e.g. "index,product" */
    public $pages = '';
    /** @var string comma separated ids, empty = every category */
    public $category_ids = '';
    /** @var string comma separated ids, empty = every product */
    public $product_ids = '';
    /** @var string|null Y-m-d, null = no start limit */
    public $date_from;
    /** @var string|null Y-m-d, null = no end limit */
    public $date_to;
    /** @var int minutes the popup stays hidden after closing (kept in a browser cookie) */
    public $break_minutes = 0;
    /** @var string */
    public $bg_color = '';
    /** @var string file name in views/img/ */
    public $bg_image = '';
    /** @var bool show the email form in the popup */
    public $subscribe_enabled = false;
    /** @var int discount for subscribers, 0 = no voucher */
    public $discount_percent = 0;
    /** @var string */
    public $date_add;
    /** @var string */
    public $date_upd;

    /** @var string|array multilang: a string when loaded with $idLang, otherwise [id_lang => value] */
    public $title;
    /** @var string|array multilang, HTML */
    public $content;

    /**
     * the whole mapping. 'lang' => true fields live in focustracker_campaign_lang.
     * date_add / date_upd are filled automatically by ObjectModel::add() / update().
     */
    public static $definition = [
        'table' => 'focustracker_campaign',
        'primary' => 'id_focustracker_campaign',
        'multilang' => true,
        'fields' => [
            'name' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'required' => true, 'size' => 128],
            'active' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'position' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'pages' => ['type' => self::TYPE_STRING, 'validate' => 'isString', 'size' => 64],
            'category_ids' => ['type' => self::TYPE_STRING, 'validate' => 'isString', 'size' => 255],
            'product_ids' => ['type' => self::TYPE_STRING, 'validate' => 'isString', 'size' => 255],
            'date_from' => ['type' => self::TYPE_DATE, 'validate' => 'isDateOrNull', 'allow_null' => true],
            'date_to' => ['type' => self::TYPE_DATE, 'validate' => 'isDateOrNull', 'allow_null' => true],
            'break_minutes' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'bg_color' => ['type' => self::TYPE_STRING, 'validate' => 'isColor', 'size' => 32],
            'bg_image' => ['type' => self::TYPE_STRING, 'validate' => 'isFileName', 'size' => 64],
            'subscribe_enabled' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'discount_percent' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'date_add' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'date_upd' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],

            'title' => ['type' => self::TYPE_STRING, 'lang' => true, 'validate' => 'isGenericName', 'size' => 255],
            'content' => ['type' => self::TYPE_HTML, 'lang' => true, 'validate' => 'isCleanHtml'],
        ],
    ];

    /**
     * multistore: tells presta that focustracker_campaign has a focustracker_campaign_shop table.
     * after this, add() saves the campaign for the shops selected in the admin shop switcher,
     * and the legacy admin list shows only campaigns of the current shop.
     * called from FocusTracker::__construct(), so it's done before any campaign is loaded or listed.
     */
    public static function registerShopAssociation()
    {
        Shop::addTableAssociation(self::$definition['table'], ['type' => 'shop']);
    }

    /**
     * ObjectModel::add() override: new campaigns go to the end of the list.
     * pattern: change what you need, then always call parent - it does the actual insert.
     */
    public function add($autoDate = true, $nullValues = false)
    {
        $this->position = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::$definition['table'] . '`'
        );

        return parent::add($autoDate, $nullValues);
    }

    /**
     * ObjectModel::delete() override: parent removes the rows (main, _lang, _shop),
     * we remove what the database doesn't know about - the image file - and close the gap in positions.
     */
    public function delete()
    {
        $this->removeBackgroundImage();

        if (!parent::delete()) {
            return false;
        }

        return self::cleanPositions();
    }

    /**
     * the campaign to show on a front page, or null.
     *
     * Cache::store / Cache::retrieve is presta's in-memory cache: it lives for one request only.
     * two hooks on the same page ask for the campaign (setMedia and the popup html), the query runs once.
     * the counterpart is the smarty template cache in FocusTracker::renderWidget() - it survives between requests.
     *
     * @return self|null
     */
    public static function findForPage($idShop, $idLang, $page, $idCategory, $idProduct)
    {
        $cacheKey = 'FocusTrackerCampaign::findForPage_' . implode('_', func_get_args());
        if (Cache::isStored($cacheKey)) {
            return Cache::retrieve($cacheKey);
        }

        // DbQuery is a small SQL builder of the legacy Db layer. it only builds the string,
        // so values must still be escaped: (int) for numbers, pSQL() for strings.
        $today = date('Y-m-d');
        $query = (new DbQuery())
            ->select('c.id_focustracker_campaign')
            ->from(self::$definition['table'], 'c')
            ->innerJoin('focustracker_campaign_shop', 'cs', 'cs.id_focustracker_campaign = c.id_focustracker_campaign AND cs.id_shop = ' . (int) $idShop)
            ->where('c.active = 1')
            ->where('FIND_IN_SET("' . pSQL($page) . '", c.pages)')
            ->where('c.date_from IS NULL OR c.date_from <= "' . pSQL($today) . '"')
            ->where('c.date_to IS NULL OR c.date_to >= "' . pSQL($today) . '"')
            ->orderBy('c.position ASC');

        $found = null;
        foreach (Db::getInstance()->executeS($query) as $row) {
            $campaign = new self((int) $row['id_focustracker_campaign'], (int) $idLang);
            if ($campaign->matchesIds($page, (int) $idCategory, (int) $idProduct)) {
                $found = $campaign;
                break;
            }
        }

        Cache::store($cacheKey, $found);

        return $found;
    }

    /**
     * category / product id lists are checked in php: they are short and FIND_IN_SET on two columns
     * with "empty = all" would make the query hard to read.
     */
    public function matchesIds($page, $idCategory, $idProduct)
    {
        if ($page === 'category') {
            return self::idInList($idCategory, $this->category_ids);
        }
        if ($page === 'product') {
            return self::idInList($idProduct, $this->product_ids);
        }

        return true;
    }

    /** css for the popup box: image if there is one, otherwise the color */
    public function getBackgroundStyle($moduleUri)
    {
        if ($this->bg_image !== '' && file_exists(self::getImageDir() . $this->bg_image)) {
            return "background-image: url('" . $moduleUri . self::IMG_DIR . $this->bg_image . "')";
        }

        return Validate::isColor($this->bg_color) && $this->bg_color !== '' ? 'background-color: ' . $this->bg_color : '';
    }

    public function removeBackgroundImage()
    {
        // basename(): only ever touch files inside our own directory
        $file = self::getImageDir() . basename((string) $this->bg_image);
        if ($this->bg_image !== '' && is_file($file)) {
            unlink($file);
        }
        $this->bg_image = '';
    }

    public static function getImageDir()
    {
        return _PS_MODULE_DIR_ . 'focustracker/' . self::IMG_DIR;
    }

    /**
     * rewrites positions as 0, 1, 2... in the current order.
     * used after delete and by the drag & drop in the admin list.
     */
    public static function cleanPositions(array $orderedIds = null)
    {
        $db = Db::getInstance();
        $table = _DB_PREFIX_ . self::$definition['table'];

        if ($orderedIds === null) {
            $orderedIds = array_column(
                $db->executeS('SELECT id_focustracker_campaign FROM `' . $table . '` ORDER BY position, id_focustracker_campaign'),
                'id_focustracker_campaign'
            );
        }

        $ok = true;
        foreach (array_values($orderedIds) as $position => $id) {
            $ok = $ok && $db->update(self::$definition['table'], ['position' => (int) $position], 'id_focustracker_campaign = ' . (int) $id);
        }

        return $ok;
    }

    /**
     * removes a product id from every campaign's product list.
     * called by FocusTracker::hookActionObjectProductDeleteAfter() when a product is deleted.
     *
     * @return int number of campaigns changed
     */
    public static function removeProductId($idProduct)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT id_focustracker_campaign, product_ids FROM `' . _DB_PREFIX_ . self::$definition['table'] . '`'
            . ' WHERE FIND_IN_SET(' . (int) $idProduct . ', product_ids)'
        );

        foreach ($rows as $row) {
            $ids = array_diff(self::parseIds($row['product_ids']), [(int) $idProduct]);
            Db::getInstance()->update(
                self::$definition['table'],
                ['product_ids' => pSQL(implode(',', $ids))],
                'id_focustracker_campaign = ' . (int) $row['id_focustracker_campaign']
            );
        }

        return count($rows);
    }

    /** "3, 5,,12" -> [3, 5, 12] */
    public static function parseIds($value)
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $value))));
    }

    /** "3,5" or "" -> valid; anything else -> invalid */
    public static function isIdList($value)
    {
        $value = trim((string) $value);

        return $value === '' || (bool) preg_match('/^\d+(\s*,\s*\d+)*$/', $value);
    }

    private static function idInList($id, $list)
    {
        $ids = self::parseIds($list);

        return empty($ids) || in_array((int) $id, $ids, true);
    }
}
