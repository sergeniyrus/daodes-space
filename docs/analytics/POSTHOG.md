# PostHog analytics

DAODES uses the EU PostHog project for consent-gated web analytics, account lifecycle events and sanitized server-error signals. DESChat mobile uses the same project and numeric DAODES user IDs.

## Environment

Set these values in the production `.env` and in the local DESChat build environment:

```dotenv
POSTHOG_PROJECT_TOKEN=
POSTHOG_HOST=https://eu.i.posthog.com
```

The project token is a public ingestion key. Do not put personal API keys or service credentials in the client.

After changing Laravel environment values, clear cached configuration:

```bash
php artisan config:clear
```

## Consent and privacy

- Web PostHog initialization occurs only when the existing `cookie_consent=accepted` cookie is present.
- The cookie banner notifies the analytics loader after the visitor accepts or rejects.
- Web pageviews omit query strings and URL fragments.
- Autocapture and Session Replay are disabled.
- GeoIP enrichment is disabled for client and server events.
- Server events are sent only after cookie consent and only with allowlisted properties.
- User identity is the existing numeric DAODES user ID; no name, email, password, message, attachment, seed, private key or transcript content is sent.
- Server exceptions are represented by exception class, route name, HTTP status, file basename and line number. Raw exception messages and stack traces are not sent.

## Web events

- `signed_up`: account creation after Seed v2 setup completes.
- `logged_in`: successful password or QR login.
- `logged_out`: successful logout request.
- `server_exception`: sanitized server-side 5xx exception metadata.
- `deschat_apk_download_started`: consented click on the Android APK download link.

## Mobile events

DESChat mobile captures signup/login/logout, device setup, messaging, conversations, contacts, stories, QR approval and calls only after the user opts in on the registration screen or under **Settings → Privacy → Usage analytics**. The setting is off by default and stored locally in SecureStore. Events are pseudonymous, not anonymous: they use the numeric DAODES account ID and contain no name or email address. The mobile SDK redacts exception messages, disables console capture and Session Replay, and identifies users only by numeric account ID.

## Dashboard

[DAODES Analytics basics](https://eu.posthog.com/project/418815/dashboard/1258555)
