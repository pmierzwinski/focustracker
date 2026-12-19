<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * purges old stats when the url is called by a cron job (e.g. curl once a day).
 * url with the secret token is shown on the module configuration page.
 *
 * one job, two ways to run it:
 *   this controller - legacy, works on any hosting where you can only call urls
 *   src/Command/PurgeStatsCommand.php - symfony console, needs shell access to the server
 * both call the same logic, FocusTracker::purgeStats() here and a DBAL query there.
 */
class FocusTrackerCronModuleFrontController extends ModuleFrontController
{
    /** @var FocusTracker */
    public $module;

    /**
     * initContent() normally prepares the theme page. we print plain text and stop,
     * so no theme, header or footer is rendered.
     */
    public function initContent()
    {
        header('Content-Type: text/plain');

        $token = (string) Configuration::get(FocusTracker::KEY_CRON_TOKEN);
        // hash_equals: constant time comparison, doesn't leak the token through timing
        if ($token === '' || !hash_equals($token, (string) Tools::getValue('token'))) {
            http_response_code(403);
            exit('invalid token');
        }

        exit('deleted ' . $this->module->purgeStats() . ' stat rows');
    }
}
