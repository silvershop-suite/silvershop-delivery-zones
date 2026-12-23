<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Tests\Extension;

use SilverShop\Cart\ShoppingCart;
use SilverShop\DeliveryZones\Forms\DeliveryMinimumValidator;
use SilverShop\DeliveryZones\Service\DeliveryZones;
use SilverShop\DeliveryZones\Tests\Extension\Stub\PickupMethodStub;
use SilverShop\DeliveryZones\Tests\Extension\Stub\ShippingMethodStub;
use SilverShop\DeliveryZones\Tests\ZoneFixture;
use SilverShop\Model\Address;
use SilverShop\Model\Order;
use SilverShop\Page\CheckoutPage;
use SilverShop\Page\CheckoutPageController;
use SilverShop\Shipping\Model\ShippingMethod;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\Session;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\TextField;
use SilverStripe\Forms\Validation\CompositeValidator;
use SilverStripe\Forms\Validation\RequiredFieldsValidator;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;

/**
 * The delivery step: what it says, when it stops, and when a later step goes back to it.
 */
class CheckoutStepDeliveryZoneExtensionTest extends SapphireTest
{
    use ZoneFixture;

    protected $usesDatabase = true;

    protected static $extra_dataobjects = [ShippingMethodStub::class, PickupMethodStub::class];

    private const STEPS = ['contactdetails' => 'A', 'shippingmethod' => 'B', 'paymentmethod' => 'C', 'summary' => 'D'];

    private ?CheckoutPageController $controller = null;

    protected function setUp(): void
    {
        parent::setUp();
        DeliveryZones::config()->merge('pickup_methods', [PickupMethodStub::class]);
        $request = new HTTPRequest('GET', 'checkout');
        $request->setSession(new Session([]));
        $this->controller = CheckoutPageController::create(CheckoutPage::create());
        $this->controller->setRequest($request);
        $this->controller->pushCurrent();
    }

    protected function tearDown(): void
    {
        ShoppingCart::singleton()->clear(false);
        $this->controller?->popCurrent();
        parent::tearDown();
    }

    public function testSaysWhenTheShopDoesNotDeliverThere(): void
    {
        $this->deliveryMethod('2132');

        $this->assertStringContainsString('deliver to this address', $this->notice($this->orderOf(10, '9711 AB')));
        $this->assertSame('', $this->notice($this->orderOf(10)));
    }

    public function testSaysNothingWhenACarrierGoesThere(): void
    {
        $this->deliveryMethod('2132');
        $pickup = PickupMethodStub::create(['Name' => 'Pickup', 'Enabled' => 1]);
        $pickup->write();
        $this->assertNotSame('', $this->notice($this->orderOf(10, '9711 AB')));

        $carrier = ShippingMethodStub::create(['Name' => 'Carrier', 'Enabled' => 1]);
        $carrier->write();
        $this->assertSame('', $this->notice($this->orderOf(10, '9711 AB')));
    }

    public function testSaysNothingInAShopWithoutDelivery(): void
    {
        $this->assertSame('', $this->notice($this->orderOf(10, '9711 AB')));
    }

    /**
     * The one-page form of storefront-components: for the address as it is typed.
     */
    public function testSaysOnOnePageWhenTheShopDoesNotDeliverThere(): void
    {
        $method = $this->deliveryMethod('2132');
        $pickup = PickupMethodStub::create(['Name' => 'Pickup', 'Enabled' => 1]);
        $carrier = ShippingMethodStub::create(['Name' => 'Carrier', 'Enabled' => 1]);
        $typed = ['Country' => 'NL', 'PostalCode' => '9711 AB'];

        $this->assertStringContainsString('deliver to this address', $this->onePageNotice($typed, [$pickup]));
        $this->assertSame('', $this->onePageNotice($typed, [$pickup, $method]));
        $this->assertSame('', $this->onePageNotice($typed, [$pickup, $carrier]));
        // Too early to tell.
        $this->assertSame('', $this->onePageNotice(['Country' => 'NL', 'PostalCode' => ' '], [$pickup]));
        // A country without postcodes: once the address is complete.
        $complete = ['Country' => 'HK', 'State' => 'HK', 'City' => 'Hong Kong', 'Address' => 'Queen\'s Road 1'];
        $this->assertNotSame('', $this->onePageNotice($complete, [$pickup]));
        // Storefront-components says it itself when nothing is offered.
        $this->assertSame('No method.', $this->onePageNotice($typed, [], 'No method.'));

        $method->Enabled = false;
        $method->write();
        $this->assertSame('', $this->onePageNotice($typed, [$pickup]), 'not a shop that delivers itself');
    }

    public function testSaysHowMuchToAddForTheLowestMinimum(): void
    {
        $this->deliveryMethod('2132', 60, [['Rate' => 1]], 'Evening');
        $this->deliveryMethod('2132', 25);

        $this->assertStringContainsString('15', $this->notice($this->orderOf(10)));
        // One of them is possible: nothing in the way.
        $this->assertSame('', $this->notice($this->orderOf(30)));
    }

    public function testKeepsAnotherModulesValidator(): void
    {
        $method = $this->deliveryMethod('2132', 25);
        $form = $this->form($this->orderOf(10), RequiredFieldsValidator::create(['Gift']));

        $validator = $form->getValidator();
        $this->assertInstanceOf(CompositeValidator::class, $validator);
        $form->loadDataFrom(['ShippingMethodID' => $method->ID]);
        $names = array_column($validator->validate()->getMessages(), 'fieldName');
        $this->assertContains('Gift', $names);
        $this->assertContains('ShippingMethodID', $names);
    }

    public function testOnlyTheMinimumWithoutAnotherValidator(): void
    {
        $this->assertInstanceOf(
            DeliveryMinimumValidator::class,
            $this->form($this->orderOf(10))->getValidator()
        );
    }

    public function testALaterStepGoesBackBelowTheMinimum(): void
    {
        $order = $this->orderOf(10);
        $this->assertSame('', $this->firstIncomplete($order, ''));

        $order->ShippingMethodID = $this->deliveryMethod('2132', 25)->ID;
        $order->write();
        $this->assertSame('shippingmethod', $this->firstIncomplete($order, ''));
        $this->assertSame('shippingmethod', $this->firstIncomplete($order, 'paymentmethod'));
        $this->assertSame('contactdetails', $this->firstIncomplete($order, 'contactdetails'));
        // A shop without that step (one page): nowhere to go back to.
        $this->assertSame('', $this->firstIncomplete($order, '', ['summary' => 'D']));
    }

    public function testCardSaysHowMuchToAdd(): void
    {
        $method = $this->deliveryMethod('2132', 25);

        ShoppingCart::singleton()->setCurrent($this->orderOf(10));
        $html = '<b>Card</b>';
        $this->controller->extend('updateSilverShopShippingCard', $html, $method);
        $this->assertStringStartsWith('<b>Card</b><span', $html);
        $this->assertStringContainsString('15', $html);

        ShoppingCart::singleton()->setCurrent($this->orderOf(30));
        $html = '<b>Card</b>';
        $this->controller->extend('updateSilverShopShippingCard', $html, $method);
        $this->assertSame('<b>Card</b>', $html);
    }

    /**
     * @param array<string, string> $steps
     */
    private function firstIncomplete(Order $order, string $step, array $steps = self::STEPS): string
    {
        $result = ArrayData::create(['Step' => $step]);
        $this->controller->extend('updateFirstIncompleteCheckoutStep', $result, $order, $steps);

        return (string) $result->getField('Step');
    }

    /**
     * @param array<string, string> $address
     * @param array<int, ShippingMethod> $options
     */
    private function onePageNotice(array $address, array $options, string $notice = ''): string
    {
        $address = Address::create($address);
        $options = ArrayList::create($options);
        $this->controller->extend('updateSilverShopShippingNotice', $notice, $address, $options);

        return $notice;
    }

    private function notice(Order $order): string
    {
        $field = $this->form($order)->Fields()->fieldByName('DeliveryZoneNotice');

        return $field ? strip_tags((string) $field->Field()) : '';
    }

    private function form(Order $order, ?RequiredFieldsValidator $validator = null): Form
    {
        ShoppingCart::singleton()->setCurrent($order);
        $fields = FieldList::create(TextField::create('ShippingMethodID'), TextField::create('Gift'));
        $form = Form::create($this->controller, 'ShippingMethodForm', $fields, FieldList::create(), $validator);
        $this->controller->extend('updateShippingMethodForm', $form);

        return $form;
    }
}
