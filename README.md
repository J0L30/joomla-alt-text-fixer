# Alt Text Fixer for Joomla

Finds images with missing, weak, or copied alt text in your articles and Custom modules, fills in the easy ones with one click, and lets you undo every change.

Suggestions come in English, French, or Arabic and are built only from what is already on your site: the figure caption, the image title, the nearest heading, a readable file name, or the article/module title. When there is no honest context, nothing is suggested.

## Download, updates, support

- **Download:** https://j0l30.github.io/joomla-alt-text-fixer/ (latest: [pkg_lycoraxalt-1.0.1.zip](https://j0l30.github.io/joomla-alt-text-fixer/download/pkg_lycoraxalt-1.0.1.zip), checksums in [SHA256SUMS.txt](https://j0l30.github.io/joomla-alt-text-fixer/download/SHA256SUMS.txt))
- **Updates:** Joomla finds new versions on its own through the update server https://j0l30.github.io/joomla-alt-text-fixer/updates/pkg_lycoraxalt.xml (System → Update → Extensions).
- **Support:** questions and bug reports in [GitHub Issues](https://github.com/J0L30/joomla-alt-text-fixer/issues).
- **Security:** please report vulnerabilities privately, see [SECURITY.md](SECURITY.md).

## What it does

- **Scan**: checks every image in articles (intro and full text) and Custom modules. Flags missing alt text, alt text that is a file or camera name (`IMG_1234`, `WhatsApp Image ...`), generic words ("image", "photo"), "Image of..." prefixes, alt text that is too long, and the same alt text reused on many images. Gives a score out of 100.
- **Fix all**: writes alt text only where it is missing, empty, or a file/camera name. Everything else is listed for you to review by hand. Images marked decorative (`role="presentation"` or `aria-hidden="true"`) are never touched.
- **Undo**: puts back the exact original `<img>` tag for every image it changed, even after you edited the article in between (only the alt attribute is restored).
- **SEO extras** (optional system plugin): serves `/llms.txt` and `/lycoraxalt-image-sitemap.xml` built from your published, public articles.

## Requirements

- Joomla 4.4 or later (tested on Joomla 5.4.12)
- PHP 8.1 or later (tested on PHP 8.4)
- MySQL/MariaDB or PostgreSQL (tested on MariaDB 11.8)

## Install

1. Download [`pkg_lycoraxalt-1.0.1.zip`](https://j0l30.github.io/joomla-alt-text-fixer/download/pkg_lycoraxalt-1.0.1.zip).
2. In the Joomla administrator go to **System → Install → Extensions** and upload the zip.
   Or from the command line: `php cli/joomla.php extension:install --path=/path/to/pkg_lycoraxalt-1.0.1.zip`
3. Open **Components → Alt Text Fixer**, press **Scan**, review, then **Fix all** if you agree.

The package installs the component and the **System - Alt Text Fixer** plugin, and turns the plugin on.

## /llms.txt and the image sitemap on Apache

With the default Joomla `.htaccess`, requests ending in `.txt` or `.xml` never reach Joomla, so they work at `index.php/llms.txt` and `index.php/lycoraxalt-image-sitemap.xml` only. To serve them at the site root, add these lines to `.htaccess` just above `## Begin - Joomla! core SEF Section.`:

```apache
## Alt Text Fixer: let Joomla answer /llms.txt and the image sitemap
RewriteCond %{REQUEST_FILENAME} !-f
RewriteRule ^(llms\.txt|lycoraxalt-image-sitemap\.xml)$ index.php [L]
```

The `!-f` line means a real `llms.txt` file you already have always wins. On Nginx, send those two paths to `index.php` the same way.

Both files are not served when the site is offline, when the global Robots setting contains `noindex`, or when **SEO extras** is switched off in the component Options. They carry an `X-Robots-Tag: noindex` header and are cached for up to 12 hours (cleared when you save, delete, or publish/unpublish content).

## Privacy & Security

- **Fully local.** All scanning and suggestions run on your own server. No AI service, no API key.
- **No outgoing requests from the extension.** Its own code never contacts another server: no analytics, no fonts or scripts from a CDN. Joomla's built-in updater checks the public update file on GitHub Pages (https://j0l30.github.io/joomla-alt-text-fixer/updates/pkg_lycoraxalt.xml) like it does for any extension with an update server; you can turn that off under System → Update Sites.
- **No telemetry.** Nothing about your site or visitors is collected or sent anywhere.
- **What becomes public:** only if SEO extras is on, `/llms.txt` and the image sitemap list titles, links, and image addresses of articles that are already published and public. Switch it off in Options and both stop at once.
- **Access control:** every action needs the `core.manage` permission on the component. Article results are only scanned and shown to users who may also open the Articles manager (`core.manage` on `com_content`), module results only to those who may open the Modules manager. Writing also needs the edit permission (or edit own) on each article or module, and items checked out by another user are skipped.
- **CSRF:** Scan, Fix all and Undo are POST-only and check Joomla's form token.
- **Database:** every query goes through Joomla's query builder with bound parameters or quoted values.
- **Errors:** batch failures return a generic message, so database details are not shown in the browser.
- **Responses:** the batch answers are JSON with `X-Content-Type-Options: nosniff` and `Cache-Control: no-store`. `/llms.txt` and the sitemap send `nosniff`, `X-Robots-Tag: noindex` and `Vary: Host`.
- **Host header:** the cached `/llms.txt` and sitemap hold no host name; the site address is added when each request is answered, and requests with a malformed `Host` header are not answered by the extension. Set `$live_site` in `configuration.php` (or let your web server reject unknown host names) so links always use your real domain.
- **Uninstall:** removes both of its tables (`#__lycoraxalt_items`, `#__lycoraxalt_originals`) and its cached files. Alt text already written into your articles stays; run Undo before uninstalling if you want the originals back.

## Known trade-off

Fix all and Undo write the article and module HTML directly. They do **not** change the article's modified date and do **not** create a version history entry. This keeps a bulk fix from flooding your version history, but it also means the change will not show there. Undo inside this extension is the way to roll back.

## Languages

Interface and suggestions: English (en-GB), French (fr-FR), Arabic (ar-AA). The suggestion language follows the site and each item's language by default; you can force one language or let each image follow its own title (Options → Suggestion language).

## For developers

- `php tests/run-tests.php` runs the logic tests (no Joomla needed).
- `php tools/jed-check.php` checks GPL headers, `_JEXEC` guards, manifest licenses, and forbidden functions.
- `python3 tools/lang.py` regenerates all language files from one table.
- `sh tools/build.sh` builds the three zips into `dist/` with SHA-256 sums.

## License

GNU General Public License version 2 or later. See `LICENSE.txt`.

Made with love by Youssef Ferri, Lycorax Technologies
