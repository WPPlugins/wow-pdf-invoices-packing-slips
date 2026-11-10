=== WowInvoice - PDF Invoices & Packing Slips ===
Contributors: wpxpo
Tags: invoices, packing slips, pdf invoice, woocommerce pdf invoices, woocommerce packing slip
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.2.5
License: GPLv3
License URI: http://www.gnu.org/licenses/gpl-3.0.html

Create PDF invoices, packing slips and delivery notes with customizable templates and attach invoices to order emails.

== Description ==

WowInvoice helps you create PDF invoices, packing slips, and delivery notes for your WooCommerce orders. Configure your store details, customize the included document templates, and choose the available email options for each document type.

[Documentation](https://www.wpxpo.com/docs/wowinvoice/) | [WowInvoice Pro](https://www.wpxpo.com/product/wowinvoice/)

**Free vs Pro:** The free plugin generates PDF invoices, packing slips, and delivery notes. Picklists, shipping labels, credit notes, and UBL invoices are Pro features provided by the separately installed [WowInvoice Pro](https://www.wpxpo.com/product/wowinvoice/); they are not included in this plugin.

== How It Works ==

[youtube https://www.youtube.com/watch?v=u0-vDQtC-XI&feature=youtu.be]

Configure invoice creation for selected order statuses and attach invoice PDFs to selected WooCommerce emails. Packing slips can be generated as attachments to selected WooCommerce emails. Packing slips and delivery notes can also be generated and sent through separate notification emails with configured order statuses and recipients.

You can also generate documents from the order administration screens. Packing slips list items for packing, while delivery notes list items included in a shipment.

**Key Features:**

✅ Generate PDF invoices, packing slips, and delivery notes from your orders.

✅ Configure invoice creation by order status and attach PDFs to selected WooCommerce emails.

✅ Attach packing slips to selected WooCommerce emails, or send packing slips and delivery notes through separate notification emails.

✅ Create invoices for new orders and enable invoice generation for existing orders.

✅ Customize logos, labels, supported columns, and totals using one included template per Free document type. Additional template designs require WowInvoice Pro.

✅ Flexible invoice numbering system (prefix, suffix, order, or invoice number).

✅ Show order-level tax in the financial breakdown. Per-product tax columns require the separately installed WowInvoice Pro plugin.

✅ Add your logo and brand details to create professional documents.

✅ Allow customers to download invoices from the My Account page and emails.

✅ Customize product tables (images, SKU, discounts, labels). Per-product tax columns are available in WowInvoice Pro.

== Invoice Settings ==

Use the invoice settings to choose store details, numbering, supported display options, creation statuses, and email attachments. Publish the document configuration to enable it for eligible orders.

**Global Store Information:** Start with defaults from your site and WooCommerce settings, then save shared store details for your documents. You can edit these details in the builder.

**Included Templates:** The free plugin includes one template each for invoices, packing slips, and delivery notes. Customize the available settings within each template. Additional designs are provided by the separately installed WowInvoice Pro plugin.

**Invoice Automation:** Select the order statuses for invoice creation and the WooCommerce email types that receive PDF attachments. PDF files are generated when requested for download, preview, printing, or email attachments.

**PDF Numbering Strategy:** Choose between order number and invoice number. Add a prefix, suffix, and set a minimum length to generate professional and traceable invoice numbers.

**Easy Customer Invoice Access:** Let your customers easily access and download invoices by showing the download button on their My Account page and order email.

**Clear Numbering & Identification:** Select order or invoice numbers and customize the labels to keep your order records organized and easy to track. Include key details such as order placement date, invoice creation date, invoice number for tracking, and the payment method.

**Billing & Shipping Address:** Include customers' billing and shipping addresses with custom label text to match your business needs, ensuring consistent clarity on every invoice.

**Product Table:** Configure how product details are displayed on your invoices. Show or hide product images and SKU labels, and customize labels as per your business needs. Per-product tax columns and item-tax display controls require the separately installed WowInvoice Pro plugin.

**Financial Breakdowns:** Choose whether to display the order subtotal, discounts, order-level tax, shipping costs, and final total.

**Order Notes:** Show the customer order note on the invoice. Barcode, QR code, and terms and conditions controls require the separately installed WowInvoice Pro plugin.

**RTL Support:** Enable right-to-left document layout. Check the generated PDF with your chosen language and fonts to confirm that the text displays as intended.

== Packing Slips & Delivery Notes ==

WowInvoice also includes documents that help you complete your order process efficiently.

= Packing Slips =

[youtube https://www.youtube.com/watch?v=nyq8WBC8cyU]

Create packing slips to list the items your warehouse team needs to pack. Generate them from order administration screens, attach them to selected WooCommerce emails, or configure separate notification emails with selected order statuses and recipients.

= Delivery Note =

Create a delivery note listing the items included in an order. Generate it from order administration screens or send it through a separate notification email with configured order statuses and recipients. Delivery notes are not attached through the WooCommerce email-type selector used for invoices and packing slips.

== Getting Started ==

Choose a document type, configure its available settings, then save and publish it. Invoice creation statuses, WooCommerce email attachments, and separate document notifications are different options; select the workflow supported by your document type.

= Step 1: Choose the Document Type =

Start by selecting the type of document you need for your WooCommerce store: invoice, packing slip, or delivery note.

= Step 2: Configure Settings =

Set your store details. For invoices, choose creation statuses, email attachments, and the numbering format. For packing slips, choose email attachments or separate notification emails. For delivery notes, configure separate notification emails if needed. Notification emails require selected order statuses and recipient addresses.

= Step 3: Customize & Save =

Customize the available settings within the included template. Invoice display options include:

✔ Show or hide product images.
✔ Display or remove SKU details.
✔ Customize the quantity column label.
✔ Include or exclude discounts.
✔ Show shipping costs clearly.
✔ Display subtotal and final total.
✔ Display order-level tax totals in the financial breakdown.
✔ Add per-product tax columns with the separately installed WowInvoice Pro plugin.

Save and publish the document configuration. Documents can then be generated for eligible orders through the supported download, print, and email workflows. To generate invoices for orders placed before installation, enable the existing-order option. Zero-total orders have a separate generation option.

== Frequently Asked Questions ==

= Do I need any technical knowledge to use WowInvoice? =

The document builder provides settings for configuring documents without editing code. You will need access to your WooCommerce administration area.

= Will WowInvoice work with my existing WooCommerce setup? =

WowInvoice requires WooCommerce. Compatibility can depend on your theme, extensions, and hosting configuration. Test document generation and email attachments with your setup before using them for customer orders.

= Does WowInvoice affect my website performance or slow it down? =

PDF rendering, image retrieval, and email attachment generation use server resources. Their impact depends on your hosting, document content, and order volume. Test these workflows under the conditions expected for your store.

= What happens to my existing WooCommerce orders after installation? =

Existing orders remain in WooCommerce. Enable the existing-order option to allow invoice generation for orders placed before the plugin was installed. This option does not run a bulk backfill of all past orders.

= Can I control when invoices are generated and sent? =

Select invoice creation statuses and the WooCommerce email types that should include invoice attachments. These settings control different stages of the workflow. WooCommerce sends the selected emails according to its own email settings.

= Can customers download invoices from their account page? =

Of course, you can allow customers to download invoices from their my account page or order email.

= Is WowInvoice suitable for both small and large WooCommerce stores? =

Suitability depends on your hosting resources, order volume, document settings, and other extensions. Test PDF generation and email workflows at your expected volume before relying on them in production.

= Which document types are included in the free plugin? =

The free plugin generates PDF invoices, packing slips, and delivery notes. Picklists, shipping labels, credit notes, and UBL invoices are available only in the separately installed WowInvoice Pro plugin.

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

= Private document storage =

PDF generation requires writable storage outside web-served directories. WowInvoice checks local temporary directories and never falls back to public uploads. On restricted hosts, ask your host for a private local path and set `WINV_PRIVATE_TEMP_DIR` in wp-config.php. Additional web-server aliases must be registered through `winv_public_storage_roots`. If safe storage is unavailable, PDF generation fails and generated email attachments are omitted; the status screen shows the configuration error. See docs/private-document-storage.md for setup and cleanup details.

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

= YouTube videos =

Clicking a tutorial play button loads an embedded video from YouTube (Google). YouTube receives your IP, requested video ID, and browser metadata, and may use cookies under its policies. Viewing is optional and requires no account in this plugin. [Terms](https://www.youtube.com/t/terms) and [Privacy](https://policies.google.com/privacy).

= Configured image hosts and media CDNs =

If your selected store logo or product images use an external host or media CDN, opening the logo control or builder preview can request those images from your browser. The image host receives your browser IP, requested image URL, and ordinary HTTP metadata; referrer information and cookies depend on your browser and the host.

Generating a PDF, including a PDF preview or email attachment, can retrieve configured external images from your WordPress server. The image host receives the server IP, requested image URL, and HTTP metadata. WordPress's default HTTP user agent includes the WordPress version and site URL. These are image requests, not uploads of the generated PDF or order record; any information included in the image URL is visible to that host. Images mapped to local uploads are read locally for PDF generation.

The operator depends on the image URLs and CDN configured for your site. No image-host account is required by this plugin; any CDN account, terms, and privacy policy belong to the provider you choose. Use locally hosted media to avoid external image requests. The plugin does not automatically send analytics or diagnostics to WPXPO.

== Changelog ==

= 1.2.5 - 10 Nov 2026 =
- Fix: Performance improvements.

= 1.2.4 - 30 Oct 2026 =
- Fix: Print and Regenerate buttons in the order edit screen not working on stores using legacy (non-HPOS) order storage.

= 1.2.3 - 28 Oct 2026 =
- Fix: Performance improvements.

[View the changelogs for older versions.](https://bitbucket.org/wpstabon/wow-pdf-invoices-packing-slips/src/release/changelog.txt)
