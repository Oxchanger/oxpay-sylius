<?php
/**
 * OxPay Gateway Configuration Form Type for Sylius Admin.
 *
 * @copyright Copyright (c) 2026 OxWallet / OxLabs (https://oxwallet.app/oxpay)
 * @license   MIT
 */

declare(strict_types=1);

namespace OxLabs\OxPaySyliusPlugin\Form\Type;

use OxLabs\OxPaySyliusPlugin\Client\OxPayClient;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Url;

final class OxPayGatewayConfigurationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('api_url', TextType::class, [
                'label' => 'OxPay API Base URL',
                'empty_data' => OxPayClient::DEFAULT_API_URL,
                'help' => 'Default: https://oxwallet.app',
                'constraints' => [
                    new NotBlank(['groups' => 'sylius']),
                    new Url(['groups' => 'sylius']),
                ],
            ])
            ->add('api_key', PasswordType::class, [
                'label' => 'OxPay API Key (X-OxPay-Key)',
                'always_empty' => false,
                'help' => 'Paste your Live (oxp_live_...) or Sandbox (oxp_test_...) API key from https://oxwallet.app/#oxpay',
                'constraints' => [
                    new NotBlank(['groups' => 'sylius']),
                ],
            ])
            ->add('webhook_secret', PasswordType::class, [
                'label' => 'Webhook Secret (HMAC-SHA256)',
                'required' => false,
                'always_empty' => false,
                'help' => 'Configure your OxPay Webhook URL to https://yourstore.com/oxpay/webhook',
            ])
            ->add('custody_mode', ChoiceType::class, [
                'label' => 'Custody Mode',
                'required' => false,
                'placeholder' => false,
                'choices' => [
                    'Use Store Default' => '',
                    'Non-Custodial (Direct to Merchant Wallet)' => 'non_custodial',
                    'Custodial (OxPay Merchant Vault)' => 'custodial',
                ],
                'help' => 'Select Non-Custodial for direct merchant wallet settlement or Custodial for the OxPay Merchant Vault.',
            ]);
    }
}
