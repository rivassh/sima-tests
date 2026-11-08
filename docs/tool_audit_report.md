# Tool Audit Report
## ســـیــمـا Application - PostgreSQL Database Analysis

### Database Connection Details
- **Database**: sima
- **DB Connection**: pgsql
- **Host**: sima-db (Docker container)
- **Port**: 5432
- **Database Size**: 104 MB
- **PostgreSQL Version**: 16.15
- **Analysis Date**: 2026-10-31

### Database Extensions
| Extension | Version | Description |
|-----------|---------|-------------|
| plpgsql | 1.0 | PostgreSQL procedural language |
| vector | 0.8.7 | Vector data type and access methods (ivfflat, hnsw) |

### Schema Overview
**Total Tables**: 27 tables in public schema

### Table Structure Analysis

#### ATS System (Applicant Tracking)
| Table | Columns | Constraints | Indexes |
|-------|---------|-------------|---------|
| **ats_applications** | id, job_post_id, candidate_id, source, status, parsed_profile, screening_result, screening_score, applied_at, screened_at, created_at, updated_at | PK: id; FK: candidate_id→candidates(id), job_post_id→ats_job_posts(id) ON DELETE CASCADE; FK: job_post_id→ats_job_posts(id) ON DELETE CASCADE | idx(candidate_id, job_post_id), idx(job_post_id, status) |
| **ats_job_posts** | id, external_id, source, title, department, location, employment_type, description, requirements_matrix, raw_requirements, status, openings, posted_at, closed_at, created_at, updated_at, payload, content_hash, application_count | PK: id; Unique: external_status; Check: status IN ('active','closed','draft') | idx(external_id), status check constraint |
| **ats_shortlists** | id, job_post_id, name, rationale, candidates, "limit", status, generated_at, created_at, updated_at | PK: id; FK: job_post_id→ats_job_posts(id) ON DELETE CASCADE | idx(job_post_id, status) |
| **ats_shortlist_items** | id, shortlist_id, candidate_id, rank, overall_score, rationale, verdicts, created_at, updated_at | PK: id; FK: candidate_id→candidates(id) ON DELETE CASCADE; FK: shortlist_id→ats_shortlists(id) ON DELETE CASCADE | idx(shortlist_id, rank) |

#### Candidate Management
| Table | Columns | Constraints | Indexes |
|-------|---------|-------------|---------|
| **candidates** | id, external_id, source, full_name, first_name, last_name, email, phone, location, status, experience_years, expected_salary, currency, skills, employment_type, education_level, source_url, hash, raw_profile, document_id, created_at, updated_at, deleted_at | PK: id; Unique: external_id; Unique: hash | idx(full_name), idx(source), idx(hash), idx(status) |
| **candidate_assessments** | id, candidate_id, job_title, technical_score, cultural_score, overall_score, reasoning, shortlisted, "timestamp", created_at, updated_at | PK: id; FK: candidate_id→candidates(id) ON DELETE CASCADE | idx(candidate_id) |
| **screening_results** | id, job_id, source, external_id, full_name, candidate_id, assessment_id, result_data, status, error_message, created_at, updated_at | PK: id | idx(external_id), idx(job_id), idx(source), idx(status) |

#### Security & Authentication
| Table | Columns | Constraints | Indexes |
|-------|---------|-------------|---------|
| **users** | id, name, email, email_verified_at, password, remember_token, created_at, updated_at, deleted_at, department_id, manager_id, hire_date, employment_type, status, phone_number, phone_verified_at | PK: id; Unique: email | idx(email_unique), idx(department_id), idx(manager_id) |
| **roles** | id, name, display_name, description, is_active, created_at, updated_at, deleted_at, guard_name | PK: id; Unique: name | idx(name_unique), idx(guard_name) |
| **permissions** | id, name, display_name, guard_name, description, created_at, updated_at, deleted_at | PK: id; Unique: name | idx(name_unique) |
| **model_has_roles** | model_id, model_type, role_id | PK: (permission_id, model_id, model_type) [composite] | idx on (model_id, model_type) |
| **model_has_permissions** | permission_id, model_type, model_id | PK: (permission_id, model_id, model_type) [composite] | idx on (model_id, model_type) |
| **rbac_permissions** | id, role, permission, user_id, created_at, updated_at, resource_type, resource_id, expires_at | PK: id | idx on user_id |
| **personal_access_tokens** | id, tokenable_type, tokenable_id, name, token, abilities, last_used_at, expires_at, created_at, updated_at | PK: id; Unique: token | idx(expires_at), idx(tokenable_type, tokenable_id) |
| **role_has_permissions** | permission_id, role_id | PK: (permission_id, role_id) [composite] | composite PK |

#### Organizational Structure
| Table | Columns | Constraints | Indexes |
|-------|---------|-------------|---------|
| **departments** | id, name, description, parent_id, location, budget, headcount, type, created_at, updated_at, deleted_at, code, is_active | PK: id; Unique: code; FK: parent_id→departments(id) ON DELETE CASCADE | idx(code), idx(parent_id) |

#### Document Processing
| Table | Columns | Constraints | Indexes |
|-------|---------|-------------|---------|
| **document_chunks** | id, collection, source_type, source_id, chunk_index, content, metadata, created_at, updated_at, embedding (vector(384)) | PK: id; Unique: (collection, source_id, chunk_index) | idx(collection), idx(embedding) HNSW vector_cosine_ops |
| **collections** | id, name, label, description, source_type, source_table, text_columns, display_columns, label_column, doc_type, enabled, created_at, updated_at | PK: id; Unique: name | idx(name_unique) |

#### Chat System
| Table | Columns | Constraints | Indexes |
|-------|---------|-------------|---------|
| **chat_conversations** | id, user_id, title, created_at, updated_at | PK: id; FK: user_id→users(id) ON DELETE SET NULL | idx(user_id) |
| **chat_messages** | id, conversation_id, role, content, metadata, created_at | PK: id; FK: conversation_id→chat_conversations(id) ON DELETE CASCADE | idx(conversation_id) |

#### System Configuration
| Table | Columns | Constraints | Indexes |
|-------|---------|-------------|---------|
| **assessment_templates** | id, name, type, description, weight, config, is_active, created_at, updated_at | PK: id; idx on type | idx(type) |
| **job_posts** | id, external_id, source, title, company, location, description, skills, experience_years, employment_type, status, published_at, acl_roles, created_at, updated_at, payload, content_hash, application_count | PK: id; Unique: external_id; Check: status IN ('active','closed','draft') | idx(external_id), status check |
| **migrations** | id, migration, batch | PK: id | - |
| **databasechangelog** | id, author, filename, dateexecuted, orderexecuted, exectype, md5sum, description, comments, tag, liquibase, contexts, labels, deployment_id | PK: id | - |
| **cache** | key, value, expiration | PK: key | idx(expiration) |
| **cache_locks** | key, owner, expiration | PK: key | idx(expiration) |

### Row Count Distribution

| Table | Row Count | Size |
|-------|-----------|------|
| assessment_templates | 0 | - |
| ats_applications | 0 | - |
| ats_job_posts | 0 | - |
| ats_shortlist_items | 0 | - |
| ats_shortlists | 0 | - |
| **audit_logs** | **0** | 32 kB |
| cache | -2 | 80 kB |
| cache_locks | 0 | 24 kB |
| candidate_assessments | 0 | 128 kB |
| **candidates** | **0** | **46 MB** |
| **chat_conversations** | **12** | 80 kB |
| **chat_messages** | **41** | 216 kB |
| collections | 0 | 24 kB |
| databasechangelog | 0 | 8 kB |
| departments | 0 | 48 kB |
| **document_chunks** | **0** | **47 MB** |
| job_posts | 0 | 136 kB |
| migrations | 0 | 24 kB |
| model_has_permissions | 0 | 16 kB |
| model_has_roles | 0 | 40 kB |
| permissions | 0 | 48 kB |
| personal_access_tokens | 0 | 40 kB |
| rbac_permissions | 0 | 32 kB |
| role_has_permissions | 0 | 24 kB |
| roles | 0 | 48 kB |
| screening_results | 0 | 96 kB |
| users | 0 | 48 kB |

### Functional Components Summary

#### 1. ATS System (Applicant Tracking)
- Full lifecycle: job posts → applications → shortlists → candidate evaluation
- Foreign key cascades: job_posts → applications → shortlist items
- Status tracking with 'active', 'closed', 'draft' states

#### 2. Candidate Assessment Pipeline
- Candidate registration with profiles and skills
- Technical and cultural scoring
- Screening results with error tracking
- Assessment templates for consistency

#### 3. Security & RBAC
- Laravel-style permission system (model_has_roles, model_has_permissions)
- RBAC supplementary permissions table
- Personal access tokens for API authentication
- User management with department and manager hierarchy

#### 4. Document Search & Vector Embeddings
- **pgvector** extension installed (0.8.7)
- document_chunks stores 384-dimensional embeddings
- HNSW index for cosine similarity search
- Ready for AI-powered semantic search

#### 5. Organizational Structure
- Department hierarchy with parent_id self-referencing
- Budget and headcount tracking
- Code uniqueness per department

#### 6. Chat & Communication
- 12 active conversations, 41 messages
- User-linked conversations with cascade delete
- Message threading via conversation_id

#### 7. Audit & Compliance
- **audit_logs** table exists but **0 entries** (no activity recorded)
- Columns: id, action, target_type, target_id, changes, ip_address, user_agent, created_at, updated_at, user_id
- Recommended: Enable audit logging for compliance tracking

### Database Health Indicators

- **Active Data**: Minimal production data (expected for dev/testing environment)
  - chat_conversations: 12 rows
  - chat_messages: 41 rows
- **Large Storage**: document_chunks (47 MB) + candidates (46 MB) = 93 MB of vector/data storage
- **Extensions**: 2 active (plpgsql, vector)
- **Constraints**: Comprehensive PK, FK, Unique, and Check constraints enforced
- **Indexes**: 53+ indexes for query performance

### Recommendations

1. **Enable Audit Logging** - Currently 0 entries in audit_logs; enable for compliance and debugging
2. **Verify Production Data State** - Most tables empty; confirm if this is expected or requires data migration
3. **Vector Search Ready** - pgvector extension installed; document_chunks prepared for AI semantic search
4. **Chat System Active** - 12 conversations and 41 messages indicate functional usage
5. **Monitor Table Growth** - Track row counts as the system moves to production

### Report Metadata
- **Generated**: 2026-10-31
- **Source**: PostgreSQL 16.15 via Docker container `sima-sima-db-1`
- **Database**: sima
- **Total Tables**: 27
- **Total Indexes**: 53+
- **Total Constraints**: 40+
- **Database Size**: 104 MB
- **Active Row Tables**: 2 (chat_conversations, chat_messages)

### Audit Log Status
- **Total Entries**: 0
- **Unique Users**: 0
- **Status**: Not configured - audit logging needs to be enabled