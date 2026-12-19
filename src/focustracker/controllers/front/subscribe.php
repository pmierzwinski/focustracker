<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * POST target of the email form in the popup. url: $link->getModuleLink('focustracker', 'subscribe').
 *
 * a module front controller: class <Module>Name<Controller>ModuleFrontController in controllers/front/<controller>.php.
 * it is a full FrontController - same steps as any shop page (init -> setMedia -> postProcess -> initContent).
 *
 * front controller, way 1 of 2: classic form post + redirect (works without javascript).
 * postProcess() handles the form, then redirectWithNotifications() stores the messages in the session
 * and redirects back. the next page shows them in the theme's notifications area. this is the
 * post/redirect/get pattern: refreshing the page after it doesn't send the form again.
 * way 2 is controllers/front/track.php: an ajax endpoint that answers json.
 */
class FocusTrackerSubscribeModuleFrontController extends ModuleFrontController
{
    /** @var FocusTracker */
    public $module;

    public function postProcess()
    {
        $back = $this->getBackUrl();

        // the static token (same for the whole visit) is printed by the template as {$static_token};
        // it proves the POST comes from a shop page, not from another site (CSRF)
        if (Tools::getValue('token') !== Tools::getToken(false)) {
            $this->errors[] = $this->module->l('Invalid token, please try again.', 'subscribe');
            $this->redirectWithNotifications($back);
        }

        $email = trim((string) Tools::getValue('email'));
        $campaign = new FocusTrackerCampaign((int) Tools::getValue('id_campaign'));

        if (!Validate::isLoadedObject($campaign) || !$campaign->active || !$campaign->subscribe_enabled) {
            $this->errors[] = $this->module->l('This offer is no longer available.', 'subscribe');
        } elseif (!Validate::isEmail($email)) {
            $this->errors[] = $this->module->l('Please enter a valid email address.', 'subscribe');
        } else {
            $this->errors = $this->module->subscribe($campaign, $email);
        }

        if (empty($this->errors)) {
            // the presta cookie: encrypted, saved with the response, read by php on every next request.
            // FocusTracker::getCampaignForCurrentPage() stops rendering popups once it's set.
            $this->context->cookie->focustracker_subscribed = 1;
            $this->success[] = $this->module->l('Thank you! Check your mailbox.', 'subscribe');
        }

        $this->redirectWithNotifications($back);
    }

    /** back to the page the form was sent from, but only if it's our shop (no open redirect) */
    private function getBackUrl()
    {
        $referer = isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '';
        $shopUrl = $this->context->link->getBaseLink();

        return strpos($referer, $shopUrl) === 0 ? $referer : $shopUrl;
    }
}
