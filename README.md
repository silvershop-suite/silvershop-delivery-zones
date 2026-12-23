# SilverShop Delivery Zones

For a [SilverShop](https://github.com/silvershop/silvershop-core) (Silverstripe CMS 6) that delivers itself: **where** you
deliver, **what it costs** there and **from which order amount**. A bakery, a florist, a restaurant, a shop with its own
van.

- **Zones by postcode**, the way you think of them: `2130-2139, 2150` in one field.
- **A delivery fee per zone**, and free delivery from an amount if you like.
- **A minimum order.** Below it the checkout says how much to add and doesn't take the order for delivery. Pickup stays
  possible.
- **A clear message** when nothing can be delivered to an address.

It builds on [silvershop/shipping](https://github.com/silvershop/silvershop-shipping): its zones, rates and checkout.

## Installation

```bash
composer require silvershop-suite/delivery-zones
vendor/bin/sake db:build --flush
```

Requires `silvershop/core` ^6.4 and `silvershop/shipping` ^3.3. The checkout needs a step or field where the customer
chooses the shipping method, see the README of silvershop/shipping.
[silvershop-suite/storefront-components](https://github.com/silvershop-suite/silvershop-storefront-components) adds it to
the one-page checkout by itself.

## Setting it up

1. **Zones** in the CMS: add a zone ("Town"), save it, and add a region to it with the country and the postcodes.
2. **Shipping**: add a *Local delivery zone method*. Give it a name, a minimum order if you want one, and switch it on.
3. Save it and add a rate: choose the zone and fill in the fee under *Rate*. Leave the other fields at 0.

### Postcodes

One field takes several postcodes, separated by commas. Spaces and capitals don't matter.

| You enter | Covers |
|---|---|
| `2132 JE` | That postcode, also typed as `2132je` |
| `2132` | 2132 AA to 2132 ZZ. Also `10001` for 10001-1234, `K1A` for K1A 0B1, `NE` and `NE17` for NE17 7AH |
| `2130-2139` | A range of numbers |
| `21*` | Everything that starts with 21 |
| `*` | Everywhere in that country |

Only local delivery methods read postcodes this way. The *Zoned shipping method* of silvershop/shipping takes one exact
postcode or `*` per region.

### Fees

- Another fee in another zone: add a rate for that zone.
- Free delivery from €50: add a second rate for the zone, with *ValueMin* 50, *ValueMax* a very high amount and *Rate* 0.
- When several rates apply, for example for an address in two zones, the customer pays the lowest.

### Minimum order

The minimum is per method and counts the products, before discount and delivery costs. For another minimum in another zone,
add a second method with its own zone.

## In the checkout

- The delivery method is shown for addresses in a zone, also below the minimum, with how much to add.
- Below the minimum the order can't go on with that method, in the stepped and the one-page checkout. When the cart drops
  below it later, the last step goes back to the choice of the method.
- A message says so when nothing can be delivered to the address: in the stepped checkout, and on one page with
  silvershop-suite/storefront-components 1.0.5 or newer. It isn't shown when another method, such as a carrier, does go
  there. Every method counts as going there, except the pickup of silvershop-suite/click-and-collect. Does your shop
  have its own pickup method? Add its class:

  ```yaml
  SilverShop\DeliveryZones\Service\DeliveryZones:
    pickup_methods:
      - App\Model\MyPickupMethod
  ```

The module doesn't change the order total, and orders made in the CMS aren't checked.

## For developers

On an `Order`, for templates and other modules:

| Method | Gives |
|---|---|
| `HasDeliveryZoneMatch` | Whether the shop delivers to the order's address |
| `DeliveryZoneNames` | The names of those zones |
| `DeliveryMeetsMinimum` | Whether the order reaches the minimum of its delivery method (true without one) |
| `DeliveryMinShortfall` | How much is missing |
| `DeliveryMinOrderMessage` | The message for the customer, or nothing |

`SilverShop\DeliveryZones\Service\DeliveryZones` finds the zones for an address and
`SilverShop\DeliveryZones\Service\PostcodeMatcher` compares postcodes; both can be replaced with the Injector.

The module makes the postcode field of silvershop/shipping's regions longer (255 instead of 10 characters).

## Works well with

| Module | What it adds |
|---|---|
| [silvershop-suite/delivery-scheduling](https://github.com/silvershop-suite/silvershop-delivery-scheduling) | The customer picks a day and time |
| [silvershop-suite/click-and-collect](https://github.com/silvershop-suite/silvershop-click-and-collect) | Pickup next to delivery |
| [silvershop-suite/storefront-components](https://github.com/silvershop-suite/silvershop-storefront-components) | The delivery methods as cards, with how much to add |

The texts are in English, Dutch, German, French, Italian and Spanish.

## Licence

BSD-3-Clause.

## Credits

Built and maintained by **Remy Vaartjes** (<remy@xd.nl>) — part of the **SilverShop-Suite**.
