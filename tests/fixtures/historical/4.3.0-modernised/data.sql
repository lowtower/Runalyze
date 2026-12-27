INSERT INTO `runalyze_equipment_spor` (`sportid`, `equipment_id`) VALUES (1, 1);
UPDATE `runalyze_training` SET `splits_additional` = '{"keys":["FIT calories"],"data":[{"FIT calories":7},{},{"FIT calories":8}]}' WHERE `id` = 1;
UPDATE `runalyze_training` SET `splits_additional` = '' WHERE `id` = 2;
