=== WowInvoice - PDF Invoices & Packing Slips ===
Contributors: wpxpo
Tags: invoices, packing slips, pdf invoice, woocommerce pdf invoices, woocommerce packing slip
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.10
License: GPLv3
License URI: http://www.gnu.org/licenses/gpl-3.0.html

Create PDF invoices, packing slips and delivery notes with customizable templates, email attachments and AI-assisted MCP support.

== Description ==

WowInvoice is an all-in-one, AI-powered PDF invoice and packing slip plugin for WooCommerce. Automate invoice creation, generate PDF invoices, packing slips and delivery notes, customize templates and manage documents through AI-assisted MCP integration.

[Documentation](https://www.wpxpo.com/docs/wowinvoice/) | [WowInvoice Pro](https://www.wpxpo.com/product/wowinvoice/)

== PDF Invoice Features ==

* **Automatic PDF Invoice Generation:** Generate PDF invoices automatically for eligible orders.
* **[Custom Invoice Numbering](https://www.wpxpo.com/blog/wowinvoice/woocommerce-custom-invoice-number/):** Use order or invoice numbers with custom prefixes, suffixes and minimum lengths.
* **PDF Invoice Template:** Customize store details, logos, labels and supported display options.
* **Invoice Product Table:** Display product images, SKUs, quantities and discounts with custom labels.
* **Invoice Tax & Totals:** Display subtotals, discounts, order-level tax, shipping costs and final totals.
* **Invoice Details:** Display invoice numbers, order dates, invoice dates, payment methods and customer order notes.
* **Billing & Shipping Address:** Display customer addresses with custom labels.
* **PDF Invoice Download:** Let customers download invoices from their My Account page and emails.

**PDF invoice generation tutorial (may show Pro features):**

https://www.youtube.com/watch?v=oGyId8G76Y4

== Packing Slip Features ==

* **Automatic Packing Slip Generator:** Generate packing slips automatically based on selected WooCommerce order status.
* **Packing Slip Attachments:** Attach packing slips to selected WooCommerce emails.
* **Packing Slip Notifications:** Send packing slips through separate notification emails based on selected order statuses and recipients.

**Packing slip generation tutorial (may show Pro features):**

https://www.youtube.com/watch?v=nyq8WBC8cyU

== Delivery Note Features ==

* [Generate delivery notes](https://www.wpxpo.com/blog/wowinvoice/what-is-a-delivery-note/) automatically based on selected WooCommerce order status.
* Send delivery notes through separate notification emails with selected order statuses and recipients, rather than standard WooCommerce email attachments.

WowInvoice includes one customizable template per document type. Configure shared store information, customize settings and publish document configurations to enable generation for eligible orders.

== AI-Powered PDF Invoice Management with MCP ==

Generate PDF invoices and manage supported invoice settings using natural-language prompts through Model Context Protocol (MCP). Connect with ChatGPT, Claude, Gemini, Cursor and other compatible AI assistants.

* Generate PDF documents for eligible orders after confirmation.
* Review, update and publish supported document settings.
* Customize PDF invoice templates, layouts and settings.

MCP requires WordPress 6.9+, WooCommerce, an active [WordPress MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) and a compatible AI client.

**WowInvoice MCP Tutorial (may show Pro features):**

https://www.youtube.com/watch?v=9IFXqrfIN1A

== Unlock More Features with WowInvoice Pro ==

* Proforma invoices
* UBL invoices
* [Credit notes](https://www.wpxpo.com/blog/wowinvoice/customize-woocommerce-credit-notes/), Shipping labels, [Picklists](https://www.wpxpo.com/blog/wowinvoice/create-and-customize-woocommerce-picklists/)
* Additional document templates
* Per-product tax columns and item-tax display controls
* Bulk export
* Partial payment details, barcodes, QR codes and terms & conditions

These features require the separately installed [WowInvoice Pro](https://www.wpxpo.com/product/wowinvoice/) plugin and are not included in the free version.

== Frequently Asked Questions ==

= Is WowInvoice a free PDF invoice and packing slip plugin? =

Yes. WowInvoice generates PDF invoices, packing slips and delivery notes for free. Proforma invoices, UBL invoices, credit notes, shipping labels and picklists require WowInvoice Pro.

= Can I automatically generate and send PDF invoices? =

Yes. Configure invoice creation based on selected order statuses and attach PDF invoices to selected WooCommerce emails.

= Can I generate invoices for existing orders? =

Yes. Enable the existing-order option to generate invoices for orders placed before installing WowInvoice.

= Can I customize the PDF invoice template? =

Yes. Customize the PDF invoice template with your logo, store details, invoice numbering, product columns, labels, tax and totals. Additional template designs require WowInvoice Pro.

= Can I automatically send packing slips and delivery notes? =

Yes. Attach packing slips to selected WooCommerce emails or send packing slips and delivery notes through separate notification emails based on selected order statuses and recipients.

= Can I generate and manage PDF invoices using AI? =

Yes. WowInvoice uses MCP integration to generate PDF documents after confirmation, preview invoices and manage supported invoice settings using natural-language prompts.

= Can I control AI access to my invoices? =

Yes. WowInvoice MCP requires administrator authorization and provides four access modes: Off, Read Only, Manage and Full Access.

== Screenshots ==

1. PDF Invoices
2. Packing Slips
3. RTL Support

== Installation ==

= Minimum Requirements =

* WordPress 6.4 or greater
* PHP version 7.4 or greater
* MySQL version 5.6 or greater
* WooCommerce installed and active

= Automatic installation =

Automatic installation is the easiest option as WordPress handles the file transfers itself and you don’t even need to leave your web browser. 

1. Go to your WordPress Plugin installation menu (Dashboard > Plugins > Add New)
2. In the search field type "WowInvoice" and press enter.
3. "Install Now" and then click "Active"

= Manual installation =

For Manual installation, you download our product from WordPress directory uploading it to your web-server via your FTP or CPanel application.

1. Download the plugin and unzip it
2. Using an FTP program or CPanel upload the unzipped plugin folder to your WordPress installation’s wp-content/plugins/ directory.
3. Activate the plugin from the Plugins menu (Dashboard > Plugins > Installed Plugins) within the WordPress admin.

= Upgrading =

Automatic update working great for this plugin. If you customize the plugin make sure to store a backup before update.

Sometimes because of the permalink issue during the plugin update, just go to WordPress > Settings > Permalinks and hit the ‘Save’ button.

= Author =
Developed by [WPXPO](https://www.wpxpo.com).

= Source code =

Readable JavaScript, styles, PHP source, and build configuration are available in the public [source repository](https://bitbucket.org/wpstabon/wow-pdf-invoices-packing-slips/).

== External services ==

* **Tutorials.** Clicking a tutorial's play button loads YouTube, which receives the video ID, your IP address and browser details and may use cookies. [Privacy](https://policies.google.com/privacy)

== Changelog ==

= 1.2.10 - 10 Dec 2026 =
* New: Line total excl. tax column in invoice items; "Unit price" label renamed.
* New: Footer image option in store settings.
* New: Invoice preview notice for orders not eligible for invoice generation.
* New: Settings to control invoice generation for free and old orders.
* Improvement: Item variant details are easier to read in templates.
* Improvement: Checkbox settings in invoice and packing slip sidebars are easier to use.
* Fix: PDF table line-height now matches the builder preview.
* Fix: WooCommerce placeholder image is used when a product has no featured image.

= 1.2.9 - 8 Dec 2026 =
* Fix: Tax rate names in invoice totals.
* Improvement: Builder settings are validated on save, and unknown fields are removed.
* Improvement: Images converted to WebP for faster loading.

= 1.2.8 - 7 Dec 2026 =
* New: Delete and restore generated documents from the order screen.
* New: Numbering settings tab to set and reset document number sequences.
* Improvement: Duplicate guard for document numbers.
* Improvement: Sequence backfill for existing documents.

[View the changelogs for older versions.](https://bitbucket.org/wpstabon/wow-pdf-invoices-packing-slips/src/release/changelog.txt)
