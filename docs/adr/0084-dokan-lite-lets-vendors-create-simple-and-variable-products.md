# Dokan Lite lets Vendors create simple and variable products

Status: Accepted. Amended for getdokan/dokan-pro#6497: variable products moved from Dokan Pro to Dokan Lite. Before that, Lite offered Vendors only the simple type.

## Context

WooCommerce ships simple, variable, grouped and external/affiliate product types, and other plugins register more (subscriptions, auctions, bookings). A Store Admin can create any of them in WP Admin. Teammates ask "which product types can my Vendors create?" and "where is that list decided?". Variable products were the most requested feature missing from the free plugin, so Dokan Lite now offers Simple and Variable; every other type comes from an add-on.

## Rule

- The product types a Vendor may create are the keys of the filter `dokan_product_types`. Every Vendor-facing consumer passes `[ 'simple' => 'Simple' ]`, and Lite adds `variable` on that filter at priority 5 (`lite:includes/Product/VariableProduct/Hooks.php::add_variable_product_type()`):
  - legacy editor type selector (`templates/products/edit-product-single.php`, the `product_type` field);
  - React editor type field (`lite:includes/ProductEditor/FormSchema.php::get_product_types()`);
  - product listing filter and v2 listing (`lite:includes/functions.php::dokan_product_listing_filter()`; `templates/products/products-listing.php`; `lite:includes/REST/ProductControllerV2.php::prepare_objects_query()`);
  - the dashboard script data `product_types` (`lite:includes/Assets.php::enqueue_front_scripts()`).
- **Variable products are run by Lite.** Attributes (predefined and custom) and variations work in both editors:
  - legacy editor: the "Attribute and Variation" section (`templates/products/product-variation.php`, `templates/products/edit/`), its AJAX (`lite:includes/Product/VariableProduct/Ajax.php`) and the rows posted with the form (`lite:includes/Product/VariableProduct/VariationSaver.php`);
  - React editor: the Attributes section and the variation form (`lite:includes/ProductEditor/FormSchema.php`, `src/dashboard/product-editor/components/variations/`), saved through `dokan/v2/products/<id>/variations` (`lite:includes/REST/ProductVariationControllerV2.php`); `dokan/v1/products/<id>/variations` is the public API (`lite:includes/REST/ProductVariationController.php`).
- **One plugin runs the feature.** `ProductUtil::is_variable_product_handled_by_free()` (`lite:includes/Utilities/ProductUtil.php`) is true when Dokan Pro is inactive, or when Dokan Pro answers its filter with `true`. A Dokan Pro released before the move says nothing, so Lite stands down and that Pro keeps running its own copy; nothing is registered twice.
- **A variation's own weight, dimensions, shipping class and tax class stay in Dokan Pro**, as on simple products. Lite fires `dokan_variation_options_shipping_tax` where those fields go and never empties them: a save from a form that does not show them leaves the stored values as they were.
- **"Add New Attribute Values" stays a Dokan Pro setting.** Lite reads `dokan_selling.add_new_attribute` only while Dokan Pro is active, so a value Pro left behind does not let Vendors add terms to predefined attributes.
- A Vendor, or their staff with `dokan_edit_product`, manages the variations of the Vendor's own products only; a variation is reached through its own product (ADR-0006). Store Admins manage any.
- Saving defaults to `simple` when no type is posted (`lite:includes/Dashboard/Templates/Products.php::handle_product_add()`, `::handle_product_update()`, `lite:includes/Product/functions.php::dokan_save_product()`).
- On a Lite-only site the legacy product listing shows the types of `dokan_product_types` and still has no product-type filter (`Product\Hooks::remove_product_type_filter()`).
- **Do not confuse with `dokan_get_product_types()`.** That function returns *labels* for simple, variable, grouped and external products, to display a product's type. The list of types a Vendor may *create* is `dokan_product_types`.

## Settings that change it

| Setting | Values | Default | Behaviour |
|---|---|---|---|
| Filter `dokan_product_types` | array `type => label` | `[ 'simple' => 'Simple', 'variable' => 'Variable' ]` | Every key becomes selectable in both editors. Add-ons extend the list here (grouped, external, subscription, auction types) or narrow it (a subscription pack). |
| Filter `dokan_is_variable_product_handled_by_free` | bool | `true` without Dokan Pro | Dokan Pro returns `true` once it relies on Lite's variable products. |

There is no admin setting in Dokan Lite to choose the allowed product types.

## Worked example

A Lite-only marketplace. Vendor K opens the editor for a new T-shirt and picks "Variable". K adds the Store Admin's predefined "Size" attribute with Small and Large, ticks "Used for variations", saves the attributes and runs "Create variations from all attributes": two variations appear. K gives Small a price of 10 and Large 12 and saves. The product page shows a Size selector and "$10 – $12". Each variation ships and is taxed like the parent product, because their own shipping and tax fields are a Dokan Pro feature.

The same marketplace later activates Dokan Pro. The variation rows gain weight, dimensions, shipping class and tax class. If Pro is deactivated again, those fields disappear from the form and the values K entered stay stored.

## Edge cases

- **An older Dokan Pro.** With a Dokan Pro that still ships variable products, Lite's section, AJAX handlers, script and REST routes all stand down; the site behaves as before the move.
- **A newer Dokan Pro with an older Lite.** That Lite has no `ProductUtil::is_variable_product_handled_by_free()`, so Dokan Pro keeps running its own copy of variable products, now deprecated, and shows an "update Dokan Lite" notice. Once Lite is updated, Dokan Pro runs none of that copy.
- **Other admin-created types.** A grouped or external product the Store Admin creates in WP Admin keeps that type until the Vendor saves it in the legacy editor, which writes back the posted `product_type` (`lite:includes/Dashboard/Templates/Products.php::handle_product_update()`).

## Why

Variable products were the top reason site owners gave for the free plugin not being usable (getdokan/dokan-pro#6497): fashion and most physical goods need size and colour options. Per-variation shipping and tax, and letting Vendors add values to predefined attributes, stay paid as store-control features. The variation fields belong to the Shipping and Tax section, which Lite does not have on simple products either, and "Add New Attribute Values" lets Vendors change the Store Admin's own attribute lists.

## Consequences & risks

- `dokan_product_types` is still the single place to widen or narrow the Vendor's choice; add-on priorities interact (Dokan Pro replaces the list at priority 10).
- The hand-over depends on one filter. A Dokan Pro build that removes its own copy without answering the filter would leave a site with no variable products.
- Product types created in WP Admin are outside this rule.

_Verified against Lite branch `feat/variable-products-in-lite-6497` / WooCommerce 11.4.0-beta.1 — 2026-12-17._
