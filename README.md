# Olama PDF Tools

## Personal Google Drive synchronization (2.2.0)

Completed Split Books projects can be published asynchronously to one connected personal Google account under a plugin-created `Olama Books` folder. Version 2.2 uploads lesson PDFs plus CSV/JSON manifests. ZIP and original-source uploads are intentionally outside this first release.

The integration uses the official Google API PHP Client 2.19, OAuth 2.0 web-server authorization, offline access, and the narrow `drive.file` scope. Client secrets and refresh tokens are encrypted with authenticated encryption derived from WordPress salts. Tokens, local paths, authorization codes, OAuth state, and resumable session URLs are never returned to JavaScript or stored in synchronization snapshots.

Synchronization is independent from local PDF generation. Drive failure never changes a completed PDF job to failed and never deletes local downloads. Synchronizations use Action Scheduler, continue after the browser closes, retain local outputs while active, retry temporary failures, and can be retried without splitting the book again.

Drive hierarchy:

```text
Olama Books / academic year / semester / grade / subject / unit
                                                        / Manifests
```

Arabic and other Unicode names are preserved after removing path separators and control characters. Stored Drive folder/file IDs provide identity; SHA-256 hashes skip unchanged files and update changed plugin-managed files without creating predictable duplicates. Files are private by default—the plugin creates no public or anyone-with-link permission.

### Google Cloud setup

1. Create or select a Google Cloud project and enable Google Drive API.
2. Configure an External OAuth consent screen suitable for the personal Gmail account. Add that account as a test user while the application is in testing mode.
3. Create an OAuth client of type **Web application**.
4. In PDF Tools → Settings & Diagnostics → Personal Google Drive, copy the generated redirect URI into the OAuth client’s authorized redirect URIs.
5. Enter the client ID and secret, save, click **Connect Google Drive**, approve access, then run **Test connection**.

Google configuration is not performed automatically. HTTPS is required on production callback URLs. Uploaded files belong to and consume storage quota in the connected account. Disconnecting or revoking access stops future synchronization but does not delete existing Drive files.

## Watermarking (2.1.0)

Olama PDF Tools can apply optional text, image, or combined watermarks to generated Split PDF and Split Books outputs. Watermarks are applied locally on the WordPress server. Original uploaded PDFs are not modified and files are not sent to external services.

- Administrators manage reusable active/inactive profiles, a global default, mandatory/no-watermark policy, custom overrides, limits, and manifest privacy under **Watermark Profiles** and **Settings & Diagnostics**.
- Text supports English, Arabic, mixed Unicode, color, opacity, rotation, seven positions, overlay/underlay, and all-pages/first-page-only scope. Rendering uses bundled TCPDF with embedded DejaVu Sans and TCPDF Arabic contextual shaping.
- PNG and JPEG uploads are authenticated and capability checked, inspected by actual MIME and dimensions, decoded through GD, normalized to metadata-free PNG, SHA-256 hashed, and kept in private plugin storage. SVG is rejected.
- Each queued job receives an immutable sanitized profile/custom snapshot and its own private image copy. Editing or deleting a live profile cannot change the queued job.
- The worker writes raw splits, watermark layers, and watermarked results to separate private staging directories. QPDF validates the raw output, applies overlay/underlay, then page count and page geometry are checked before atomic publication and ZIP creation. A watermark failure publishes no raw fallback.
- Layers are generated per output using its actual crop/media box. Multi-page layers reproduce each page geometry, including portrait, landscape, mixed sizes, and rotation metadata. `first_page_only` means the first page of every generated output.
- Split Books CSV/JSON manifests record whether watermarking was applied, the profile display snapshot, type, mode, scope, image presence, and snapshot hash. Full text inclusion is administrator-controlled. Private paths and QPDF arguments are never included.

Server requirements: QPDF with working `--overlay` and `--underlay`, PHP GD with PNG/JPEG decoding, and the Composer-installed `tecnickcom/tcpdf` package included in this plugin. No runtime downloads occur. Underlays can be hidden by opaque scanned-page backgrounds. Arabic generation is covered by runtime PDF validation, but deployments should also run the administrator self-test and visually confirm joined glyphs in their PDF viewer after font/PHP changes.

Temporary layer and queued image copies follow existing job retention and cleanup. Reusable profile images are removed with plugin data only when **Remove plugin data on uninstall** is enabled.

A complete, production-grade standalone WordPress plugin for securely splitting and extracting pages from PDF documents locally on the server using the `qpdf` binary and an asynchronous worker queue.

## Purpose & Privacy

Olama PDF Tools processes PDF documents locally by default. **Only when an administrator connects Google Drive and a completed book is synchronized are selected final lesson PDFs and manifests sent to Google Drive.** Passwords, source PDFs, OAuth secrets, and temporary processing files are not uploaded by this V1 integration.

---

## Features

- **Split Every Page**: Generates one separate PDF document per page.
- **Split by Page Groups**: Splits into custom comma-separated page chunks (e.g., `1-3, 4-7, 8-10`).
- **Extract Selected Pages**: Re-assembles specific pages in order into a single PDF (e.g., `1, 3, 5-8`).
- **Split into Fixed-Size Groups**: Splits pages into groups of a specific size (e.g., every 5 pages).
- **Password-Protected PDFs**: Secure temporary password transport (deleted immediately after execution).
- **Secure Storage**: All source, staging, output, and package files are stored outside the public uploads directory.
- **Diagnostics & Self-Test**: Comprehensive administrator checks and self-tests.
- **Split Books**: Persistently maps an Olama School curriculum book to academic units and lessons, then creates one protected PDF per included row.
- **Book Projects**: Saves academic snapshots, ranges, exclusions, custom content rows, source integrity metadata, and processing history for later continuation.
- **Arabic-safe output**: Unicode-aware filenames, unit folders, JSON, and UTF-8 CSV manifests with a BOM for reliable Arabic spreadsheet import.

---

## Architecture & Background Processing

```text
Secure PDF upload
    ↓
Initial validation and page inspection (UploadService)
    ↓
Persistent job created with queued status (JobRepository)
    ↓
Background job dispatched through Action Scheduler (JobDispatcher)
    ↓
Worker acquires an atomic job lock (JobLock)
    ↓
QPDF processing (QpdfRunner & QpdfCommandBuilder)
    ↓
Atomic output publication
    ↓
ZIP creation and validation (ZipService)
    ↓
Job marked completed
    ↓
Browser retrieves status through authenticated polling (StatusController)
```

The browser request terminates immediately after queueing. Background execution is handled by Action Scheduler and continues if the user closes the tab, logs out, or navigates away.

## Split Books workflow

1. Open **PDF Tools → Split Books** and upload a PDF.
2. Select academic year, semester, grade, and subject. Values are read from the public Olama School academic APIs; the plugin does not maintain a second curriculum.
3. Map PDF start/end pages to the loaded unit and lesson rows. End-page-only mode, automatic next-start, bulk paste, exclusions, custom rows, previews, and printed-page offsets are supported.
4. Save and validate. Overlaps, duplicate ranges, incomplete/out-of-bounds ranges, gaps, sequence issues, boundary coverage, and required lessons are checked according to administrator policy.
5. Queue processing. A mapping/version/hash snapshot is processed asynchronously with a single-worker lock. Every output is reopened with QPDF and page-count checked before manifests and the ZIP are published.

Projects and sources are private and user-scoped. The **Book Projects** screen supports search, academic/status filters, pagination, continuation, processing, downloads, source replacement, duplication, archive, and deletion.

### Filename template and ZIP layout

The default template is `{number}-{grade}-{subject}-{unit_name}-{lesson_name}`. `{number}` is mandatory; slashes, traversal, unsupported placeholders, unsafe characters, reserved device names, duplicate names, and excessive byte lengths are handled safely. Numbering is consecutive across included outputs, including across units.

```text
Grade - Subject - Semester/
├── 01-Unit Name/
│   ├── 001-Grade-Subject-Unit-Lesson.pdf
│   └── 002-Grade-Subject-Unit-Lesson.pdf
├── manifest.csv
└── manifest.json
```

CSV uses UTF-8 with a BOM because common spreadsheet applications otherwise mis-detect Arabic CSV text. JSON is emitted with unescaped Unicode. Neither manifest contains server paths, database IDs, users, nonces, commands, or secrets.

---

## Installation & Requirements

### Server Requirements
- **WordPress**: 6.4 or newer.
- **PHP**: 8.0 or newer.
- **QPDF**: Server-installed QPDF command line binary.
- **PHP ZIP Extension**: Required for ZIP compilation.

### Linux Package Installation
If binary or capabilities are missing, run the following commands on your Ubuntu/Debian server:
```bash
sudo apt update
sudo apt install qpdf php-zip
sudo systemctl restart php8.2-fpm
```
*(Make sure to adjust the php-fpm service name to match the PHP version running on your webserver).*

### Nginx Upload Configuration
If large uploads fail before reaching WordPress, edit your Nginx site configuration file (typically in `/etc/nginx/sites-available/`):
```nginx
# Add inside your HTTP or server block
client_max_body_size 100M;
```
Reload Nginx:
```bash
sudo systemctl reload nginx
```

---

## Settings & Security Model

Administrators can configure parameters under **Settings & Diagnostics**:
- **QPDF Binary Path**: Absolute path overrides if not in system `$PATH`.
- **Max Upload Size (MB)**: Limits large files.
- **Max Page Count**: Rejects documents exceeding limits (e.g. 2000 pages).
- **Max Output Files**: Caps execution limit (e.g. 500 files).
- **Worker Timeout**: Configures limits for `proc_open` execution.
- **File Retention (minutes)**: Scheduled cleanup for expired outputs.
- **History Retention (days)**: Keeps metadata database records.
- **Uninstall cleanup option**: If enabled, removes tables, settings, and directories on deletion.
- **Split Books controls**: Source/output retention, filename template, unit folders, overlap/duplicate policy, required lessons, custom rows, manifest formats, printed-page offset, and project row limits.

The effective upload ceiling is the lowest of the plugin limit, PHP `upload_max_filesize`, and PHP `post_max_size` (and may be lower if the web server imposes its own request limit). The UI reports the effective WordPress/PHP ceiling before sending a file. A plugin cannot raise a web-server or PHP request limit after a request has already been rejected.

### Path Containment Safety
The plugin uses a dedicated `TemporaryStorage` resolver that performs canonical realpath verification, ensuring no file read, write, or delete operation wanders outside the job sandboxed folders. This fully blocks directory traversal and symbolic link bypass attacks.

---

## Testing

To run the unit test suite, navigate to the plugin directory and run:
```bash
vendor/bin/phpunit
```
This tests the generic split workflow plus academic hierarchy validation, mapping rules, printed-page conversion, Unicode/Arabic filename generation, duplicate naming, project lifecycle transitions, storage containment, secrets, and QPDF command construction.

## Persistence and cleanup

Version 2.0 creates `{prefix}olama_pdf_book_projects` and `{prefix}olama_pdf_book_mappings` through `dbDelta`. Original academic IDs and display-name snapshots are stored so historical projects stay understandable if curriculum labels later change. Draft and completed sources have separate retention windows; generated outputs use an hours-based expiry; previews expire after one hour. Active jobs are never source-cleaned. Project deletion removes private source/previews and generated files, while uninstall removes data only when the administrator enabled that option.
