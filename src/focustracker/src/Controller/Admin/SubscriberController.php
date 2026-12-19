<?php

namespace PrestaShop\Module\FocusTracker\Controller\Admin;

use PrestaShop\Module\FocusTracker\Entity\FocustrackerSubscriber;
use PrestaShop\Module\FocusTracker\Grid\SubscriberFilters;
use PrestaShopBundle\Controller\Admin\FrameworkBundleAdminController;
use PrestaShopBundle\Security\Annotation\AdminSecurity;
use Symfony\Component\HttpFoundation\Request;

/**
 * admin page "Focus Tracker > Subscribers" and its mail settings page.
 *
 * admin page, way 2 of 2: a symfony controller. the counterpart of AdminFocusTrackerCampaignsController (legacy).
 *   - urls are routes in config/routes.yml, each route points to one <name>Action() method
 *   - _legacy_controller in the route ties it to a ps_tab entry: menu highlight and employee permissions
 *   - the AdminSecurity annotation on each action checks those permissions (read / create / update / delete)
 *     before the action runs. careful: annotations are parsed from docblocks, so an at-sign before a class name
 *     in a comment (like this one would be) is read as an annotation too.
 *   - services (grid factory, form handler, doctrine) come from the container: $this->get('service.id')
 *   - html is a twig template; it extends the admin layout, so header, menu and flash messages come for free
 */
class SubscriberController extends FrameworkBundleAdminController
{
    const TRANSLATION_DOMAIN = 'Modules.Focustracker.Admin';

    /**
     * the list. SubscriberFilters is filled by presta from the request (see that class),
     * the grid factory runs the query for those filters and returns a grid, presentGrid() turns it into
     * an array for twig.
     *
     * @AdminSecurity("is_granted('read', request.get('_legacy_controller'))")
     */
    public function listAction(SubscriberFilters $filters)
    {
        $grid = $this->get('focustracker.grid.subscriber_factory')->getGrid($filters);

        return $this->render('@Modules/focustracker/views/templates/admin/subscribers.html.twig', [
            'grid' => $this->presentGrid($grid),
            'layoutTitle' => $this->trans('Subscribers', self::TRANSLATION_DOMAIN),
            'layoutHeaderToolbarBtn' => [
                'settings' => [
                    'href' => $this->generateUrl('focustracker_mail_settings'),
                    'desc' => $this->trans('Mail settings', self::TRANSLATION_DOMAIN),
                    'icon' => 'settings',
                ],
            ],
        ]);
    }

    /**
     * deleting one row with the Doctrine ORM: find the entity, remove it, flush.
     * flush() is when doctrine actually writes - all changes since the last flush, in one transaction.
     * (the grid itself reads with DBAL, see SubscriberQueryBuilder.)
     *
     * @AdminSecurity("is_granted('delete', request.get('_legacy_controller'))", redirectRoute="focustracker_subscriber_list")
     */
    public function deleteAction($subscriberId)
    {
        $em = $this->getDoctrine()->getManager();
        $subscriber = $em->getRepository(FocustrackerSubscriber::class)->find((int) $subscriberId);

        if ($subscriber) {
            $em->remove($subscriber);
            $em->flush();
            // flash messages are kept in the session and shown by the admin layout on the next page
            $this->addFlash('success', $this->trans('Successful deletion.', 'Admin.Notifications.Success'));
        } else {
            $this->addFlash('error', $this->trans('The object cannot be loaded (or found)', 'Admin.Notifications.Error'));
        }

        return $this->redirectToRoute('focustracker_subscriber_list');
    }

    /**
     * bulk delete: the grid posts the checked ids as <grid id>_bulk[] (focustracker_subscriber_bulk[]).
     *
     * @AdminSecurity("is_granted('delete', request.get('_legacy_controller'))", redirectRoute="focustracker_subscriber_list")
     */
    public function bulkDeleteAction(Request $request)
    {
        $ids = array_map('intval', (array) $request->request->get('focustracker_subscriber_bulk', []));

        $em = $this->getDoctrine()->getManager();
        foreach ($em->getRepository(FocustrackerSubscriber::class)->findBy(['id' => $ids]) as $subscriber) {
            $em->remove($subscriber);
        }
        $em->flush();

        $this->addFlash('success', $this->trans('The selection has been successfully deleted.', 'Admin.Notifications.Success'));

        return $this->redirectToRoute('focustracker_subscriber_list');
    }

    /**
     * the symfony form page (counterpart of getContent() + HelperForm). one action for GET and POST:
     * handleRequest() fills the form from the POST, isValid() runs the constraints from MailSettingsType,
     * the form handler saves through MailSettingsDataProvider. after saving we redirect (post/redirect/get),
     * so F5 doesn't send the form again - unlike the HelperForm page.
     *
     * @AdminSecurity("is_granted('update', request.get('_legacy_controller'))", redirectRoute="focustracker_subscriber_list")
     */
    public function mailSettingsAction(Request $request)
    {
        $formHandler = $this->get('focustracker.form.mail_settings_handler');
        $form = $formHandler->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $errors = $formHandler->save($form->getData());
            if (empty($errors)) {
                $this->addFlash('success', $this->trans('Successful update.', 'Admin.Notifications.Success'));

                return $this->redirectToRoute('focustracker_mail_settings');
            }
            $this->flashErrors($errors);
        }

        return $this->render('@Modules/focustracker/views/templates/admin/mail_settings.html.twig', [
            'form' => $form->createView(),
            'layoutTitle' => $this->trans('Mail settings', self::TRANSLATION_DOMAIN),
        ]);
    }
}
