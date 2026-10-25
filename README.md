# SilverShop Delivery Zones

Local-delivery zones for [SilverShop](https://github.com/silvershop/silvershop-core) (CMS 6): decide **where**
you deliver, **what it costs**, and the **minimum order** you require there — with a clear *"add X more"* /
*"we don't deliver to your area"* message at checkout instead of a method that silently disappears.

This is the **v1** slice: postcode-keyed zones, a per-zone delivery fee, and a first-class per-zone minimum
order. Time-slot scheduling (delivery/pickup windows, capacity, cutoff) is a separate module,
`silvershop-suite/delivery-scheduling`; radius-from-store zones are deferred (see [Roadmap](#roadmap-v2)).

## How it works

Delivery is modelled as a **`DeliveryZoneShippingMethod`** — a subclass of silvershop/shipping's
**`ZonedShippingMethod`** — so it reuses the shipping module's postcode zone engine wholesale rather than
re-implementing it:

- **Availability gate.** The inherited zone matcher (`Zone` / `ZoneRegion` / `RegionRestriction`) resolves the
  buyer's address to a zone. When no zone matches, `calculateRate()` returns `null`, so the
  `ShippingEstimator` drops the method — that is the "we don't deliver here" gate. (The subclass guards the
  no-match case so a genuinely out-of-area address yields a clean `null` rather than an error.)
- **Per-zone fee.** The matched zone's `ZonedShippingRate` row supplies the cost — a single flat row per zone,
  or the full weight/volume/value/quantity rate grid if you need it.
- **Per-zone minimum order.** A first-class `MinOrderAmount` on the method (the one thing the rate grid
  expresses only clumsily). Below it, the delivery method is **blocked at checkout** — not hidden — with an
  *"add X more"* message, so the buyer knows exactly how to qualify. Pickup (if you offer it via
  `silvershop-suite/click-and-collect`) is never gated.

The method appears automatically in **Settings → Shipping methods** (via the shipping module's
`ShippingMethodAdmin`) — no admin wiring.

Two extensions do the rest, with no core or theme edits:

- **`OrderDeliveryZoneExtension`** (on `Order`) exposes the read-side helpers a template or integration can
  use: `HasDeliveryZoneMatch()`, `DeliveryZoneNames()`, `DeliveryMeetsMinimum()`, `DeliveryMinShortfall`,
  `DeliveryMinOrderMessage()`.
- **`CheckoutStepDeliveryZoneExtension`** (on `CheckoutPageController`) hooks the stepped-checkout
  shipping-method step: it attaches a **`DeliveryMinimumValidator`** that blocks *Continue* when the chosen
  delivery method's minimum is unmet, and injects the out-of-area / under-minimum notice.

The minimum is a **gate, not a modifier** — it decides whether checkout may advance; it never alters the
order total.

## Installation

```bash
composer require silvershop-suite/delivery-zones
```

Then run `dev/build?flush=all`. In **Settings → Shipping methods** add a *Local delivery zone method*: set it
`Enabled`, give it a name, add a **zone** with the postcodes/regions you deliver to and a **rate** (the
delivery fee), and optionally a **minimum order amount**. It then appears in the checkout shipping-method
list for buyers whose address falls in the zone.

Requires `silvershop/core ^6` and `silvershop/shipping ^4`. The shipping dependency is the RVXD fork
(declared as a VCS repository in `composer.json`); upstream Packagist carries only the 3.x line.

Optional integrations (auto-detected):

| Module | What it adds |
|---|---|
| `silvershop-suite/delivery-scheduling` | Delivery + pickup time-slot scheduling (windows, capacity, lead/prep, cutoff, checkout date+slot picker) on top of these zones. |
| `silvershop-suite/click-and-collect` | An addressless pickup method alongside delivery; a below-minimum delivery cart can still check out as pickup. |
| `silvershop-suite/store-profile` | The shop address — the origin for radius-based zones (v2). |
| `silvershop-suite/storefront` | The styled checkout delivery messaging (under-minimum / out-of-area notices). |

## Roadmap (v2)

Deliberately **not** in v1: **radius-from-store** zones (needs geocoding the suite does not yet carry — core
`Address` has no lat/lng / `distanceTo()`); drawn-polygon (map) zones; a below-minimum *surcharge* option (v1
blocks rather than charges); a thin NL-style postcode-prefix matcher on top of the engine's exact/wildcard
(+ GB-partial) matching; and a per-zone-shared minimum via a `Zone` join (v1 keeps the minimum on the
method).

## Licence

BSD-3-Clause.

## Credits

Built and maintained by **Remy Vaartjes** (<remy@xd.nl>) — part of the **SilverShop-Suite**.
