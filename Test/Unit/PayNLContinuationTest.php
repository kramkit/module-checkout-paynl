<?php
declare(strict_types=1);

namespace KramKit\CheckoutPayNL\Test\Unit;

use KramKit\CheckoutPayNL\Model\PayNLContinuation;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\QuoteIdToMaskedQuoteIdInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class PayNLContinuationTest extends TestCase
{
    private const IDEAL = 'paynl_payment_ideal';
    private const METJEBANK = 'paynl_payment_metjebank';
    private const STORE = 3;
    private const ROUTE = 'paynl/checkout/redirect';

    public function testListsHostedMethodsAndExcludesOtherPaymentFlows(): void
    {
        $labels = $this->bridge()->labels();

        self::assertCount(32, $labels);
        foreach ([
            self::IDEAL, self::METJEBANK, 'paynl_payment_mistercash', 'paynl_payment_creditcardgroup',
            'paynl_payment_visa', 'paynl_payment_paypal', 'paynl_payment_applepay', 'paynl_payment_googlepay',
            'paynl_payment_wero',
        ] as $code) {
            self::assertArrayHasKey($code, $labels);
        }
        foreach ([
            'paynl_payment_cardrefund', 'paynl_payment_instore', 'paynl_payment_paylink', 'paynl_payment_billink',
            'paynl_payment_klarnakp', 'paynl_payment_invoice', 'paynl_payment_incasso', 'paynl_payment_fashioncheque',
        ] as $code) {
            self::assertArrayNotHasKey($code, $labels);
            self::assertFalse($this->bridge()->available($code, self::STORE));
        }
    }

    public function testUsesTheRequestedStoreAndRequiresTheProviderModule(): void
    {
        self::assertTrue($this->bridge()->available(self::IDEAL, self::STORE));
        self::assertFalse($this->bridge()->available(self::IDEAL, self::STORE + 1));
        self::assertFalse($this->bridge(enabled: false)->available(self::IDEAL, self::STORE));
    }

    public function testExcludesIncompatibleConfigurations(): void
    {
        foreach ([
            'payment/paynl/tokencode' => '',
            'payment/paynl/apitoken_encrypted' => '',
            'payment/paynl/serviceid' => '',
            'payment/paynl/payment_redirect_mode' => 'other',
            'payment/paynl/use_additional_validation' => '1',
            'payment/paynl/recover_quote_on_redirect' => '1',
            'payment/paynl/product_exclusive' => 'paynl_payment_amex, paynl_payment_ideal',
            'payment/paynl_payment_ideal/active' => '0',
            'payment/paynl_payment_ideal/payment_action' => 'authorize',
            'payment/paynl_payment_ideal/showcompanyfield' => '1',
            'payment/paynl_payment_ideal/showkvk' => '2',
            'payment/paynl_payment_ideal/showvat' => '1',
            'payment/paynl_payment_ideal/showdob' => '2',
            'payment/paynl_payment_ideal/pinmoment' => '2',
        ] as $path => $value) {
            self::assertFalse($this->bridge([$path => $value])->available(self::IDEAL, self::STORE), $path);
        }

        $selectionEnabled = $this->bridge(['payment/paynl_payment_metjebank/bank_selection' => '2']);
        self::assertFalse($selectionEnabled->available(self::METJEBANK, self::STORE));
        self::assertTrue($selectionEnabled->available(self::IDEAL, self::STORE));
        self::assertTrue($this->bridge()->available(self::METJEBANK, self::STORE));
    }

    public function testCartEligibilityHonorsCustomerGroupCompanyAndShipping(): void
    {
        $bridge = $this->bridge([
            'payment/paynl_payment_ideal/showforgroup' => '0, 4',
            'payment/paynl_payment_ideal/showforcompany' => '2',
            'payment/paynl_payment_ideal/disallowedshipping' => 'flatrate_flatrate, pickup_store',
        ]);

        self::assertTrue($bridge->supports($this->quote(groupId: 4, company: 'Café Århus'), self::IDEAL));
        self::assertTrue($bridge->supports($this->quote(groupId: 0, company: 'Café Århus'), self::IDEAL));
        self::assertFalse($bridge->supports($this->quote(groupId: 3, company: 'Café Århus'), self::IDEAL));
        self::assertFalse($bridge->supports($this->quote(groupId: 4), self::IDEAL));
        self::assertFalse($bridge->supports(
            $this->quote(groupId: 4, company: 'Café Århus', shipping: 'pickup_store'),
            self::IDEAL
        ));
        self::assertTrue($bridge->supports(
            $this->quote(groupId: 4, company: 'Café Århus', shipping: 'pickup_store', virtual: true),
            self::IDEAL
        ));
    }

    public function testGuestHandoffUsesTheMaskedCartReference(): void
    {
        $masks = $this->createMock(QuoteIdToMaskedQuoteIdInterface::class);
        $masks->expects(self::once())->method('execute')->with(87)->willReturn('guest-mask_87a');

        self::assertSame(
            ['route' => self::ROUTE, 'params' => ['mqid' => 'guest-mask_87a']],
            $this->bridge(masks: $masks)->prepare($this->quote(), self::IDEAL)
        );
    }

    public function testCustomerAndSessionHandoffsAvoidTheGuestMask(): void
    {
        $masks = $this->createMock(QuoteIdToMaskedQuoteIdInterface::class);
        $masks->expects(self::never())->method('execute');

        self::assertSame(
            ['route' => self::ROUTE, 'params' => ['mqid' => '87']],
            $this->bridge(masks: $masks)->prepare($this->quote(customerId: 9), self::IDEAL)
        );
        self::assertSame(
            ['route' => self::ROUTE, 'params' => []],
            $this->bridge(['payment/paynl/payment_redirect_mode' => 'session'], $masks)
                ->prepare($this->quote(), self::IDEAL)
        );
    }

    public function testPrepareRechecksTheQuoteAndTheMethodBeforeReadingTheMask(): void
    {
        $masks = $this->createMock(QuoteIdToMaskedQuoteIdInterface::class);
        $masks->expects(self::never())->method('execute');
        $bridge = $this->bridge(['payment/paynl_payment_ideal/showforcompany' => '1'], $masks);

        foreach ([
            [$this->quote(active: false), self::IDEAL],
            [$this->quote(id: 0), self::IDEAL],
            [$this->quote(), 'paynl_payment_instore'],
            [$this->quote(company: 'Café Århus'), self::IDEAL],
        ] as [$quote, $code]) {
            try {
                $bridge->prepare($quote, $code);
                self::fail('An ineligible payment reached the handoff.');
            } catch (LocalizedException $error) {
                self::assertSame('This payment method is no longer available.', $error->getMessage());
            }
        }
    }

    public function testInvalidGuestReferencesAndLookupFailuresHaveTheSameShopperMessage(): void
    {
        foreach (['', '123', 'redirect/elsewhere', new RuntimeException('Internal storage error')] as $value) {
            $masks = $this->createMock(QuoteIdToMaskedQuoteIdInterface::class);
            $execute = $masks->expects(self::once())->method('execute')->with(87);
            if ($value instanceof RuntimeException) {
                $execute->willThrowException($value);
            } else {
                $execute->willReturn($value);
            }

            try {
                $this->bridge(masks: $masks)->prepare($this->quote(), self::IDEAL);
                self::fail('An invalid reference reached the handoff.');
            } catch (LocalizedException $error) {
                self::assertSame('We could not start your Pay. payment. Please try again.', $error->getMessage());
            }
        }
    }

    private function bridge(
        array $overrides = [],
        ?QuoteIdToMaskedQuoteIdInterface $masks = null,
        bool $enabled = true
    ): PayNLContinuation {
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturnCallback(
            static fn (string $module): bool => $module === 'Paynl_Payment' && $enabled
        );
        $values = $overrides + [
            'payment/paynl/tokencode' => 'configured',
            'payment/paynl/apitoken_encrypted' => 'configured',
            'payment/paynl/serviceid' => 'configured',
            'payment/paynl_payment_ideal/active' => '1',
            'payment/paynl_payment_ideal/payment_action' => 'order',
            'payment/paynl_payment_metjebank/active' => '1',
            'payment/paynl_payment_metjebank/payment_action' => 'order',
        ];
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnCallback(
            static fn (string $path, string $scope, int $store): ?string =>
                $scope === ScopeInterface::SCOPE_STORE && $store === self::STORE ? ($values[$path] ?? null) : null
        );
        $config->method('isSetFlag')->willReturnCallback(
            static fn (string $path, string $scope, int $store): bool => (bool)$config->getValue($path, $scope, $store)
        );

        return new PayNLContinuation($modules, $config, $masks ?? $this->createStub(QuoteIdToMaskedQuoteIdInterface::class));
    }

    private function quote(
        int $id = 87,
        bool $active = true,
        ?int $customerId = null,
        int $groupId = 0,
        string $company = '',
        string $shipping = 'tablerate_bestway',
        bool $virtual = false
    ): Quote {
        $billingAddress = $this->createStub(Address::class);
        $billingAddress->method('getCompany')->willReturn($company);
        $shippingAddress = $this->createStub(Address::class);
        $shippingAddress->method('getShippingMethod')->willReturn($shipping);
        $quote = $this->createStub(Quote::class);
        $quote->method('getStoreId')->willReturn(self::STORE);
        $quote->method('getId')->willReturn($id);
        $quote->method('getIsActive')->willReturn($active);
        $quote->method('__call')->willReturnMap([['getCustomerId', [], $customerId]]);
        $quote->method('getCustomerGroupId')->willReturn($groupId);
        $quote->method('getBillingAddress')->willReturn($billingAddress);
        $quote->method('getShippingAddress')->willReturn($shippingAddress);
        $quote->method('isVirtual')->willReturn($virtual);

        return $quote;
    }
}
