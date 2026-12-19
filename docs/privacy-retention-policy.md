# Privacy, retention & disposal policy (task-wbs-054)

## Scope

Candidate/profile data collected from external sources (JobVision, LinkedIn
public profiles), screening results, chat history, and HR documents.

## Lawful basis & consent

- External profiles are processed under legitimate interest (talent sourcing
  for roles the candidate applied to or publicly expressed interest in).
- Candidates may opt out; opt-out requests delete the ATS row within
  `consent.opt_out_honour_days` (7 days, `config/retention.php`).
- No contact details are exposed via chat tools (`CandidatesTool` returns
  no email/phone); approved-fields filtering (task-wbs-016) prevents
  model-driven extraction of unapproved fields.

## Retention periods (`config/retention.php`)

| Data | Period | Disposal |
|---|---|---|
| Archived/rejected candidate rows | 365 days from last update | Hard delete via `candidates:purge-expired --execute` |
| `raw_profile` payloads (external raw data) | 180 days | Strip payload, keep normalized row |
| Screening results | 365 days | Delete (see config) |
| Chat history | 180 days | Delete |
| HR documents | Indefinite (`null`) | Manual review before disposal |

## Disposal

`php artisan candidates:purge-expired` is dry-run by default and reports
counts; `--execute` applies deletions. Schedule it after backup/approval.
Deletion is hard delete (no soft-delete restore); expired-row backups, if
required, must be taken outside the application database first.

## Alignment notes

- Data minimization: normalization (task-wbs-020/053) keeps only contract
  fields; raw payloads expire faster than normalized rows.
- Cross-source dedup (task-wbs-053) merges profiles instead of duplicating
  personal data across sources.
- Secrets/credentials are never stored in candidate data; JobVision tokens
  live in the token repository, not in profiles.
