# Project Roadmap

## Active Plan: Hybrid AI Architecture Migration

**Plan File:** `.kilo/plans/1795263574905-hybrid-ai-migration-plan.md`

---

## Overview

Migrate from monolithic Laravel AI orchestration to **hybrid architecture**:

| Layer | Technology | Responsibility |
|-------|------------|----------------|
| **API / Auth / Dashboard / Queues** | Laravel (PHP) | HTTP API, Sanctum Auth, Filament Dashboard, Horizon Queues, Business Logic, RBAC |
| **AI Orchestration / Tools / RAG** | Python (FastAPI + LangGraph) | LLM Inference, Agent Orchestration, Tool Execution, RAG/Vector Search, Prompt Management |

---

## Current Status

**Phase:** 0.5 - AI Service Git Submodule Setup & Docker Compose Integration  
**Branch:** `feat/hybrid-ai-service` (to be created from `bugfix/post-release-2.0.0`)

---

## Key Architectural Decisions (Finalized)

| Decision | Choice | Rationale |
|----------|--------|-----------|
| **AI Service Structure** | Git submodule at `services/ai-service/` | Matches `modular-mimo-adapter` pattern |
| **Local Dev** | `docker-compose.dev.yml` with `ai` profile | Unified dev stack |
| **Standalone Dev** | Submodule's own `docker-compose.yml` | Isolated AI Service development |
| **Transport** | HTTP/SSE | Works with existing Laravel streaming |
| **Inter-service Auth** | HMAC shared secret | Simple, secure, no external deps |
| **Vector DB** | pgvector (reuse `document_chunks`) | No new infrastructure |
| **Prompt Storage** | Local YAML files | Version controlled, no SaaS |
| **Tool Ownership** | Python owns tools; Laravel sends `allowed_tools` | Clean separation |

---

## Phase Overview

| Phase | Description | Status |
|-------|-------------|--------|
| **0** | Preparation (commit, branch, docs) | ⏳ Pending |
| **0.5** | AI Service Git Submodule Setup | ⏳ Next |
| **0.6** | Docker Compose Integration | ⏳ Pending |
| **1** | Python AI Service Skeleton (FastAPI, LangGraph, pgvector) | ⏳ Pending |
| **2** | Tool Migration (`search_collection`, `screen_candidate`, `job_analysis`) | ⏳ Pending |
| **3** | Orchestration Migration (Intent Classification, Prompt Building, RAG, LLM Call, Tool Execution, Answer Synthesis) | ⏳ Pending |
| **4** | Laravel Integration (`AiServiceClient`, `ChatController`, Feature Flag) | ⏳ Pending |
| **5** | Testing & Cutover (Integration Tests, Load Test, Canary, Rollback) | ⏳ Pending |

---

## Rollback Safety

- Laravel `ChatQueryService` **remains intact** (not deleted)
- Feature flag: `chat.use_ai_service` (default: `false`)
- Canary deployment: 10% → 50% → 100% with instant rollback
- No schema migrations needed for rollback

---

## For All Agents

**Before starting any AI-related work:**
1. Read the full plan: `.kilo/plans/1795263574905-hybrid-ai-migration-plan.md`
2. Check current phase and completed tasks
3. Update plan with progress as you work
4. Avoid duplicating work already specified in the plan

**Key Files to Reference:**
- Main plan: `.kilo/plans/1795263574905-hybrid-ai-migration-plan.md`
- This roadmap: `.kilo/plans/ROADMAP.md`
- Docker Compose: `docker-compose.dev.yml` (profile `ai`)
- Submodule: `services/ai-service/` (to be created)

---

## Open Questions (From Plan)

1. **`document_chunks` indexing:** Python script vs Laravel job?
2. **Observability:** LangSmith (SaaS) vs Local (Prometheus/Grafana)?
3. **CI/CD:** How to test submodule changes in main repo pipeline?

---

*Last Updated: 2026-11-21*  
*Plan Owner: Hybrid AI Migration Team*