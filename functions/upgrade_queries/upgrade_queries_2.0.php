<?php

//
// Version 2.0 queries
//
$upgrade_queries['2.0.48'] = [];
$upgrade_queries['2.0.48'][] = '-- Version update';
$upgrade_queries['2.0.48'][] = "UPDATE `settings` set `version` = '2.0';";

// NCM: network configuration manager
$upgrade_queries['2.0.49'] = [];
$upgrade_queries['2.0.49'][] = '-- NCM: feature toggle, device access data and run history';
$upgrade_queries['2.0.49'][] = "ALTER TABLE `settings` ADD `enableNCM` TINYINT(1) NOT NULL DEFAULT '0';";
$upgrade_queries['2.0.49'][] = "ALTER TABLE `devices`
  ADD `ncm_module` varchar(64) DEFAULT NULL AFTER `location`,
  ADD `ncm_firmware` varchar(64) DEFAULT NULL AFTER `ncm_module`,
  ADD `ncm_model` varchar(64) DEFAULT NULL AFTER `ncm_firmware`,
  ADD `ncm_features` varchar(255) DEFAULT NULL AFTER `ncm_model`,
  ADD `ncm_protocol` set('ssh','rest') NOT NULL DEFAULT 'ssh' AFTER `ncm_features`,
  ADD `ncm_username` varchar(128) DEFAULT NULL AFTER `ncm_protocol`,
  ADD `ncm_secret` text DEFAULT NULL AFTER `ncm_username`,
  ADD `ncm_ssh_port` mediumint(5) unsigned DEFAULT NULL AFTER `ncm_secret`,
  ADD `ncm_rest_port` mediumint(5) unsigned DEFAULT NULL AFTER `ncm_ssh_port`,
  ADD `ncm_verify_tls` tinyint(1) NOT NULL DEFAULT '1' AFTER `ncm_rest_port`,
  ADD `ncm_identified` datetime DEFAULT NULL AFTER `ncm_verify_tls`;";
$upgrade_queries['2.0.49'][] = "CREATE TABLE `ncm_runs` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `service` varchar(64) NOT NULL,
  `input` text DEFAULT NULL,
  `user_id` int(11) unsigned DEFAULT NULL,
  `status` set('queued','running','done','failed') NOT NULL DEFAULT 'queued',
  `created` datetime NOT NULL DEFAULT current_timestamp(),
  `finished` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `created` (`created`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
$upgrade_queries['2.0.49'][] = "CREATE TABLE `ncm_run_devices` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `run_id` int(11) unsigned NOT NULL,
  `device_id` int(11) unsigned NOT NULL,
  `protocol` set('ssh','rest') NOT NULL DEFAULT 'ssh',
  `status` set('queued','running','ok','failed','skipped') NOT NULL DEFAULT 'queued',
  `plan` mediumtext DEFAULT NULL,
  `error` text DEFAULT NULL,
  `output` mediumtext DEFAULT NULL,
  `transcript` mediumtext DEFAULT NULL,
  `saved` tinyint(1) NOT NULL DEFAULT '0',
  `started` datetime DEFAULT NULL,
  `finished` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `run_id` (`run_id`),
  KEY `device_id` (`device_id`),
  CONSTRAINT `ncm_run_devices_run` FOREIGN KEY (`run_id`) REFERENCES `ncm_runs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
