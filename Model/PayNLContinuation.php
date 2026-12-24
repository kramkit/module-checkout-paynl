<?php
declare(strict_types=1);

namespace KramKit\CheckoutPayNL\Model;

use Exception;
use KramKit\Checkout\Api\CartEligibilityInterface;
use KramKit\Checkout\Api\PaymentContinuationInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteIdToMaskedQuoteIdInterface;
use Magento\Store\Model\ScopeInterface;

class PayNLContinuation implements PaymentContinuationInterface, CartEligibilityInterface
{
    private const METHOD_METJEBANK = 'paynl_payment_metjebank';
    private const PSP_CONFIG = 'payment/paynl/';
    private const REDIRECT_ROUTE = 'paynl/checkout/redirect';

    /** @var array<string, string>|null */
    private ?array $labels = null;

    public function __construct(
        private readonly Manager $modules,
        private readonly ScopeConfigInterface $config,
        private readonly QuoteIdToMaskedQuoteIdInterface $quoteMasks
    ) {
    }

    public function labels(): array
    {
        return $this->labels ??= [
            'paynl_payment_alipay' => (string)__('Pay. Alipay'),
            'paynl_payment_alipayplus' => (string)__('Pay. Alipay+'),
            'paynl_payment_amex' => (string)__('Pay. American Express'),
            'paynl_payment_applepay' => (string)__('Pay. Apple Pay'),
            'paynl_payment_bancomat' => (string)__('Pay. BANCOMAT Pay'),
            'paynl_payment_mistercash' => (string)__('Pay. Bancontact'),
            'paynl_payment_overboeking' => (string)__('Pay. Bank Transfer'),
            'paynl_payment_bizum' => (string)__('Pay. Bizum'),
            'paynl_payment_blik' => (string)__('Pay. BLIK'),
            'paynl_payment_brite' => (string)__('Pay. Brite'),
            'paynl_payment_creditcardgroup' => (string)__('Pay. Credit and Debit Cards'),
            'paynl_payment_eps' => (string)__('Pay. EPS'),
            'paynl_payment_googlepay' => (string)__('Pay. Google Wallet'),
            'paynl_payment_ideal' => (string)__('Pay. iDEAL'),
            'paynl_payment_maestro' => (string)__('Pay. Maestro'),
            'paynl_payment_mastercard' => (string)__('Pay. Mastercard'),
            'paynl_payment_mbway' => (string)__('Pay. MB WAY'),
            self::METHOD_METJEBANK => (string)__('Pay. MetJeBank'),
            'paynl_payment_mobilepay' => (string)__('Pay. MobilePay'),
            'paynl_payment_multibanco' => (string)__('Pay. Multibanco'),
            'paynl_payment_paypal' => (string)__('Pay. PayPal'),
            'paynl_payment_paysafecard' => (string)__('Pay. paysafecard'),
            'paynl_payment_pix' => (string)__('Pay. Pix'),
            'paynl_payment_przelewy24' => (string)__('Pay. Przelewy24'),
            'paynl_payment_satispay' => (string)__('Pay. Satispay'),
            'paynl_payment_swish' => (string)__('Pay. Swish'),
            'paynl_payment_trustly' => (string)__('Pay. Trustly'),
            'paynl_payment_twint' => (string)__('Pay. TWINT'),
            'paynl_payment_vipps' => (string)__('Pay. Vipps'),
            'paynl_payment_visa' => (string)__('Pay. Visa'),
            'paynl_payment_wechatpay' => (string)__('Pay. WeChat Pay'),
            'paynl_payment_wero' => (string)__('Pay. Wero'),
        ];
    }

    public function available(string $code, int $storeId): bool
    {
        $methodConfig = "payment/$code/";
        if (!isset($this->labels()[$code])
            || !$this->modules->isEnabled('Paynl_Payment')
            || $this->value($methodConfig . 'active', $storeId) !== '1'
            || $this->value($methodConfig . 'payment_action', $storeId) !== 'order'
            || !in_array($this->redirectMode($storeId), ['get', 'session'], true)
            || $this->config->isSetFlag(self::PSP_CONFIG . 'use_additional_validation', ScopeInterface::SCOPE_STORE, $storeId)
            || $this->config->isSetFlag(self::PSP_CONFIG . 'recover_quote_on_redirect', ScopeInterface::SCOPE_STORE, $storeId)
            || in_array($code, $this->selection(self::PSP_CONFIG . 'product_exclusive', $storeId), true)
        ) {
            return false;
        }

        foreach (['showcompanyfield', 'showkvk', 'showvat', 'showdob', 'pinmoment'] as $setting) {
            if ($this->config->isSetFlag($methodConfig . $setting, ScopeInterface::SCOPE_STORE, $storeId)) {
                return false;
            }
        }
        if ($code === self::METHOD_METJEBANK
            && $this->config->isSetFlag($methodConfig . 'bank_selection', ScopeInterface::SCOPE_STORE, $storeId)
        ) {
            return false;
        }

        foreach (['tokencode', 'apitoken_encrypted', 'serviceid'] as $setting) {
            if ($this->value(self::PSP_CONFIG . $setting, $storeId) === '') {
                return false;
            }
        }

        return true;
    }

    public function supports(Quote $quote, string $code): bool
    {
        if (!isset($this->labels()[$code])) {
            return false;
        }

        $storeId = (int)$quote->getStoreId();
        $methodConfig = "payment/$code/";
        $groups = $this->selection($methodConfig . 'showforgroup', $storeId);
        if ($groups && !in_array((string)$quote->getCustomerGroupId(), $groups, true)) {
            return false;
        }

        $companyRule = $this->value($methodConfig . 'showforcompany', $storeId);
        if ($companyRule !== '' && $companyRule !== '0') {
            $hasCompany = trim((string)$quote->getBillingAddress()->getCompany()) !== '';
            if ($companyRule !== ($hasCompany ? '2' : '1')) {
                return false;
            }
        }

        $blockedShipping = $this->selection($methodConfig . 'disallowedshipping', $storeId);
        return !$blockedShipping || $quote->isVirtual()
            || !in_array((string)$quote->getShippingAddress()->getShippingMethod(), $blockedShipping, true);
    }

    public function prepare(Quote $quote, string $code): array
    {
        $storeId = (int)$quote->getStoreId();
        $quoteId = (int)$quote->getId();
        if ($quoteId <= 0 || !$quote->getIsActive()
            || !$this->available($code, $storeId) || !$this->supports($quote, $code)
        ) {
            throw new LocalizedException(__('This payment method is no longer available.'));
        }

        $reference = [];
        if ($this->redirectMode($storeId) === 'get') {
            // The PAY. controller expects a cart reference in the same format as Magento's storefront.
            if ($quote->getCustomerId()) {
                $reference['mqid'] = (string)$quoteId;
            } else {
                try {
                    $mask = $this->quoteMasks->execute($quoteId);
                } catch (Exception) {
                    throw new LocalizedException(__('We could not start your Pay. payment. Please try again.'));
                }
                if (!preg_match('/^[A-Za-z0-9_-]{1,512}$/D', $mask) || ctype_digit($mask)) {
                    throw new LocalizedException(__('We could not start your Pay. payment. Please try again.'));
                }
                $reference['mqid'] = $mask;
            }
        }

        return ['route' => self::REDIRECT_ROUTE, 'params' => $reference];
    }

    private function redirectMode(int $storeId): string
    {
        return (string)($this->config->getValue(
            self::PSP_CONFIG . 'payment_redirect_mode',
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?? 'get');
    }

    /** @return string[] */
    private function selection(string $path, int $storeId): array
    {
        $values = array_map('trim', explode(',', $this->value($path, $storeId)));
        return array_values(array_filter($values, static fn (string $value): bool => $value !== ''));
    }

    private function value(string $path, int $storeId): string
    {
        return trim((string)$this->config->getValue($path, ScopeInterface::SCOPE_STORE, $storeId));
    }
}
