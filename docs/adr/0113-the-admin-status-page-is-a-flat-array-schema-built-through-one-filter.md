# The admin Status page is a flat array schema built through one filter

Status: Accepted

## Context

Dokan → Status (`#/status` on the React admin dashboard) used to be an object tree: `Abstracts\StatusElement` and 13 `Admin\Status\*` classes built with `StatusElementFactory` through the `dokan_status_after_describing_elements` action. Providers passed HTML strings that the page printed with `RawHTML`, and table rows and columns were separate elements. The admin and vendor settings had already moved to flat array schemas ([ADR-0002](0002-flat-dokan-admin-settings-as-canonical-store.md) for storage; `SettingsSchema`, `StoreSettingsSchema` for presentation), and the data update log ([ADR-0019](0019-schema-migrations-are-version-named-upgrader-classes.md)) made the Status page a real consumer.

## Decision

- `Admin\Status\StatusSchema::get_schema()` (`lite:includes/Admin/Status/StatusSchema.php`) collects plain arrays through the `dokan_get_admin_status_schema` filter, and `GET dokan/v1/admin/dashboard/status` returns the result as a JSON list.
- An element names its parent with one of `tab_id`, `section_id` or `subsection_id`, like the settings schema. Element types: `tab`, `section`, `subsection`, `heading`, `paragraph`, `link`, `button` and `table`. A table is one element with `headers` and `rows`; a cell is a line or a list of lines, and a line is a text, `[ 'code' => text ]`, a coloured `[ 'text' => text, 'tone' => tone ]` or a status pill `[ 'badge' => text, 'tone' => tone ]`. Columns take their content's width; the spare room is shared evenly by the columns before the last, so the last one ends at the table's edge. The column order is fixed: the header offers no Move left / Move right (`enableMoving: false`). A cell with more than two lines shows its last two, the last column cuts long lines with an ellipsis, and a tooltip shows the whole cell; a failed data update job shows its last log line in red. Tables render as the admin `DataViews`; a provider can page its rows on the server by setting `total`, `page` and `per_page`, reading the requested page with `StatusSchema::get_table_page( $args, $table_id )` (the filter's second argument). The data update log lists 10 jobs per page, newest first.
- All text is plain. `get_schema()` decodes entities and React escapes the text, so providers build no HTML.
- `get_schema()` normalises what providers send: non-elements, elements without `id` or `type` and repeated ids are dropped; ids and parent keys become strings; only the most specific parent key is kept; table headers, rows and cells become lists; `url` goes through `esc_url_raw()`; elements are ordered by `priority` (default 10) and then by the order they were added.
- A provider that throws is caught and logged (`dokan_log`, level `error`); the page then gets one `status_error` section saying the status could not be loaded, instead of a server error or an empty schema that would read as up to date.
- In React (`src/Status`), `Children.tsx` resolves an element's children from the flat list. Top level tabs show as one `@wedevs/plugin-ui` tab row, like the Extensions page, and the other top level elements show in the first tab. There is one tab level: the old side menu of pages is gone.

## Consequences

- One filter is the only extension point, as for the vendor settings schema. There are no per-node child filters and no `hook_key`.
- The old classes, `StatusElementFactory` and the `dokan_status_after_describing_elements` action were removed without a bridge, because nothing outside Lite used them; Lite's one user, `VendorNavMenuChecker`, moved to the new filter. A callback still hooked to the action triggers a deprecated-hook notice. A class that extends `Abstracts\StatusElement` fatals.
- `dokan_status_custom_element` (JS) receives the element and the flat list instead of an element with nested `children`.

## Risks

- A provider that throws hides every other section, because a filter chain cannot keep the elements added before the failure; the page shows the error section and the error is in the WooCommerce `dokan` log. `Upgrade\StatusSection` skips a job that was deleted after it was listed, and names a job by its hook, so its own table does not take the page down.
- On a failed request the page keeps the elements it already shows; when it has none it says the status could not be loaded, not that Dokan is up to date. A table renders as many columns as its widest row, so a row shorter or longer than the headers, or a table without headers, still shows.
