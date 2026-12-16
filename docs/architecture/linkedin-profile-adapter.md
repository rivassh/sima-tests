# LinkedIn profile JSON adapter

## Scope

`LinkedInProfileJsonAdapter` accepts an operator-provided profile JSON array and
returns a normalized preview. It does not make HTTP requests, read browser
storage, consume session credentials, or write to the database. A preview is
always marked as requiring human approval.

The adapter is separate from the existing `CandidateSourceFactory` mappings.
It does not replace or change `JobVisionSource` or the existing
`PublicProfileSource` behavior.

## HAR reconnaissance

A HAR may be reviewed once by an authorized developer as a temporary
development aid to understand the request/response shape and choose a
supported implementation approach. It is not a product input or recurring
workflow. Do not replay captured requests or use cookies, tokens, or
authorization headers. Do not automate access to private endpoints or bypass
provider controls. Never add real HAR content, session secrets, or profile
payloads to Git, fixtures, logs, tickets, or persistent application storage.

No LinkedIn HAR schema has been verified by this adapter implementation. Its
field aliases are intentionally limited to documented generic profile JSON
shapes and synthetic tests; they must be reconciled with an approved,
redacted schema before claiming compatibility with a specific export.

## Current preview contract

Input may be a profile object directly or nested under `profile`. Supported
fields include:

| Normalized field | Accepted input keys |
|---|---|
| `full_name` | `fullName`, `full_name`, `name`, or first/last-name pairs |
| `headline` | `headline`, `occupation`, `title` |
| `location` | `location`, `locationName`, `geoLocationName`, `geographicLocationName` |
| `profile_url` | LinkedIn profile URL fields only; query and fragment are discarded |
| `skills` | `skills`, `skillList` |
| `experience` | `experience`, `work_history`, `positions` |
| `education` | `education`, `education_history` |

Only fields found in the input are mapped. Missing fields remain empty; the
adapter does not infer a profile, title, skill, experience, or education.
Email addresses and phone-like values are redacted from mapped text. Contact
fields, unrelated JSON keys, raw payloads, cookies, and tokens are never
included in the preview. The `provenance` map identifies the input field used
for each normalized field.

Example:

```php
$preview = app(LinkedInProfileJsonAdapter::class)->preview([
    'full_name' => 'Synthetic Example',
    'headline' => 'Software Engineer',
    'profile_url' => 'https://www.linkedin.com/in/synthetic-example',
    'skills' => [['name' => 'PHP']],
]);
```

The result is a preview only. Persistence, authenticated approval, deletion,
and retention are separate work and must not be inferred from this adapter.

## Validation

Run the isolated unit test without starting Docker or making network requests:

```sh
vendor/bin/phpunit tests/Unit/LinkedInProfileJsonAdapterTest.php
```

Fixtures use synthetic profiles only. The test also checks that the current
JobVision source factory mapping and normalizer remain unchanged.
