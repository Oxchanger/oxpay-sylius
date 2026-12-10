<?php
/**
 * OxPay Capture Action for Sylius / Payum.
 * Creates an OxPay invoice and redirects customer to hosted crypto checkout,
 * and reconciles invoice status upon return.
 *
 * @copyright Copyright (c) 2026 OxWallet / OxLabs (https://oxwallet.app/oxpay)
 * @license   MIT
 */

declare(strict_types=1);

namespace OxLabs\OxPaySyliusPlugin\Action;

use OxLabs\OxPaySyliusPlugin\Client\OxPayClient;
use Payum\Core\Action\ActionInterface;
use Payum\Core\ApiAwareInterface;
use Payum\Core\Exception\RequestNotSupportedException;
use Payum\Core\Exception\UnsupportedApiException;
use Payum\Core\GatewayAwareInterface;
use Payum\Core\GatewayAwareTrait;
use Payum\Core\Reply\HttpRedirect;
use Payum\Core\Request\Capture;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class CaptureAction implements ActionInterface, ApiAwareInterface, GatewayAwareInterface
{
    use GatewayAwareTrait;

    private ?OxPayClient $client = null;
    private UrlGeneratorInterface $urlGenerator;

    public function __construct(UrlGeneratorInterface $urlGenerator)
    {
        $this->urlGenerator = $urlGenerator;
    }

    /**
     * @param mixed $api
     */
    public function setApi($api): void
    {
        if ($api instanceof OxPayClient) {
            $this->client = $api;
            return;
        }

        if (is_array($api)) {
            $this->client = OxPayClient::fromGatewayConfig($api);
            return;
        }

        throw new UnsupportedApiException('Expected OxPayClient instance or gateway configuration array.');
    }

    /**
     * @param mixed $request
     */
    public function execute($request): void
    {
        RequestNotSupportedException::assertSupports($this, $request);

        /** @var Capture $request */
        /** @var PaymentInterface $payment */
        $payment = $request->getModel();
        $details = $payment->getDetails();

        $client = $this->resolveClient($payment);

        // If returning from OxPay hosted checkout, refresh invoice status
        if (!empty($details['oxpay_invoice_code'])) {
            $invoiceCode = (string) $details['oxpay_invoice_code'];
            try {
                $invoice = $client->getInvoice($invoiceCode);
                $details['oxpay_status'] = strtoupper((string) ($invoice['status'] ?? 'PENDING'));
                if (!empty($invoice['txHash'])) {
                    $details['oxpay_tx_hash'] = (string) $invoice['txHash'];
                }
                $payment->setDetails($details);
            } catch (\Throwable $e) {
                $details['oxpay_last_error'] = $e->getMessage();
                $payment->setDetails($details);
            }
            return;
        }

        /** @var OrderInterface|null $order */
        $order = $payment->getOrder();
        $orderNumber = $order ? (string) ($order->getNumber() ?? $order->getId()) : (string) $payment->getId();
        $channelName = ($order && $order->getChannel()) ? (string) $order->getChannel()->getName() : 'Sylius Store';
        $customer = $order ? $order->getCustomer() : null;

        $amount = number_format(((int) $payment->getAmount()) / 100, 2, '.', '');
        $currency = strtoupper((string) ($payment->getCurrencyCode() ?? 'USD'));

        $token = $request->getToken();
        $returnUrl = $token ? $token->getAfterUrl() : $this->urlGenerator->generate('sylius_shop_order_thank_you', [], UrlGeneratorInterface::ABSOLUTE_URL);
        $cancelUrl = $this->urlGenerator->generate('sylius_shop_cart_summary', [], UrlGeneratorInterface::ABSOLUTE_URL);
        $webhookUrl = $this->urlGenerator->generate('oxlabs_oxpay_webhook', [], UrlGeneratorInterface::ABSOLUTE_URL);

        $payload = [
            'amount' => $amount,
            'currency' => $currency,
            'orderId' => (string) $payment->getId(),
            'title' => sprintf('%s Order #%s', $channelName, $orderNumber),
            'custodyMode' => $client->getCustodyMode(),
            'returnUrl' => $returnUrl,
            'cancelUrl' => $cancelUrl,
            'webhookUrl' => $webhookUrl,
            'customer' => [
                'email' => $customer ? (string) ($customer->getEmail() ?? '') : '',
                'name' => $customer ? trim((string) ($customer->getFullName() ?? '')) : '',
            ],
            'metadata' => [
                'platform' => 'sylius',
                'pluginVersion' => OxPayClient::PLUGIN_VERSION,
                'orderNumber' => $orderNumber,
            ],
        ];

        $invoice = $client->createInvoice($payload);
        $checkoutUrl = (string) ($invoice['checkoutUrl'] ?? '');

        $details['oxpay_invoice_code'] = (string) ($invoice['invoiceCode'] ?? '');
        $details['oxpay_checkout_url'] = $checkoutUrl;
        $details['oxpay_status'] = strtoupper((string) ($invoice['status'] ?? 'PENDING'));
        $payment->setDetails($details);

        throw new HttpRedirect($checkoutUrl);
    }

    /**
     * @param mixed $request
     */
    public function supports($request): bool
    {
        return $request instanceof Capture
            && $request->getModel() instanceof PaymentInterface;
    }

    private function resolveClient(PaymentInterface $payment): OxPayClient
    {
        if ($this->client !== null) {
            return $this->client;
        }

        $method = $payment->getMethod();
        $gatewayConfig = ($method && method_exists($method, 'getGatewayConfig') && $method->getGatewayConfig())
            ? $method->getGatewayConfig()->getConfig()
            : [];

        return OxPayClient::fromGatewayConfig(is_array($gatewayConfig) ? $gatewayConfig : []);
    }
}
