<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Tests\Extension;

use SilverShop\DeliveryZones\Tests\ZoneFixture;
use SilverShop\Model\Order;
use SilverShop\Shipping\Model\ShippingMethod;
use SilverShop\Shipping\Model\Zone;
use SilverShop\Shipping\Model\ZoneRegion;
use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\Session;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Dev\SapphireTest;

/**
 * What an order knows about delivery by the shop, and the minimum in the forms that place it.
 */
class OrderDeliveryZoneExtensionTest extends SapphireTest
{
    use ZoneFixture;

    protected $usesDatabase = true;

    public function testZoneOfTheAddress(): void
    {
        $this->deliveryMethod('2132', 0, [['Rate' => 3.5]], 'Town');
        $in = $this->orderOf(10);
        $out = $this->orderOf(10, '9711 AB');

        $this->assertTrue($in->HasDeliveryZoneMatch());
        $this->assertSame('Town', $in->DeliveryZoneNames());
        $this->assertFalse($out->HasDeliveryZoneMatch());
        $this->assertSame('', $out->DeliveryZoneNames());
        $this->assertFalse(Order::create()->HasDeliveryZoneMatch());
    }

    public function testZonesOfOtherMethodsAreNotDelivery(): void
    {
        $method = $this->deliveryMethod('2132');
        $world = Zone::create(['Name' => 'World']);
        $world->write();
        ZoneRegion::create(['ZoneID' => $world->ID])->write();

        $this->assertFalse($this->orderOf(10, '9711 AB')->HasDeliveryZoneMatch());

        $method->Enabled = false;
        $method->write();
        $this->assertFalse($this->orderOf(10)->HasDeliveryZoneMatch());
    }

    public function testMinimumOfTheChosenMethod(): void
    {
        $order = $this->orderOf(10);
        $this->assertTrue($order->DeliveryMeetsMinimum());
        $this->assertSame('', $order->DeliveryMinOrderMessage());

        $order->ShippingMethodID = $this->deliveryMethod('2132', 25)->ID;
        $order->write();
        $this->assertFalse($order->DeliveryMeetsMinimum());
        $this->assertSame(15.0, $order->getDeliveryMinShortfall());
        $this->assertNotSame('', $order->DeliveryMinOrderMessage());

        $order->ShippingMethodID = $this->deliveryMethod('2132')->ID;
        $order->write();
        $this->assertTrue($order->DeliveryMeetsMinimum());
        $this->assertSame(0.0, $order->getDeliveryMinShortfall());
    }

    public function testOnePageFormIsRefusedOnTheMethodSent(): void
    {
        $order = $this->orderOf(10);
        $method = $this->deliveryMethod('2132', 25);
        $field = 'Some-Component_ShippingMethodID';

        $messages = $this->validate($order, 'OrderForm', [$field => (string) $method->ID]);
        $this->assertCount(1, $messages);
        $this->assertSame($field, array_values($messages)[0]['fieldName']);
        $this->assertStringContainsString('15', array_values($messages)[0]['message']);

        $this->assertSame([], $this->validate($this->orderOf(25), 'OrderForm', [$field => (string) $method->ID]));
    }

    public function testAnotherMethodSentIsNotRefused(): void
    {
        $order = $this->orderOf(10);
        $order->ShippingMethodID = $this->deliveryMethod('2132', 25)->ID;
        $order->write();
        $pickup = ShippingMethod::create(['Name' => 'Pickup', 'Enabled' => 1]);
        $pickup->write();

        $this->assertSame([], $this->validate($order, 'OrderForm', ['ShippingMethodID' => (string) $pickup->ID]));
    }

    public function testPaymentPageChecksTheOrdersMethodAndOtherStepsDoNot(): void
    {
        $order = $this->orderOf(10);
        $order->ShippingMethodID = $this->deliveryMethod('2132', 25)->ID;
        $order->write();

        $this->assertCount(1, $this->validate($order, 'PaymentForm', []));
        $this->assertSame([], $this->validate($order, 'ContactDetailsForm', ['Email' => 'a@example.com']));
    }

    /**
     * @param array<string, string> $posted
     * @return array<int|string, array<string, mixed>>
     */
    private function validate(Order $order, string $action, array $posted): array
    {
        $request = new HTTPRequest('POST', 'checkout/' . $action, [], $posted);
        $request->setSession(new Session([]));
        $request->setRouteParams(['Action' => $action]);
        $controller = Controller::create();
        $controller->setRequest($request);
        $controller->pushCurrent();
        try {
            $result = ValidationResult::create();
            $order->extend('onValidateDataOnCheckout', $result);
        } finally {
            $controller->popCurrent();
        }

        return $result->getMessages();
    }
}
