-- MariaDB schema for a fresh RUNALYZE installation.
-- The schema represents the result of all committed migrations. It contains no data,
-- database selection, table drops, dump-specific auto-increment counters or trigger definer.
-- Apply migrations to existing databases instead of importing this file.

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";

CREATE TABLE IF NOT EXISTS `runalyze_account` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(60) NOT NULL,
  `name` varchar(50) NOT NULL DEFAULT '',
  `mail` varchar(100) NOT NULL,
  `language` varchar(5) NOT NULL DEFAULT '',
  `timezone` smallint(5) unsigned NOT NULL DEFAULT 0,
  `password` varchar(255) NOT NULL DEFAULT '',
  `salt` char(64) NOT NULL DEFAULT '',
  `registerdate` int(10) unsigned DEFAULT NULL,
  `lastaction` int(10) unsigned DEFAULT NULL,
  `changepw_hash` char(32) DEFAULT NULL,
  `changepw_timelimit` int(10) unsigned DEFAULT NULL,
  `activation_hash` char(32) DEFAULT NULL,
  `deletion_hash` char(32) DEFAULT NULL,
  `allow_mails` tinyint(1) unsigned NOT NULL DEFAULT 1,
  `allow_support` tinyint(1) unsigned NOT NULL DEFAULT 0,
  `role` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `gender` tinyint(1) unsigned NOT NULL DEFAULT 0,
  `birthyear` int(4) unsigned DEFAULT NULL,
  `suspended` tinyint(1) NOT NULL DEFAULT 0,
  `authentication_version` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `mail` (`mail`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_installation` (
  `id` int(11) NOT NULL,
  `pending` tinyint(1) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_account_access_event` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int(10) unsigned NOT NULL,
  `actor_id` int(10) unsigned NOT NULL,
  `action` varchar(20) NOT NULL,
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_account_access_event_account` (`account_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_account_two_factor` (
  `account_id` int(10) unsigned NOT NULL,
  `secret` varchar(255) NOT NULL,
  `recovery_code_hashes` longtext NOT NULL,
  `last_used_timestep` int(10) unsigned NOT NULL,
  `enabled_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_account_api_token` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int(10) unsigned NOT NULL,
  `name` varchar(100) NOT NULL,
  `token_hash` varchar(64) NOT NULL,
  `created_at` int(10) unsigned NOT NULL,
  `last_used_at` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `UNIQ_account_api_token_hash` (`token_hash`),
  KEY `IDX_account_api_token_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_activity_equipment` (
  `activityid` int(10) unsigned NOT NULL,
  `equipmentid` int(10) unsigned NOT NULL,
  PRIMARY KEY (`activityid`,`equipmentid`),
  KEY `equipmentid` (`equipmentid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_conf` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `category` varchar(32) NOT NULL,
  `key` varchar(100) NOT NULL,
  `value` varchar(255) NOT NULL,
  `accountid` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `accountid` (`accountid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_dataset` (
  `keyid` tinyint(3) unsigned NOT NULL,
  `active` tinyint(1) unsigned NOT NULL DEFAULT 1,
  `position` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `privacy` tinyint(1) unsigned NOT NULL DEFAULT 1,
  `accountid` int(10) unsigned NOT NULL,
  PRIMARY KEY (`accountid`,`keyid`),
  KEY `position` (`accountid`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_equipment` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `typeid` int(10) unsigned NOT NULL,
  `notes` tinytext NOT NULL,
  `distance` decimal(8,2) unsigned NOT NULL DEFAULT 0.00,
  `time` int(10) unsigned NOT NULL DEFAULT 0,
  `additional_km` int(10) unsigned NOT NULL DEFAULT 0,
  `date_start` date DEFAULT NULL,
  `date_end` date DEFAULT NULL,
  `accountid` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `accountid` (`accountid`),
  KEY `typeid` (`typeid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_equipment_sport` (
  `sportid` int(10) unsigned NOT NULL,
  `equipment_typeid` int(10) unsigned NOT NULL,
  PRIMARY KEY (`sportid`,`equipment_typeid`),
  KEY `equipment_typeid` (`equipment_typeid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_equipment_to_sport` (
  `sportid` int(10) unsigned NOT NULL,
  `equipment_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`equipment_id`,`sportid`),
  KEY `sportid` (`sportid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_equipment_type` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `input` tinyint(1) unsigned NOT NULL DEFAULT 0,
  `max_km` mediumint(8) unsigned DEFAULT NULL,
  `max_time` mediumint(8) unsigned DEFAULT NULL,
  `accountid` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `accountid` (`accountid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_tag` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `tag` varchar(50) NOT NULL,
  `accountid` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `accountid` (`accountid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_activity_tag` (
  `activityid` int(10) unsigned NOT NULL,
  `tagid` int(10) unsigned NOT NULL,
  PRIMARY KEY (`activityid`,`tagid`),
  KEY `tagid` (`tagid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_hrv` (
  `accountid` int(10) unsigned NOT NULL,
  `activityid` int(10) unsigned NOT NULL,
  `data` longtext DEFAULT NULL,
  PRIMARY KEY (`activityid`),
  KEY `accountid` (`accountid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_plugin` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(100) NOT NULL,
  `type` varchar(5) NOT NULL DEFAULT 'stat',
  `active` tinyint(1) unsigned NOT NULL DEFAULT 1,
  `order` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `accountid` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `accountid` (`accountid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_plugin_conf` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `pluginid` int(10) unsigned NOT NULL,
  `config` varchar(100) NOT NULL,
  `value` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `pluginid` (`pluginid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_route` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `accountid` int(10) unsigned NOT NULL,
  `name` varchar(255) NOT NULL DEFAULT '',
  `cities` varchar(255) NOT NULL DEFAULT '',
  `distance` decimal(6,2) unsigned NOT NULL DEFAULT 0.00,
  `elevation` smallint(5) unsigned NOT NULL DEFAULT 0,
  `elevation_up` smallint(5) unsigned NOT NULL DEFAULT 0,
  `elevation_down` smallint(5) unsigned NOT NULL DEFAULT 0,
  `geohashes` longtext DEFAULT NULL,
  `tiles` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`tiles`)),
  `elevations_original` longtext DEFAULT NULL,
  `elevations_corrected` longtext DEFAULT NULL,
  `elevations_source` varchar(255) DEFAULT NULL,
  `altitude_barometric` tinyint(1) unsigned DEFAULT 0,
  `startpoint` char(10) DEFAULT NULL,
  `endpoint` char(10) DEFAULT NULL,
  `min` char(10) DEFAULT NULL,
  `max` char(10) DEFAULT NULL,
  `in_routenet` tinyint(1) unsigned NOT NULL DEFAULT 0,
  `lock` tinyint(1) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `accountid` (`accountid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_sport` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `img` varchar(100) NOT NULL DEFAULT 'unknown.gif',
  `short` tinyint(1) unsigned NOT NULL DEFAULT 0,
  `kcal` smallint(4) unsigned NOT NULL DEFAULT 0,
  `HFavg` tinyint(3) unsigned NOT NULL DEFAULT 120,
  `distances` tinyint(1) unsigned NOT NULL DEFAULT 1,
  `speed` tinyint(3) unsigned NOT NULL DEFAULT 6,
  `power` tinyint(1) unsigned NOT NULL DEFAULT 0,
  `outside` tinyint(1) unsigned NOT NULL DEFAULT 0,
  `default_privacy` tinyint(1) unsigned NOT NULL DEFAULT 1,
  `hr_zone_bounds` varchar(200) DEFAULT NULL,
  `pace_zones` JSON DEFAULT NULL,
  `season_start` tinyint(2) unsigned NOT NULL DEFAULT 1,
  `first_threshold` tinyint(3) unsigned DEFAULT NULL,
  `second_threshold` tinyint(3) unsigned DEFAULT NULL,
  `main_equipmenttypeid` int(10) unsigned DEFAULT NULL,
  `default_typeid` int(10) unsigned DEFAULT NULL,
  `is_main` tinyint(1) unsigned NOT NULL DEFAULT 0,
  `internal_sport_id` tinyint(4) DEFAULT NULL,
  `accountid` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_internal_id` (`accountid`,`internal_sport_id`),
  KEY `accountid` (`accountid`),
  KEY `main_equipmenttypeid` (`main_equipmenttypeid`),
  KEY `default_typeid` (`default_typeid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_swimdata` (
  `accountid` int(10) unsigned NOT NULL,
  `activityid` int(10) unsigned NOT NULL,
  `stroke` longtext DEFAULT NULL,
  `stroketype` longtext DEFAULT NULL,
  `pool_length` smallint(5) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`activityid`),
  KEY `accountid` (`accountid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_trackdata` (
  `accountid` int(10) unsigned NOT NULL,
  `activityid` int(10) unsigned NOT NULL,
  `time` longtext DEFAULT NULL,
  `distance` longtext DEFAULT NULL,
  `heartrate` longtext DEFAULT NULL,
  `cadence` longtext DEFAULT NULL,
  `power` longtext DEFAULT NULL,
  `temperature` longtext DEFAULT NULL,
  `groundcontact` longtext DEFAULT NULL,
  `vertical_oscillation` longtext DEFAULT NULL,
  `groundcontact_balance` longtext DEFAULT NULL,
  `smo2_0` longtext DEFAULT NULL,
  `smo2_1` longtext DEFAULT NULL,
  `thb_0` longtext DEFAULT NULL,
  `thb_1` longtext DEFAULT NULL,
  `impact_gs_left` longtext DEFAULT NULL,
  `impact_gs_right` longtext DEFAULT NULL,
  `braking_gs_left` longtext DEFAULT NULL,
  `braking_gs_right` longtext DEFAULT NULL,
  `footstrike_type_left` longtext DEFAULT NULL,
  `footstrike_type_right` longtext DEFAULT NULL,
  `pronation_excursion_left` longtext DEFAULT NULL,
  `pronation_excursion_right` longtext DEFAULT NULL,
  `performance_condition` longtext DEFAULT NULL,
  `respiration_rate` longtext DEFAULT NULL,
  `pauses` text DEFAULT NULL,
  `lock` tinyint(1) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`activityid`),
  KEY `accountid` (`accountid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_training` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `sportid` int(10) unsigned NOT NULL,
  `typeid` int(10) unsigned DEFAULT NULL,
  `time` int(11) NOT NULL,
  `timezone_offset` smallint(6) DEFAULT NULL,
  `created` int(11) unsigned DEFAULT NULL,
  `edited` int(11) unsigned DEFAULT NULL,
  `is_public` tinyint(1) unsigned NOT NULL DEFAULT 0,
  `is_track` tinyint(1) unsigned NOT NULL DEFAULT 0,
  `with_goal` tinyint(1) unsigned DEFAULT 0,
  `distance` decimal(6,2) unsigned DEFAULT NULL,
  `s` decimal(8,2) unsigned NOT NULL,
  `elapsed_time` mediumint(8) unsigned DEFAULT NULL,
  `elevation` smallint(5) unsigned DEFAULT NULL,
  `climb_score` decimal(3,1) unsigned DEFAULT NULL,
  `percentage_hilly` decimal(3,2) unsigned DEFAULT NULL,
  `kcal` smallint(5) unsigned DEFAULT NULL,
  `kcal_source` varchar(10) DEFAULT NULL,
  `kcal_rest` smallint(5) unsigned DEFAULT NULL,
  `pulse_avg` tinyint(3) unsigned DEFAULT NULL,
  `pulse_max` tinyint(3) unsigned DEFAULT NULL,
  `pulse_avg_active` tinyint(3) unsigned DEFAULT NULL,
  `max_hr_user` tinyint(3) unsigned DEFAULT NULL,
  `hr_zone_bounds` varchar(200) DEFAULT NULL,
  `vo2max` decimal(5,2) unsigned DEFAULT NULL,
  `vo2max_by_time` decimal(5,2) unsigned DEFAULT NULL,
  `vo2max_with_elevation` decimal(5,2) unsigned DEFAULT NULL,
  `use_vo2max` tinyint(1) unsigned NOT NULL DEFAULT 1,
  `fit_vo2max_estimate` decimal(4,2) unsigned DEFAULT NULL,
  `fit_recovery_time` smallint(5) unsigned DEFAULT NULL,
  `fit_hrv_analysis` smallint(5) unsigned DEFAULT NULL,
  `fit_training_effect_benefit` tinyint(1) unsigned DEFAULT NULL,
  `fit_training_effect` decimal(2,1) unsigned DEFAULT NULL,
  `fit_anaerobic_training_effect` decimal(2,1) unsigned DEFAULT NULL,
  `fit_performance_condition` tinyint(3) unsigned DEFAULT NULL,
  `fit_performance_condition_end` tinyint(3) unsigned DEFAULT NULL,
  `fit_lactate_threshold_hr` tinyint(3) unsigned DEFAULT NULL,
  `fit_lactate_threshold_pace_ms` decimal(4,2) unsigned DEFAULT NULL,
  `fit_total_ascent` smallint(5) unsigned DEFAULT NULL,
  `fit_total_descent` smallint(5) unsigned DEFAULT NULL,
  `fit_self_evaluation_feeling` tinyint(3) unsigned DEFAULT NULL,
  `fit_self_evaluation_perceived_effort` tinyint(3) unsigned DEFAULT NULL,
  `fit_load_peak` smallint(5) unsigned DEFAULT NULL,
  `fit_run_time` mediumint(8) unsigned DEFAULT NULL,
  `fit_walk_time` mediumint(8) unsigned DEFAULT NULL,
  `fit_stand_time` smallint(5) unsigned DEFAULT NULL,
  `fit_seconds_hr_zones` varchar(100) DEFAULT NULL,
  `fit_sweat_loss` smallint(5) unsigned DEFAULT NULL,
  `avg_respiration_rate` tinyint(2) unsigned DEFAULT NULL,
  `max_respiration_rate` tinyint(2) unsigned DEFAULT NULL,
  `rpe` tinyint(2) unsigned DEFAULT NULL,
  `trimp` smallint(5) unsigned DEFAULT NULL,
  `cadence` int(3) unsigned DEFAULT NULL,
  `power` int(4) unsigned DEFAULT NULL,
  `is_power_calculated` tinyint(1) DEFAULT NULL,
  `total_strokes` smallint(5) unsigned DEFAULT NULL,
  `swolf` tinyint(3) unsigned DEFAULT NULL,
  `stride_length` tinyint(3) unsigned DEFAULT NULL,
  `total_cycles` smallint(5) unsigned DEFAULT NULL,
  `groundcontact` smallint(5) unsigned DEFAULT NULL,
  `groundcontact_balance` smallint(5) unsigned DEFAULT NULL,
  `vertical_oscillation` tinyint(3) unsigned DEFAULT NULL,
  `vertical_ratio` smallint(5) unsigned DEFAULT NULL,
  `avg_impact_gs_left` double DEFAULT NULL,
  `avg_impact_gs_right` double DEFAULT NULL,
  `avg_braking_gs_left` double DEFAULT NULL,
  `avg_braking_gs_right` double DEFAULT NULL,
  `avg_footstrike_type_left` tinyint(3) unsigned DEFAULT NULL COMMENT '(DC2Type:tinyint)',
  `avg_footstrike_type_right` tinyint(3) unsigned DEFAULT NULL COMMENT '(DC2Type:tinyint)',
  `avg_pronation_excursion_left` double DEFAULT NULL,
  `avg_pronation_excursion_right` double DEFAULT NULL,
  `temperature` tinyint(4) DEFAULT NULL,
  `wind_speed` tinyint(3) unsigned DEFAULT NULL,
  `wind_deg` smallint(3) unsigned DEFAULT NULL,
  `humidity` tinyint(3) unsigned DEFAULT NULL,
  `pressure` smallint(4) unsigned DEFAULT NULL,
  `is_night` tinyint(1) unsigned DEFAULT NULL,
  `weatherid` smallint(6) unsigned NOT NULL DEFAULT 1,
  `weather_source` tinyint(2) unsigned DEFAULT NULL,
  `route` text DEFAULT NULL,
  `routeid` int(10) unsigned DEFAULT NULL,
  `splits` mediumtext DEFAULT NULL,
  `splits_additional` JSON DEFAULT NULL,
  `title` text DEFAULT NULL,
  `partner` text DEFAULT NULL,
  `pace_goal` JSON DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `accountid` int(10) unsigned NOT NULL,
  `creator` varchar(100) NOT NULL DEFAULT '',
  `creator_details` tinytext DEFAULT NULL,
  `file_name` varchar(255) DEFAULT NULL,
  `activity_id` int(10) unsigned DEFAULT NULL,
  `lock` tinyint(1) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `time` (`accountid`,`time`),
  KEY `sportid` (`accountid`,`sportid`),
  KEY `typeid` (`accountid`,`typeid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci PACK_KEYS=0;

CREATE TABLE IF NOT EXISTS `runalyze_type` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `abbr` varchar(5) NOT NULL DEFAULT '',
  `sportid` int(10) unsigned NOT NULL,
  `short` tinyint(1) unsigned NOT NULL DEFAULT 0,
  `hr_avg` tinyint(3) unsigned NOT NULL DEFAULT 100,
  `quality_session` tinyint(1) unsigned NOT NULL DEFAULT 0,
  `accountid` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `accountid` (`accountid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_user` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `time` int(10) unsigned NOT NULL,
  `weight` decimal(5,2) DEFAULT NULL,
  `pulse_rest` tinyint(3) unsigned DEFAULT NULL,
  `pulse_max` tinyint(3) unsigned DEFAULT NULL,
  `fat` decimal(3,1) DEFAULT NULL,
  `water` decimal(3,1) DEFAULT NULL,
  `muscles` decimal(3,1) DEFAULT NULL,
  `sleep_duration` smallint(3) unsigned DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `accountid` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `time` (`accountid`,`time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_weathercache` (
  `time` int(11) NOT NULL,
  `geohash` char(5) NOT NULL,
  `temperature` tinyint(4) DEFAULT NULL,
  `wind_speed` tinyint(3) unsigned DEFAULT NULL,
  `wind_deg` smallint(3) unsigned DEFAULT NULL,
  `humidity` tinyint(3) unsigned DEFAULT NULL,
  `pressure` smallint(4) unsigned DEFAULT NULL,
  `weatherid` smallint(6) NOT NULL DEFAULT 1,
  `weather_source` tinyint(2) unsigned DEFAULT NULL,
  PRIMARY KEY (`geohash`,`time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_raceresult` (
  `official_distance` decimal(6,2) DEFAULT NULL,
  `official_time` decimal(8,2) NOT NULL,
  `officially_measured` tinyint(1) unsigned NOT NULL DEFAULT 0,
  `name` varchar(50) NOT NULL DEFAULT '',
  `place_total` mediumint(8) unsigned DEFAULT NULL,
  `place_gender` mediumint(8) unsigned DEFAULT NULL,
  `place_ageclass` mediumint(8) unsigned DEFAULT NULL,
  `participants_total` mediumint(8) unsigned DEFAULT NULL,
  `participants_gender` mediumint(8) unsigned DEFAULT NULL,
  `participants_ageclass` mediumint(8) unsigned DEFAULT NULL,
  `activity_id` int(10) unsigned NOT NULL,
  `accountid` int(10) unsigned NOT NULL,
  PRIMARY KEY (`activity_id`),
  KEY `accountid` (`accountid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_best_effort` (
  `activity_id` int(10) unsigned NOT NULL,
  `type` varchar(10) NOT NULL,
  `length` int(10) unsigned NOT NULL,
  `value` decimal(10,2) unsigned NOT NULL,
  `accountid` int(10) unsigned NOT NULL,
  PRIMARY KEY (`activity_id`,`type`,`length`),
  KEY `account_type_length` (`accountid`,`type`,`length`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_heart_rate_distribution` (
  `activity_id` int(10) unsigned NOT NULL,
  `seconds` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`seconds`)),
  `accountid` int(10) unsigned NOT NULL,
  PRIMARY KEY (`activity_id`),
  KEY `accountid` (`accountid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `messenger_messages` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `body` longtext NOT NULL,
  `headers` longtext NOT NULL,
  `queue_name` varchar(190) NOT NULL,
  `created_at` datetime NOT NULL,
  `available_at` datetime NOT NULL,
  `delivered_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_75EA56E0FB7336F0` (`queue_name`),
  KEY `IDX_75EA56E0E3BD61CE` (`available_at`),
  KEY `IDX_75EA56E016BA31DB` (`delivered_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_notification` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `messageType` tinyint(3) unsigned NOT NULL,
  `createdAt` int(10) unsigned NOT NULL,
  `expirationAt` int(10) unsigned DEFAULT NULL,
  `data` tinytext NOT NULL,
  `wasRead` tinyint(1) unsigned NOT NULL DEFAULT 0,
  `account_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_F99B51889B6B5FBA` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `runalyze_migration_versions` (
  `version` varchar(191) NOT NULL,
  `executed_at` datetime DEFAULT NULL,
  `execution_time` int(11) DEFAULT NULL,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

-- All referenced tables exist before adding foreign keys.

ALTER TABLE `runalyze_account_two_factor`
  ADD CONSTRAINT `FK_account_two_factor_account` FOREIGN KEY (`account_id`) REFERENCES `runalyze_account` (`id`) ON DELETE CASCADE;

ALTER TABLE `runalyze_account_api_token`
  ADD CONSTRAINT `FK_account_api_token_account` FOREIGN KEY (`account_id`) REFERENCES `runalyze_account` (`id`) ON DELETE CASCADE;

ALTER TABLE `runalyze_activity_equipment`
  ADD CONSTRAINT `runalyze_activity_equipment_ibfk_1` FOREIGN KEY (`equipmentid`) REFERENCES `runalyze_equipment` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `runalyze_activity_equipment_ibfk_2` FOREIGN KEY (`activityid`) REFERENCES `runalyze_training` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `runalyze_equipment`
  ADD CONSTRAINT `runalyze_equipment_ibfk_1` FOREIGN KEY (`typeid`) REFERENCES `runalyze_equipment_type` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `runalyze_equipment_ibfk_2` FOREIGN KEY (`accountid`) REFERENCES `runalyze_account` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `runalyze_equipment_sport`
  ADD CONSTRAINT `runalyze_equipment_sport_ibfk_1` FOREIGN KEY (`sportid`) REFERENCES `runalyze_sport` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `runalyze_equipment_sport_ibfk_2` FOREIGN KEY (`equipment_typeid`) REFERENCES `runalyze_equipment_type` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `runalyze_equipment_to_sport`
  ADD CONSTRAINT `runalyze_equipment_to_sport_ibfk_1` FOREIGN KEY (`sportid`) REFERENCES `runalyze_sport` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `runalyze_equipment_to_sport_ibfk_2` FOREIGN KEY (`equipment_id`) REFERENCES `runalyze_equipment` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `runalyze_equipment_type`
  ADD CONSTRAINT `runalyze_equipment_type_ibfk_1` FOREIGN KEY (`accountid`) REFERENCES `runalyze_account` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `runalyze_tag`
  ADD CONSTRAINT `runalyze_tag_ibfk_1` FOREIGN KEY (`accountid`) REFERENCES `runalyze_account` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `runalyze_activity_tag`
  ADD CONSTRAINT `runalyze_activity_tag_ibfk_1` FOREIGN KEY (`tagid`) REFERENCES `runalyze_tag` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `runalyze_activity_tag_ibfk_2` FOREIGN KEY (`activityid`) REFERENCES `runalyze_training` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `runalyze_hrv`
  ADD CONSTRAINT `runalyze_hrv_ibfk_1` FOREIGN KEY (`accountid`) REFERENCES `runalyze_account` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `runalyze_hrv_ibfk_2` FOREIGN KEY (`activityid`) REFERENCES `runalyze_training` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `runalyze_plugin_conf`
  ADD CONSTRAINT `runalyze_plugin_conf_ibfk_1` FOREIGN KEY (`pluginid`) REFERENCES `runalyze_plugin` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `runalyze_route`
  ADD CONSTRAINT `runalyze_route_ibfk_1` FOREIGN KEY (`accountid`) REFERENCES `runalyze_account` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `runalyze_sport`
  ADD CONSTRAINT `runalyze_sport_ibfk_1` FOREIGN KEY (`main_equipmenttypeid`) REFERENCES `runalyze_equipment_type` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `runalyze_sport_ibfk_2` FOREIGN KEY (`default_typeid`) REFERENCES `runalyze_type` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE `runalyze_swimdata`
  ADD CONSTRAINT `runalyze_swimdata_ibfk_1` FOREIGN KEY (`accountid`) REFERENCES `runalyze_account` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `runalyze_swimdata_ibfk_2` FOREIGN KEY (`activityid`) REFERENCES `runalyze_training` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `runalyze_trackdata`
  ADD CONSTRAINT `runalyze_trackdata_ibfk_1` FOREIGN KEY (`accountid`) REFERENCES `runalyze_account` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `runalyze_trackdata_ibfk_2` FOREIGN KEY (`activityid`) REFERENCES `runalyze_training` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `runalyze_raceresult`
  ADD CONSTRAINT `runalyze_raceresult_ibfk_1` FOREIGN KEY (`accountid`) REFERENCES `runalyze_account` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `runalyze_raceresult_ibfk_2` FOREIGN KEY (`activity_id`) REFERENCES `runalyze_training` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `runalyze_best_effort`
  ADD CONSTRAINT `runalyze_best_effort_ibfk_1` FOREIGN KEY (`accountid`) REFERENCES `runalyze_account` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `runalyze_best_effort_ibfk_2` FOREIGN KEY (`activity_id`) REFERENCES `runalyze_training` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `runalyze_heart_rate_distribution`
  ADD CONSTRAINT `runalyze_heart_rate_distribution_ibfk_1` FOREIGN KEY (`accountid`) REFERENCES `runalyze_account` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `runalyze_heart_rate_distribution_ibfk_2` FOREIGN KEY (`activity_id`) REFERENCES `runalyze_training` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `runalyze_notification`
  ADD CONSTRAINT `FK_F99B51889B6B5FBA` FOREIGN KEY (`account_id`) REFERENCES `runalyze_account` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

-- Preserve the legacy account-deletion cascade for tables without physical foreign keys.
DELIMITER //
CREATE TRIGGER `del_tr_train` AFTER DELETE ON `runalyze_account`
 FOR EACH ROW BEGIN
		DELETE FROM runalyze_conf WHERE accountid = OLD.id;
		DELETE FROM runalyze_dataset WHERE accountid = OLD.id;
		DELETE FROM runalyze_plugin WHERE accountid = OLD.id;
		DELETE FROM runalyze_sport WHERE accountid = OLD.id;
		DELETE FROM runalyze_training WHERE accountid = OLD.id;
		DELETE FROM runalyze_type WHERE accountid = OLD.id;
		DELETE FROM runalyze_user WHERE accountid = OLD.id;
	END
//
DELIMITER ;
