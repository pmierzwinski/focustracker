# focustracker

PrestaShop 1.7+ module that shows a popup when the visitor moves the cursor out of the page through the top edge (exit intent).

![alt text](readme_img/1.png)

## Installation

Zip the `src/focustracker` folder (the zip must contain the `focustracker/` folder) and upload it in
*Modules > Module Manager > Upload a module*.

Upgrading from 1.x: uninstall the old version first, then install this one (settings and hooks have changed).

## Configuration

On the configuration page you can set:
-   Popup content (HTML editor, per language)
-   Pages where the popup is displayed: home, category, product
-   Category / product IDs (comma separated, empty = all)
-   Date range, or "active all the time"
-   Break after closing the popup (minutes, kept in a cookie)
-   Popup background: color or image

![alt text](readme_img/2.png)

## Structure

```
focustracker/
├── focustracker.php              # install/uninstall, hooks, config keys
├── classes/
│   └── FocusTrackerConfigForm.php # configuration page: form, validation, saving
└── views/
    ├── templates/hook/popup.tpl  # popup HTML
    ├── css/front.css             # popup styles
    ├── js/front.js               # exit-intent logic (no jQuery)
    ├── js/admin.js               # shows/hides fields on the configuration page
    └── img/                      # uploaded background image
```

Hooks:
-   `actionFrontControllerSetMedia` – adds CSS/JS and `window.focustracker` settings when the popup should be shown
-   `displayBeforeBodyClosingTag` – renders the popup at the end of `<body>`
-   `actionAdminControllerSetMedia` – adds `admin.js` on the configuration page

## Database tables

The module has no tables of its own: everything goes through PrestaShop core classes.
`ps_` is the default prefix (`_DB_PREFIX_`).

| When | Table | What is stored |
|---|---|---|
| install – `parent::install()` | `ps_module` | one row for the module: name, version, active |
| | `ps_module_shop` | in which shops the module is enabled (multistore) |
| | `ps_module_group` | which customer groups see the module on the front (all by default) |
| | `ps_authorization_role` | admin permissions for the module: `ROLE_MOD_MODULE_FOCUSTRACKER_CREATE/READ/UPDATE/DELETE` |
| | `ps_module_access` | which employee profiles get those permissions |
| install – `registerHook()` | `ps_hook` | list of all hook names; a row is added only if the hook doesn't exist yet |
| | `ps_hook_module` | "on hook X call module Y, at position Z" – without it the `hook*` methods never run |
| install, config form, image upload – `Configuration::updateValue()` | `ps_configuration` | one row per `FOCUSTRACKER_*` key |
| | `ps_configuration_lang` | per-language values (`FOCUSTRACKER_TEXT`: one row per language) |

**Uninstall** removes all of the above: `Configuration::deleteByName()` our keys, `parent::uninstall()` the module rows,
permissions, hook links and `ps_hook_module_exceptions` (page exceptions set in *Design > Positions*).
`ps_hook` rows stay – other modules may use the same hooks.

**Every request** only reads:
-   `ps_configuration(_lang)` – all settings are loaded into memory once at the start of the request
-   `ps_hook`, `ps_hook_module`, `ps_module(_shop, _group)`, `ps_hook_module_exceptions` – `Hook::exec()` finds which modules to call
-   `ps_lang` – `Language::getIDs()`, list of shop languages

The uploaded background image is a file in `views/img/`, only its name is saved in `ps_configuration` (`FOCUSTRACKER_BG_IMAGE`).

## Methods

### Overridden `Module` methods

| Method | Called by / when | What it does |
|---|---|---|
| `__construct()` | PrestaShop, every time the module object is created (modules list, before each hook) | Sets name, version, tab, description; `parent::__construct()` loads module state from DB and the context |
| `install()` | Admin: "Install" | `parent::install()`, default settings, registers 3 hooks |
| `uninstall()` | Admin: "Uninstall" | Deletes the image and settings, `parent::uninstall()` removes the module and its hook links |
| `getContent()` | `AdminModulesController`, URL has `configure=focustracker` | Returns the configuration page HTML (delegates to `FocusTrackerConfigForm`). Its existence adds the "Configure" button |

### Hook methods (called by `Hook::exec`)

| Method | Called by / when | What it does |
|---|---|---|
| `hookActionFrontControllerSetMedia()` | `FrontController::setMedia()`, every shop page | When the popup should be shown: adds `front.css`, `front.js` and `window.focustracker` |
| `hookDisplayBeforeBodyClosingTag()` | Theme template, `{hook h='displayBeforeBodyClosingTag'}` | Returns popup HTML from `popup.tpl` or an empty string |
| `hookActionAdminControllerSetMedia()` | `AdminController::setMedia()`, every admin page | Adds `admin.js` on the module configuration page |

### Own methods – `FocusTracker`

| Method | Called by | What it does |
|---|---|---|
| `shouldDisplay()` *(private)* | both front hooks | `isPageEnabled() && isDateActive()`, result cached for the request |
| `isPageEnabled()` *(private)* | `shouldDisplay` | Current page (`php_self`) is checked and category/product ID matches |
| `matchesIds($key, $id)` *(private)* | `isPageEnabled` | Empty list = all; otherwise the ID must be on the list |
| `isDateActive()` *(private)* | `shouldDisplay` | "Active all the time" or today within from–to |
| `getBackgroundStyle()` *(private)* | `hookDisplayBeforeBodyClosingTag` | Background style: image if the file exists, otherwise a valid color |
| `deleteImage()` | `uninstall`, `FocusTrackerConfigForm::processImage` | Deletes the file from `views/img/` and clears the config key |
| `getImageDir()` | `getBackgroundStyle`, `deleteImage`, `FocusTrackerConfigForm` | Disk path to `views/img/` |
| `parseIds($value)` | `matchesIds`, `FocusTrackerConfigForm::saveForm` | `"3, 5,,12"` → `[3, 5, 12]` |

Constants: `KEY_*` (config keys), `FIELD_*` (form-only fields), `DEFAULTS` (keys saved on install with default values),
`PAGES`, `IMG_DIR`.

### Own methods – `FocusTrackerConfigForm`

| Method | Called by | What it does |
|---|---|---|
| `__construct(FocusTracker $module)` | `FocusTracker::getContent` | Keeps the module object (name, paths, translations, messages) |
| `handle()` | `FocusTracker::getContent` | GET: shows the form. POST: validate → image → save → message, then the form again |
| `validateForm()` *(private)* | `handle` | Checks HTML, ID lists, break, color and dates; returns a list of errors |
| `processImage()` *(private)* | `handle` | Deletes the image on request, validates and saves a new one under a random name |
| `saveForm()` *(private)* | `handle` | Saves all fields with `Configuration::updateValue` |
| `renderForm()` *(private)* | `handle` | Describes the fields, configures `HelperForm`, returns form HTML |
| `getFormValues()` *(private)* | `renderForm` | Field values: from the submitted form, otherwise from configuration |
| `switchValues($prefix)` *(private)* | `renderForm` | Yes/No options for `switch` fields |
| `isIdList($value)` *(private)* | `validateForm` | Text is comma separated numbers (or empty) |
| `t($string)` *(private)* | everywhere in the class | `$module->l($string, 'focustrackerconfigform')` – translation outside the main module file |

### Inherited from `Module` (used by the module)

| Method / property | Used in | What it does |
|---|---|---|
| `parent::__construct()` | `__construct` | Loads module id and state from DB, sets `context`, `_path`, translations |
| `parent::install()` | `install` | Rows in `ps_module`, permissions, shops; checks version compatibility |
| `parent::uninstall()` | `uninstall` | Removes the module row, hook links and permissions |
| `registerHook($name)` | `install` | Row in `ps_hook_module`; creates the hook in `ps_hook` if missing |
| `l($text, $specific)` | everywhere in PHP | Translates text (module translations) |
| `fetch($template)` | `hookDisplayBeforeBodyClosingTag` | Renders a Smarty template; `module:` first looks for an override in the theme |
| `displayConfirmation($msg)` | `FocusTrackerConfigForm::handle` | HTML of a green admin message |
| `displayError($errors)` | `FocusTrackerConfigForm::handle` | HTML of a red admin message with errors |
| `getLocalPath()` | `getImageDir` | Disk path: `…/modules/focustracker/` |
| `getPathUri()` / `$_path` | `getBackgroundStyle`, admin hook, form image preview | URL of the module: `/modules/focustracker/` |
| `$context` | everywhere | `Context::getContext()`: controller, language, smarty, shop, customer |
| `$table` | `renderForm` | Module table name (`module`), required by `HelperForm` |

### PrestaShop core classes

| Method | Used in | What it does |
|---|---|---|
| `Configuration::get($key, $idLang)` | hooks, form | Reads a setting from memory; with a language id – the language version |
| `Configuration::updateValue($key, $val, $html)` | `install`, `saveForm`, `processImage`, `deleteImage` | Saves to `ps_configuration(_lang)`; `$html = true` keeps tags |
| `Configuration::deleteByName($key)` | `uninstall` | Removes the key from all configuration tables |
| `Language::getIDs(false)` | `install`, form | IDs of all shop languages, including inactive |
| `Tools::getValue($key, $default)` | form, `isPageEnabled`, admin hook | Reads from `$_POST`, then `$_GET` |
| `Tools::isSubmit($name)` | `handle` | Request has a field with this name (the save button) |
| `Tools::getAdminTokenLite($tab)` | `renderForm` | CSRF token for `AdminModules` |
| `Tools::getMaxUploadSize()` | `processImage` | Upload limit from PHP and PrestaShop settings |
| `Validate::isCleanHtml($html)` | `validateForm` | No scripts, `on…` events, iframes |
| `Validate::isColor($c)` | `validateForm`, `getBackgroundStyle` | Hex color or color name |
| `Validate::isUnsignedInt($n)` | `validateForm` | Whole number ≥ 0 |
| `Validate::isDate($d)` | `validateForm` | Valid `YYYY-MM-DD` date |
| `Media::addJsDef($vars)` | `hookActionFrontControllerSetMedia` | Prints variables as global `var` in the page JS |
| `ImageManager::validateUpload($file, $max)` | `processImage` | Error text, or `false` when the file is a valid image |
| `Context::getContext()` | `FocusTrackerConfigForm` | Current request context (outside the module class) |
| `AdminController::$currentIndex` | `renderForm` | Base URL of the current admin page – form target |

### Controller, Smarty, HelperForm

| Method / property | Used in | What it does |
|---|---|---|
| `controller->php_self` | `isPageEnabled` | Shop page name: `index`, `category`, `product`… |
| `controller->registerStylesheet($id, $path, $opt)` | `hookActionFrontControllerSetMedia` | Adds CSS to the theme asset list |
| `controller->registerJavascript($id, $path, $opt)` | `hookActionFrontControllerSetMedia` | Adds JS to the theme asset list (`position: bottom`) |
| `controller->addJS($url)` | `hookActionAdminControllerSetMedia` | Adds JS on an admin page (older admin API) |
| `controller->getLanguages()` | `renderForm` | Languages for the form language switcher |
| `context->language->id` | `hookDisplayBeforeBodyClosingTag` | Language the customer browses the shop in |
| `context->smarty->assign($name, $val)` | `hookDisplayBeforeBodyClosingTag` | Passes a variable to the `.tpl` template |
| `new HelperForm()` | `renderForm` | Admin form generator: `module`, `token`, `currentIndex`, `submit_action`, `languages`, `fields_value`… |
| `HelperForm::generateForm($forms)` | `renderForm` | Returns form HTML built from the array description |
| `{l s='…' mod='focustracker'}` | `popup.tpl` | Translatable text in a Smarty template |
| `{$var nofilter}` | `popup.tpl` | Turns off automatic HTML escaping of the variable |
