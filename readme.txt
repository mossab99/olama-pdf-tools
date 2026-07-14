=== Olama PDF Tools ===
Contributors: Olama
Tags: pdf, split, extract, merge, documents
Requires at least: 6.4
Tested up to: 7.0
Requires PHP: 8.0
Stable tag: 2.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage and split PDF documents locally on your server using QPDF and background queuing.

== Description ==

= Watermarking =

Version 2.2 adds optional asynchronous synchronization of completed Split Books lesson PDFs and CSV/JSON manifests to one personal Google account. It uses OAuth offline access, encrypted secrets, the `drive.file` scope, a plugin-created `Olama Books` hierarchy, Arabic-safe names, resumable uploads, hash-based update/skip behavior, retries, stale-sync recovery, and independent local/Drive statuses. It never creates public sharing permissions.

Google Drive synchronization requires an administrator-created Google Cloud project, enabled Drive API, External OAuth consent screen, Web application OAuth client, and the exact callback URI displayed in Settings. Files count against the connected account quota. Disconnecting does not delete files already uploaded to Drive.

Version 2.1 adds optional text, private PNG/JPEG image, and combined watermarks to Split PDF and Split Books. It supports reusable profiles, administrator defaults and mandatory policy, job/project overrides, Arabic Unicode through TCPDF/DejaVu Sans, opacity, rotation, seven positions, overlay/underlay, all pages or the first page of each output, mixed page sizes, immutable queue snapshots, atomic failure, and watermark-aware book manifests.

Watermarks are applied locally on the WordPress server and original uploaded PDFs are not modified. Final book outputs leave the server only when the optional Google Drive integration is connected and synchronization is requested. Images are validated, normalized with GD, hashed, and stored privately outside the Media Library. QPDF overlay and underlay support is required. Underlays may be hidden by opaque scanned-page backgrounds. Visually confirm Arabic glyph joining after server font or PHP-library changes.

Olama PDF Tools provides a polished, secure WordPress administration interface for splitting and extracting pages from PDF documents.

**Privacy Statement**: Documents are processed locally by default. When Google Drive synchronization is explicitly enabled, selected completed lesson PDFs and manifests are uploaded to the connected personal Google account. The plugin does not create public permissions and does not use tracking, analytics, or remote telemetry.

Key features include:
* Split every page into separate files.
* Split custom page ranges and groups.
* Extract pages into a single PDF document.
* Split documents by fixed page intervals.
* Background asynchronous processing using Action Scheduler.
* Split Books curriculum mapping with Olama School academic APIs.
* Persistent Book Projects, source integrity checks, secure previews, Arabic-safe filenames, unit folders, and CSV/JSON manifests.

== Installation ==

1. Upload the `olama-pdf-tools` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. If QPDF is not in your system path, configure the absolute path in PDF Tools -> Settings & Diagnostics.

== FAQ ==

= Where are PDF files processed? =
All files are processed locally on your server using the QPDF command line utility. No remote calls are made.

= Do I need WooCommerce to use background processing? =
No, the plugin bundles Action Scheduler and handles initialization standalone.

== Changelog ==

= 2.0.0 =
* Added Split Books and persistent Book Projects.
* Added authoritative Olama School academic integration and cascading curriculum selection.
* Added mapping validation, printed-page offsets, custom rows, exclusions, filename templates, secure previews, unit ZIP folders, manifests, and protected individual downloads.
* Added atomic asynchronous processing, source/hash/version safeguards, retention cleanup, diagnostics, settings, and focused automated tests.

= 1.0.0 =
* Initial release. Full support for split methods, local binary execution, diagnostics check, and admin-post secure downloads.
