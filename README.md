# Campion Integration (local_campion)

## Summary

Connects a Moodle™ site to Campion Education: Campion provisions learners and their
digital resource subscriptions over a REST API, and learners sign in with their Campion
account and open their Campion resources from Moodle.

## Description

Campion Education supplies print and digital learning resources to Australian schools. This
plugin is the Moodle side of that connection:

- **Provisioning API.** Campion's platform calls `local/campion/api.php` to create, update and
  remove learner records and their product subscriptions (by ISBN), scoped by the school's
  ACARA ID so campuses that share a name stay apart.
- **Single sign-on.** A "Log in with Campion" option on the Moodle login page, Campion-started
  sign-in, and a resource launch from inside Moodle, all using OAuth 2.0 / OpenID Connect with
  signed, expiring, single-use tokens.
- **My Campion resources.** Learners see the resources they are subscribed to and open them
  with one click.
- **Integration Manager.** Administrators register products, see provisioned users and
  subscriptions, and read an activity log of every sign-in and API call.
- **Demo mode.** Try sign-in and resource launch without a Campion account (see below).

- **Component:** `local_campion` (installs to `local/campion`)
- **Requires:** Moodle 4.0 or later, tested on 4.4 to 5.3
- **Licence:** GNU GPL v3 or later
- **Documentation:** https://lms-labs.com/docs/campion-integration
- **Issues:** https://github.com/lmshostingservices/moodle-local_campion/issues

### What you need

- A Campion Education account for your school, which gives you the OAuth client ID and secret
  and the provisioning API key. Contact Campion Education to set this up.
- An LMS Labs licence for this plugin. The plugin checks it with lms-labs.com using the site ID
  and API key from the LMS Labs settings plugin (`local_aiconfig`). Sending the site ID and API
  key is the only data that goes to lms-labs.com; no user data is sent there.

Campion is a trademark of its owner. This plugin is made by LMS Labs and is not an official
Campion Education product. Moodle™ is a registered trademark of Moodle Pty Ltd.

---

## Demo mode

Demo mode lets an administrator, or a Moodle Marketplace reviewer, try the whole sign-in and
resource launch flow without a Campion account.

1. Go to **Site administration → Plugins → Local plugins → Campion Integration**, tick
   **Demo mode** and **Create Moodle accounts on first SSO login**, and save.
2. Open **Campion Integration Manager** and press **Add demo data**. This adds three demo
   products, three provisioned users at `example.com` and their subscriptions.
3. Log out, and on the login page choose **Log in with Campion**. A demo sign-in page on your
   own site stands in for Campion. Pick a demo user.
4. You arrive at **My Campion resources**, signed in as that user, with their subscriptions.

The demo page issues a token signed the same way Campion signs one, and `sso.php` checks it
with the same signature, expiry, replay and nonce checks. Only addresses at `example.com`,
`example.org` and `example.net` (reserved for examples, so no real person has one) can sign in
this way, and demo tokens are refused as soon as demo mode is off. Leave demo mode off on a
live site. A real client secret, once entered, is always used instead of the demo one.

The provisioning API can be tried at the same time: set a **Provisioning API key** and send
`{"action":"Ping"}` to `local/campion/api.php` with the `X-Campion-API-Key` header.

---

## Installation

Install to `local/campion` and run the Moodle upgrade. Then configure the plugin at
**Site administration → Plugins → Local plugins → Campion Integration**.

---

## Settings

| Setting | Key | Purpose |
|---|---|---|
| Enable integration | `enabled` | Master switch. When off, the API returns `503` and SSO is disabled. |
| Provisioning API key | `provision_api_key` | Shared secret for the provisioning API, sent as the `X-Campion-API-Key` header. |
| Campion IAM URL | `iam_url` | Base URL of the Campion identity service used for the OAuth 2.0 code exchange. |
| OAuth client ID | `client_id` | Client identifier issued by Campion. |
| OAuth client secret | `client_secret` | Client secret issued by Campion. Also used to verify SSO token signatures. |
| Allowed ACARA IDs | `allowed_acara_ids` | ACARA IDs this site may provision for, one per line or comma separated. Blank accepts any. |
| Validate ISBNs | `validate_isbn` | Reject subscriptions failing ISBN check-digit validation when no product catalogue is loaded. Default on. |
| Show "Log in with Campion" on the login page | `show_login_button` | Add a Campion sign-in option to the Moodle login page. Default on; appears only once the OAuth client ID, secret and IAM URL are all set. |
| Create Moodle accounts on first SSO login | `sso_autocreate` | Create a Moodle account for a verified SSO user who does not have one. Default **off**. |
| Default ACARA ID | `acara_id` | Fallback ACARA ID for single-campus sites, used when a call supplies none. |

---

## Provisioning API

```
POST /local/campion/api.php
Content-Type: application/json
X-Campion-API-Key: <provisioning API key>
```

Send the body as **UTF-8**, and set `Content-Length` to the number of **bytes**, not
characters. A multi-byte character such as a typographic quote is 3 bytes but 1 character; a
mismatch causes the web server to reject the request with a `400` before Moodle sees it.

Field and action names are matched case-insensitively. Accepted aliases: `surname` /
`lastName`, `yearLevel` / `year`, `subscriptionPeriod` / `period`, `isbn` / `ISBN`.

### Actions

| Action | Purpose |
|---|---|
| `Ping` | Connectivity and payload diagnostic. Touches no data. |
| `CreateUser` | Create a Campion user record, or update it if the email already exists. |
| `UpdateUser` | Update a user. Creates the record if absent. Supports `newEmail`. |
| `GetUser` | Return a user and their active subscriptions. |
| `DeleteUser` | Remove a user and their subscriptions. |
| `CreateSubscription` | Subscribe a user to a product by ISBN. |
| `EditSubscription` | Change period, status or chargeable flag on an existing subscription. |
| `DeleteSubscription` | Remove a subscription. |
| `GetProduct` | Look up a single product by ISBN. |
| `GetActiveProducts` | List products with active subscriptions. |

### ACARA ID

Campuses of the same school frequently share an identical school name, so `school` alone
cannot identify one. Send `acaraId` with every user:

```json
{
  "action":    "CreateUser",
  "email":     "student@example.edu.au",
  "acaraId":   "12345",
  "school":    "St Example College — North Campus",
  "firstName": "Tony",
  "surname":   "Ambro",
  "yearLevel": "10",
  "role":      "student"
}
```

Resolved in this order, first match winning:

1. an explicit `acaraId` — also accepted as `AcaraId`, `ACARAID`, `acara_id`, `schoolId`;
2. the value of `school`, if it consists only of digits;
3. the site-level **Default ACARA ID** setting.

**Validation.** If **Allowed ACARA IDs** is configured, `CreateUser` and `UpdateUser` reject
any ACARA ID outside that list with `422`, and the response names the permitted IDs. If the
setting is blank, any ACARA ID is accepted.

`GetUser` scopes lookups by ACARA ID when one is supplied. `DeleteUser` returns `409` and
deletes nothing if the stored ACARA ID differs. A changed ACARA ID is recorded in the activity
log as a `campus_change` event.

### ISBN validation

`CreateSubscription` validates the ISBN before creating anything:

1. **The product catalogue is authoritative.** If the ISBN exists in `local_campion_products`
   the subscription proceeds, whatever the value's shape — this covers Campion's internal
   product codes, which are catalogue entries but not ISBNs.
2. **Unknown ISBN with a catalogue loaded** returns `422`, naming the catalogue size.
3. **No catalogue loaded** falls back to validating the ISBN-13 or ISBN-10 check digit, so a
   part-configured site is not locked out. Governed by the **Validate ISBNs** setting.

```json
{
  "action":             "CreateSubscription",
  "email":              "student@example.edu.au",
  "isbn":               "9780140328721",
  "subscriptionPeriod": "2027",
  "chargeable":         false
}
```

### Ping

`{"action":"Ping"}` reports what the server received — content type, declared versus actual
body length, whether the body parsed, and the field *names* present (never their values):

```json
{
  "success": true,
  "content_length": { "declared_by_client": 165, "bytes_received": 169, "match": false },
  "body_parsed": true,
  "fields_received": ["action", "email", "school"]
}
```

A `match` of `false` means the client's `Content-Length` disagrees with the bytes that
arrived. Fix that before debugging anything else.

### Response codes

| Code | Meaning |
|---|---|
| `200` | Success. Body contains `"success": true`. |
| `400` | Malformed request — missing required field, or a body that could not be parsed. The response includes the JSON parse error and byte counts. |
| `401` | Missing or incorrect API key. |
| `404` | User or product not found. |
| `409` | Campus mismatch — the record belongs to a different ACARA ID. Nothing was changed. |
| `422` | Validation failure — unknown ACARA ID, or unknown or invalid ISBN. |
| `503` | Integration disabled in plugin settings. |

---

## Single sign-on

Three entry points, all returning to the same callback:

- **From the Moodle login page** — `local/campion/login.php`. A visitor who goes straight to
  Moodle and is not signed in sees a **Log in with Campion** option on the login form, and is
  sent to Campion IAM to authenticate. No `login_hint` is sent, because the visitor is
  anonymous at that point, so Campion prompts for credentials. Where the visitor was
  originally headed is remembered and they are returned there after login rather than to the
  dashboard.
- **From inside Moodle** — `local/campion/launch.php` redirects an already-signed-in Moodle
  user out to Campion, passing their email as a `login_hint`. This is the resource-launch
  path, not a login path: it requires an existing Moodle session.
- **From Campion** — Campion posts to `local/campion/sso.php` with a signed token, or with an
  OAuth 2.0 authorisation code that is exchanged for one.

Moodle builds the "Log in using your account on:" list on its login page from `auth` plugins
only, so a `local` plugin is never asked for one. The option is therefore contributed through
the standard output hook, using core's own login-button classes so it inherits whatever the
site theme does with native providers. It can be turned off in the plugin settings.

Tokens are verified for signature (HMAC-SHA256 against the OAuth client secret), expiry and
replay before any session is established. On a flow this site started, the `state` token is
also verified and consumed; flows Campion starts legitimately carry no prior session state and
rely on the signature alone.

Because an absent `state` is read as a Campion-initiated flow, the `state` must actually reach
the session for that check to mean anything. Both outbound entry points therefore write it
**before** the licence check, which closes the session for writing — a write after that point
is silently discarded and the verification would pass without ever being performed.

### Accounts

**The provisioning API does not create Moodle accounts.** `CreateUser` records a Campion
entitlement against an email address and links it to an existing Moodle user if one is found.
Users are expected to arrive through SSO, where the signed token is the authentication — there
is no password and nothing is emailed.

If the site relies on Campion to provision users outright, enable **Create Moodle accounts on
first SSO login**. A verified SSO user without a Moodle account then has one created, and name
fields are taken from the token's name claims where present. With the setting off, SSO for an
unknown user fails with `sso_user_not_found`.

Accounts created this way use Moodle's `manual` authentication with a 32-character random
password that is never stored or disclosed, so the account cannot be signed into with a
password anyone knows, and in normal use it is reached only through Campion SSO.

One caveat worth being explicit about: if the site has Moodle's forgot-password flow enabled,
the holder of the email address can reset that password and sign in directly, bypassing
Campion. That is usually harmless — they are a legitimate user of the site either way — but if
the site must be strictly SSO-only, disable password reset for manual accounts at
**Site administration → Plugins → Authentication → Manage authentication**. Moodle's `nologin`
method is not an alternative: core treats such accounts as suspended, and login fails.

---

## Privacy

The plugin stores user email, name, school, ACARA ID, year level, role, subscription records
and an activity log (with the IP address of each request). All are declared through Moodle's
privacy API in `classes/privacy/provider.php` and are exported and deleted through the standard
privacy subsystem.

Outside services:

- **Campion Education's sign-in service** receives the user's email address as a sign-in hint
  when they choose "Log in with Campion" or launch a resource. This is declared in the privacy
  API. In demo mode nothing is sent to Campion.
- **lms-labs.com** receives this site's LMS Labs site ID and API key to check the plugin
  licence. No user data is sent.
