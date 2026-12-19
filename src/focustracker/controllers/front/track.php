<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * counts popup views and closes, called by front.js with fetch(). url: getModuleLink('focustracker', 'track').
 *
 * front controller, way 2 of 2: an ajax endpoint. the counterpart of subscribe.php (form + redirect).
 * presta treats the request as ajax when it has ajax=1 or "Accept: application/json"; then instead of
 * rendering a page, Controller::run() calls displayAjax<Action>() for the "action" parameter
 * (action=view -> displayAjaxView()). ajaxRender() prints the answer.
 *
 * passing data from php to js, way 3 of 3: js asks, php answers with json, at any moment after the page loaded.
 * (way 1: Media::addJsDef(), way 2: data-* attributes - both only when the page is rendered.)
 */
class FocusTrackerTrackModuleFrontController extends ModuleFrontController
{
    /** @var FocusTracker */
    public $module;

    public function displayAjaxView()
    {
        $this->track(FocusTracker::EVENT_VIEW);
    }

    public function displayAjaxClose()
    {
        $this->track(FocusTracker::EVENT_CLOSE);
    }

    private function track($event)
    {
        header('Content-Type: application/json');

        $idCampaign = (int) Tools::getValue('id_campaign');
        if (Tools::getValue('token') !== Tools::getToken(false) || !$idCampaign) {
            http_response_code(400);
            $this->ajaxRender(json_encode(['ok' => false]));

            return;
        }

        $this->ajaxRender(json_encode(['ok' => (bool) $this->module->trackEvent($idCampaign, $event)]));
    }
}
