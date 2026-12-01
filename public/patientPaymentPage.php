<?php

/*
 * @package openemr
 * @link https://www.open-emr.org
 * @author Sherwin Gaddis <sherwingaddis@gmail.com>
 * @copyright (c) 2023
 * @license All Rights Reserved
 */

// Keep session writable so terminal auth + ar_session post share the same OpenEMR session.
// Do NOT set $ignoreAuth=true: OpenEMR 8 may not expose authUserID/pid and ar_session insert fails.
$sessionAllowWrite = true;
require_once dirname(__FILE__, 5) . '/globals.php';

use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Modules\Fiserv\Controller\FiservPaymentDataExchange;
use OpenEMR\Modules\Fiserv\Controller\FiservSiteReachable;
use OpenEMR\Core\Header;
const AUTH_CARD = '/v4/authCard';
const CONNECT = '/v2/connect';
const DISCONNECT = '/v2/disconnect';

const CANCEL = '/v1/cancel';
const PRINT_RECEIPT = '/v3/printReceipt';

// If this is an AJAX request, handle it separately
if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    $response = ['success' => false, 'message' => '', 'data' => null];

    try {
        switch ($_POST['action']) {
            case 'connect':
                $session = new FiservSiteReachable(CONNECT);
                $sessionKey = $session->connectToTerminal();

                if ($sessionKey === 500) {
                    $response['message'] = xlt('Terminal is not initialized. Wake up the terminal and try again');
                } else {
                    $sessionKeyValue = explode(";", $sessionKey[0]);
                    $sessionKeyValue = $sessionKeyValue[0];
                    $_SESSION['fiserv_session_key'] = $sessionKeyValue;
                    $response['success'] = true;
                    $response['message'] = xlt('Connected to terminal successfully');
                    $response['data'] = ['sessionKey' => $sessionKeyValue];
                }
                break;

            case 'auth_card':
                if (!isset($_SESSION['fiserv_session_key'])) {
                    $response['message'] = xlt('No active terminal session');
                    break;
                }

                $authCard = new FiservSiteReachable(AUTH_CARD);
                $authCard->amount = (int) str_replace('.', '', $_POST['amount']);
                $authCard->sessionKey = $_SESSION['fiserv_session_key'];
                $authCardResponse = $authCard->authCard();
                $paymentData = json_decode($authCardResponse, true);

                $response['data'] = $paymentData;
                if (isset($paymentData['resptext']) && $paymentData['resptext'] === 'Approval') {
                    $response['success'] = true;
                    $response['message'] = xlt('Transaction Approved');
                    $_SESSION['fiserv_payment_data'] = $paymentData;
                    // Also store via session wrapper for OpenEMR 8+ consistency
                    try {
                        SessionWrapperFactory::getInstance()->getActiveSession()->set('fiserv_payment_data', $paymentData);
                    } catch (\Throwable $e) {
                        // $_SESSION fallback already set
                    }
                } else {
                    $response['message'] = xlt('Transaction Declined');
                }
                break;

            case 'post_payment':
                $session = SessionWrapperFactory::getInstance()->getActiveSession();
                $paymentData = $session->get('fiserv_payment_data') ?? ($_SESSION['fiserv_payment_data'] ?? null);
                if (empty($paymentData) || !is_array($paymentData)) {
                    $response['message'] = xlt('No payment data available');
                    break;
                }

                $postPayment = new FiservPaymentDataExchange();
                $postPayment->setPaymentData($paymentData);
                $postPayment->setPaymentAgainst($_POST['paymentAgainst'] ?? '');
                if (isset($_POST['amount'])) {
                    $postPayment->setOverrideAmount($_POST['amount']);
                }
                $pid = (int) ($_POST['pid'] ?? $session->get('pid') ?? ($_SESSION['pid'] ?? 0));
                if ($pid > 0) {
                    $postPayment->setPatientId($pid);
                }
                $status = $postPayment->paymentInformationAllocation();

                if ($status === true) {
                    $response['success'] = true;
                    $response['message'] = xlt('Payment recorded successfully');
                } else {
                    $response['success'] = false;
                    $response['message'] = is_string($status) ? $status : xlt('Failed to record payment');
                    error_log('Fiserv post_payment failed: ' . print_r($status, true));
                }
                break;

            case 'print_receipt':
                if (!isset($_SESSION['fiserv_payment_data'])) {
                    $response['message'] = xlt('No payment data available');
                    break;
                }

                $printReceipt = new FiservSiteReachable(PRINT_RECEIPT);
                
                // Pass the session key from the current session
                if (isset($_SESSION['fiserv_session_key'])) {
                    $printReceipt->sessionKey = $_SESSION['fiserv_session_key'];
                }
                
                // Get orderId from payment data
                if (isset($_SESSION['fiserv_payment_data']['orderid'])) {
                    $printReceipt->orderId = $_SESSION['fiserv_payment_data']['orderid'];
                } else {
                    $response['message'] = xlt('Could not find order ID for receipt');
                    break;
                }
                
                try {
                    $receiptResponse = $printReceipt->printReceipt();
                    $response['success'] = true;
                    $response['message'] = xlt('Receipt printed');
                } catch (Exception $e) {
                    $response['success'] = false;
                    $response['message'] = xlt('Error printing receipt');
                }
                break;

            case 'disconnect':
                if (!isset($_SESSION['fiserv_session_key'])) {
                    $response['message'] = xlt('No active terminal session');
                    break;
                }

                $killSession = new FiservSiteReachable(DISCONNECT);
                $killSession->sessionKey = $_SESSION['fiserv_session_key'];
                $killResponse = $killSession->disconnectFromTerminal();

                unset($_SESSION['fiserv_session_key']);
                unset($_SESSION['fiserv_payment_data']);

                $response['success'] = true;
                $response['message'] = xlt('Session disconnected');
                break;

            default:
                $response['message'] = xlt('Unknown action');
        }
    } catch (\Throwable $e) {
        error_log('Fiserv patientPaymentPage error: ' . $e->getMessage());
        $response['success'] = false;
        $response['message'] = $e->getMessage();
    }

    echo json_encode($response);
    exit;
}

// Regular page load
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo xlt('Payment Processing'); ?></title>
    <?php Header::setupHeader(['jquery', 'bootstrap']); ?>
    <style>
        .payment-container {
            max-width: 600px;
            margin: 2rem auto;
            padding: 2rem;
            border-radius: 0.5rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        .step {
            padding: 1rem;
            margin-bottom: 1rem;
            border-left: 4px solid #ccc;
            transition: all 0.3s ease;
        }
        .step-active {
            border-left: 4px solid #007bff;
            background-color: #f8f9fa;
        }
        .step-success {
            border-left: 4px solid #28a745;
        }
        .step-error {
            border-left: 4px solid #dc3545;
        }
        .step-icon {
            display: inline-block;
            width: 24px;
            height: 24px;
            line-height: 24px;
            text-align: center;
            border-radius: 50%;
            margin-right: 0.5rem;
        }
        .step-content {
            margin-top: 1rem;
            display: none;
        }
        .spinner-border {
            width: 1rem;
            height: 1rem;
            margin-right: 0.5rem;
        }
        #transaction-summary {
            margin-top: 2rem;
            display: none;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="payment-container">
            <h2><?php echo xlt('Payment Processing'); ?></h2>
            <p><?php echo xlt('Amount'); ?>: <?php echo text($_GET['amount']); ?></p>

            <div id="payment-steps">
                <!-- Step 1: Connect to Terminal -->
                <div id="step-connect" class="step">
                    <h5>
                        <span class="step-icon bg-secondary text-white">1</span>
                        <?php echo xlt('Connecting to Terminal'); ?>
                        <span class="step-status float-right"></span>
                    </h5>
                    <div class="step-content">
                        <div class="progress mb-3">
                            <div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 100%"></div>
                        </div>
                        <p id="connect-message"><?php echo xlt('Establishing connection to payment terminal...'); ?></p>
                    </div>
                </div>

                <!-- Step 2: Card Authorization -->
                <div id="step-auth" class="step">
                    <h5>
                        <span class="step-icon bg-secondary text-white">2</span>
                        <?php echo xlt('Card Authorization'); ?>
                        <span class="step-status float-right"></span>
                    </h5>
                    <div class="step-content">
                        <div class="progress mb-3">
                            <div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 100%"></div>
                        </div>
                        <p id="auth-message"><?php echo xlt('Please insert or swipe your card at the terminal'); ?></p>
                    </div>
                </div>

                <!-- Step 3: Processing Payment -->
                <div id="step-process" class="step">
                    <h5>
                        <span class="step-icon bg-secondary text-white">3</span>
                        <?php echo xlt('Processing Payment'); ?>
                        <span class="step-status float-right"></span>
                    </h5>
                    <div class="step-content">
                        <div class="progress mb-3">
                            <div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 100%"></div>
                        </div>
                        <p id="process-message"><?php echo xlt('Recording payment in system...'); ?></p>
                    </div>
                </div>

                <!-- Step 4: Completing Transaction -->
                <div id="step-complete" class="step">
                    <h5>
                        <span class="step-icon bg-secondary text-white">4</span>
                        <?php echo xlt('Completing Transaction'); ?>
                        <span class="step-status float-right"></span>
                    </h5>
                    <div class="step-content">
                        <div class="progress mb-3">
                            <div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 100%"></div>
                        </div>
                        <p id="complete-message"><?php echo xlt('Finalizing transaction...'); ?></p>
                    </div>
                </div>
            </div>

            <!-- Transaction Summary -->
            <div id="transaction-summary" class="border p-3 rounded bg-light">
                <h4><?php echo xlt('Transaction Summary'); ?></h4>
                <div id="summary-content"></div>
            </div>

            <div class="mt-4">
                <button id="cancel-button" class="btn btn-danger" onclick="cancelTransaction()"><?php echo xlt('Cancel'); ?></button>
            </div>
        </div>
    </div>

    <script>
        let currentStep = 0;
        const amount = '<?php echo attr($_GET['amount']); ?>';
        const paymentAgainst = '<?php echo attr($_GET['paymentAgainst'] ?? ''); ?>';

        $(document).ready(function() {
            startProcess();
        });

        function startProcess() {
            resetSteps();
            activateStep('connect');

            // Start with connecting to terminal
            $.post('<?php echo $GLOBALS['webroot']; ?>/interface/modules/custom_modules/oe-module-fiserv-cc/public/patientPaymentPage.php', {
                action: 'connect'
            }, function(response) {
                if (response.success) {
                    completeStep('connect', 'success', response.message);
                    activateStep('auth');
                    processAuth();
                } else {
                    completeStep('connect', 'error', response.message);
                    showError(response.message);
                }
            }).fail(function() {
                completeStep('connect', 'error', '<?php echo xla('Connection failed. Please try again.'); ?>');
                showError('<?php echo xla('Connection failed. Please try again.'); ?>');
            });
        }

        function processAuth() {
            $.post('<?php echo $GLOBALS['webroot']; ?>/interface/modules/custom_modules/oe-module-fiserv-cc/public/patientPaymentPage.php', {
                action: 'auth_card',
                amount: amount
            }, function(response) {
                if (response.success) {
                    completeStep('auth', 'success', response.message);
                    // Print receipt after successful authorization
                    printReceipt(function() {
                        activateStep('process');
                        processPayment();
                    });
                } else {
                    completeStep('auth', 'error', response.message);
                    showError(response.message);
                }
            }).fail(function() {
                completeStep('auth', 'error', '<?php echo xla('Authorization failed. Please try again.'); ?>');
                showError('<?php echo xla('Authorization failed. Please try again.'); ?>');
            });
        }

        function processPayment() {
            $.post('<?php echo $GLOBALS['webroot']; ?>/interface/modules/custom_modules/oe-module-fiserv-cc/public/patientPaymentPage.php', {
                action: 'post_payment',
                paymentAgainst: paymentAgainst,
                amount: amount,
                pid: '<?php echo attr($_GET["pid"] ?? ($_SESSION["pid"] ?? "")); ?>'
            }, function(response) {
                if (response.success) {
                    completeStep('process', 'success', '<?php echo xla('Payment recorded successfully'); ?>');
                    activateStep('complete');
                    completeTransaction();
                } else {
                    completeStep('process', 'error', response.message);
                    showError(response.message);
                }
            }).fail(function() {
                completeStep('process', 'error', '<?php echo xla('Payment processing failed. Please try again.'); ?>');
                showError('<?php echo xla('Payment processing failed. Please try again.'); ?>');
            });
        }

        function completeTransaction() {
            $.post('<?php echo $GLOBALS['webroot']; ?>/interface/modules/custom_modules/oe-module-fiserv-cc/public/patientPaymentPage.php', {
                action: 'disconnect'
            }, function(response) {
                if (response.success) {
                    completeStep('complete', 'success', '<?php echo xla('Transaction completed successfully'); ?>');
                    showSuccess('<?php echo xla('Payment processed successfully!'); ?>');
                    // Close dialog after a short delay
                    setTimeout(function() {
                        // Simply close the dialog using OpenEMR's dlgclose function
                        if (window.parent && typeof window.parent.dlgclose === 'function') {
                            window.parent.dlgclose();
                        } else {
                            window.close();
                        }
                    }, 1500);
                } else {
                    completeStep('complete', 'error', response.message);
                    showWarning('<?php echo xla('Payment was processed but session disconnect failed.'); ?>');
                }
            }).fail(function() {
                completeStep('complete', 'error', '<?php echo xla('Disconnect failed. The payment was processed.'); ?>');
                showWarning('<?php echo xla('Payment was processed but session disconnect failed.'); ?>');
            });
        }

        // Function to print receipt
        function printReceipt(callback) {
            $.post('<?php echo $GLOBALS['webroot']; ?>/interface/modules/custom_modules/oe-module-fiserv-cc/public/patientPaymentPage.php', {
                action: 'print_receipt'
            }, function(response) {
                if (response.success) {
                    if (typeof callback === 'function') {
                        callback();
                    }
                } else {
                    console.log('Receipt printing failed: ' + response.message);
                    if (typeof callback === 'function') {
                        callback();
                    }
                }
            }).fail(function(xhr, status, error) {
                console.log('Receipt printing request failed');
                console.log('Status:', status);
                console.log('Error:', error);
                console.log('Response:', xhr.responseText);
                if (typeof callback === 'function') {
                    callback();
                }
            });
        }

        function activateStep(step) {
            $('#step-' + step).addClass('step-active');
            $('#step-' + step + ' .step-content').show();
            $('#step-' + step + ' .step-status').html('<span class="spinner-border text-primary"></span>');
        }

        function completeStep(step, status, message) {
            $('#step-' + step).removeClass('step-active').addClass('step-' + status);
            $('#step-' + step + ' .step-content .progress').hide();
            $('#step-' + step + '-message').text(message);

            let icon = status === 'success' ?
                '<i class="fa fa-check-circle text-success"></i>' :
                '<i class="fa fa-times-circle text-danger"></i>';

            $('#step-' + step + ' .step-status').html(icon);
        }

        function resetSteps() {
            $('.step').removeClass('step-active step-success step-error');
            $('.step-content').hide();
            $('.step-status').empty();
            $('.progress').show();
            $('#transaction-summary').hide();
            $('#cancel-button').show();
        }

        function showSuccess(message) {
            let html = '<div class="alert alert-success">' + message + '</div>';
            html += '<p><strong><?php echo xla('Amount Paid'); ?>:</strong> $' + amount + '</p>';
            $('#summary-content').html(html);
            $('#transaction-summary').show();
            $('#cancel-button').hide();
        }

        function showError(message) {
            let html = '<div class="alert alert-danger">' + message + '</div>';
            $('#summary-content').html(html);
            $('#transaction-summary').show();
            $('#cancel-button').hide();
        }

        function showWarning(message) {
            let html = '<div class="alert alert-warning">' + message + '</div>';
            html += '<p><strong><?php echo xla('Amount Paid'); ?>:</strong> $' + amount + '</p>';
            $('#summary-content').html(html);
            $('#transaction-summary').show();
            $('#cancel-button').hide();
        }

        function cancelTransaction() {
            if (confirm('<?php echo xla('Are you sure you want to cancel this transaction?'); ?>')) {
                $.post('<?php echo $GLOBALS['webroot']; ?>/interface/modules/custom_modules/oe-module-fiserv-cc/public/patientPaymentPage.php', {
                    action: 'disconnect'
                }, function() {
                    // Use the proper OpenEMR dialog close function
                    if (window.parent && typeof window.parent.dlgclose === 'function') {
                        window.parent.dlgclose();
                    } else {
                        window.close();
                    }
                });
            }
        }
    </script>
</body>
</html>
