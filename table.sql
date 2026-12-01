CREATE TABLE IF NOT EXISTS `module_fiserv_credentials` (
    `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
    `url` varchar(85) DEFAULT NULL,
    `authorization` varchar(85) DEFAULT NULL,
    `merchant_id` varchar(63) DEFAULT NULL,
    `hsn` varchar(85) DEFAULT NULL,
    `client_id` varchar(85) DEFAULT NULL,
    `created` datetime NOT NULL DEFAULT current_timestamp(),
    `updated` datetime NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (`id`)
);
