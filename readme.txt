=== Taloscan Site Guardian ===
Contributors: taloscan
Tags: monitoring, accessibility, woocommerce, security, seo
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Monitor WordPress & WooCommerce for accessibility, SEO breakage, SSL/security, email blacklists, and checkout health.

== Description ==

Taloscan Site Guardian connects your WordPress or WooCommerce site to your Taloscan Cloud dashboard (https://taloscan.com) so agencies and store owners catch silent issues before customers do:

* **WooCommerce Cart & Checkout Health**: Verifies Cart and Checkout pages are live and monitors plugin updates.
* **ADA / WCAG Accessibility Checks**: Flags missing image alt text, unlabeled form fields, and zoom locks.
* **SEO-Breakage & Broken Link Guard**: Alerts if an update introduces `noindex`, `robots.txt` blocks, or 404 broken links.
* **Security & SSL Hygiene**: Tracks SSL certificate expiry, security headers, and exposed files.
* **Email Deliverability & Blacklists**: Verifies MX, SPF, DMARC, and checks public DNSBL spam blacklists.

== Installation ==

1. Upload the `taloscan-guardian` folder to `/wp-content/plugins/`.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Go to **Tools -> Taloscan Guardian**, paste your Workspace API Key from `https://taloscan.com/wordpress_plugin`, and click **Save & Sync**.
