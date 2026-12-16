# External Source Data I/O Contracts

This document defines the input and output contracts between SIMA and external talent/job data sources. It covers request schemas, authentication, response normalization, storage schemas, error handling, and validation rules.

## Table of Contents

1. [Overview](#overview)
2. [Source Authority Hierarchy](#source-authority-hierarchy)
3. [JobVision Contracts](#jobvision-contracts)
4. [LinkedIn Contracts](#linkedin-contracts)
5. [Jobinja Contracts](#jobinja-contracts)
6. [Data Flow Pipeline](#data-flow-pipeline)
7. [Storage Schemas](#storage-schemas)
8. [Error Handling Contracts](#error-handling-contracts)
9. [Authentication Contracts](#authentication-contracts)
10. [Validation Rules](#validation-rules)

## Overview

SIMA integrates with multiple external sources to collect job posts and candidate profiles. Each source has:

- **Input contract**: How SIMA requests data from the source (endpoint, method, parameters, authentication)
- **Output contract**: How SIMA normalizes and stores the data (canonical schema, upsert key, validation)
- **Error contract**: How failures are detected, logged, and recovered

All external data flows through a crawler client → normalizer → collection service → database pipeline.

## Source Authority Hierarchy

| Tier | Weight | Sources | Description |
|------|--------|---------|-------------|
| 1 | 1.0 | Official registries, government portals, corporate registries | Highest authority |
| 2 | 0.8 | LinkedIn, GitHub, technical documentation | Professional/technical |
| 3 | 0.4 | Social media, forums, blogs | Public/social |
| 4 | 0.1 | Error pages, incomplete caches, spam | Noise (auto-filtered) |

## JobVision Contracts

### Input Contract

**Endpoint**: `POST {base_url}/{endpoint}`  
**Default base URL**: `https://employerapi.jobvision.ir`  
**Default endpoint**: `api/v1.0/JobPost/GetListOfJobPosts`  
**Method**: `POST`  
**Content-Type**: `application/json`

#### Request Payload

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `statusId` | integer | Yes | Filter by post status (`-1` = all statuses) |
| `keyword` | string | Yes | Search keyword (empty string for no filter) |
| `pageNumber` | integer | Yes | 1-based page number |
| `pageSize` | integer | Yes | Page size (default 20, max 100) |

#### Authentication

- Bearer token from `JOBVISION_AUTH_TOKEN` config or Laravel cache
- Token repository: `CacheJobVisionTokenRepository` (Redis-backed)
- On HTTP 401/403: invalidate cached token, retry once with replacement token
- Token expiry verified via JWT `exp` claim before use

### Output Contract

#### Raw API Response

The API returns a paged list of job posts with fields varying by provider version. Raw responses are not stored directly.

#### Normalized Schema (stored in `job_posts`)

| Field | Type | Nullable | Description |
|-------|------|----------|-------------|
| `external_id` | string | Yes | Unique job post ID from source |
| `source` | string | No | Source key (`jobvision`) |
| `title` | string | No | Job post title |
| `company` | string | Yes | Hiring company name |
| `location` | string | Yes | Job location |
| `description` | text | Yes | Full job description |
| `skills` | string | Yes | Comma-separated or JSON skills list |
| `experience` | string | Yes | Experience requirement |
| `employment_type` | string | Yes | Full-time, part-time, contract, etc. |
| `status` | string | Yes | `active`, `closed`, or `draft` |
| `published_at` | timestamp | Yes | Publication date |
| `content_hash` | string | Yes | Hash for change detection |
| `payload` | JSON | Yes | Full raw payload for audit |

#### Upsert Key

Rows are upserted by `(external_id, source)`. Existing rows are updated; new rows are inserted. No deletion of rows absent from later API responses.

## LinkedIn Contracts

### Input Contract

**Client**: `LinkedInSDUIClient`  
**Protocol**: HTTPS REST  
**Authentication**: `li_at` cookie from browser session

### Output Contract

Candidate profile data normalized to SIMA's candidate schema. See Storage Schemas below.

### Notes

- `li_at` cookie must never be committed to version control
- Set locally in `.env` or secret manager
- Profile enrichment is optional; SIMA functions without LinkedIn integration

## Jobinja Contracts

### Input Contract

**Crawler**: `JobinjaCrawler`  
**Endpoint**: `https://jobinja.ir/api/candidates`  
**Method**: `GET`  
**Parameters**: `q` (search query), optional location and skills

### Output Contract

| Field | Type | Description |
|-------|------|-------------|
| `candidates` | array | List of candidate profiles from API response |

### Notes

- Default query: `mechanical engineer`
- Default location: `Tehran`
- Max retries: 3
- Timeout: 30 seconds

## Data Flow Pipeline

```
┌─────────────┐     ┌──────────────┐     ┌─────────────────┐     ┌─────────────┐
│ External    │────▶│ Crawler      │────▶│ Normalizer      │────▶│ Collection  │
│ API         │     │ Client       │     │                 │     │ Service     │
└─────────────┘     └──────────────┘     └─────────────────┘     └─────────────┘
                                                                      │
                                                                      ▼
                                                           ┌─────────────────┐
                                                           │ PostgreSQL      │
                                                           │ (job_posts,     │
                                                           │  candidates)    │
                                                           └─────────────────┘
                                                                      │
                                                                      ▼
┌─────────────┐     ┌──────────────┐     ┌─────────────────┐     ┌─────────────┐
│ User Query  │◀────│ Chat Answer  │◀────│ LLM (via mimo   │◀────│ Retrieval   │
│             │     │              │     │  -adapter)      │     │ (SQL search)│
└─────────────┘     └──────────────┘     └─────────────────┘     └─────────────┘
      │                                                                   │
      ▼                                                                   │
┌─────────────┐                                                         │
│ Chat History│─────────────────────────────────────────────────────────┘
│ (PostgreSQL)│
└─────────────┘
```

### Pipeline Stages

1. **Crawl**: Fetch raw data from external API
2. **Normalize**: Map raw fields to SIMA canonical schema
3. **Upsert**: Write to PostgreSQL keyed by `(external_id, source)`
4. **Retrieve**: SQL text search on `title`, `description`, `skills`
5. **Ground**: Pass top-K results as context to LLM
6. **Respond**: LLM generates answer; persist to `chat_conversations` / `chat_messages`

## Storage Schemas

### `job_posts` table

| Column | Type | Nullable | Index | Description |
|--------|------|----------|-------|-------------|
| `id` | bigint | No | PK | Auto-increment |
| `external_id` | string | Yes | Unique (with source) | Source job post ID |
| `source` | string | Yes | Unique (with external_id) | Source key |
| `title` | string | No | | Job title |
| `company` | string | Yes | | Company name |
| `location` | string | Yes | | Job location |
| `description` | text | Yes | | Full description |
| `skills` | string | Yes | | Skills list |
| `experience` | string | Yes | | Experience required |
| `employment_type` | string | Yes | | Employment type |
| `status` | string | Yes | | `active`, `closed`, `draft` |
| `published_at` | timestamp | Yes | | Publication date |
| `content_hash` | string | Yes | | Change detection hash |
| `payload` | JSON | Yes | | Raw API payload |
| `created_at` | timestamp | No | | Record creation |
| `updated_at` | timestamp | No | | Last update |

### `candidates` table

| Column | Type | Nullable | Index | Description |
|--------|------|----------|-------|-------------|
| `id` | bigint | No | PK | Auto-increment |
| `city` | string | Yes | Indexed | Candidate city (TASK-200) |
| ... | ... | ... | ... | ... | Additional fields per screening requirements |

## Error Handling Contracts

### Error Categories

| Category | Detection | Response | Recovery |
|----------|-----------|----------|----------|
| Authentication failure | HTTP 401/403 | Invalidate token, retry once | Refresh token via `.env` or secret manager |
| Network failure | Connection timeout, DNS error | Log error, skip page | Retry on next collection cycle |
| Rate limiting | HTTP 429 | Log error, back off | Respect `Retry-After` header |
| Invalid response | Non-JSON, missing fields | Log sanitized error, skip item | Continue with remaining items |
| Missing external_id | Null/missing ID | Skip item, log warning | Item not stored |

### Error Logging Rules

- Never log authorization headers or bearer tokens
- Sanitize error messages before logging
- Include source key and request context (without secrets)
- Per-item exceptions are logged and swallowed; collection continues

## Authentication Contracts

### JobVision Bearer Token

- Source: `JOBVISION_AUTH_TOKEN` env var or Laravel cache
- Cache key: source-specific token cache entry
- Fallback order: cache → `.env` config
- Expiry: JWT `exp` claim verified before use
- Rotation: Manual update via `.env` or `php artisan jobvision:set-token`

### LinkedIn `li_at` Cookie

- Source: `.env` variable `LINKEDIN_LI_AT`
- Never committed to version control
- Set locally by operator from browser session

## Validation Rules

### Field-Level Validation

| Field | Rule | Action on Failure |
|-------|------|-------------------|
| `external_id` | Must not be null | Skip item, log warning |
| `title` | Must not be empty | Use fallback "Untitled Position" |
| `status` | Must be `active`, `closed`, or `draft` | Default to `active` |
| `published_at` | Must be valid timestamp | Use `created_at` as fallback |

### Collection-Level Validation

- `item_count` = number of items received from API (not successfully upserted)
- No all-or-nothing transaction: earlier page writes persist even if later pages fail
- `--max-pages` is declared but not enforced in collection service

### Change Detection

- `content_hash` stored but not used for sync watermarking
- No dedicated sync-run ledger
- Repeated collection updates matching rows rather than creating duplicates
