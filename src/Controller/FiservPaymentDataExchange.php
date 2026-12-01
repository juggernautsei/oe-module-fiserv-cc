<?php

/*
 * @package openemr
 * @link https://www.open-emr.org
 * @author Sherwin Gaddis <sherwingaddis@gmail.com>
 * @copyright (c) 2023
 * @license All Rights Reserved
 */

namespace OpenEMR\Modules\Fiserv\Controller;

use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Common\Session\SessionWrapperFactory;

class FiservPaymentDataExchange
{
    private int $user_id;
    private int $closed;
    private string $check_date;
    private string $deposit_date;
    private string $post_to_date;
    private string $reference;
    private float $paymentAmount;
    private string $typeName;
    private string $description;
    private string $adjustmentCode;
    private string $paymentMethod;
    private array $paymentData = [];
    private string $paymentAgainst = '';
    private string $modified_time = '';
    private int $patientId = 0;
    private ?float $overrideAmount = null;

    public function setPaymentAgainst($paymentAgainst): void
    {
        $this->paymentAgainst = (string) ($paymentAgainst ?? '');
    }

    public function setPaymentData($paymentData): void
    {
        $this->paymentData = is_array($paymentData) ? $paymentData : [];
    }

    /**
     * Optional display amount from the front-payment UI (dollars), preferred over gateway raw amount.
     */
    public function setOverrideAmount(float|string|null $amount): void
    {
        if ($amount === null || $amount === '') {
            $this->overrideAmount = null;
            return;
        }
        $this->overrideAmount = round((float) $amount, 2);
    }

    public function setPatientId(int $patientId): void
    {
        $this->patientId = $patientId;
    }

    public function paymentInformationAllocation(): bool|string
    {
        $currentDate = date('Y-m-d');
        $now = date('Y-m-d H:i:s');

        $session = SessionWrapperFactory::getInstance()->getActiveSession();
        $authUserId = (int) ($session->get('authUserID') ?? 0);
        if ($authUserId <= 0) {
            $authUserId = (int) ($_SESSION['authUserID'] ?? 0);
        }
        if ($authUserId <= 0) {
            return 'Missing authenticated user; cannot record payment session.';
        }

        $patientId = $this->patientId > 0
            ? $this->patientId
            : (int) ($session->get('pid') ?? ($_SESSION['pid'] ?? 0));
        if ($patientId <= 0) {
            return 'Missing patient id; cannot record payment session.';
        }

        $reference = trim((string) (
            $this->paymentData['authcode']
            ?? $this->paymentData['retref']
            ?? $this->paymentData['orderid']
            ?? ''
        ));
        if ($reference === '') {
            return 'Missing payment reference/auth code from terminal response.';
        }

        $this->user_id = $authUserId;
        $this->patientId = $patientId;
        $this->closed = 0;
        $this->reference = $reference;
        $this->check_date = $currentDate;
        $this->deposit_date = $currentDate;
        $this->paymentAmount = $this->resolvePaymentAmount();
        if ($this->paymentAmount <= 0) {
            return 'Invalid payment amount from terminal response.';
        }
        $this->typeName = 'patient';
        $this->description = $this->getPatientName() . ' - ' . $this->paymentAgainst;
        $this->adjustmentCode = 'patient_payment';
        $this->post_to_date = $currentDate;
        $this->paymentMethod = 'credit_card';
        $this->modified_time = $now;

        return $this->postCcPayment();
    }

    private function resolvePaymentAmount(): float
    {
        if ($this->overrideAmount !== null && $this->overrideAmount > 0) {
            return $this->overrideAmount;
        }

        $raw = $this->paymentData['amount'] ?? 0;
        if (!is_numeric($raw)) {
            return 0.0;
        }

        $asString = (string) $raw;
        // CardPointe auth requests are in cents (no decimal). Responses often echo cents.
        if (!str_contains($asString, '.') && (int) $raw >= 100) {
            return round(((float) $raw) / 100, 2);
        }

        return round((float) $raw, 2);
    }

    private function postCcPayment(): bool|string
    {
        try {
            $sessionId = QueryUtils::sqlInsert(
                "INSERT INTO `ar_session` SET
                    `user_id` = ?,
                    `closed` = ?,
                    `reference` = ?,
                    `check_date` = ?,
                    `deposit_date` = ?,
                    `pay_total` = ?,
                    `created_time` = ?,
                    `modified_time` = ?,
                    `payment_type` = ?,
                    `description` = ?,
                    `adjustment_code` = ?,
                    `post_to_date` = ?,
                    `patient_id` = ?,
                    `payment_method` = ?",
                [
                    $this->user_id,
                    $this->closed,
                    $this->reference,
                    $this->check_date,
                    $this->deposit_date,
                    $this->paymentAmount,
                    $this->modified_time,
                    $this->modified_time,
                    $this->typeName,
                    $this->description,
                    $this->adjustmentCode,
                    $this->post_to_date,
                    $this->patientId,
                    $this->paymentMethod,
                ]
            );

            if (empty($sessionId)) {
                return 'Failed to insert ar_session row.';
            }

            error_log('Fiserv ar_session insert ok session_id=' . $sessionId . ' amount=' . $this->paymentAmount . ' ref=' . $this->reference);
            return true;
        } catch (\Throwable $e) {
            error_log('Fiserv ar_session insert failed: ' . $e->getMessage());
            return $e->getMessage();
        }
    }

    private function getPatientName(): string
    {
        $patdata = getPatientData($this->patientId, 'fname,mname,lname,pubpid') ?: [];
        $fname = trim((string) ($patdata['fname'] ?? ''));
        $mname = trim((string) ($patdata['mname'] ?? ''));
        $lname = trim((string) ($patdata['lname'] ?? ''));
        return trim($fname . ' ' . $lname . ' ' . $mname);
    }
}
