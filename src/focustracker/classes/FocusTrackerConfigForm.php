<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * the module configuration page (modules list > configure), built with HelperForm.
 * created in FocusTracker::getContent().
 *
 * module settings, way 1 of 2: HelperForm - legacy, array based.
 * you describe fields as arrays, HelperForm renders them with admin styles, you read the POST with
 * Tools::getValue() and save with Configuration::updateValue(). validation is your own code.
 *
 * way 2 is src/Form/MailSettingsType.php: a symfony form type on a symfony admin page.
 * there the form is a class, symfony maps the POST to data, constraints validate it,
 * and a data provider saves it. more files, but every piece is reusable and testable.
 */
class FocusTrackerConfigForm
{
    /** @var FocusTracker */
    private $module;

    public function __construct(FocusTracker $module)
    {
        $this->module = $module;
    }

    /**
     * GET: show the form. POST: validate, save, show a message and the form again.
     * there is no redirect after saving, so refreshing the page (F5) sends the form again.
     */
    public function handle()
    {
        $output = '';

        // isSubmit() checks if the request has a field with this name - the save button (see submit_action below)
        if (Tools::isSubmit('submit' . $this->module->name)) {
            $errors = $this->validate();

            if (empty($errors)) {
                $this->save();
                $output = $this->module->displayConfirmation($this->t('Settings updated.'));
            } else {
                $output = $this->module->displayError($errors);
            }
        }

        return $output . $this->renderLinks() . $this->renderForm();
    }

    private function validate()
    {
        $errors = [];

        $days = trim((string) Tools::getValue(FocusTracker::KEY_STATS_DAYS));
        if (!Validate::isUnsignedInt($days) || (int) $days < 1) {
            $errors[] = $this->t('Stats retention must be a whole number of days, at least 1.');
        }

        return $errors;
    }

    private function save()
    {
        Configuration::updateValue(FocusTracker::KEY_ENABLED, (int) Tools::getValue(FocusTracker::KEY_ENABLED));
        Configuration::updateValue(FocusTracker::KEY_STATS_DAYS, (int) Tools::getValue(FocusTracker::KEY_STATS_DAYS));
    }

    /**
     * a plain html block above the form. Link::getAdminLink() builds an admin url with the security token
     * of the target controller - admin urls without a valid token show "invalid token".
     */
    private function renderLinks()
    {
        $link = Context::getContext()->link;
        $campaigns = $link->getAdminLink('AdminFocusTrackerCampaigns');
        // symfony pages: the route name and its parameters, the token is added the same way
        $subscribers = $link->getAdminLink('AdminFocusTrackerSubscribers', true, ['route' => 'focustracker_subscriber_list']);

        return '<div class="panel"><h3>' . $this->t('Where to go next') . '</h3><ul>'
            . '<li><a href="' . htmlspecialchars($campaigns) . '">' . $this->t('Campaigns') . '</a> - ' . $this->t('popups and their rules (legacy admin controller)') . '</li>'
            . '<li><a href="' . htmlspecialchars($subscribers) . '">' . $this->t('Subscribers and mail settings') . '</a> - ' . $this->t('symfony admin page') . '</li>'
            . '</ul></div>';
    }

    private function renderForm()
    {
        $form = [
            'form' => [
                'legend' => ['title' => $this->t('General settings'), 'icon' => 'icon-cogs'],
                'input' => [
                    [
                        'type' => 'switch',
                        'label' => $this->t('Show popups'),
                        'name' => FocusTracker::KEY_ENABLED,
                        'is_bool' => true,
                        'desc' => $this->t('Turns off every campaign at once, without deactivating the module.'),
                        'values' => [
                            ['id' => 'enabled_on', 'value' => 1, 'label' => $this->t('Yes')],
                            ['id' => 'enabled_off', 'value' => 0, 'label' => $this->t('No')],
                        ],
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->t('Keep stats for'),
                        'name' => FocusTracker::KEY_STATS_DAYS,
                        'suffix' => $this->t('days'),
                        'class' => 'fixed-width-sm',
                    ],
                    [
                        // 'html' type: any html in the form layout, not sent back on submit
                        'type' => 'html',
                        'label' => $this->t('Purging old stats'),
                        'name' => 'FOCUSTRACKER_CRON_INFO',
                        'html_content' => '<p>' . $this->t('Run one of them once a day:') . '</p>'
                            . '<p>' . $this->t('cron url (legacy front controller):') . '<br><code>' . htmlspecialchars($this->module->getCronUrl()) . '</code></p>'
                            . '<p>' . $this->t('console command (symfony):') . '<br><code>php bin/console focustracker:stats:purge</code></p>',
                    ],
                ],
                'submit' => ['title' => $this->t('Save')],
            ],
        ];

        $helper = new HelperForm();
        $helper->module = $this->module;
        $helper->table = 'module'; // used in html ids of the form
        $helper->name_controller = $this->module->name;
        // the admin token protects against CSRF: without it presta rejects the POST
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&' . http_build_query(['configure' => $this->module->name]);
        $helper->submit_action = 'submit' . $this->module->name;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        // field values: from the submitted form (kept after a validation error), otherwise saved ones
        $helper->fields_value = [
            FocusTracker::KEY_ENABLED => Tools::getValue(FocusTracker::KEY_ENABLED, Configuration::get(FocusTracker::KEY_ENABLED)),
            FocusTracker::KEY_STATS_DAYS => Tools::getValue(FocusTracker::KEY_STATS_DAYS, Configuration::get(FocusTracker::KEY_STATS_DAYS)),
        ];

        return $helper->generateForm([$form]);
    }

    /**
     * translation outside the main module file: the 2nd argument of l() is this file name (lowercase, no .php),
     * otherwise the translation tool doesn't find the strings.
     */
    private function t($string)
    {
        return $this->module->l($string, 'focustrackerconfigform');
    }
}
