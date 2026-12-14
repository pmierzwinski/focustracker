<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Module configuration page (back office): form rendering, validation and saving.
 * Created in FocusTracker::getContent().
 */
class FocusTrackerConfigForm
{
    /** @var FocusTracker */
    private $module;

    public function __construct(FocusTracker $module)
    {
        $this->module = $module;
    }

    /** Handles GET (show form) and POST (validate, save, show form again). */
    public function handle()
    {
        $output = '';

        if (Tools::isSubmit('submit' . $this->module->name)) {
            $errors = $this->validateForm();
            if (empty($errors)) {
                $errors = $this->processImage();
            }

            if (empty($errors)) {
                $this->saveForm();
                $output = $this->module->displayConfirmation($this->t('Settings updated.'));
            } else {
                $output = $this->module->displayError($errors);
            }
        }

        return $output . $this->renderForm();
    }

    private function validateForm()
    {
        $errors = [];

        foreach (Language::getIDs(false) as $idLang) {
            if (!Validate::isCleanHtml(Tools::getValue(FocusTracker::KEY_TEXT . '_' . $idLang))) {
                $errors[] = $this->t('Popup content contains forbidden HTML (e.g. scripts).');
                break;
            }
        }

        if (!$this->isIdList(Tools::getValue(FocusTracker::KEY_CATEGORY_IDS))) {
            $errors[] = $this->t('Category IDs must be numbers separated by commas.');
        }
        if (!$this->isIdList(Tools::getValue(FocusTracker::KEY_PRODUCT_IDS))) {
            $errors[] = $this->t('Product IDs must be numbers separated by commas.');
        }

        $break = trim((string) Tools::getValue(FocusTracker::KEY_BREAK));
        if ($break !== '' && !Validate::isUnsignedInt($break)) {
            $errors[] = $this->t('Break must be a whole number of minutes.');
        }

        $color = trim((string) Tools::getValue(FocusTracker::KEY_BG_COLOR));
        if ($color !== '' && !Validate::isColor($color)) {
            $errors[] = $this->t('Invalid background color.');
        }

        if (!Tools::getValue(FocusTracker::KEY_ALWAYS)) {
            $from = (string) Tools::getValue(FocusTracker::KEY_DATE_FROM);
            $to = (string) Tools::getValue(FocusTracker::KEY_DATE_TO);
            if (!Validate::isDate($from) || !Validate::isDate($to)) {
                $errors[] = $this->t('Set both dates or turn on "Active all the time".');
            } elseif ($from > $to) {
                $errors[] = $this->t('"Date from" must be before "Date to".');
            }
        }

        return $errors;
    }

    private function saveForm()
    {
        $text = [];
        foreach (Language::getIDs(false) as $idLang) {
            $text[$idLang] = (string) Tools::getValue(FocusTracker::KEY_TEXT . '_' . $idLang);
        }
        Configuration::updateValue(FocusTracker::KEY_TEXT, $text, true); // true = value contains HTML

        foreach (FocusTracker::PAGES as $page) {
            Configuration::updateValue(FocusTracker::KEY_PAGE . '_' . $page, (int) Tools::getValue(FocusTracker::KEY_PAGE . '_' . $page));
        }

        Configuration::updateValue(FocusTracker::KEY_CATEGORY_IDS, implode(',', $this->module->parseIds(Tools::getValue(FocusTracker::KEY_CATEGORY_IDS))));
        Configuration::updateValue(FocusTracker::KEY_PRODUCT_IDS, implode(',', $this->module->parseIds(Tools::getValue(FocusTracker::KEY_PRODUCT_IDS))));
        Configuration::updateValue(FocusTracker::KEY_ALWAYS, (int) Tools::getValue(FocusTracker::KEY_ALWAYS));
        Configuration::updateValue(FocusTracker::KEY_DATE_FROM, (string) Tools::getValue(FocusTracker::KEY_DATE_FROM));
        Configuration::updateValue(FocusTracker::KEY_DATE_TO, (string) Tools::getValue(FocusTracker::KEY_DATE_TO));
        Configuration::updateValue(FocusTracker::KEY_BREAK, (int) Tools::getValue(FocusTracker::KEY_BREAK));
        Configuration::updateValue(FocusTracker::KEY_BG_COLOR, trim((string) Tools::getValue(FocusTracker::KEY_BG_COLOR)));
    }

    /** @return string[] errors */
    private function processImage()
    {
        if (Tools::getValue(FocusTracker::FIELD_BG_IMAGE_DELETE)) {
            $this->module->deleteImage();
        }

        // Uploaded files are in $_FILES, not in GET/POST, so Tools::getValue() can't see them.
        $file = isset($_FILES[FocusTracker::KEY_BG_IMAGE]) ? $_FILES[FocusTracker::KEY_BG_IMAGE] : null;
        if (!$file || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return [];
        }

        // Checks upload errors, size, extension and that the file really is an image.
        $error = ImageManager::validateUpload($file, Tools::getMaxUploadSize());
        if ($error) {
            return [$error];
        }

        // Random name: no collisions, no user-controlled file names on disk.
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $name = sha1(uniqid('', true)) . '.' . $extension;

        if (!move_uploaded_file($file['tmp_name'], $this->module->getImageDir() . $name)) {
            return [$this->t('Could not save the uploaded image.')];
        }

        $this->module->deleteImage();
        Configuration::updateValue(FocusTracker::KEY_BG_IMAGE, $name);

        return [];
    }

    private function renderForm()
    {
        $image = (string) Configuration::get(FocusTracker::KEY_BG_IMAGE);

        $inputs = [
            [
                'type' => 'textarea',
                'label' => $this->t('Popup content'),
                'name' => FocusTracker::KEY_TEXT,
                'lang' => true,
                'autoload_rte' => true, // WYSIWYG editor
            ],
            [
                'type' => 'checkbox',
                'label' => $this->t('Show on pages'),
                'name' => FocusTracker::KEY_PAGE, // HelperForm appends '_' . id: FOCUSTRACKER_PAGE_INDEX, ...
                'values' => [
                    'query' => [
                        ['id' => 'INDEX', 'name' => $this->t('Home page')],
                        ['id' => 'CATEGORY', 'name' => $this->t('Category page')],
                        ['id' => 'PRODUCT', 'name' => $this->t('Product page')],
                    ],
                    'id' => 'id',
                    'name' => 'name',
                ],
            ],
            [
                'type' => 'text',
                'label' => $this->t('Category IDs'),
                'name' => FocusTracker::KEY_CATEGORY_IDS,
                'desc' => $this->t('Comma separated, e.g. 3,5,12. Leave empty to show on every category.'),
                'form_group_class' => 'focustracker-category-ids',
            ],
            [
                'type' => 'text',
                'label' => $this->t('Product IDs'),
                'name' => FocusTracker::KEY_PRODUCT_IDS,
                'desc' => $this->t('Comma separated, e.g. 1,7. Leave empty to show on every product.'),
                'form_group_class' => 'focustracker-product-ids',
            ],
            [
                'type' => 'switch',
                'label' => $this->t('Active all the time'),
                'name' => FocusTracker::KEY_ALWAYS,
                'is_bool' => true,
                'values' => $this->switchValues('always'),
            ],
            [
                'type' => 'date',
                'label' => $this->t('Date from'),
                'name' => FocusTracker::KEY_DATE_FROM,
                'form_group_class' => 'focustracker-dates',
            ],
            [
                'type' => 'date',
                'label' => $this->t('Date to'),
                'name' => FocusTracker::KEY_DATE_TO,
                'form_group_class' => 'focustracker-dates',
            ],
            [
                'type' => 'text',
                'label' => $this->t('Break between popups'),
                'name' => FocusTracker::KEY_BREAK,
                'suffix' => $this->t('minutes'),
                'class' => 'fixed-width-sm',
                'desc' => $this->t('After closing, the popup is hidden for this long. 0 = no break.'),
            ],
            [
                'type' => 'color',
                'label' => $this->t('Background color'),
                'name' => FocusTracker::KEY_BG_COLOR,
                'desc' => $this->t('Used when there is no background image.'),
            ],
            [
                'type' => 'file',
                'label' => $this->t('Background image'),
                'name' => FocusTracker::KEY_BG_IMAGE,
                'desc' => $this->t('JPG, PNG or GIF, recommended 500x250 px.'),
            ],
        ];

        if ($image !== '') {
            $inputs[] = [
                'type' => 'html',
                'label' => $this->t('Current image'),
                'name' => FocusTracker::FIELD_BG_IMAGE_PREVIEW,
                'html_content' => '<img src="' . $this->module->getPathUri() . FocusTracker::IMG_DIR . $image . '" alt="" style="max-width:250px">',
            ];
            $inputs[] = [
                'type' => 'switch',
                'label' => $this->t('Remove image'),
                'name' => FocusTracker::FIELD_BG_IMAGE_DELETE,
                'is_bool' => true,
                'values' => $this->switchValues('delete'),
            ];
        }

        $form = [
            'form' => [
                'legend' => ['title' => $this->t('Settings'), 'icon' => 'icon-cogs'],
                'input' => $inputs,
                'submit' => ['title' => $this->t('Save')],
            ],
        ];

        $helper = new HelperForm();
        $helper->module = $this->module;
        $helper->table = $this->module->table;
        $helper->name_controller = $this->module->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&' . http_build_query(['configure' => $this->module->name]);
        $helper->submit_action = 'submit' . $this->module->name;
        $helper->languages = Context::getContext()->controller->getLanguages();
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = (int) Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG');
        $helper->fields_value = $this->getFormValues();

        return $helper->generateForm([$form]);
    }

    private function getFormValues()
    {
        $values = [];
        foreach (FocusTracker::DEFAULTS as $key => $default) {
            $values[$key] = Tools::getValue($key, Configuration::get($key));
        }
        $values[FocusTracker::FIELD_BG_IMAGE_DELETE] = 0;

        foreach (Language::getIDs(false) as $idLang) {
            $values[FocusTracker::KEY_TEXT][$idLang] = Tools::getValue(
                FocusTracker::KEY_TEXT . '_' . $idLang,
                Configuration::get(FocusTracker::KEY_TEXT, $idLang)
            );
        }

        return $values;
    }

    private function switchValues($prefix)
    {
        return [
            ['id' => $prefix . '_on', 'value' => 1, 'label' => $this->t('Yes')],
            ['id' => $prefix . '_off', 'value' => 0, 'label' => $this->t('No')],
        ];
    }

    private function isIdList($value)
    {
        $value = trim((string) $value);

        return $value === '' || (bool) preg_match('/^\d+(\s*,\s*\d+)*$/', $value);
    }

    /**
     * Translation. Strings outside the main module file need the file name (lowercase, no .php)
     * as the 2nd argument, otherwise the translation tool doesn't find them.
     */
    private function t($string)
    {
        return $this->module->l($string, 'focustrackerconfigform');
    }
}
