# A pending Vendor product goes live only when a Store Admin publishes it, and each side is e-mailed once

Status: Accepted (retroactive — no recorded decision; documents observed behaviour)

## Context

When a Vendor without Direct Publishing creates a product, it is saved as `pending` (see [ADR-0077](./0077-a-new-vendor-product-is-published-immediately-only-when-the-vendor-has-direct-publishing-otherwise-it-waits-as-pending-review.md)). Teammates ask "where does the admin approve products?", "who gets an e-mail and when?" and "why did the admin not get a second e-mail after the Vendor edited the product?". Dokan Lite has no dedicated approval screen or approval record: approval is WordPress publishing.

## Rule

- **Approval is publishing.** A Store Admin approves a pending product by changing its status to Published, usually in WP Admin → Products (the normal WordPress/WooCommerce editor or quick edit); a publish from the React admin dashboard, REST, WP-CLI or cron counts the same. Lite listens to WordPress's `pending_to_publish` transition (`lite:includes/Product/Hooks.php::__construct()`) in `Product\Hooks::send_notification_on_product_publish()` (`lite:includes/Product/Hooks.php::send_notification_on_product_publish()`). For a `product` post it fires `dokan_pending_product_published_notification( $post, $seller )`, where the seller is the post author (Lite ADR 0011). `Product\Hooks` is a shared common service (`lite:includes/DependencyManagement/Providers/CommonServiceProvider.php::$services`), so the notification fires for a publish made in any request: WP Admin screens, `admin-ajax.php`, REST (including the React admin dashboard), WP-CLI and cron. It is skipped in two cases:
  - **The publisher owns the product.** When `dokan_get_current_user_id()` (which resolves Vendor Staff to their Vendor) is the post author, a Vendor (or their Staff) is publishing their own product, which is not an approval.
  - **A status revert is saving the product.** Dokan's background status job restores products from `pending` to `publish` when a disabled Vendor is enabled again ([ADR-0070](./0070-disabling-a-vendor-puts-their-published-products-into-pending-review-and-re-enabling-restores-only-those.md)) or an add-on restores them. Between `dokan_product_status_revert_before_save` and `dokan_product_status_revert_after_save` (`lite:includes/Abstracts/ProductStatusChanger.php::revert()`), `Product\Hooks` records that product's ID and skips its notification (`lite:includes/Product/Hooks.php::start_status_revert()`, `::end_status_revert()`).
- **Vendor e-mail on approval.** The `ProductPublished` e-mail (`pending_product_published`) listens to that action (`lite:includes/Emails/ProductPublished.php::__construct()`) and is sent to the Vendor who owns the product.
- **Admin e-mail on submission, once per product.**
  - When a Vendor product is created (`dokan_new_product_added`), `Product\Hooks::set_new_product_email_status()` (priority 1, `lite:includes/Product/Hooks.php::__construct()`, `::set_new_product_email_status()`) sets product meta `_dokan_new_product_email_sent = no`.
  - Two e-mails listen to both `dokan_new_product_added` and `dokan_product_updated` at priority 30 (`lite:includes/Emails/NewProduct.php::__construct()`, `lite:includes/Emails/NewProductPending.php::__construct()`):
    - `NewProductPending` ("Dokan New Pending Product") is sent when the product is `pending` (`lite:includes/Emails/NewProductPending.php::trigger()`).
    - `NewProduct` ("Dokan New Product") is sent when the product is `publish` (`lite:includes/Emails/NewProduct.php::trigger()`).
  - Each sends only while the meta is exactly `no`; it then sets the meta to `yes` and saves (`lite:includes/Emails/NewProductPending.php::trigger()`). A missing meta is treated as "already sent", because the meta was introduced in 3.8.2 and older products must not trigger a late e-mail.
  - Both default to the site `admin_email` as recipient (`lite:includes/Emails/NewProduct.php::__construct()`).
  - A product that never passes through `dokan_new_product_added` never gets the meta, so neither admin e-mail is sent for it. This is the React editor's normal create: `init/fields` creates the `auto-draft` without firing the action (`lite:includes/REST/ProductControllerV3.php::init_form_fields()`), and the editor then saves it with `PUT` (`lite:src/stores/productEditor/actions.ts` (the `saveProduct` action)), which fires only `dokan_product_updated` (`lite:includes/REST/ProductControllerV3.php::update_item()`). The React quick-create modal `POST`s a new product, which does fire `dokan_new_product_added` (`::create_item()`).
- Because the trigger also runs on `dokan_product_updated`, a product that was saved as a **draft** first (meta still `no`) produces the admin e-mail on the first later save in which it is pending or published.

## Settings that change it

| Setting | Values | Default | Behaviour |
|---|---|---|---|
| WooCommerce → Settings → Emails → "Dokan New Pending Product" / "Dokan New Product" / "Dokan Pending Product Published" | enabled / disabled; recipient list | enabled; `admin_email` (admin e-mails) | Disabling an e-mail stops it being sent, but the `_dokan_new_product_email_sent` meta is still flipped to `yes`, so re-enabling later does not send it for that product. |
| User meta `dokan_publishing` | see the new-product ADR | absent | Decides whether the product starts as `pending` (pending e-mail) or `publish` (new-product e-mail). |

## Worked example

Vendor B (no Direct Publishing) saves a new product in the legacy editor.

1. `handle_product_update()` saves `post_status = pending` and fires `dokan_new_product_added`.
2. At priority 1 the meta becomes `no`; at priority 30 `NewProductPending` sees `pending`, sets the meta to `yes` and e-mails the admin. `NewProduct` sees `pending`, not `publish`, and does nothing.
3. B edits the description and saves again (still pending). `dokan_product_updated` fires; both e-mails see the meta `yes` and stay silent.
4. The Store Admin opens the product in WP Admin and clicks Publish. WordPress fires `pending_to_publish`; Lite fires `dokan_pending_product_published_notification`; B receives the "Dokan Pending Product Published" e-mail.

Had B first saved the product as a draft, step 2 would send nothing (status `draft`), and the admin e-mail would go out on the first save that leaves it pending or published.

## Edge cases

- **"Once" for the Vendor means once per approval.** The Vendor's e-mail is tied to the `pending_to_publish` transition, not to a per-product flag, so a product that goes back to `pending` (for example when a Vendor without Direct Publishing re-saves it in the React editor or through the v1 API, see [ADR-0079](./0079-a-vendor-can-choose-only-the-product-statuses-direct-publishing-allows-and-editing-a-published-product-keeps-it-published.md)) and is published again sends the Vendor a second approval e-mail. Only the admin's submission e-mail is guarded by `_dokan_new_product_email_sent`.
- **Publishing without the Store Admin.** A pending product can also go live without a Store Admin action: a Vendor with Direct Publishing is still offered Publish on their own pending product (`Product\Hooks::set_product_status()` keeps `publish` and re-adds `pending`, `lite:includes/Product/Hooks.php::set_product_status()`), for example one left pending from before Direct Publishing was granted; and re-enabling a Vendor restores products to `publish` ([ADR-0070](./0070-disabling-a-vendor-puts-their-published-products-into-pending-review-and-re-enabling-restores-only-those.md)). Each fires `pending_to_publish`, but neither sends the Vendor's e-mail: the first is the Vendor publishing their own product, the second is a status revert (see the Rule).
- **React editor products** reach the Store Admin's review queue with no "New Pending Product" e-mail (see the Rule), so the admin has to watch the pending list.
- **Draft to publish by the admin** does not fire `pending_to_publish`, so the Vendor gets no approval e-mail.
- **Scheduled products** (`pending` → `future` → `publish`) never pass through `pending_to_publish`, so the Vendor gets no approval e-mail for them either.
- **Products created in WP Admin by the Store Admin** do not fire `dokan_new_product_added`, so the meta is never set and neither admin e-mail is sent.
- **Add-ons** may send their own e-mails for edits of published products, or reject products instead of approving them; those flows are outside Lite. An add-on may, for example, register a `reject` status, e-mail the Vendor on rejection, and treat a later Vendor save that leaves a rejected product `pending` as a resubmission.

## Why

No decision record exists. The behaviour reuses WordPress's native `pending` status and publishing transition, so approval works in the standard product list without a Dokan-specific screen. The once-only meta was added in 3.8.2 because the e-mail listeners were moved onto both the create and the update action, which would otherwise have e-mailed the admin on every save.

## Consequences & risks

- There is no audit trail of who approved a product or when, beyond WordPress's post modification data.
- Turning an e-mail off still consumes its "once", which can surprise admins who disable e-mails temporarily.
- Any code that publishes a pending product programmatically (for example a bulk tool, an import or a cron job) triggers the Vendor's approval e-mail, whatever the request type, unless it runs as that Vendor or their Staff or inside a status revert. The notification is tied to the status transition rather than to an admin action.

## Recommendations

- If an approval record is ever needed (who approved, when), store it on the product at `pending_to_publish` rather than inferring it from post dates.
- Consider not flipping `_dokan_new_product_email_sent` when the e-mail is disabled, so re-enabling behaves predictably.
- Fire `dokan_new_product_added` (or set the meta) on the React editor's first save of an `auto-draft`.

_Verified against Lite @863e6f9c5 / WooCommerce 11.2.1 — 2026-11-19. Vendor approval e-mail (listener in `Product\Hooks`, own-Vendor and status-revert skips) updated — 2026-12-15._
