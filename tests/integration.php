<?php
/**
 * Integration tests of the focustracker module, run inside the shop container: tests/run.sh
 *
 * They use the real shop: database, HTTP requests to the front and the admin, bin/console.
 * Each test prints PASS/FAIL; the script exits with 1 if anything failed.
 * Test data (campaigns, subscribers, vouchers) is removed at the end; the module stays installed.
 */

define('_PS_ADMIN_DIR_', '/var/www/html/admin-dev');
require '/var/www/html/config/config.inc.php';

const SHOP = 'http://localhost';          // apache inside the container
const SHOP_HOST = 'localhost:8080';       // PS_DOMAIN - sent as Host, so presta doesn't redirect
const ADMIN_EMAIL = 'demo@prestashop.com';
const ADMIN_PASSWD = 'prestashop_demo';

$failures = 0;
$tmp = sys_get_temp_dir() . '/focustracker-tests-' . getmypid();
@mkdir($tmp);

function check($name, $condition, $details = '')
{
    global $failures;
    echo ($condition ? "  PASS  " : "  FAIL  ") . $name . ($condition || $details === '' ? '' : "\n        " . $details) . "\n";
    if (!$condition) {
        ++$failures;
    }
}

function section($title)
{
    echo "\n" . $title . "\n";
}

/** HTTP request to the shop; $jar keeps cookies between calls of one "visitor" */
function http($url, $jar, array $post = null, array $headers = [])
{
    $url = str_replace(['https://' . SHOP_HOST, 'http://' . SHOP_HOST], SHOP, $url);
    if (strpos($url, 'http') !== 0) {
        $url = SHOP . '/' . ltrim($url, '/');
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEJAR => $jar,
        CURLOPT_COOKIEFILE => $jar,
        CURLOPT_HTTPHEADER => array_merge(['Host: ' . SHOP_HOST], $headers),
    ]);
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    $head = substr((string) $raw, 0, $headerSize);
    preg_match('/^Location:\s*(.+)$/mi', $head, $m);

    return ['status' => $status, 'body' => substr((string) $raw, $headerSize), 'location' => isset($m[1]) ? trim($m[1]) : null];
}

/** follows redirects (max 5) */
function httpFollow($url, $jar, array $post = null, array $headers = [])
{
    $response = http($url, $jar, $post, $headers);
    for ($i = 0; $i < 5 && $response['location']; ++$i) {
        $response = http($response['location'], $jar);
    }

    return $response;
}

function db()
{
    return Db::getInstance();
}

function statCount($idCampaign, $event)
{
    return (int) db()->getValue('SELECT SUM(`count`) FROM ' . _DB_PREFIX_ . 'focustracker_stat WHERE id_focustracker_campaign = ' . (int) $idCampaign . ' AND event = "' . pSQL($event) . '"');
}

function html_attr($html, $pattern)
{
    return preg_match($pattern, $html, $m) ? html_entity_decode($m[1]) : null;
}

$module = Module::getInstanceByName('focustracker');
$oldMailMethod = Configuration::get('PS_MAIL_METHOD');
Configuration::updateValue('PS_MAIL_METHOD', 3); // 3 = never send emails (no mail server in docker)

// clean state
db()->execute('DELETE FROM ' . _DB_PREFIX_ . 'focustracker_stat');
db()->execute('DELETE FROM ' . _DB_PREFIX_ . 'focustracker_subscriber');
foreach (db()->executeS('SELECT id_focustracker_campaign FROM ' . _DB_PREFIX_ . 'focustracker_campaign') as $row) {
    (new FocusTrackerCampaign((int) $row['id_focustracker_campaign']))->delete();
}

// ---------------------------------------------------------------------------------------------------
section('1. install');

check('module is installed and active', Validate::isLoadedObject($module) && Module::isEnabled('focustracker'));
$tables = array_column(db()->executeS('SHOW TABLES LIKE "' . _DB_PREFIX_ . 'focustracker%"'), 'Tables_in_' . _DB_NAME_ . ' (' . _DB_PREFIX_ . 'focustracker%)');
check('5 tables created', count($tables) === 5, implode(', ', $tables));
$hooks = array_column(db()->executeS('SELECT h.name FROM ' . _DB_PREFIX_ . 'hook_module hm JOIN ' . _DB_PREFIX_ . 'hook h USING(id_hook) WHERE hm.id_module = ' . (int) $module->id), 'name');
check('10 hooks registered', count($hooks) === 10, implode(', ', $hooks));
check('own hooks exist', Hook::getIdByName(FocusTracker::HOOK_SUBSCRIBE) && Hook::getIdByName(FocusTracker::HOOK_POPUP_FOOTER));
$tabs = array_column(db()->executeS('SELECT class_name FROM ' . _DB_PREFIX_ . 'tab WHERE module = "focustracker"'), 'class_name');
sort($tabs);
check('3 menu tabs, no _MTR copy', $tabs === ['AdminFocusTracker', 'AdminFocusTrackerCampaigns', 'AdminFocusTrackerSubscribers'], implode(', ', $tabs));
check('default configuration', (int) Configuration::get(FocusTracker::KEY_STATS_DAYS) === 90 && strlen(Configuration::get(FocusTracker::KEY_CRON_TOKEN)) === 32);

// ---------------------------------------------------------------------------------------------------
section('2. ObjectModel: FocusTrackerCampaign');

$campaign = new FocusTrackerCampaign();
$campaign->name = 'Test home + product';
$campaign->pages = 'index,product';
$campaign->subscribe_enabled = true;
$campaign->discount_percent = 10;
$campaign->product_ids = '1,99999';
foreach (Language::getIDs(false) as $idLang) {
    $campaign->title[$idLang] = 'Wait!';
    $campaign->content[$idLang] = '<p>Before you go...</p>';
}
check('add() saves the campaign', $campaign->add());
check('_lang rows for every language', (int) db()->getValue('SELECT COUNT(*) FROM ' . _DB_PREFIX_ . 'focustracker_campaign_lang WHERE id_focustracker_campaign = ' . (int) $campaign->id) === count(Language::getIDs(false)));
check('_shop row (shop association)', (bool) db()->getValue('SELECT 1 FROM ' . _DB_PREFIX_ . 'focustracker_campaign_shop WHERE id_focustracker_campaign = ' . (int) $campaign->id));

$second = new FocusTrackerCampaign();
$second->name = 'Test category';
$second->pages = 'category';
$second->add();
$third = new FocusTrackerCampaign();
$third->name = 'Test to delete';
$third->add();
check('positions 0, 1, 2', [(int) $campaign->position, (int) $second->position, (int) $third->position] === [0, 1, 2]);
$second->delete();
$third = new FocusTrackerCampaign((int) $third->id);
check('delete() closes the gap in positions', (int) $third->position === 1);
$third->delete();

$found = FocusTrackerCampaign::findForPage((int) Configuration::get('PS_SHOP_DEFAULT'), 1, 'index', 0, 0);
check('findForPage() finds it for the home page', $found && (int) $found->id === (int) $campaign->id);
check('findForPage() nothing for a category page', FocusTrackerCampaign::findForPage((int) Configuration::get('PS_SHOP_DEFAULT'), 1, 'category', 3, 0) === null);
check('validation from $definition', (new FocusTrackerCampaign())->validateFields(false, true) !== true);

// ---------------------------------------------------------------------------------------------------
section('3. front: popup (hook method) and banner (widget)');

$visitor = $tmp . '/visitor.txt';
$home = httpFollow('/', $visitor);
check('home page loads', $home['status'] === 200, 'status ' . $home['status']);
check('popup html before </body>', strpos($home['body'], 'id="focustracker-popup"') !== false);
check('Media::addJsDef -> var focustracker', (bool) preg_match('/var focustracker = \{/', $home['body']));
check('front.js registered', strpos($home['body'], 'modules/focustracker/views/js/front.js') !== false);
check('email form in the popup', strpos($home['body'], 'focustracker__form') !== false);
$token = html_attr($home['body'], '/name="token" value="([^"]+)"/');
$subscribeUrl = html_attr($home['body'], '/class="focustracker__form" method="post" action="([^"]+)"/');
preg_match('/var focustracker = (\{.*?\});/s', $home['body'], $m);
$jsConfig = isset($m[1]) ? json_decode($m[1], true) : [];
check('js config has trackUrl and token', !empty($jsConfig['trackUrl']) && !empty($jsConfig['token']));

// friendly urls: in dev mode presta answers non-canonical urls with a "this page has moved" page instead of a redirect
$product = httpFollow(Context::getContext()->link->getProductLink(1), $tmp . '/product.txt');
check('product page: widget banner (renderWidget)', strpos($product['body'], 'focustracker-banner') !== false);
check('banner carries data-* attributes', (bool) preg_match('/data-focustracker-open\s+data-campaign-id="' . (int) $campaign->id . '"/', $product['body']));

$category = httpFollow(Context::getContext()->link->getCategoryLink(3), $tmp . '/category.txt');
check('category page: no popup (not in pages)', $category['status'] === 200 && strpos($category['body'], 'id="category"') !== false && strpos($category['body'], 'focustracker-popup') === false);

// ---------------------------------------------------------------------------------------------------
section('4. front controller: ajax (track.php)');

$track = http($jsConfig['trackUrl'], $visitor, ['action' => 'view', 'id_campaign' => $campaign->id, 'token' => $jsConfig['token']], ['Accept: application/json']);
check('track view answers json ok', $track['status'] === 200 && json_decode($track['body'], true) === ['ok' => true], $track['status'] . ' ' . substr($track['body'], 0, 200));
check('view counted', statCount($campaign->id, 'view') === 1);
$bad = http($jsConfig['trackUrl'], $visitor, ['action' => 'view', 'id_campaign' => $campaign->id, 'token' => 'wrong'], ['Accept: application/json']);
check('wrong token -> 400', $bad['status'] === 400);

// ---------------------------------------------------------------------------------------------------
section('5. front controller: form + redirect (subscribe.php)');

$email = 'test-' . time() . '@example.com';
$post = http($subscribeUrl, $visitor, ['email' => $email, 'token' => $token, 'id_campaign' => $campaign->id], ['Referer: http://' . SHOP_HOST . '/']);
check('subscribe redirects back', in_array($post['status'], [301, 302], true), 'status ' . $post['status']);
$subscriber = db()->getRow('SELECT * FROM ' . _DB_PREFIX_ . 'focustracker_subscriber WHERE email = "' . pSQL($email) . '"');
check('subscriber saved', (bool) $subscriber);
$cartRule = $subscriber ? new CartRule((int) $subscriber['id_cart_rule']) : null;
check('voucher (CartRule) created', $cartRule && Validate::isLoadedObject($cartRule) && (float) $cartRule->reduction_percent === 10.0 && strpos($cartRule->code, 'FT') === 0);
check('subscribe counted', statCount($campaign->id, 'subscribe') === 1);
$after = httpFollow('/', $visitor);
check('success message shown after redirect', stripos($after['body'], 'Check your mailbox') !== false);
check('no popup once subscribed (presta cookie)', strpos($after['body'], 'id="focustracker-popup"') === false);

$other = $tmp . '/other.txt';
$otherHome = httpFollow('/', $other);
$otherToken = html_attr($otherHome['body'], '/name="token" value="([^"]+)"/');
http($subscribeUrl, $other, ['email' => $email, 'token' => $otherToken, 'id_campaign' => $campaign->id]);
http($subscribeUrl, $other, ['email' => 'not-an-email', 'token' => $otherToken, 'id_campaign' => $campaign->id]);
http($subscribeUrl, $other, ['email' => 'x' . $email, 'token' => 'wrong', 'id_campaign' => $campaign->id]);
check('duplicate, invalid email and wrong token are rejected', (int) db()->getValue('SELECT COUNT(*) FROM ' . _DB_PREFIX_ . 'focustracker_subscriber') === 1);

// ---------------------------------------------------------------------------------------------------
section('6. hooks reacting to shop events');

$customer = new Customer((int) db()->getValue('SELECT id_customer FROM ' . _DB_PREFIX_ . 'customer ORDER BY id_customer DESC'));
db()->update('focustracker_subscriber', ['email' => pSQL($customer->email)], 'email = "' . pSQL($email) . '"');
Hook::exec('actionCustomerAccountAdd', ['newCustomer' => $customer]);
check('actionCustomerAccountAdd links the customer', (int) db()->getValue('SELECT id_customer FROM ' . _DB_PREFIX_ . 'focustracker_subscriber WHERE email = "' . pSQL($customer->email) . '"') === (int) $customer->id);

$fakeOrder = new class((int) $cartRule->id) {
    private $idCartRule;

    public function __construct($idCartRule)
    {
        $this->idCartRule = $idCartRule;
    }

    public function getCartRules()
    {
        return [['id_cart_rule' => $this->idCartRule]];
    }
};
Hook::exec('actionValidateOrder', ['order' => $fakeOrder]);
check('actionValidateOrder marks the subscriber converted', (int) db()->getValue('SELECT converted FROM ' . _DB_PREFIX_ . 'focustracker_subscriber WHERE id_cart_rule = ' . (int) $cartRule->id) === 1);
check('order counted', statCount($campaign->id, 'order') === 1);

Hook::exec('actionObjectProductDeleteAfter', ['object' => (object) ['id' => 99999]]);
check('actionObjectProductDeleteAfter removes the product id', (new FocusTrackerCampaign((int) $campaign->id))->product_ids === '1');

// ---------------------------------------------------------------------------------------------------
section('7. one job, two ways: cron url and console command');

db()->insert('focustracker_stat', ['id_focustracker_campaign' => (int) $campaign->id, 'id_shop' => 1, 'date' => '2020-01-01', 'event' => 'view', 'count' => 5]);
$cronUrl = Context::getContext()->link->getModuleLink('focustracker', 'cron', ['token' => 'wrong']);
check('cron with wrong token -> 403', http($cronUrl, $tmp . '/cron.txt')['status'] === 403);
$cron = http($module->getCronUrl(), $tmp . '/cron.txt');
check('cron purges old stats', $cron['status'] === 200 && $cron['body'] === 'deleted 1 stat rows', $cron['status'] . ' ' . $cron['body']);

db()->insert('focustracker_stat', ['id_focustracker_campaign' => (int) $campaign->id, 'id_shop' => 1, 'date' => '2020-01-01', 'event' => 'view', 'count' => 5]);
exec('php /var/www/html/bin/console focustracker:stats:purge --days=30 2>&1', $out, $code);
$out = implode("\n", array_filter($out, function ($line) { return strpos($line, '[translation]') === false; }));
check('console command purges old stats', $code === 0 && strpos($out, 'Deleted 1 stat rows') !== false, $out);
unset($out);

// ---------------------------------------------------------------------------------------------------
section('8. back office: legacy pages and symfony pages');

$admin = $tmp . '/admin.txt';
$login = http('/admin-dev/index.php?controller=AdminLogin', $admin, ['ajax' => 1, 'controller' => 'AdminLogin', 'submitLogin' => 1, 'email' => ADMIN_EMAIL, 'passwd' => ADMIN_PASSWD, 'stay_logged_in' => 0]);
check('admin login', strpos($login['body'], '"hasErrors":false') !== false, substr($login['body'], 0, 200));

$idEmployee = (int) db()->getValue('SELECT id_employee FROM ' . _DB_PREFIX_ . 'employee WHERE email = "' . pSQL(ADMIN_EMAIL) . '"');
$legacyToken = function ($controller) use ($idEmployee) {
    return Tools::getAdminToken($controller . (int) Tab::getIdFromClassName($controller) . $idEmployee);
};

$list = httpFollow('/admin-dev/index.php?controller=AdminFocusTrackerCampaigns&token=' . $legacyToken('AdminFocusTrackerCampaigns'), $admin);
check('campaign list (HelperList)', $list['status'] === 200 && strpos($list['body'], 'Test home + product') !== false, 'status ' . $list['status']);
check('list shows stats from _join', (bool) preg_match('/<td[^>]*>\s*1\s*<\/td>/', $list['body']));
$form = httpFollow('/admin-dev/index.php?controller=AdminFocusTrackerCampaigns&addfocustracker_campaign&token=' . $legacyToken('AdminFocusTrackerCampaigns'), $admin);
check('campaign form (fields_form)', strpos($form['body'], 'name="pages_index"') !== false && strpos($form['body'], 'views/js/admin.js') !== false);

$configure = httpFollow('/admin-dev/index.php?controller=AdminModules&configure=focustracker&token=' . $legacyToken('AdminModules'), $admin);
check('configuration page (getContent + HelperForm)', strpos($configure['body'], 'General settings') !== false && strpos($configure['body'], 'focustracker:stats:purge') !== false);

$subscribersLink = html_attr($list['body'], '#href="([^"]*/modules/focustracker/subscribers[^"]*)"#');
check('menu links to the symfony page (route_name tab)', $subscribersLink !== null);
$subscribers = httpFollow($subscribersLink, $admin);
check('subscribers grid', $subscribers['status'] === 200 && strpos($subscribers['body'], 'focustracker_subscriber_grid') !== false && strpos($subscribers['body'], $customer->email) !== false, 'status ' . $subscribers['status']);

$settingsLink = html_attr($subscribers['body'], '#href="([^"]*/modules/focustracker/mail-settings[^"]*)"#');
$settings = httpFollow($settingsLink, $admin);
$csrf = html_attr($settings['body'], '/name="form\[_token\]"[^>]*value="([^"]+)"/');
check('mail settings form (symfony form)', $settings['status'] === 200 && $csrf !== null, 'status ' . $settings['status']);
$saved = http($settingsLink, $admin, ['form' => ['mail_enabled' => 0, 'voucher_days' => 15, '_token' => $csrf]]);
Configuration::loadConfiguration();
check('mail settings saved and redirected', in_array($saved['status'], [301, 302], true) && (int) Configuration::get(FocusTracker::KEY_VOUCHER_DAYS) === 15, 'status ' . $saved['status']);
$invalid = http($settingsLink, $admin, ['form' => ['mail_enabled' => 0, 'voucher_days' => 999, '_token' => $csrf]]);
Configuration::loadConfiguration();
check('Range constraint rejects 999 days and shows the error', $invalid['status'] === 200 && strpos($invalid['body'], '365 or less') !== false && (int) Configuration::get(FocusTracker::KEY_VOUCHER_DAYS) === 15, 'status ' . $invalid['status']);
Configuration::updateValue(FocusTracker::KEY_MAIL_ENABLED, 1);
Configuration::updateValue(FocusTracker::KEY_VOUCHER_DAYS, 30);

$idSubscriber = (int) db()->getValue('SELECT id_focustracker_subscriber FROM ' . _DB_PREFIX_ . 'focustracker_subscriber');
$deleteUrl = html_attr($subscribers['body'], '#data-url="([^"]*/subscribers/' . $idSubscriber . '/delete[^"]*)"#');
$delete = http($deleteUrl, $admin, []);
check('grid delete action (Doctrine ORM remove)', in_array($delete['status'], [301, 302], true) && !db()->getValue('SELECT 1 FROM ' . _DB_PREFIX_ . 'focustracker_subscriber WHERE id_focustracker_subscriber = ' . $idSubscriber), 'status ' . $delete['status'] . ' url ' . $deleteUrl);

// cleanup of the data above, before the install/upgrade tests
$campaign->delete();
$cartRule->delete();
db()->execute('DELETE FROM ' . _DB_PREFIX_ . 'focustracker_stat');

function console($command)
{
    exec('php /var/www/html/bin/console ' . $command . ' 2>&1', $out, $code);

    return [$code, implode("\n", array_filter($out, function ($line) { return strpos($line, '[translation]') === false; }))];
}

// ---------------------------------------------------------------------------------------------------
section('9. upgrade from 2.x (upgrade/upgrade-3.0.0.php)');

// pretend the shop has 2.0.0 installed, with its settings in ps_configuration
db()->update('module', ['version' => '2.0.0'], 'name = "focustracker"');
Configuration::updateValue('FOCUSTRACKER_TEXT', [1 => '<p>Old popup</p>'], true);
Configuration::updateValue('FOCUSTRACKER_PAGE_INDEX', 1);
Configuration::updateValue('FOCUSTRACKER_PAGE_PRODUCT', 1);
Configuration::updateValue('FOCUSTRACKER_PRODUCT_IDS', '5,7');
Configuration::updateValue('FOCUSTRACKER_ALWAYS', 1);
Configuration::updateValue('FOCUSTRACKER_BREAK', 15);
Configuration::updateValue('FOCUSTRACKER_BG_COLOR', '#ff0000');

list($code, $out) = console('prestashop:module upgrade focustracker');
check('upgrade succeeds', $code === 0, $out);
Configuration::loadConfiguration();
check('version saved as 3.0.0', db()->getValue('SELECT version FROM ' . _DB_PREFIX_ . 'module WHERE name = "focustracker"') === '3.0.0');
$migrated = new FocusTrackerCampaign((int) db()->getValue('SELECT id_focustracker_campaign FROM ' . _DB_PREFIX_ . 'focustracker_campaign WHERE name = "Migrated from 2.x"'), 1);
check('2.x settings became a campaign', Validate::isLoadedObject($migrated)
    && $migrated->pages === 'index,product' && $migrated->product_ids === '5,7' && (int) $migrated->break_minutes === 15
    && $migrated->bg_color === '#ff0000' && $migrated->content === '<p>Old popup</p>' && $migrated->date_from === null);
// checked in the database: Configuration and Hook keep static caches inside this test process
check('old 2.x keys deleted', !db()->getValue('SELECT 1 FROM ' . _DB_PREFIX_ . 'configuration WHERE name IN ("FOCUSTRACKER_TEXT", "FOCUSTRACKER_BREAK", "FOCUSTRACKER_PAGE_INDEX")'));
$migrated->delete();

// ---------------------------------------------------------------------------------------------------
section('10. uninstall removes everything, install brings it back');

list($code, $out) = console('prestashop:module uninstall focustracker');
check('uninstall succeeds', $code === 0, $out);
check('tables dropped', !db()->executeS('SHOW TABLES LIKE "' . _DB_PREFIX_ . 'focustracker%"'));
check('tabs removed', !db()->getValue('SELECT 1 FROM ' . _DB_PREFIX_ . 'tab WHERE module = "focustracker"'));
check('own hooks removed', !db()->getValue('SELECT 1 FROM ' . _DB_PREFIX_ . 'hook WHERE name IN ("' . FocusTracker::HOOK_SUBSCRIBE . '", "' . FocusTracker::HOOK_POPUP_FOOTER . '")'));
check('configuration removed', !db()->getValue('SELECT 1 FROM ' . _DB_PREFIX_ . 'configuration WHERE name LIKE "FOCUSTRACKER%"'));

list($code, $out) = console('prestashop:module install focustracker');
check('install again succeeds', $code === 0, $out);
list($code, $out) = console('focustracker:stats:purge');
check('console command available after install', $code === 0, $out);

// ---------------------------------------------------------------------------------------------------
Configuration::updateValue('PS_MAIL_METHOD', $oldMailMethod);
array_map('unlink', glob($tmp . '/*'));
rmdir($tmp);

echo "\n" . ($failures ? $failures . ' FAILED' : 'ALL PASSED') . "\n";
exit($failures ? 1 : 0);
