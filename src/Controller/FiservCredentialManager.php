<?php

/*
 * @package openemr
 * @link https://www.open-emr.org
 * @author Sherwin Gaddis <sherwingaddis@gmail.com>
 * @copyright (c) 2023
 * @license All Rights Reserved
 */

namespace OpenEMR\Modules\Fiserv\Controller;

use OpenEMR\Common\Crypto\CryptoGen;

class FiservCredentialManager
{
    private mixed $authorizationtest;

    public function storeAppCredentials(array $credentials)
    {
        $this->authorizationtest = $credentials['authorization'];
        $authorization = $credentials['authorization'];
//        if (!empty($authorization)) {
//            $crypto = new CryptoGen();
//            $this->authorizationtest = $crypto->encryptStandard($authorization, null, 'database');
//            $response = $crypto->cryptCheckStandard($this->authorizationtest);
//            if ($response) {
//                $authorization = $this->authorizationtest;
//            }
//        }

        $sql = "INSERT INTO module_fiserv_credentials (
                                       url,
                                       authorization,
                                       merchant_id,
                                       hsn
                                       ) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE
                                       id = LAST_INSERT_ID(id),
                                       url = VALUES(url),
                                       authorization = VALUES(authorization),
                                       merchant_id = VALUES(merchant_id),
                                       hsn = VALUES(hsn)";
        $params = [
            $credentials['url'],
            $authorization,
            $credentials['merchant_id'],
            $credentials['hsn']
        ];
        return sqlInsert($sql, $params);
    }

    public function getAppCredentials(): array|false
    {
        $sql = "SELECT `authorization`, `url`, `merchant_id`, `hsn` FROM `module_fiserv_credentials` ORDER BY id DESC LIMIT 1";
        return sqlQuery($sql);
    }
}
