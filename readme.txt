=== PaySuite for GiveWP ===
Tags: givewp, donations, mpesa, emola, mozambique
Requires at least: 6.0
Requires PHP: 7.4
Requires Plugins: give
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept GiveWP donations in Mozambican Metical (MZN) through PaySuite.

== Description ==

Adds PaySuite as a payment gateway in GiveWP. Donors are redirected to the PaySuite checkout (M-Pesa, e-Mola, Mkesh, card and reference). A donation is completed only after PaySuite confirms the payment and the signature, reference, amount and currency are validated.

Requires a PaySuite company account. Refunds are not supported yet.

== External services ==

This plugin connects to the PaySuite API (https://paysuite.tech) to process donations.

When a donor chooses PaySuite, it sends the donation amount, a payment reference, the donation ID, your site's return and webhook URLs, and the donor's name, email and phone number (when available). It also queries PaySuite later to check the status of unconfirmed payments.

Service documentation: https://paysuite.tech/docs

== Installation ==

1. Install and activate GiveWP, then this plugin.
2. Set the GiveWP currency to Mozambican Metical (MZN).
3. Go to Donations > Settings > Payment Gateways > PaySuite and enter your API token and webhook secret.
4. Enable PaySuite under Payment Gateways > Gateways.

== Changelog ==

= 1.2.0 =
* Validate amount and currency before completing a donation.
* Handle failed, cancelled, expired and unconfirmed payments.
* Send `webhook_url` instead of the deprecated `callback_url`.
* Stop logging donor data and showing internal errors to donors.
* English source strings and Portuguese translation.
