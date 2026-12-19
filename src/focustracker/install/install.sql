-- Tables of the module. Run by FocusTracker::runSqlFile() on install.
-- PREFIX_ is replaced with the shop table prefix (_DB_PREFIX_, usually ps_),
-- ENGINE_TYPE with the engine from the shop config (_MYSQL_ENGINE_, usually InnoDB).

-- Campaign = one popup with its display rules. Managed by the ObjectModel class FocusTrackerCampaign.
-- ObjectModel convention: primary key is id_<table>, and two side tables:
--   _lang (one row per language, for fields with 'lang' => true)
--   _shop (which shops the campaign belongs to, used with Shop::addTableAssociation)
CREATE TABLE IF NOT EXISTS `PREFIX_focustracker_campaign` (
  `id_focustracker_campaign` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(128) NOT NULL,
  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  `pages` VARCHAR(64) NOT NULL DEFAULT '',
  `category_ids` VARCHAR(255) NOT NULL DEFAULT '',
  `product_ids` VARCHAR(255) NOT NULL DEFAULT '',
  `date_from` DATE NULL,
  `date_to` DATE NULL,
  `break_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
  `bg_color` VARCHAR(32) NOT NULL DEFAULT '',
  `bg_image` VARCHAR(64) NOT NULL DEFAULT '',
  `subscribe_enabled` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `discount_percent` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `date_add` DATETIME NOT NULL,
  `date_upd` DATETIME NOT NULL,
  PRIMARY KEY (`id_focustracker_campaign`),
  KEY `active_position` (`active`, `position`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_focustracker_campaign_lang` (
  `id_focustracker_campaign` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL,
  `title` VARCHAR(255) NOT NULL DEFAULT '',
  `content` TEXT,
  PRIMARY KEY (`id_focustracker_campaign`, `id_lang`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `PREFIX_focustracker_campaign_shop` (
  `id_focustracker_campaign` INT UNSIGNED NOT NULL,
  `id_shop` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id_focustracker_campaign`, `id_shop`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

-- Subscriber = email left in the popup form.
-- Written on the front with Db (no Symfony on the 1.7 front office),
-- read and managed in the admin with Doctrine (entity src/Entity/FocustrackerSubscriber.php).
-- The table name follows Doctrine's naming strategy: class FocustrackerSubscriber -> PREFIX_focustracker_subscriber.
CREATE TABLE IF NOT EXISTS `PREFIX_focustracker_subscriber` (
  `id_focustracker_subscriber` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(255) NOT NULL,
  `id_focustracker_campaign` INT UNSIGNED NOT NULL,
  `id_shop` INT UNSIGNED NOT NULL,
  `id_lang` INT UNSIGNED NOT NULL,
  `id_customer` INT UNSIGNED NULL,
  `id_cart_rule` INT UNSIGNED NULL,
  `converted` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `date_add` DATETIME NOT NULL,
  PRIMARY KEY (`id_focustracker_subscriber`),
  UNIQUE KEY `email_shop` (`email`, `id_shop`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;

-- Stats = counters per campaign and day. One row per (campaign, shop, day, event),
-- incremented with INSERT ... ON DUPLICATE KEY UPDATE, so the table stays small.
CREATE TABLE IF NOT EXISTS `PREFIX_focustracker_stat` (
  `id_focustracker_campaign` INT UNSIGNED NOT NULL,
  `id_shop` INT UNSIGNED NOT NULL,
  `date` DATE NOT NULL,
  `event` VARCHAR(16) NOT NULL,
  `count` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id_focustracker_campaign`, `id_shop`, `date`, `event`)
) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;
