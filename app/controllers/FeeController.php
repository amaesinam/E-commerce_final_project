<?php

require_once __DIR__ . '/BaseController.php';
require_once BASE_PATH . '/app/models/CustomerModel.php';
require_once BASE_PATH . '/app/models/FeeModel.php';
require_once BASE_PATH . '/config/paystack.php';

class FeeController extends BaseController
{
    public function pay()
    {
        if (!isset($_SESSION['school_fee_csrf_token'])) {
            $_SESSION['school_fee_csrf_token'] = bin2hex(random_bytes(32));
        }

        $message = '';
        $messageType = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $customerId = $this->requireLoggedIn('login.php');
            $submittedToken = $_POST['csrf_token'] ?? '';
            if (!is_string($submittedToken) || !hash_equals($_SESSION['school_fee_csrf_token'], $submittedToken)) {
                $message = 'Your form session expired. Please reload the page and try again.';
                $messageType = 'error';
            } else {
                $studentName = isset($_POST['student_name']) && is_string($_POST['student_name']) ? trim($_POST['student_name']) : '';
                $schoolLevel = isset($_POST['school_level']) && is_string($_POST['school_level']) ? trim($_POST['school_level']) : '';
                $amountInput = isset($_POST['amount']) && is_string($_POST['amount']) ? trim($_POST['amount']) : '';
                $levels = ['Creche', 'Nursery', 'Kindergarten', 'Primary', 'JHS'];
                $amountPesewas = paystack_amount_to_pesewas($amountInput);

                if ($studentName === '' || strlen($studentName) > 150 || !in_array($schoolLevel, $levels, true) || $amountPesewas === false) {
                    $message = 'Please complete all fields correctly. Amounts must be positive and have no more than two decimal places.';
                    $messageType = 'error';
                } elseif (!paystack_test_configuration_is_valid()) {
                    $message = 'Paystack test mode is not configured. Please contact the site administrator.';
                    $messageType = 'error';
                } else {
                    $customerModel = new CustomerModel($this->conn);
                    $feeModel = new FeeModel($this->conn);
                    $email = $customerModel->findEmailById($customerId);

                    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $message = 'Your account email could not be verified. Please update your account and try again.';
                        $messageType = 'error';
                    } else {
                        $amount = sprintf('%d.%02d', intdiv($amountPesewas, 100), $amountPesewas % 100);
                        $reference = 'SFS-' . strtoupper(bin2hex(random_bytes(16)));
                        $paymentId = $feeModel->createPending($customerId, $studentName, $schoolLevel, $amount, $reference);

                        if (!$paymentId) {
                            $message = 'Unable to create the payment record. Please try again later.';
                            $messageType = 'error';
                        } else {
                            $init = paystack_api_request('POST', '/transaction/initialize', [
                                'email' => $email,
                                'amount' => (string) $amountPesewas,
                                'currency' => 'GHS',
                                'reference' => $reference,
                                'callback_url' => PAYSTACK_CALLBACK_URL,
                                'metadata' => [
                                    'school_fee_payment_id' => $paymentId,
                                    'customer_id' => $customerId,
                                    'purpose' => 'school_fee',
                                ],
                            ]);

                            $authUrl = $init['body']['data']['authorization_url'] ?? '';
                            $retRef = $init['body']['data']['reference'] ?? '';
                            $authHost = is_string($authUrl) ? parse_url($authUrl, PHP_URL_HOST) : false;

                            if (
                                $init['ok']
                                && is_string($authUrl)
                                && parse_url($authUrl, PHP_URL_SCHEME) === 'https'
                                && $authHost === 'checkout.paystack.com'
                                && is_string($retRef)
                                && hash_equals($reference, $retRef)
                            ) {
                                $this->redirect($authUrl, 303);
                            }

                            $message = 'A Pending payment record was created, but Paystack checkout could not be started. Please check My Fee Payments before trying again.';
                            $messageType = 'error';
                        }
                    }
                }
            }
        }

        $swalAlert = $message !== '' ? [
            'icon' => $messageType === 'success' ? 'success' : 'error',
            'title' => $messageType === 'success' ? 'Fee Payment Update' : 'School Fee Notice',
            'text' => $message,
        ] : null;

        $this->render('fees/school_fees', [
            'message' => $message,
            'messageType' => $messageType,
            'swal_alert' => $swalAlert,
        ]);
    }

    public function callback()
    {
        $customerId = $this->requireLoggedIn('login.php');
        $feeModel = new FeeModel($this->conn);

        $reference = isset($_GET['reference']) && is_string($_GET['reference']) ? trim($_GET['reference']) : '';
        $message = 'Payment could not be verified. No successful payment has been recorded.';
        $messageType = 'error';

        if ($customerId && $reference !== '' && strlen($reference) <= 100 && paystack_test_configuration_is_valid()) {
            $payment = $feeModel->findByCustomerAndReference($customerId, $reference);
            if ($payment && hash_equals($payment['paystack_reference'], $reference)) {
                $verification = paystack_api_request('GET', '/transaction/verify/' . rawurlencode($reference));
                $transaction = $verification['body']['data'] ?? null;

                if ($verification['ok'] && is_array($transaction)) {
                    $verifiedRef = $transaction['reference'] ?? '';
                    $verifiedAmt = $transaction['amount'] ?? null;
                    $verifiedCurr = $transaction['currency'] ?? '';
                    $verifiedStatus = $transaction['status'] ?? '';
                    $storedAmt = paystack_amount_to_pesewas($payment['amount']);
                    $amtIsInt = is_int($verifiedAmt) || (is_string($verifiedAmt) && ctype_digit($verifiedAmt));
                    $amtMatch = $storedAmt !== false && $amtIsInt && (int) $verifiedAmt === $storedAmt;
                    $refMatch = is_string($verifiedRef) && hash_equals($reference, $verifiedRef);
                    $currMatch = is_string($verifiedCurr) && strtoupper($verifiedCurr) === 'GHS';

                    if ($refMatch && $amtMatch && $currMatch) {
                        $paymentId = (int) $payment['id'];
                        if ($verifiedStatus === 'success') {
                            $channel = isset($transaction['channel']) && is_string($transaction['channel'])
                                ? substr($transaction['channel'], 0, 50)
                                : null;
                            if ($feeModel->markPaid($paymentId, $customerId, $reference, $channel)) {
                                $message = 'Payment Successful. Paystack verified this transaction.';
                                $messageType = 'success';
                            }
                        } elseif ($verifiedStatus === 'failed' && $payment['payment_status'] === 'Pending') {
                            $saved = $feeModel->markFailed($paymentId, $customerId, $reference);
                            $message = $saved
                                ? 'Paystack verified that this payment failed. No successful payment has been recorded.'
                                : 'Paystack verified that this payment failed, but the status could not be saved. Please contact the school office.';
                        } else {
                            $message = 'Paystack has not confirmed a successful payment. Your payment remains Pending.';
                        }
                    } else {
                        $message = 'The verified transaction details do not match this school-fee payment. No successful payment has been recorded.';
                    }
                }
            }
        }

        $this->render('fees/callback', [
            'message' => $message,
            'message_type' => $messageType,
            'swal_alert' => [
                'icon' => $messageType === 'success' ? 'success' : 'error',
                'title' => $messageType === 'success' ? 'Fee Payment Verified' : 'Payment Verification',
                'text' => $message,
            ],
        ]);
    }
}
