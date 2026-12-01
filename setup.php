<?php

/*
 * @package openemr
 * @link https://www.open-emr.org
 * @author Sherwin Gaddis <sherwingaddis@gmail.com>
 * @copyright (c) 2023
 * @license All Rights Reserved
 */

require_once dirname(__FILE__, 4) . '/globals.php';

use OpenEMR\Core\Header;
use OpenEMR\Modules\Fiserv\Controller\FiservCredentialManager;
use OpenEMR\Modules\Fiserv\Controller\FiservSiteReachable;
use OpenEMR\Common\Crypto\CryptoGen;

$crypto = new CryptoGen();
$credentialManager = new FiservCredentialManager();
$terminalReachable = new FiservSiteReachable('/v1/ping');

if (isset($_POST['merchant_id'])) {
    // If a new password was provided, update everything including the password.
    if (!empty($_POST['authorization'])) {
        $credentials = [
            'authorization' => $_POST['authorization'] ?? null,
            'url' => $_POST['url'] ?? null,
            'merchant_id' => $_POST['merchant_id'] ?? null,
            'hsn' => $_POST['hsn'] ?? null
        ];
        $credentialManager->storeAppCredentials($credentials);
    }
}

$credentials = $credentialManager->getAppCredentials();
$authorization = $crypto->cryptCheckStandard("006H7LCUu5pyVunBPPyjNxlZl4K1rTGK8IhD6uYJHGUtpAwRFw7FZHLNZa/jA+mP7aVmIm3w4j6n1jvAerTsp");
if ($authorization) {
    $authorization = $crypto->encryptStandard($authorization);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, user-scalable=no, initial-scale=1.0, maximum-scale=1.0, minimum-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title><?php echo xlt('Settings'); ?></title>
    <?php Header::setupHeader() ?>
</head>
<body>
<div class="container">
    <div class="row">
        <div class="col-6 mt-5">
            <?php
            if ($credentials['authorization'] ?? false && isset($_POST['merchant_id'])) {
                print '<div class="text-success">' . xlt('Success') . '</div>';
            }
            ?>
            <h1><?php echo xlt('Fiserv Settings'); ?></h1>

            <form method="post" action="setup.php">
                <div class="form-group">
                    <label for="cardpointe_url"><?php echo xlt('Card Pointe URL'); ?></label>
                    <input type="text" class="form-control" id="url" name="url" autocomplete="Off" value="<?php echo $credentials['url'] ?? null; ?>">
                </div>
                <div class="form-group">
                    <label for="authorization"><?php echo xlt("Authorization #"); ?></label>
                    <input type="password" class="form-control ml-2" name="authorization" id="authorization" autocomplete="Off" value="<?php echo $credentials['authorization'] ?? null; ?>">
                </div>
                <div class="form-group">
                    <label for="merchant_id"><?php echo xlt('Merchant ID'); ?></label>
                    <input type="text" class="form-control" id="merchant_id" name="merchant_id" autocomplete="Off" value="<?php echo $credentials['merchant_id'] ?? null; ?>">
                </div>
                <div class="form-group">
                    <label for="hsn"><?php echo xlt('Terminal HSN'); ?></label>
                    <input type="text" class="form-control" id="hsn" name="hsn" autocomplete="Off" value="<?php echo $credentials['hsn'] ?? null; ?>">
                </div>
                <div class="form-group">
                    <input class="btn btn-primary btn-large" type="submit" value="Submit">
                </div>
            </form>
        </div>
        <div class="col-6 mt-5">
            <h3 class="mt-3"><?php echo xlt('Instructions'); ?></h3>
            <p><?php echo xlt('Thanks for installing the Fiserv module. To enable Fiserv, you need to enter your Fiserv settings.'); ?></p>
            <p><?php echo xlt('1) Retrieve your Merchant ID and Authorization # from Fiserv.'); ?></p>
            <p><?php echo xlt('2) Enter your Merchant ID and Authorization # in the boxes to the left.'); ?></p>
            <p><?php echo xlt('3) Check terminal connection below after saving your settings.'); ?></p>
        </div>
    </div>
    <div class="row">
        <div class="col-12 mt-5">
            <h3 class="mt-3"><?php echo xlt('Terminal Connection Status'); ?></h3>
        <?php
        if ($terminalReachable->isTerminalReachable()) {
            echo '<div class="alert alert-success" role="alert">' . xlt('Connected') . '</div>';
        } else {
            echo '<div class="alert alert-danger" role="alert">' . xlt('Not Connected') . '</div>';
            echo '<div class="alert alert-danger" role="alert">' . xlt('Please check your Fiserv settings and that the terminal is in customer mode') . '</div>';
        }
        ?>
        </div>
    </div>
</div>
</body>
</html>
