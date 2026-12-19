# SIMA User Training Guide

## Table of Contents
1. [Getting Started](#getting-started)
2. [Authentication](#authentication)
3. [Chat Interface](#chat-interface)
4. [HR Dashboard](#hr-dashboard)
5. [Talent Screening](#talent-screening)
6. [External Sources](#external-sources)
6. [Generative UI](#generative-ui)
7. [Admin Panel](#admin-panel)
8. [Troubleshooting](#troubleshooting)
9. [Keyboard Shortcuts](#keyboard-shortcuts)

---

## Getting Started

### System Requirements
- **Browser**: Chrome 100+, Firefox 100+, Safari 15+, Edge 100+
- **Network**: Access to SIMA deployment URL (HTTPS recommended)
- **Account**: Valid user account with appropriate role

### Accessing SIMA
1. Open your browser and navigate to the SIMA URL (e.g., `https://sima.yourcompany.com`)
2. You will be redirected to the login page
3. Enter your phone number to receive an OTP

### First Login
1. Enter your registered phone number
2. Click "Send OTP"
3. Check your SMS for the 6-digit code
4. Enter the OTP and click "Verify"
5. You'll be redirected to the HR Dashboard

---

## Authentication

### Phone/OTP Login
SIMA uses phone-based authentication with One-Time Passwords (OTP):

```
1. Enter phone number (format: 09XXXXXXXXX)
2. Click "Send Code"
3. Receive SMS with 6-digit code
4. Enter code and click "Verify"
```

### Session Management
- Sessions expire after 2 hours of inactivity
- You'll be automatically redirected to login on expiry
- Use "Remember me" for extended sessions (if enabled)

### Roles & Permissions
| Role | Chat | HR Dashboard | Talent Screening | Admin |
|------|------|--------------|------------------|-------|
| **Recruiter** | ✅ | ✅ | ✅ | ❌ |
| **HR Manager** | ✅ | ✅ | ✅ | ❌ |
| **Admin** | ✅ | ✅ | ✅ | ✅ |
| **Viewer** | ✅ | ✅ (read-only) | ❌ | ❌ |

---

## Chat Interface

### Accessing Chat
Navigate to `/chat` from the main menu or directly via URL.

### Starting a Conversation
1. Click "New Chat" or start typing in the input box
2. Select a **topic** if prompted (Recruitment, Health, General, etc.)
3. Type your message and press Enter

### Chat Features

#### Topic-Based Conversations
- Each chat has a **topic** (Recruitment, Health, Safety, General)
- Topic determines the AI persona and available tools
- Topics persist for the conversation - cannot be changed mid-chat

#### Available Personas
| Topic | Persona | Capabilities |
|-------|---------|--------------|
| Recruitment | Talent Advisor | Job search, candidate screening, interview prep |
| Health | Health Assistant | Wellness, safety, ergonomics |
| General | General Assistant | General questions, company info |

#### Using Tools
The AI can use tools automatically:
- **Candidate Search** - Find candidates by skills, experience, location
- **Job Matching** - Match candidates to job requirements
- **Screening** - Automated candidate evaluation
- **Document Retrieval** - Access uploaded CVs, certificates

#### Message Types
- **Text** - Regular messages
- **Cards** - Structured candidate/job cards with actions
- **Tables** - Tabular data (screening results, comparisons)
- **Charts** - Visualizations (skill distributions, pipelines)

### Chat History
- Access via "History" sidebar
- Conversations are saved per user
- Search history by keyword, date, topic
- Delete conversations as needed

### Best Practices
- **Be specific**: "Find Python developers with 5+ years in Tehran" vs "Find developers"
- **Use follow-ups**: "Show me only those with Django experience"
- **Reference context**: "For the senior backend role we discussed yesterday"
- **Verify results**: Always review AI suggestions before taking action

---

## HR Dashboard

### Accessing Dashboard
Navigate to `/hr/dashboard` from the main menu.

### Dashboard Sections

#### 1. Statistics Overview
- Total employees
- Open positions
- Candidates in pipeline
- Pending approvals
- Recent activity feed

#### 2. Departments
- Department hierarchy
- Headcount per department
- Open positions per department
- Click to drill down

#### 3. Employees
- Searchable employee directory
- Filter by department, status, role
- Quick actions: View profile, Edit, Transfer

#### 4. Candidates (Kanban Board)
- **Stages**: Sourced → Screened → Interview → Offer → Hired
- Drag-and-drop to move candidates
- Click card for details
- Bulk actions available

#### 5. My Requests
- Leave requests
- Expense claims
- Equipment requests
- Status tracking

#### 6. Inbox
- Notifications
- Approval requests
- System alerts
- Mentions

### Dashboard Actions
- **Refresh**: Click refresh icon or pull-to-refresh
- **Export**: Download CSV/PDF of current view
- **Filter**: Use filter bar for date ranges, departments, statuses
- **Customize**: Pin/unpin widgets (coming soon)

---

## Talent Screening

### Accessing Screening
Available via:
- Chat: "Screen candidate for [job]"
- Direct: `/talent/screening/{jobId}`
- Dashboard: Candidate card → "Screen"

### Screening Process

#### 1. Define Criteria
- Required skills (weight: 1-10)
- Experience years
- Education level
- Certifications
- Location preferences
- Language requirements

#### 2. Run Screening
- Automatic: AI evaluates all candidates
- Manual: Select specific candidates
- Batch: Screen multiple jobs at once

#### 3. Review Results
- **Score**: 0-100 overall match
- **Breakdown**: Per-criterion scores
- **Recommendation**: Strong Match / Good Match / Review Needed / Poor Match
- **Details**: Missing skills, experience gaps, strengths

#### 4. Take Action
- Shortlist top candidates
- Schedule interviews
- Request additional info
- Reject with feedback

### Screening API (For Developers)
```bash
# Screen candidates for a job
curl -X POST /api/v1/talent/screen \
  -H "Authorization: Bearer <token>" \
  -d '{"job_id": 123, "criteria": {...}}'

# Get top candidates
curl -X POST /api/v1/talent/shortlist-top \
  -H "Authorization: Bearer <token>" \
  -d '{"job_id": 123, "limit": 10}'
```

---

## External Sources

### Accessing Sources
Navigate to `/hr/linkedin-sources` from HR menu.

### Source Management

#### Connected Sources
| Source | Status | Last Sync | Records |
|--------|--------|-----------|---------|
| JobVision | ✅ Active | 2026-12-15 10:30 | 1,247 |
| LinkedIn | ⚠️ Paused | 2026-12-14 18:00 | 892 |
| Jobinja | ❌ Error | 2026-12-10 09:15 | 0 |

#### Sync Operations
- **Manual Sync**: Click "Sync Now" per source
- **Scheduled**: Daily at 02:00 (configurable)
- **History**: View last 30 sync logs

#### Sync Log Details
- Timestamp
- Records fetched
- New/updated/deleted
- Errors (if any)
- Duration

#### Crawled Profiles
- View imported profiles
- Filter by source, date, status
- Link to candidate records
- Export to CSV

### Troubleshooting Sync Issues
1. Check sync log for error details
2. Verify API credentials in `.env`
3. Check rate limits (daily quotas)
4. Contact admin for credential updates

---

## Generative UI

### Dashboard Widgets
The dashboard includes dynamic widgets that adapt to your role and data:

#### Available Widgets
- **Pipeline Funnel** - Candidate flow visualization
- **Skill Heatmap** - Team skill distribution
- **Hiring Velocity** - Time-to-hire trends
- **Source Effectiveness** - Channel performance
- **Diversity Metrics** - Demographics overview

#### Customizing Widgets
1. Click widget menu (⋮)
2. Select "Configure"
3. Choose metrics, time range, filters
4. Save configuration

#### Widget API (Developers)
```javascript
// Widget registry available at /api/v1/generative-ui/widgets
// Dashboard schema at /api/v1/generative-ui/dashboard
```

---

## Admin Panel

### Access
Navigate to `/admin` (Admin role required).

### Sections

#### User Management
- Create/edit/deactivate users
- Assign roles
- Reset passwords/OTP
- View login history

#### System Configuration
- Feature flags
- Rate limits
- Email/SMS templates
- Integration settings

#### Audit Logs
- User actions
- System events
- Security events
- Export for compliance

#### Database Management
- Migration status
- Backup scheduling
- Query performance (slow queries)

---

## Troubleshooting

### Common Issues

#### "Cannot connect to chat"
- Check internet connection
- Verify you're logged in
- Try refreshing the page
- Contact admin if persistent

#### "OTP not received"
- Wait 60 seconds, request again
- Check spam folder
- Verify phone number format
- Contact admin to verify number in system

#### "Dashboard not loading"
- Clear browser cache (Ctrl+Shift+R)
- Check browser console for errors
- Try incognito/private mode
- Contact admin if persistent

#### "Screening returns no results"
- Verify job has criteria defined
- Check candidate pool has matching profiles
- Adjust criteria weights
- Run manual sync for external sources

#### "Permission denied"
- Verify your role has access
- Contact admin for role assignment
- Check if feature is enabled

### Getting Help
1. **In-App Help**: Click "?" icon on any page
2. **Documentation**: `/docs` (if enabled)
3. **Support Email**: support@yourcompany.com
4. **Internal Slack**: #sima-support

### Reporting Bugs
Include:
- What you were doing
- Expected vs actual behavior
- Screenshots (if applicable)
- Browser/OS version
- Time of occurrence

---

## Keyboard Shortcuts

| Shortcut | Action |
|----------|--------|
| `Ctrl/Cmd + K` | Global search |
| `Ctrl/Cmd + /` | Show shortcuts help |
| `Esc` | Close modal/dropdown |
| `Enter` | Send chat message |
| `Shift + Enter` | New line in chat |
| `↑/↓` | Navigate history (chat input) |
| `Ctrl/Cmd + Click` | Open in new tab |

### Chat-Specific
| Shortcut | Action |
|----------|--------|
| `/topic` | Change topic (new chat only) |
| `/clear` | Clear current chat |
| `/history` | Open history sidebar |
| `/help` | Show chat commands |

---

## Quick Reference Card

### Daily Workflows

#### Recruiter Morning Routine
1. Check `/hr/dashboard` → Candidates Kanban
2. Review new applications (Sourced column)
3. Run screening for active jobs
4. Check chat for hiring manager questions
5. Schedule interviews for shortlisted

#### HR Manager Weekly
1. Review dashboard statistics
2. Check leave/attendance approvals
3. Review source sync status
4. Check audit logs
5. Plan hiring priorities

#### Admin Monthly
1. Review system health
2. Check backup status
3. Review user access
4. Update feature flags
5. Plan capacity

---

## Glossary

| Term | Definition |
|------|------------|
| **ATS** | Applicant Tracking System |
| **RAG** | Retrieval-Augmented Generation |
| **SSE** | Server-Sent Events (real-time updates) |
| **OTP** | One-Time Password |
| **Kanban** | Visual workflow board |
| **Screening** | Automated candidate evaluation |
| **Shortlist** | Top-matched candidates for a role |
| **Persona** | AI behavior profile per topic |
| **Mock Mode** | Development mode with fake data |

---

## Version History

| Version | Date | Changes |
|---------|------|---------|
| 1.0 | 2026-12-15 | Initial release |

---

*For the latest version, check the documentation portal or contact the SIMA team.*