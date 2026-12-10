<?php
/**
 * OxPay HMAC-SHA256 Verified Webhook Controller for Sylius.
 *
 * @copyright Copyright (c) 2026 OxWallet / OxLabs (https://oxwallet.app/oxpay)
 * @license   MIT
 */

declare(strict_types=1);

namespace OxLabs\OxPaySyliusPlugin\Controller;

use Doctrine\ORM\EntityManagerInterface;
use OxLabs\OxPaySyliusPlugin\Client\OxPayClient;
use Psr\Log\LoggerInterface;
use Sylius\Abstraction\StateMachine\StateMachineInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Core\Model\PaymentMethodInterface;
use Sylius\Component\Core\Repository\PaymentMethodRepositoryInterface;
use Sylius\Component\Core\Repository\PaymentRepositoryInterface;
use Sylius\Component\Payment\PaymentTransitions;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class WebhookController
{
    public const GATEWAY_FACTORY_NAME = 'oxpay';

    private PaymentRepositoryInterface $paymentRepository;
    private PaymentMethodRepositoryInterface $paymentMethodRepository;
    private EntityManagerInterface $entityManager;
    private StateMachineInterface $stateMachine;
    private LoggerInterface $logger;

    public function __construct(
        PaymentRepositoryInterface $paymentRepository,
        PaymentMethodRepositoryInterface $paymentMethodRepository,
        EntityManagerInterface $entityManager,
        StateMachineInterface $stateMachine,
        LoggerInterface $logger
    ) {
        $this->paymentRepository = $paymentRepository;
        $this->paymentMethodRepository = $paymentMethodRepository;
        $this->entityManager = $entityManager;
        $this->stateMachine = $stateMachine;
        $this->logger = $logger;
    }

    public function __invoke(Request $request): JsonResponse
    {
        $rawBody = (string) $request->getContent();
        $headerEvent = trim((string) $request->headers->get('X-OxPay-Event', ''));
        $timestamp = trim((string) $request->headers->get('X-OxPay-Timestamp', ''));
        $signature = trim((string) $request->headers->get('X-OxPay-Signature', ''));

        $data = json_decode($rawBody, true);
        if (!is_array($data)) {
            return new JsonResponse(['ok' => false, 'error' => 'Invalid JSON payload'], 400);
        }

        $event = (string) ($data['event'] ?? $headerEvent);
        if ($event === 'webhook.test') {
            $defaultClient = $this->findDefaultOxPayClient();
            if ($defaultClient !== null && !$defaultClient->verifyWebhookSignature($rawBody, $timestamp, $signature)) {
                return new JsonResponse(['ok' => false, 'error' => 'Invalid HMAC signature'], 401);
            }

            return new JsonResponse([
                'ok' => true,
                'message' => 'OxPay Sylius webhook verified',
            ], 200);
        }

        $invoice = isset($data['invoice']) && is_array($data['invoice']) ? $data['invoice'] : [];
        $paymentId = (string) ($invoice['externalOrderId'] ?? $invoice['orderId'] ?? '');
        if ($paymentId === '') {
            return new JsonResponse(['ok' => false, 'error' => 'Missing orderId in webhook payload'], 400);
        }

        /** @var PaymentInterface|null $payment */
        $payment = $this->paymentRepository->find($paymentId);
        if ($payment === null) {
            return new JsonResponse(['ok' => false, 'error' => 'Payment not found'], 404);
        }

        $client = $this->resolveClientFromPayment($payment) ?? $this->findDefaultOxPayClient();
        if ($client !== null && !$client->verifyWebhookSignature($rawBody, $timestamp, $signature)) {
            return new JsonResponse(['ok' => false, 'error' => 'Invalid HMAC signature'], 401);
        }

        $status = strtoupper((string) ($invoice['status'] ?? ''));
        $invoiceCode = (string) ($invoice['invoiceCode'] ?? '');
        $txHash = (string) ($invoice['txHash'] ?? '');
        $receivedCrypto = (string) ($invoice['receivedCrypto'] ?? '');
        $symbol = (string) ($invoice['symbol'] ?? '');

        $details = $payment->getDetails();
        $details['oxpay_invoice_code'] = $invoiceCode;
        $details['oxpay_status'] = $status;
        if ($txHash !== '') {
            $details['oxpay_tx_hash'] = $txHash;
        }
        if ($receivedCrypto !== '' || $symbol !== '') {
            $details['oxpay_received_crypto'] = trim($receivedCrypto . ' ' . $symbol);
        }

        try {
            if ($status === 'PAID' || $status === 'OVERPAID') {
                if ($payment->getState() !== PaymentInterface::STATE_COMPLETED) {
                    if ($this->stateMachine->can($payment, PaymentTransitions::GRAPH, PaymentTransitions::TRANSITION_COMPLETE)) {
                        $this->stateMachine->apply($payment, PaymentTransitions::GRAPH, PaymentTransitions::TRANSITION_COMPLETE);
                    }
                }
            } elseif ($status === 'PARTIALLY_PAID') {
                $details['oxpay_partial_note'] = sprintf(
                    'OxPay partial payment received (%s %s). Invoice: %s. TxHash: %s. Held for review.',
                    $receivedCrypto,
                    $symbol,
                    $invoiceCode,
                    $txHash !== '' ? $txHash : 'N/A'
                );
            } elseif ($status === 'EXPIRED' || $status === 'FAILED') {
                if (in_array($payment->getState(), [PaymentInterface::STATE_NEW, PaymentInterface::STATE_CART, PaymentInterface::STATE_PROCESSING], true)) {
                    if ($this->stateMachine->can($payment, PaymentTransitions::GRAPH, PaymentTransitions::TRANSITION_CANCEL)) {
                        $this->stateMachine->apply($payment, PaymentTransitions::GRAPH, PaymentTransitions::TRANSITION_CANCEL);
                    }
                }
            }

            $payment->setDetails($details);
            $this->entityManager->flush();
        } catch (\Throwable $e) {
            $this->logger->error('OxPay Sylius webhook transition failed', [
                'payment_id' => $paymentId,
                'status' => $status,
                'error' => $e->getMessage(),
            ]);
            return new JsonResponse(['ok' => false, 'error' => 'Failed to update payment state'], 500);
        }

        return new JsonResponse([
            'ok' => true,
            'paymentId' => $paymentId,
            'status' => $status,
        ], 200);
    }

    private function resolveClientFromPayment(PaymentInterface $payment): ?OxPayClient
    {
        $method = $payment->getMethod();
        if ($method instanceof PaymentMethodInterface && $method->getGatewayConfig() !== null) {
            return OxPayClient::fromGatewayConfig($method->getGatewayConfig()->getConfig());
        }

        return null;
    }

    private function findDefaultOxPayClient(): ?OxPayClient
    {
        $methods = $this->paymentMethodRepository->findAll();
        foreach ($methods as $method) {
            if ($method instanceof PaymentMethodInterface && $method->getGatewayConfig() !== null) {
                if ($method->getGatewayConfig()->getFactoryName() === self::GATEWAY_FACTORY_NAME) {
                    return OxPayClient::fromGatewayConfig($method->getGatewayConfig()->getConfig());
                }
            }
        }

        return null;
    }
}
