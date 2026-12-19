# ProcessMaker V4 Process Import & Configuration Guide

## Prerequisites

- ProcessMaker V4 (2026.x) instance running and accessible
- Administrator account with process creation permissions
- Access to ProcessMaker Designer (web UI)
- External systems configured (HRIS API, Payroll API, Scan API, DMS API)

---

## Import Process Definitions

### Method 1: Via ProcessMaker Designer (Recommended)

1. **Login to ProcessMaker Designer**
   - Navigate to `https://your-pm-instance.com/designer`
   - Login with admin credentials

2. **Import req1 - HRIS Employee Information Request**
   - Click **"Create New"** → **"Import Process"**
   - Select file: `req1-hris-employee-info-request.bpmn`
   - Process will be created with key: `hris_employee_info_request`
   - Verify process appears in the process list

3. **Import req2 - Personnel File Completion**
   - Click **"Create New"** → **"Import Process"**
   - Select file: `req2-personnel-file-completion.bpmn`
   - Process will be created with key: `personnel_file_completion`
   - Verify process appears in the process list

### Method 2: Via API (Alternative)

```bash
# Import req1
curl -X POST "https://your-pm-instance.com/api/1.0/processes/import" \
  -H "Authorization: Bearer YOUR_ADMIN_TOKEN" \
  -F "file=@req1-hris-employee-info-request.bpmn"

# Import req2
curl -X POST "https://your-pm-instance.com/api/1.0/processes/import" \
  -H "Authorization: Bearer YOUR_ADMIN_TOKEN" \
  -F "file=@req2-personnel-file-completion.bpmn"
```

---

## Post-Import Configuration

### 1. Verify Process Details

For each imported process, verify:

| Process | Key | Start Event ID | Expected |
|---------|-----|----------------|----------|
| req1 | `hris_employee_info_request` | `start_hris_request` | ✅ |
| req2 | `personnel_file_completion` | `start_file_completion` | ✅ |

**To find Process ID:**
1. Open process in Designer
2. Click process settings (gear icon)
3. Copy **Process ID** (UUID format)

**To find Start Event Node ID:**
1. Open process in Designer
2. Click Start Event element
3. Check properties panel for **Node ID**

### 2. Configure User Groups & Roles

Create the following groups in ProcessMaker **Admin → Users → Groups**:

| Group Name | Description | Members |
|------------|-------------|---------|
| `hr_clerk` | HR Clerks for document review | HR clerk users |
| `hr_specialist` | HR Specialists for review/verification | HR specialist users |
| `hr_manager` | HR Managers for final approval | HR manager users |
| `payroll_admin` | Payroll administrators (service task only) | System account |

**Assign users to groups:**
1. Go to **Admin → Users → Users**
2. Edit each user → **Groups** tab → Add appropriate groups

### 3. Configure Service Task Connectors

Each service task requires connector configuration. Update in Designer:

#### req1: Create/Update Employee in HRIS (`create_hris_record`)
- **Connector Type**: REST
- **Method**: POST
- **URL**: `https://your-hris-api.com/api/employees`
- **Headers**:
  - `Authorization`: `Bearer {{hris_api_token}}`
  - `Content-Type`: `application/json`
- **Body**: (pre-configured in BPMN, verify mapping)
- **Response Mapping**: `$.id` → `hris_employee_id`

#### req1: Notify Payroll (`notify_payroll`)
- **Connector Type**: REST
- **Method**: POST
- **URL**: `https://your-payroll-api.com/api/employee-onboarded`
- **Headers**:
  - `Authorization`: `Bearer {{payroll_api_token}}`
  - `Content-Type`: `application/json`

#### req2: Virus Scan (`virus_scan`)
- **Connector Type**: REST
- **Method**: POST
- **URL**: `https://your-scan-api.com/api/scan-batch`
- **Headers**:
  - `Authorization`: `Bearer {{scan_api_token}}`
  - `Content-Type`: `application/json`

#### req2: Update Employee Status (`update_employee_status`)
- **Connector Type**: REST
- **Method**: PUT
- **URL**: `https://your-hris-api.com/api/employees/{{hris_employee_id}}/file-status`
- **Headers**:
  - `Authorization`: `Bearer {{hris_api_token}}`
  - `Content-Type`: `application/json`

#### req2: Archive Documents (`archive_documents`)
- **Connector Type**: REST
- **Method**: POST
- **URL**: `https://your-dms-api.com/api/archive/batch`
- **Headers**:
  - `Authorization`: `Bearer {{dms_api_token}}`
  - `Content-Type`: `application/json`

### 4. Configure Process Variables

Add the following **Process Variables** in each process (Designer → Process Settings → Variables):

#### req1 Variables
| Variable | Type | Default | Description |
|----------|------|---------|-------------|
| `hris_api_base_url` | String | (from env) | HRIS API base URL |
| `hris_api_token` | String | (from env) | HRIS API token |
| `payroll_api_base_url` | String | (from env) | Payroll API base URL |
| `payroll_api_token` | String | (from env) | Payroll API token |

#### req2 Variables
| Variable | Type | Default | Description |
|----------|------|---------|-------------|
| `hris_api_base_url` | String | (from env) | HRIS API base URL |
| `hris_api_token` | String | (from env) | HRIS API token |
| `scan_api_base_url` | String | (from env) | Scan API base URL |
| `scan_api_token` | String | (from env) | Scan API token |
| `dms_api_base_url` | String | (from env) | DMS API base URL |
| `dms_api_token` | String | (from env) | DMS API token |

### 5. Configure Due Dates & Escalations

Verify due dates are set on user tasks:

| Process | Task | Due Date | Escalation |
|---------|------|----------|------------|
| req1 | HR Review | 2 business days | None |
| req1 | Manager Approval | 3 business days | None |
| req1 | Return to Submitter | 1 business day | None |
| req2 | Document Review | 2 business days | None |
| req2 | Document Verification | 3 business days | None |
| req2 | HR Manager Approval | 2 business days | None |
| req2 | Request Missing Docs | 10 business days | 5d→hr_clerk, 10d→hr_manager |

### 6. Publish Processes

1. Open each process in Designer
2. Click **"Publish"** (top-right)
3. Confirm publication
4. Note the **Published Version** number

---

## Provide Credentials to SIMA

After processes are created and published, provide the following to the SIMA team:

### Required Environment Variables

```env
# ProcessMaker Connection
PROCESSMAKER_BASE_URL=https://your-pm-instance.com
PROCESSMAKER_TOKEN=your_api_bearer_token

# req1 - HRIS Employee Information Request
PROCESSMAKER_REQ1_PROCESS_ID=<UUID from req1 process settings>
PROCESSMAKER_REQ1_START_EVENT_NODE_ID=start_hris_request

# req2 - Personnel File Completion
PROCESSMAKER_REQ2_PROCESS_ID=<UUID from req2 process settings>
PROCESSMAKER_REQ2_START_EVENT_NODE_ID=start_file_completion

# Optional: Start Event Node IDs (if different from defaults)
PROCESSMAKER_REQ1_START_EVENT_NODE_ID=start_hris_request
PROCESSMAKER_REQ2_START_EVENT_NODE_ID=start_file_completion

# Enable integration
PROCESSMAKER_ENABLED=true
```

### Optional: User Mapping

If SIMA user IDs differ from ProcessMaker user IDs:

```env
PROCESSMAKER_USER_MAP='{"sima-user-uuid-1": "pm-user-id-5", "sima-user-uuid-2": "pm-user-id-7"}'
```

---

## Test the Integration

### 1. Test req1 Process Start

```bash
curl -X POST "https://your-pm-instance.com/api/1.0/process_events/PROCESS_ID_REQ1" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "event": "start_hris_request",
    "employee_id": "test-emp-001",
    "national_id": "1234567890",
    "first_name": "علی",
    "last_name": "احمدی",
    "birth_date": "1990-01-15",
    "gender": "male",
    "phone": "09123456789",
    "hire_date": "2026-01-01",
    "department_id": "dept-001",
    "position_id": "pos-001",
    "contract_type": "permanent",
    "salary_base": 50000000,
    "form_submission_id": "test-submission-001"
  }'
```

Expected: Returns `request_id` and `status: "ACTIVE"`

### 2. Test req2 Process Start

```bash
curl -X POST "https://your-pm-instance.com/api/1.0/process_events/PROCESS_ID_REQ2" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "event": "start_file_completion",
    "employee_id": "test-emp-001",
    "hris_employee_id": "hris-emp-001",
    "form_submission_id": "test-submission-002",
    "documents": [
      {"document_type": "national_id_card", "file_name": "id_card.pdf", "file_size": 102400, "mime_type": "application/pdf", "storage_path": "minio/bucket/id_card.pdf", "uploaded_at": "2026-01-15T10:00:00Z", "uploaded_by": "user-001"}
    ],
    "document_checklist": [
      {"document_type": "national_id_card", "required": true},
      {"document_type": "birth_certificate", "required": true}
    ]
  }'
```

### 3. Run SIMA Configuration Tests

```bash
# In SIMA project
php artisan test tests/Feature/ProcessMakerConfigTest.php
php artisan test tests/Unit/ProcessMakerV4AdapterTest.php
```

### 4. Verify End-to-End Flow

1. Start req1 process from SIMA
2. Complete HR Review task in ProcessMaker
3. Verify HRIS record created
4. Complete Manager Approval task
5. Verify Payroll notified
6. Start req2 process from SIMA
7. Complete parallel review tasks
8. Complete HR Manager Approval
9. Verify HRIS status updated & documents archived

---

## Troubleshooting

### Process Not Found Error
- Verify `PROCESSMAKER_REQ1_PROCESS_ID` matches published process ID
- Check process is published (not just saved as draft)

### Start Event Not Found
- Verify `PROCESSMAKER_REQ1_START_EVENT_NODE_ID` matches Start Event Node ID
- Check Start Event has correct Message Event configuration

### Service Task Failures
- Check connector configuration (URL, headers, body mapping)
- Verify external API endpoints are accessible from ProcessMaker server
- Check ProcessMaker logs: `docker logs processmaker-app`

### User Task Assignment Issues
- Verify groups exist: `hr_clerk`, `hr_specialist`, `hr_manager`
- Verify users are assigned to correct groups
- For dynamic assignment (`manager_id`), verify user map is configured

### Variable Mapping Issues
- Check process variables are defined in process settings
- Verify variable names match exactly (case-sensitive)
- Check script task syntax (Groovy)

---

## Version Control

| Process | Version | Date | Author | Changes |
|---------|---------|------|--------|---------|
| req1 | 1.0 | 2026-12-16 | SIMA Team | Initial import |
| req2 | 1.0 | 2026-12-16 | SIMA Team | Initial import |

**To update processes:**
1. Make changes in Designer
2. Publish new version
3. Update SIMA if Process ID or Start Event Node ID changes
4. Run integration tests

---

## Support

For issues with process import or configuration:
- Check ProcessMaker logs: `docker logs processmaker-app`
- Check SIMA logs: `docker logs sima-app`
- Contact SIMA team with error details and process IDs

---

*Generated: 2026-12-16*
*Files: `req1-hris-employee-info-request.bpmn`, `req2-personnel-file-completion.bpmn`*
*Specification: `process-specifications.md`*