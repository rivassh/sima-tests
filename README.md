# ســـیــمـا

ســـیــمـا is an AI-powered talent operations platform for recruiting, screening, and HR workflow automation. It combines Laravel-based application services, candidate intelligence, retrieval-augmented chat, and domain-specific evaluation flows in a single product surface.

## Overview

The project is designed for teams that need to:

- collect and normalize candidate data from multiple sources
- screen applicants against job requirements and organizational criteria
- surface AI-assisted analysis through a conversational interface
- manage HR and talent workflows with structured APIs and dashboards
- maintain observability and traceability during local development and debugging

This repository is a Laravel 13 application with supporting services for PostgreSQL, Redis, Elasticsearch, and AI model integrations. The codebase is organized around HR and talent modules, chat tooling, search services, and operational adapters.

## Main capabilities

- Talent acquisition and candidate evaluation workflows
- AI-assisted chat, job-aware retrieval, and response generation
- Screening pipelines for education, experience, and job-fit criteria
- HR and assessment management modules
- Role-based access control and application authorization
- Search indexing and retrieval over structured datasets
- Docker-based local runtime for application, database, queue, and supporting services

Feature maturity varies by module. The supplementary documents below include an implementation inventory and point-in-time audit findings; verify them against the current code before relying on their status claims.

## External Source Data I/O Contracts

SIMA ingests data from external talent and job sources and persists normalized records to its own data stores. The following contracts define the boundaries between external providers and SIMA's internal storage.

### Supported External Sources

| Source | Type | Purpose | Protocol | Auth |
|--------|------|---------|----------|------|
| JobVision | Job-post API | Crawl job postings from employer API | HTTPS REST (POST) | Bearer token |
| LinkedIn | Profile API | Candidate profile enrichment | HTTPS REST | `li_at` cookie |
| Jobinja | Candidate API | Candidate search and listing | HTTPS REST (GET) | None (public endpoint) |

### Data Flow

```
External API → Crawler Client → Normalizer → Collection Service → PostgreSQL
                              ↑                                              ↓
                              │                                          Chat/RAG
                              │                                              ↑
                              └───────────── Retrieval ← PromptBuilder ← LLM ┘
```

1. **Ingestion**: Crawler clients fetch raw data from external APIs. Each client handles authentication, pagination, and rate limiting.
2. **Normalization**: Raw API responses are mapped to SIMA's canonical field schema (title, company, location, description, skills, experience, status, etc.).
3. **Storage**: Normalized records are upserted into PostgreSQL tables (`job_posts`, `candidates`) keyed by `external_id` + `source`.
4. **Retrieval**: Chat and search queries read from PostgreSQL via table-backed collections; results are ranked and passed to the LLM as context.
5. **Response**: LLM answers are persisted in `chat_conversations` and `chat_messages`.

### Source Contract Details

See [`docs/external-source-data-contracts.md`](docs/external-source-data-contracts.md) for per-source input/output schemas, authentication requirements, error handling rules, and validation criteria.

## Stack

- Laravel 13 / PHP 8.3
- PostgreSQL 16 + pgvector
- Redis
- Elasticsearch
- Docker Compose
- Vite + Vue frontend tooling
- `mimo-adapter` for model-provider access

## Local development

### Prerequisites

- Docker Engine and Docker Compose plugin
- Git
- A local `.env` file generated from `.env.example`
- Access to any required provider credentials or service submodules

### Quick start

From the ســـیــمـا project root:

## Documentation Structure

The project documentation is organized in the `docs/` directory:

```
docs/
├── README.md                      # This file (redirect)
├── architecture/                  # Architecture documentation
│   ├── overview.md               # System architecture overview
│   ├── roadmap.md                # Performance and roadmap
│   ├── outcome.md                # Project outcomes
│   └── audits/                   # Architecture audit reports
├── deployment/                    # Deployment guides
│   └── guide.md                  # Deployment guide
├── development/                   # Development guides
│   ├── agents.md                 # Agent development guide
│   ├── claude.md                 # Claude-specific setup
│   └── ai-agent-configuration.md # AI/agent config overview
├── testing/                       # Testing documentation
│   ├── bdd/                      # BDD testing
│   │   ├── scenarios.md          # BDD test scenarios
│   │   ├── chat-scenarios.md     # Chat test scenarios
│   │   └── issues-tracker.md     # BDD issues tracker
│   ├── unit/                     # Unit testing
│   └── quick-start.md            # Quick start QA tests
├── planning/                      # Planning documents
│   ├── todo.md                   # TODO list
│   └── notes.md                  # Project notes
├── guides/                        # How-to guides
├── reports/                       # Project reports
├── changelog.md                   # Project changelog
└── legacy/                        # Historical documents
```

For detailed documentation, navigate to the appropriate directory above or visit the specific documentation files.

```bash
cp .env.example .env
```

Fill in the local secrets and environment values in `.env`. Keep `APP_KEY` empty during the initial bootstrap so Laravel can generate it automatically.

Start the stack:

```bash
docker network create sima-net
docker compose --profile dev up -d --build
docker compose exec sima-app php artisan key:generate
docker compose exec sima-app php artisan migrate
```

If the Docker network already exists, Docker will report it as already present; you can continue with the Compose command. The development stack includes the Laravel app, nginx, PostgreSQL, Redis, the queue worker, and the AI adapter service.

Open the app at [http://localhost:8015](http://localhost:8015). If `NGINX_PORT` is set, nginx listens on that port instead.

Useful routes:

- `/chat` — conversational assistant UI
- `/dashboard` — operations dashboard
- `/up` — Laravel health check
- `/api/v1/health` — API health endpoint
- `/api/v1/chat/completions` and `/api/v1/chat/query` — chat APIs
- `/api/v1/talent/screen`, `/api/v1/talent/shortlist-top`, and `/api/v1/talent/screening/{jobId}` — talent screening APIs

## Laravel Telescope

For local debugging and request tracing, the project includes Laravel Telescope. It can record requests, database queries, jobs, cache activity, and exceptions. Telescope is intended for local development; keep it disabled and access-restricted outside that environment.

The package, configuration, provider, and migration are included in the project. Set the following values in `.env` if you want to control the local dashboard:

```env
TELESCOPE_ENABLED=true
TELESCOPE_PATH=telescope
```

Start the development stack, install Composer dependencies, and apply migrations from the app container:

```bash
docker compose --profile dev up -d --build
docker compose exec sima-app composer install
docker compose exec sima-app php artisan migrate
```

When the app is running locally, open:

```text
http://localhost:8015/telescope
```

## Testing

Run the Laravel test suite from the app container:

```bash
docker compose exec sima-app php artisan test
```

The PHPUnit configuration uses an in-memory SQLite database for automated tests so the app can validate behavior without depending on the development PostgreSQL instance. For browser-focused QA steps, use [QUICK_START_QA_TESTS.md](QUICK_START_QA_TESTS.md).

## Project documentation

- [Implementation summary](docs/IMPLEMENTATION_SUMMARY.md) — implementation inventory; not a current verification report
- [JobVision and LinkedIn capability audit](docs/jobvision_linkedin_bdd_audit.md) — point-in-time findings; revalidate before relying on status claims
- [JobVision-to-chat data flow](docs/jobvision-chat-data-flow.md) — ingestion, chat retrieval, database inventory, and read-only sync checks
- [External source data I/O contracts](docs/external-source-data-contracts.md) — per-source authentication, input, output, storage, error, and privacy contracts for JobVision, LinkedIn, ProcessMaker, the LLM adapter, Elasticsearch, and the analytics ETL boundary
- [Recruiting process](docs/organization/recruiting-process.md) — Persian-language workflow guidance
- [Leave and attendance](docs/hr/leave-and-attendance.md) — Persian-language HR policy; confirm current policy with HR
- [Code review standards](docs/engineering/code-review-standards.md) — Persian-language engineering guidance; verify commands against the current environment before running them
- [DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md) — deployment notes and operational guidance
- [QUICK_START_QA_TESTS.md](QUICK_START_QA_TESTS.md) — browser-based QA checklist and smoke flows
- [CHANGELOG.md](CHANGELOG.md) — notable project changes
- [Project Timeline & Roadmap](docs/timeline.html) — HTML Gantt-style schedule with weekly ≤2h tasks, Review/QA/R&D cadence, and milestones M1–M3

## Contributing

Before modifying a module, review the related implementation and tests. Keep local credentials, service keys, and environment values out of git history, and document user-visible or operational changes clearly.
