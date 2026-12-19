<?php

namespace PrestaShop\Module\FocusTracker\Form;

use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Form\FormDataProviderInterface;

/**
 * reads and saves the mail settings form.
 *
 * configuration access, way 2 of 2: the ConfigurationInterface service, injected by the container
 * (config/services.yml). the counterpart of the static Configuration::get() / updateValue() used in legacy code.
 * same table underneath; the service can be replaced in tests and doesn't hide a global dependency.
 */
class MailSettingsDataProvider implements FormDataProviderInterface
{
    /** same keys as FocusTracker::KEY_* - the main module class isn't loaded in every symfony request */
    const KEY_MAIL_ENABLED = 'FOCUSTRACKER_MAIL_ENABLED';
    const KEY_VOUCHER_DAYS = 'FOCUSTRACKER_VOUCHER_DAYS';

    /** @var ConfigurationInterface */
    private $configuration;

    public function __construct(ConfigurationInterface $configuration)
    {
        $this->configuration = $configuration;
    }

    public function getData()
    {
        return [
            'mail_enabled' => (bool) $this->configuration->get(self::KEY_MAIL_ENABLED),
            'voucher_days' => (int) $this->configuration->get(self::KEY_VOUCHER_DAYS),
        ];
    }

    /**
     * the form already validated the values (constraints in MailSettingsType), we only save.
     *
     * @return array errors
     */
    public function setData(array $data)
    {
        $this->configuration->set(self::KEY_MAIL_ENABLED, (int) $data['mail_enabled']);
        $this->configuration->set(self::KEY_VOUCHER_DAYS, (int) $data['voucher_days']);

        return [];
    }
}
