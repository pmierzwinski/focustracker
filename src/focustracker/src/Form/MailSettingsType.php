<?php

namespace PrestaShop\Module\FocusTracker\Form;

use PrestaShopBundle\Form\Admin\Type\SwitchType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Range;

/**
 * mail settings form - module settings, way 2 of 2: a symfony form type.
 * the counterpart of classes/FocusTrackerConfigForm.php (HelperForm).
 *
 * the pieces and who calls whom (all wired in config/services.yml):
 *   MailSettingsType (this class)  - the fields and their constraints (validation is declared, not coded)
 *   MailSettingsDataProvider       - getData(): values for the form, setData(): saves them
 *   form handler (core Handler)    - builds the form with the provider's data, saves through the provider,
 *                                    and fires hooks actionFocusTrackerMailSettingsForm / ...Save for other modules
 *   SubscriberController::mailSettingsAction() - handles the request and renders the twig template
 */
class MailSettingsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        $builder
            // SwitchType: presta's yes/no toggle, the same look as 'switch' in HelperForm
            ->add('mail_enabled', SwitchType::class, [
                'label' => 'Send a welcome email',
                'help' => 'With the voucher code, right after subscribing.',
            ])
            ->add('voucher_days', IntegerType::class, [
                'label' => 'Voucher valid for (days)',
                'constraints' => [new NotBlank(), new Range(['min' => 1, 'max' => 365])],
            ]);
    }

    /**
     * labels above are translation keys: twig translates them when rendering, in this domain.
     * domains of modules follow the pattern Modules.<Modulename>.<Admin|Shop>.
     */
    public function configureOptions(OptionsResolver $resolver)
    {
        $resolver->setDefaults(['translation_domain' => 'Modules.Focustracker.Admin']);
    }
}
