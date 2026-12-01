<?php

/*
 * @package openemr
 * @link https://www.open-emr.org
 * @author Sherwin Gaddis <sherwingaddis@gmail.com>
 * @copyright (c) 2023
 * @license All Rights Reserved
 */

namespace OpenEMR\Modules\Fiserv;

use OpenEMR\Common\Logging\SystemLogger;
use OpenEMR\Core\Kernel;
use OpenEMR\Events\Billing\Payments\PostFrontPayment;
use OpenEMR\Modules\Fiserv\Controller\FiservSiteReachable;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class Bootstrap
{
    const FISERV_URL = 'https://api.clover.com/';
    /**
     * @var EventDispatcherInterface The object responsible for sending and subscribing to events through the OpenEMR system
     */
    private EventDispatcherInterface $eventDispatcher;
    private SystemLogger $logger;
    private Kernel $kernel;

    public function __construct(EventDispatcherInterface $dispatcher, Kernel $kernel = null)
    {
        $this->kernel = $kernel ?? new Kernel();
        $this->eventDispatcher = $dispatcher;

    }

    public function subscribeToEvents(): void
    {
        try {
            //$this->deletePatientPayment();
            $this->postFrontPayment();
        } catch (\Exception $e) {
            $this->logger->errorLogCaller("Failed to subscribe to events: " . $e->getMessage());
        }
    }

    private function deletePatientPayment(): void
    {
        $this->eventDispatcher->addListener(DeletePayment::ACTION_DELETE_PAYMENT, [$this, 'refundPayment']);
    }

    private function postFrontPayment(): void
    {
        $this->eventDispatcher->addListener(PostFrontPayment::ACTION_POST_FRONT_PAYMENT, [$this, 'postPaymentJavascript']);
    }

    public function refundPayment(DeletePayment $event): void
    {
        $paymentId = $event->getPaymentId();
        $deletePayment = new Controller\RefundPayment();
        $isFiservPayment = $deletePayment->checkIfFiservPayment($paymentId);
        if ($isFiservPayment) {
            $deletePayment->refundPayment($paymentId);
        }
    }

    public function postPaymentJavascript(PostFrontPayment $event): void
    {
        // Check if the terminal is reachable
        $isReachable = false;
        try {
            $fiservSiteReachable = new FiservSiteReachable('/v1/ping');
            $isReachable = $fiservSiteReachable->isTerminalReachable();
            file_put_contents('/var/www/html/logging/fiserve.log', "Fiserve is reachable: " . $isReachable . "\n", FILE_APPEND);
            error_log("Fiserve is reachable: " . $isReachable);
        } catch (\Exception $e) {
            error_log("Fiserve Error: " . $e->getMessage()); // Log the error message if the Terminal is not reachable
        }

        // Output the JavaScript with the terminal status
        echo "<script>
            document.addEventListener('DOMContentLoaded', function() {
                const buttonGroup = document.getElementById('payment-button-group');
                if (buttonGroup) {
                    const fiservButton = document.createElement('button');
                    fiservButton.type = 'button';
                    fiservButton.className = 'btn " . ($isReachable ? "btn-success" : "btn-danger") . " btn-transmit mx-1';
                    fiservButton.onclick = function() { openFiservPayment(); };
                    fiservButton.innerHTML = '" . ($isReachable ? "Fiserv Payment" : "Terminal Not Connected") . "';
                    " . (!$isReachable ? "fiservButton.disabled = true;" : "") . "

                    // Add tooltip attributes if terminal is not connected
                    " . (!$isReachable ? "
                    fiservButton.setAttribute('data-toggle', 'tooltip');
                    fiservButton.setAttribute('data-placement', 'top');
                    fiservButton.setAttribute('title', 'Please check that the terminal has internet connection and is in customer mode. The reload this page');
                    " : "") . "

                    // Append directly to the buttonGroup instead of looking for a nested element
                    buttonGroup.appendChild(fiservButton);

                    // Initialize tooltip if terminal is not connected
                    " . (!$isReachable ? "
                    $(fiservButton).tooltip();
                    " : "") . "
                }
            });

            function openFiservPayment() {
                let webroot = '" . $GLOBALS['webroot'] . "'
                const amount = document.querySelector('input[name=form_paytotal]').value;
                const paymentAgainstSelector = document.querySelector('input[name=radio_type_of_payment]:checked');
                const paymentAgainst = paymentAgainstSelector ? paymentAgainstSelector.value : '';
                                // Check if amount is empty and show alert
                if (!amount || amount.trim() === '' || parseFloat(amount) <= 0) {
                    alert('" . xlt('Please enter a valid payment amount') . "');
                    return false;
                }

                const pidEl = document.querySelector('input[name=hidden_patient_code]');
                const pid = pidEl ? pidEl.value : '';
                const url = webroot + '/interface/modules/custom_modules/oe-module-fiserv-cc/public/patientPaymentPage.php?amount=' + encodeURIComponent(amount) + '&paymentAgainst=' + encodeURIComponent(paymentAgainst) + '&pid=' + encodeURIComponent(pid);

                dlgopen(url, '_blank', 800, 500, '', 'Fiserv', {
                    buttons: [
                        {text: 'Close', close: true, style: 'default btn-sm'},
                    ],
                    onClosed: 'refreshme',
                    allowResize: true,
                    allowDrag: true,
                    type: 'iframe'
                });
            }
        </script>";
    }

    private function getPaymentPageUrl(float $amount): string
    {
        return "/interface/modules/custom_modules/oe-module-fiserv-cc/public/patientPaymentPage.php?amount=" . urlencode($amount);
    }
}
