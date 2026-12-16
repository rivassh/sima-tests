# ProcessMaker V4 Process Specifications

## Overview

This document specifies the two ProcessMaker V4 process definitions required for SIMA integration:
- **req1**: HRIS Employee Information Request (درخواست اطلاعات کارمندی HRIS)
- **req2**: Personnel File Completion Request (درخواست تکمیل پرونده پرسنلی)

These processes are designed to work with SIMA's `FormSubmissionService` which submits form data and receives task completion callbacks.

---

## Process 1: req1 - HRIS Employee Information Request

### Basic Information
| Field | Value |
|-------|-------|
| **Process Name** | HRIS Employee Information Request |
| **Process Key** | `hris_employee_info_request` |
| **Category** | HR / Employee Onboarding |
| **Description** | Collects and validates employee information for HRIS registration |

### Start Event
| Field | Value |
|-------|-------|
| **Start Event Node ID** | `start_hris_request` |
| **Type** | Start Event (Message) |
| **Form Fields** | None (triggered via API with variables) |

### Variables (Input from SIMA)
| Variable | Type | Required | Description |
|----------|------|----------|-------------|
| `employee_id` | String | Yes | SIMA employee UUID |
| `national_id` | String | Yes | Iranian national code (10 digits) |
| `first_name` | String | Yes | Employee first name (Persian) |
| `last_name` | String | Yes | Employee last name (Persian) |
| `father_name` | String | No | Father's name |
| `birth_date` | String | Yes | Birth date (YYYY-MM-DD) |
| `gender` | String | Yes | `male` or `female` |
| `marital_status` | String | No | `single`, `married`, `divorced`, `widowed` |
| `phone` | String | Yes | Mobile phone (09XXXXXXXXX) |
| `email` | String | No | Email address |
| `address` | String | No | Home address |
| `education_level` | String | No | `diploma`, `associate`, `bachelor`, `master`, `phd` |
| `field_of_study` | String | No | Field of study |
| `university` | String | No | University name |
| `hire_date` | String | Yes | Hire date (YYYY-MM-DD) |
| `department_id` | String | Yes | SIMA department UUID |
| `position_id` | String | Yes | SIMA position UUID |
| `manager_id` | String | No | SIMA manager employee UUID |
| `contract_type` | String | Yes | `permanent`, `contract`, `temporary`, `intern` |
| `salary_base` | Number | Yes | Base salary (RIAL) |
| `insurance_number` | String | No | Social security insurance number |
| `bank_account` | String | No | Bank account number (IBAN) |
| `bank_name` | String | No | Bank name |
| `emergency_contact_name` | String | No | Emergency contact name |
| `emergency_contact_phone` | String | No | Emergency contact phone |
| `form_submission_id` | String | Yes | SIMA form submission UUID (for traceability) |

### Process Flow

```
Start Event (start_hris_request)
    ↓
[Script Task] Validate Input Data
    ↓
[User Task] HR Review & Verify Information
    ↓ (Approved)
[Service Task] Create/Update Employee in HRIS System
    ↓
[User Task] Manager Approval
    ↓ (Approved)
[Service Task] Notify Payroll & Benefits
    ↓
[End Event] Process Completed
    ↓ (Rejected at any step)
[User Task] Return to Submitter with Comments
    ↓
[End Event] Process Rejected
```

### Tasks Detail

#### 1. Validate Input Data (Script Task)
- **Node ID**: `validate_input`
- **Script**: Validate all required fields present, national_id format, phone format, date formats
- **Output Variables**: `validation_passed` (boolean), `validation_errors` (array)

#### 2. HR Review & Verify Information (User Task)
- **Node ID**: `hr_review`
- **Assignee**: HR Group / Role `hr_specialist`
- **Form Fields**: All input variables (read-only) + `hr_comments` (textarea), `hr_approved` (boolean)
- **Due Date**: 2 business days
- **Output**: `hr_approved`, `hr_comments`

#### 3. Create/Update Employee in HRIS System (Service Task)
- **Node ID**: `create_hris_record`
- **Type**: REST Connector
- **Endpoint**: `POST {HRIS_API}/employees`
- **Authentication**: Bearer token from process variable `hris_api_token`
- **Payload**: All employee data
- **Response Mapping**: `hris_employee_id` → process variable
- **Error Handling**: Retry 3x, then escalate to HR admin

#### 4. Manager Approval (User Task)
- **Node ID**: `manager_approval`
- **Assignee**: Dynamic from `manager_id` variable (via user map)
- **Form Fields**: Employee summary (read-only) + `manager_approved` (boolean), `manager_comments` (textarea)
- **Due Date**: 3 business days
- **Output**: `manager_approved`, `manager_comments`

#### 5. Notify Payroll & Benefits (Service Task)
- **Node ID**: `notify_payroll`
- **Type**: REST Connector
- **Endpoint**: `POST {PAYROLL_API}/employee-onboarded`
- **Payload**: `{employee_id, hris_employee_id, department, position, salary_base, hire_date}`

#### 6. Return to Submitter (User Task)
- **Node ID**: `return_to_submitter`
- **Assignee**: Original submitter (via `form_submission_id` lookup)
- **Form Fields**: Rejection reason, comments
- **Due Date**: 1 business day

---

## Process 2: req2 - Personnel File Completion Request

### Basic Information
| Field | Value |
|-------|-------|
| **Process Name** | Personnel File Completion Request |
| **Process Key** | `personnel_file_completion` |
| **Category** | HR / Employee Records |
| **Description** | Collects and verifies personnel documents for complete employee file |

### Start Event
| Field | Value |
|-------|-------|
| **Start Event Node ID** | `start_file_completion` |
| **Type** | Start Event (Message) |
| **Form Fields** | None (triggered via API with variables) |

### Variables (Input from SIMA)
| Variable | Type | Required | Description |
|----------|------|----------|-------------|
| `employee_id` | String | Yes | SIMA employee UUID |
| `hris_employee_id` | String | Yes | HRIS employee ID (from req1) |
| `form_submission_id` | String | Yes | SIMA form submission UUID |
| `documents` | Array | Yes | Document list (see below) |
| `document_checklist` | Array | Yes | Required document types |

### Document Structure (per item in `documents`)
```json
{
  "document_type": "national_id_card|birth_certificate|education_certificate|military_service|insurance_booklet|bank_account|employment_contract|medical_exam|background_check|other",
  "file_name": "string",
  "file_size": "number (bytes)",
  "mime_type": "string",
  "storage_path": "string (MinIO path)",
  "uploaded_at": "ISO8601 datetime",
  "uploaded_by": "string (SIMA user UUID)"
}
```

### Required Document Checklist
| Document Type | Required | Description |
|---------------|----------|-------------|
| `national_id_card` | Yes | Scanned national ID card (front/back) |
| `birth_certificate` | Yes | Birth certificate (Shenasnameh) |
| `education_certificate` | Conditional | Highest degree certificate (if education_level > diploma) |
| `military_service` | Conditional | Military service card (for males) |
| `insurance_booklet` | Yes | Social security insurance booklet |
| `bank_account` | Yes | Bank account verification letter |
| `employment_contract` | Yes | Signed employment contract |
| `medical_exam` | Yes | Pre-employment medical exam |
| `background_check` | No | Background check clearance |
| `other` | No | Additional documents |

### Process Flow

```
Start Event (start_file_completion)
    ↓
[Script Task] Validate Document Checklist
    ↓
[Parallel Gateway]
    ├── [User Task] Document Review (HR Clerk)
    ├── [User Task] Document Verification (HR Specialist)
    └── [Service Task] Virus Scan & Format Validation
    ↓
[Inclusive Gateway] (All must complete)
    ↓
[Script Task] Calculate Completion Percentage
    ↓ (100% Complete)
[User Task] HR Manager Final Approval
    ↓ (Approved)
[Service Task] Update Employee Record Status = COMPLETE
    ↓
[Service Task] Archive Documents to DMS
    ↓
[End Event] File Complete
    ↓ (< 100% or Rejected)
[User Task] Request Missing Documents
    ↓
[End Event] Incomplete - Awaiting Documents
```

### Tasks Detail

#### 1. Validate Document Checklist (Script Task)
- **Node ID**: `validate_checklist`
- **Script**: Compare `documents` against `document_checklist`, mark missing/optional
- **Output Variables**: `missing_required` (array), `missing_optional` (array), `completion_pct` (number 0-100)

#### 2. Document Review (User Task)
- **Node ID**: `doc_review_clerk`
- **Assignee**: HR Clerk Group / Role `hr_clerk`
- **Form**: Document list with preview, `review_status` per doc (approved/rejected/needs_rescan), `clerk_comments`
- **Due Date**: 2 business days

#### 3. Document Verification (User Task)
- **Node ID**: `doc_verification_specialist`
- **Assignee**: HR Specialist Group / Role `hr_specialist`
- **Form**: Verified documents, `verification_status` per doc, `specialist_comments`
- **Due Date**: 3 business days
- **Condition**: Only if `completion_pct >= 80%`

#### 4. Virus Scan & Format Validation (Service Task)
- **Node ID**: `virus_scan`
- **Type**: REST Connector
- **Endpoint**: `POST {SCAN_API}/scan-batch`
- **Payload**: Array of MinIO paths
- **Response**: `{file_path: status}` where status = `clean|infected|corrupt|unsupported`
- **Retry**: 2x on timeout

#### 5. Calculate Completion Percentage (Script Task)
- **Node ID**: `calc_completion`
- **Script**: Weighted calculation based on required vs optional docs
- **Output**: `final_completion_pct`, `all_required_present` (boolean)

#### 6. HR Manager Final Approval (User Task)
- **Node ID**: `hr_manager_approval`
- **Assignee**: HR Manager Group / Role `hr_manager`
- **Form**: Complete document summary, `manager_approved`, `manager_comments`
- **Due Date**: 2 business days
- **Condition**: `all_required_present == true`

#### 7. Update Employee Record Status (Service Task)
- **Node ID**: `update_employee_status`
- **Type**: REST Connector
- **Endpoint**: `PUT {HRIS_API}/employees/{hris_employee_id}/file-status`
- **Payload**: `{file_status: "COMPLETE", completion_date: now(), verified_by: current_user}`

#### 8. Archive Documents to DMS (Service Task)
- **Node ID**: `archive_documents`
- **Type**: REST Connector
- **Endpoint**: `POST {DMS_API}/archive/batch`
- **Payload**: Documents with metadata, tagged with `employee_id`, `file_completion_date`

#### 9. Request Missing Documents (User Task)
- **Node ID**: `request_missing_docs`
- **Assignee**: Employee (via user map from `employee_id`)
- **Form**: Missing document list, `acknowledged` (boolean), `expected_submission_date`
- **Due Date**: 10 business days
- **Escalation**: After 5 days → HR Clerk, after 10 days → HR Manager

---

## SIMA Integration Points

### Starting req1 from SIMA
```php
$adapter->startProcess(
    config('processmaker.process_ids.req1.process_id'),
    config('processmaker.process_ids.req1.start_event_node_id'),
    [
        'employee_id' => $employee->uuid,
        'national_id' => $employee->national_id,
        'first_name' => $employee->first_name,
        'last_name' => $employee->last_name,
        // ... all variables from table above
        'form_submission_id' => $formSubmission->uuid,
    ]
);
```

### Starting req2 from SIMA
```php
$adapter->startProcess(
    config('processmaker.process_ids.req2.process_id'),
    config('processmaker.process_ids.req2.start_event_node_id'),
    [
        'employee_id' => $employee->uuid,
        'hris_employee_id' => $employee->hris_employee_id,
        'form_submission_id' => $formSubmission->uuid,
        'documents' => $documentsArray,
        'document_checklist' => $requiredChecklist,
    ]
);
```

### Polling for Task Completion
```php
// Get active tasks for request
$tasks = $adapter->getActiveTasks($requestId);

// Complete task when SIMA form is submitted
$adapter->completeTask($taskId, [
    'form_data' => $submittedData,
    'submitted_by' => $userId,
    'submitted_at' => now()->toISOString(),
]);
```

### Sync State (Scheduled Job)
```php
// Daily sync to catch any external updates
$adapter->syncState([
    'type' => 'in_progress',
    'since' => $lastSync->toISOString(),
    'per_page' => 100,
]);
```

---

## ProcessMaker V4 Configuration Checklist

### For Each Process
- [ ] Process created in ProcessMaker V4 Designer
- [ ] Process Key matches (`hris_employee_info_request`, `personnel_file_completion`)
- [ ] Start Event Node ID matches config
- [ ] All variables defined in process variables list
- [ ] User tasks assigned to correct groups/roles
- [ ] Service tasks configured with correct endpoints
- [ ] Gateways and flow logic implemented
- [ ] Due dates and escalations configured
- [ ] Process published and versioned
- [ ] Process ID recorded in SIMA `.env`

### Required ProcessMaker Groups/Roles
| Group/Role | Used In |
|------------|---------|
| `hr_clerk` | req2: Document Review |
| `hr_specialist` | req1: HR Review, req2: Document Verification |
| `hr_manager` | req2: Final Approval |
| `payroll_admin` | req1: Notify Payroll (service task) |
| `employee` | req2: Request Missing Documents (via user map) |

### Required External Systems
| System | Endpoint | Auth | Used By |
|--------|----------|------|---------|
| HRIS API | `{HRIS_API}/employees` | Bearer | req1: Create/Update Employee |
| Payroll API | `{PAYROLL_API}/employee-onboarded` | Bearer | req1: Notify Payroll |
| Scan API | `{SCAN_API}/scan-batch` | Bearer | req2: Virus Scan |
| DMS API | `{DMS_API}/archive/batch` | Bearer | req2: Archive Documents |

---

## Testing Scenarios

### req1 Happy Path
1. Start process with valid employee data
2. HR Review → Approve
3. HRIS Create → Success
4. Manager Approval → Approve
4. Payroll Notify → Success
5. Process ends with `COMPLETED` status

### req1 Rejection Path
1. Start process
2. HR Review → Reject with comments
3. Return to Submitter → Submitter acknowledges
4. Process ends with `REJECTED` status

### req2 Happy Path
1. Start process with all required documents
2. Parallel: Clerk Review + Specialist Verification + Virus Scan
3. All pass → Completion = 100%
4. HR Manager Approval → Approve
5. Update HRIS + Archive DMS → Success
6. Process ends with `COMPLETED` status

### req2 Incomplete Path
1. Start process with missing required documents
2. Parallel tasks complete
3. Completion < 100% → Request Missing Documents
4. Employee submits missing docs (re-start process or callback)
5. Process re-evaluates

---

## Version History

| Version | Date | Author | Changes |
|---------|------|--------|---------|
| 1.0 | 2026-12-16 | SIMA Team | Initial specification |

---

*These specifications should be used by the ProcessMaker administrator to create the process definitions in the client's ProcessMaker V4 instance. Once created, the Process IDs and Start Event Node IDs must be provided to SIMA via the environment variables documented in `docs/processmaker-config.md`.*