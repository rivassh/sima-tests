# ســـیــمـا Project - BDD Test Scenarios

## Overview

This document defines Behavior-Driven Testing (BDD) scenarios for the ســـیــمـا platform, covering frontend user interactions across all modules. Scenarios are organized by user role and feature area.

## User Roles

| Role | Description | Privileges |
|------|-------------|-------------|
| **Admin** | System administrator with full access | All modules, all permissions |
| **Recruiter** | HR recruiter managing candidates | HR module, candidate screening, recruitment flow |
| **Hiring Manager** | Department hiring manager | Candidate selection, interview scheduling, assessments |
| **Auditor** | Compliance auditor | Read-only access to audit logs, reports, system state |

## Module Scenarios

### 1. Candidate Screening & Talent Acquisition

#### Scenario: Recruiter screens candidate via API
- **Given** a recruiter is authenticated with `recruiter` role
- **When** they call `POST /api/v1/talent/screen` with candidate data
- **Then** the system should return a screening result with match scores
- **And** the candidate should be stored in the database

#### Scenario: Hiring Manager creates shortlisted candidates
- **Given** a hiring manager is authenticated with `hiring_manager` role
- **When** they call `POST /api/v1/talent/shortlist-top` with criteria
- **Then** the system should return a ranked list of shortlisted candidates
- **And** each candidate should have an associated assessment score

#### Scenario: Admin reviews screened candidates
- **Given** an admin is authenticated with `admin` role
- **When** they access the candidate dashboard
- **Then** they should see all screened candidates with status indicators
- **And** the system should show filtering by source, score, and role

### 2. HR Module - Organization Management

#### Scenario: HR manager adds a new department
- **Given** an HR manager is authenticated with `hr_manager` role
- **When** they create a new department via the HR API
- **Then** the department should appear in the organization tree
- **And** the department should have proper parent-child relationships

#### Scenario: HR manager assigns subordinates
- **Given** an HR manager has managed employees
- **When** they assign subordinates to a team
- **Then** the assignment should be reflected in the organizational chart
- **And** the system should prevent circular references

#### Scenario: Auditor retrieves audit logs
- **Given** an auditor is authenticated with `auditor` role
- **When** they request audit logs for a time range
- **Then** the logs should include all permission changes, candidate creations, and system events
- **And** each log entry should be immutable and timestamped

### 3. Generative UI - Dynamic Widgets

#### Scenario: User views candidate dashboard
- **Given** a recruiter is logged in
- **When** they navigate to the candidate dashboard
- **Then** the page should render candidate cards with:
  - Profile photo and name
  - Skill competencies highlighted
  - Match score badge
  - Action buttons (View Details, Contact, Recommend)

#### Scenario: User interacts with search results
- **Given** a user has searched for candidates
- **When** they apply filters (location, skill, experience)
- **Then** the results should dynamically update
- **And** the search should respect pagination

#### Scenario: User generates UI schema via LLM
- **Given** a recruiter uses the generative UI engine
- **When** they request a schema for a candidate card
- **Then** the system should return a JSON schema compatible with the UI components
- **And** the schema should be valid according to the UI component contract

### 4. Search & Discovery

#### Scenario: Candidate search by keyword
- **Given** a user enters "software engineer" in the search box
- **When** they submit the search request
- **Then** the system should return relevant candidates from the database
- **And** the results should be paginated

#### Scenario: Elasticsearch hybrid search
- **Given** a user performs a search with both keyword and semantic queries
- **When** the search is executed
- **Then** the system should combine vector similarity (Elasticsearch) and BM25 ranking (PHP)
- **And** the combined results should be sorted by relevance

### 5. RBAC & Access Control

#### Scenario: Role-based access to candidate data
- **Given** a recruiter tries to access a candidate record
- **When** they attempt to view candidate details
- **Then** the system should grant access based on their role
- **And** unauthorized attempts should return 403 Forbidden

#### Scenario: Permission escalation workflow
- **Given** an auditor needs to view sensitive candidate data
- **When** they request elevated permissions
- **Then** the system should temporarily grant the required permissions
- **And** the permissions should be revoked after the session ends

## Frontend Interaction Matrix

| User Role | Primary Actions | Key Screens | Success Indicators |
|-----------|-----------------|-------------|-------------------|
| **Admin** | System configuration, global settings | Dashboard, Settings | All modules accessible, system health green |
| **Recruiter** | Candidate sourcing, screening, shortlisting | Candidate List, Screening Results, Shortlist | Matched candidates with scores, export options |
| **Hiring Manager** | Assignment, interview scheduling, assessments | Assignment Board, Interview Calendar, Assessment Dashboard | Assigned candidates, scheduled interviews, scored assessments |
| **Auditor** | Compliance reporting, audit trails | Audit Log, Reports, System Status | Complete audit trail, no tampered records |

## Test Data Sets

### Candidate Data
- **Software Engineer** - Mid-level, strong tech skills
- **Product Manager** - Senior, business-focused
- **Data Analyst** - Junior, analytical skills
- **Designer** - Creative, visual expertise

### Department Data
- **Engineering** - Multiple teams, high volume
- **Sales** - Client-facing, territory-based
- **HR** - Internal staff management
- **Operations** - Process-oriented roles

## Automated Test Framework

### Tools
- **PHPUnit** for unit and integration tests
- **Pest** for feature-level BDD tests
- **Laravel TestKit** for integration tests
- **Postman/Newman** for API contract testing

### Test Levels

#### Unit Tests (High Confidence)
- `CandidateProfileDTO` serialization
- `CandidateScreeningAgent` tool-calling logic
- `RBACSeeder` data population

#### Integration Tests (Medium Confidence)
- API endpoint responses (`/api/v1/talent/screen`)
- Database persistence of candidate records
- Authentication and authorization flows

#### E2E Tests (Low Confidence)
- Full user journey from search to shortlist
- Cross-module interactions (HR + Talent)
- UI rendering and responsiveness

## BDD Feature Files (Example)

```gherkin
# Feature: Candidate Screening

Scenario: Recruiter screens a candidate
  Given a recruiter is authenticated
  When they submit candidate data to /api/v1/talent/screen
  Then the system returns a screening result
  And the candidate is stored in the database

Scenario: Hiring Manager creates a shortlist
  Given a hiring manager is authenticated
  When they call /api/v1/talent/shortlist-top with criteria
  Then the system returns a ranked list of candidates
  And each candidate has an assessment score

# Feature: HR Department Management

Scenario: HR manager adds a new department
  Given an HR manager is authenticated
  When they create a department via the HR API
  Then the department appears in the organization tree
  And the department has proper parent-child relationships

Scenario: Auditor retrieves audit logs
  Given an auditor is authenticated
  When they request audit logs for the last month
  Then the logs include all permission changes and system events
  And each log entry is immutable and timestamped
```

## Success Criteria

1. **All critical user journeys** (recruitment, HR management, auditing) pass automated tests
2. **Exit Code 0** on successful API calls
3. **Database consistency** maintained across all mutations
4. **RBAC enforcement** correctly restricts unauthorized access
5. **Frontend UI** renders correctly for all role-based views
6. **Hybrid search** combines vector and BM25 results effectively

## Monitoring & Reporting

- **Test coverage report** generated weekly
- **Runtime health checks** integrated with CI/CD pipeline
- **Audit trail** of all test executions for compliance
- **Performance benchmarks** for API response times (< 500ms for screening)

---
*BDD scenarios prepared for ســـیــمـا platform frontend and backend integration*
*Aligned with @1st.prmt master prompt constraints and production-grade standards*
