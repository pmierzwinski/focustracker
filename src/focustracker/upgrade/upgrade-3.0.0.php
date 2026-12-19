<?php
/**
 * upgrade from 2.x to 3.0.0.
 *
 * how upgrades work: presta stores the installed version in ps_module.version. when the files of a newer
 * version are uploaded, the modules list shows "upgrade"; clicking it runs every upgrade/upgrade-<version>.php
 * between the stored and the new version, in order, calling upgrade_module_<version with _>($module).
 * return true and presta saves the new version; return false and the upgrade is marked as failed.
 * install() is NOT called on upgrade - everything install() would add for this version must be done here.
 *
 * 2.x stored one popup in ps_configuration. 3.0 has campaigns in tables, so the old settings become campaign #1.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_3_0_0(FocusTracker $module)
{
    if (!$module->runSqlFile('install.sql')
        || !$module->installConfiguration()
        || !$module->installMenuTabs()
        || !$module->installOwnHooks()
    ) {
        return false;
    }

    // tabs from $module->tabs are added by presta only on install, so on upgrade we create them ourselves
    foreach ($module->getTabs() as $definition) {
        if (Tab::getIdFromClassName($definition['class_name'])) {
            continue;
        }
        $tab = new Tab();
        $tab->class_name = $definition['class_name'];
        $tab->route_name = isset($definition['route_name']) ? $definition['route_name'] : '';
        $tab->module = $module->name;
        $tab->id_parent = (int) Tab::getIdFromClassName($definition['parent_class_name']);
        $tab->active = 1;
        foreach (Language::getLanguages(false) as $lang) {
            $tab->name[$lang['id_lang']] = $definition['name'];
        }
        if (!$tab->add()) {
            return false;
        }
    }

    // hooks: 2.x used three of them, 3.0 adds the rest. registerHook() skips hooks already registered.
    $hooks = [
        'displayProductAdditionalInfo',
        'actionObjectProductDeleteAfter',
        'actionCustomerAccountAdd',
        'actionValidateOrder',
        'actionObjectFocusTrackerCampaignAddAfter',
        'actionObjectFocusTrackerCampaignUpdateAfter',
        'actionObjectFocusTrackerCampaignDeleteAfter',
    ];
    if (!$module->registerHook($hooks)) {
        return false;
    }

    return focustracker_migrate_2x_settings();
}

/** the single 2.x popup -> campaign #1, then the old keys are deleted */
function focustracker_migrate_2x_settings()
{
    $old = 'FOCUSTRACKER_';
    if (Configuration::get($old . 'TEXT') === false && Configuration::get($old . 'PAGE_INDEX') === false) {
        return true; // nothing from 2.x
    }

    $campaign = new FocusTrackerCampaign();
    $campaign->name = 'Migrated from 2.x';
    $campaign->active = true;
    $campaign->pages = implode(',', array_filter(FocusTrackerCampaign::PAGES, function ($page) use ($old) {
        return (bool) Configuration::get($old . 'PAGE_' . strtoupper($page));
    }));
    $campaign->category_ids = (string) Configuration::get($old . 'CATEGORY_IDS');
    $campaign->product_ids = (string) Configuration::get($old . 'PRODUCT_IDS');
    if (!Configuration::get($old . 'ALWAYS')) {
        $campaign->date_from = Configuration::get($old . 'DATE_FROM') ?: null;
        $campaign->date_to = Configuration::get($old . 'DATE_TO') ?: null;
    }
    $campaign->break_minutes = (int) Configuration::get($old . 'BREAK');
    $campaign->bg_color = (string) Configuration::get($old . 'BG_COLOR');
    $campaign->bg_image = (string) Configuration::get($old . 'BG_IMAGE');
    foreach (Language::getIDs(false) as $idLang) {
        $campaign->content[$idLang] = (string) Configuration::get($old . 'TEXT', $idLang);
        $campaign->title[$idLang] = '';
    }

    if (!$campaign->add()) {
        return false;
    }

    foreach (['TEXT', 'PAGE_INDEX', 'PAGE_CATEGORY', 'PAGE_PRODUCT', 'CATEGORY_IDS', 'PRODUCT_IDS', 'ALWAYS', 'DATE_FROM', 'DATE_TO', 'BREAK', 'BG_COLOR', 'BG_IMAGE'] as $key) {
        Configuration::deleteByName($old . $key);
    }

    return true;
}
