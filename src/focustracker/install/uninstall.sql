-- Run by FocusTracker::runSqlFile() on uninstall. Removes every table created in install.sql.
DROP TABLE IF EXISTS `PREFIX_focustracker_campaign`;
DROP TABLE IF EXISTS `PREFIX_focustracker_campaign_lang`;
DROP TABLE IF EXISTS `PREFIX_focustracker_campaign_shop`;
DROP TABLE IF EXISTS `PREFIX_focustracker_subscriber`;
DROP TABLE IF EXISTS `PREFIX_focustracker_stat`;
