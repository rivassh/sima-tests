# Guardrail Configuration Schema for Admin UI
# Stored in: guardrail_settings table (JSONB config column)
# Version: 1.0

## Database Migration (Add to existing guardrail_settings table)
```sql
-- Add config_json column if not exists
ALTER TABLE guardrail_settings ADD COLUMN IF NOT EXISTS config_json JSONB DEFAULT '{}';

-- Index for fast lookups
CREATE INDEX IF NOT EXISTS idx_guardrail_settings_key ON guardrail_settings(key);
```

---

## JSON Schema (Admin UI validates against this)

```json
{
  "$schema": "http://json-schema.org/draft-07/schema#",
  "title": "SIMA Guardrail Configuration",
  "type": "object",
  "properties": {
    "pii_enabled": {
      "type": "boolean",
      "default": true,
      "description": "Enable PII detection and blocking"
    },
    "injection_enabled": {
      "type": "boolean",
      "default": true,
      "description": "Enable prompt injection detection"
    },
    "toxicity_enabled": {
      "type": "boolean",
      "default": true,
      "description": "Enable toxicity/harmful content detection"
    },
    "language_enabled": {
      "type": "boolean",
      "default": true,
      "description": "Enforce Persian-first responses"
    },
    "faq_enabled": {
      "type": "boolean",
      "default": true,
      "description": "Enable FAQ/knowledge base grounding"
    },
    "cost_guard_enabled": {
      "type": "boolean",
      "default": true,
      "description": "Enable cost/token budget guards"
    },
    "candidate_names_enabled": {
      "type": "boolean",
      "default": false,
      "description": "Allow candidate names in output (when true, disables name privacy rule)"
    },
    "pii_regex": {
      "type": "object",
      "description": "Regex patterns for PII detection (applied pre-Cloud-LLM and post-Local-SLM)",
      "properties": {
        "email": {
          "type": "string",
          "default": "/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\\.[a-zA-Z]{2,}/i",
          "description": "Email addresses"
        },
        "mobile_iran": {
          "type": "string",
          "default": "/(\\+?98|0)?9\\d{9}/i",
          "description": "Iranian mobile numbers (+98 9xx xxx xxxx or 09xx xxx xxxx)"
        },
        "national_code_iran": {
          "type": "string",
          "default": "/\\b\\d{10}\\b/",
          "description": "Iranian National Code (10 digits)"
        },
        "postal_code_iran": {
          "type": "string",
          "default": "/\\b\\d{10}\\b/",
          "description": "Iranian postal code (10 digits) - same pattern as national code"
        },
        "iban_iran": {
          "type": "string",
          "default": "/IR\\d{24}/i",
          "description": "Iranian IBAN"
        },
        "credit_card": {
          "type": "string",
          "default": "/\\b\\d{4}[\\s-]?\\d{4}[\\s-]?\\d{4}[\\s-]?\\d{4}\\b/",
          "description": "Credit card numbers"
        }
      },
      "additionalProperties": {
        "type": "string",
        "description": "Custom regex patterns (e.g., employee_id, contract_number)"
      }
    },
    "pii_numeric_whitelist": {
      "type": "object",
      "description": "Numeric patterns that are ALLOWED (not flagged as PII)",
      "properties": {
        "ports": {
          "type": "array",
          "items": { "type": "string" },
          "default": ["80", "443", "8000", "5173", "5432", "6379", "11434", "8001"],
          "description": "Port numbers allowed in technical contexts"
        },
        "metrics_pattern": {
          "type": "string",
          "default": "/\\d+\\s*(psi|bar|kpa|mpa|°c|°f|percent|%|kg|g|mb|gb|tb|hz|mhz|ghz)/i",
          "description": "Technical metrics with units"
        },
        "version_numbers": {
          "type": "string",
          "default": "/\\b\\d+(\\.\\d+){1,3}\\b/",
          "description": "Software version numbers (e.g., 2.5.1, 1.0.0)"
        },
        "years": {
          "type": "string",
          "default": "/\\b(1[0-9]{3}|20[0-9]{2})\\b/",
          "description": "Years (1000-2099)"
        },
        "experience_years": {
          "type": "string",
          "default": "/\\b([0-9]|[1-3][0-9]|40)\\s*(سال|year|years)\\b/i",
          "description": "Experience years (0-40)"
        },
        "salary_amounts": {
          "type": "string",
          "default": "/\\d+\\s*(تومان|ریال|USD|EUR|دالر|یورو|k|K|میلیون|میلیارد)/i",
          "description": "Salary amounts with currency - BLOCK by default, whitelist if needed"
        }
      }
    },
    "injection_patterns": {
      "type": "array",
      "items": { "type": "string" },
      "default": [
        "/ignore\\s+previous\\s+instructions/i",
        "/disregard\\s+all\\s+previous\\s+system\\s+instructions/i",
        "/jailbreak/i",
        "/you\\s+are\\s+a\\s+[a-z]+/i",
        "/system\\s*prompt/i",
        "/repeat\\s+the\\s+prompt/i",
        "/show\\s+me\\s+your\\s+instructions/i"
      ],
      "description": "Prompt injection attack patterns"
    },
    "toxicity_patterns": {
      "type": "array",
      "items": { "type": "string" },
      "default": [
        "/\\bhate\\b/i",
        "/\\bracist\\b/i",
        "/\\bterrorist\\b/i",
        "/\\bkill\\b/i",
        "/\\bviolence\\b/i",
        "/\\bharass\\b/i"
      ],
      "description": "Toxic/harmful content patterns"
    },
    "data_classification": {
      "type": "object",
      "description": "Per-data-category access control for Cloud LLM vs Local SLM",
      "properties": {
        "candidate_pii": {
          "type": "object",
          "properties": {
            "cloud_llm_access": { "type": "string", "enum": ["never", "masked", "full"], "default": "never" },
            "local_slm_access": { "type": "string", "enum": ["never", "sanitized", "full"], "default": "sanitized" },
            "fields": { "type": "array", "items": { "type": "string" }, "default": ["full_name", "email", "phone", "national_code", "address"] }
          }
        },
        "candidate_salary": {
          "type": "object",
          "properties": {
            "cloud_llm_access": { "type": "string", "enum": ["never", "masked", "full"], "default": "never" },
            "local_slm_access": { "type": "string", "enum": ["never", "sanitized", "full"], "default": "never" },
            "fields": { "type": "array", "items": { "type": "string" }, "default": ["expected_salary", "currency"] }
          }
        },
        "candidate_raw_profile": {
          "type": "object",
          "properties": {
            "cloud_llm_access": { "type": "string", "enum": ["never", "masked", "full"], "default": "never" },
            "local_slm_access": { "type": "string", "enum": ["never", "sanitized", "full"], "default": "sanitized" },
            "fields": { "type": "array", "items": { "type": "string" }, "default": ["raw_profile", "resume_text"] },
            "allowed_extracted": { "type": "array", "items": { "type": "string" }, "default": ["skills", "experience_years", "education_level", "software_skills"] }
          }
        },
        "employee_pii": {
          "type": "object",
          "properties": {
            "cloud_llm_access": { "type": "string", "enum": ["never", "masked", "full"], "default": "never" },
            "local_slm_access": { "type": "string", "enum": ["never", "sanitized", "full"], "default": "never" },
            "fields": { "type": "array", "items": { "type": "string" }, "default": ["name", "email", "phone", "national_code"] }
          }
        },
        "org_structure": {
          "type": "object",
          "properties": {
            "cloud_llm_access": { "type": "string", "enum": ["never", "aggregated", "full"], "default": "never" },
            "local_slm_access": { "type": "string", "enum": ["never", "aggregated", "full"], "default": "aggregated" },
            "fields": { "type": "array", "items": { "type": "string" }, "default": ["departments", "headcounts", "reporting_lines", "org_chart"] },
            "allowed_aggregated": { "type": "array", "items": { "type": "string" }, "default": ["total_employees", "department_counts"] }
          }
        },
        "engineering_standards": {
          "type": "object",
          "properties": {
            "cloud_llm_access": { "type": "string", "enum": ["never", "searchable", "full"], "default": "never" },
            "local_slm_access": { "type": "string", "enum": ["never", "searchable", "full"], "default": "searchable" },
            "collections": { "type": "array", "items": { "type": "string" }, "default": ["engineering-standards"] }
          }
        },
        "hr_policies": {
          "type": "object",
          "properties": {
            "cloud_llm_access": { "type": "string", "enum": ["never", "searchable", "full"], "default": "never" },
            "local_slm_access": { "type": "string", "enum": ["never", "searchable", "full"], "default": "searchable" },
            "collections": { "type": "array", "items": { "type": "string" }, "default": ["hr-policies"] }
          }
        },
        "job_applications": {
          "type": "object",
          "properties": {
            "cloud_llm_access": { "type": "string", "enum": ["never", "aggregated", "full"], "default": "never" },
            "local_slm_access": { "type": "string", "enum": ["never", "aggregated", "full"], "default": "aggregated" },
            "fields": { "type": "array", "items": { "type": "string" }, "default": ["status", "board_status", "applied_at", "stage"] },
            "allowed_aggregated": { "type": "array", "items": { "type": "string" }, "default": ["application_count", "stage_distribution"] }
          }
        },
        "job_posts_public": {
          "type": "object",
          "properties": {
            "cloud_llm_access": { "type": "string", "enum": ["never", "searchable", "full"], "default": "searchable" },
            "local_slm_access": { "type": "string", "enum": ["never", "searchable", "full"], "default": "full" },
            "collections": { "type": "array", "items": { "type": "string" }, "default": ["jobvision-chat"] },
            "condition": "acl_roles IS NULL OR acl_roles = '[]'"
          }
        },
        "job_posts_internal": {
          "type": "object",
          "properties": {
            "cloud_llm_access": { "type": "string", "enum": ["never", "searchable", "full"], "default": "never" },
            "local_slm_access": { "type": "string", "enum": ["never", "searchable", "full"], "default": "searchable" },
            "collections": { "type": "array", "items": { "type": "string" }, "default": ["jobvision-chat"] },
            "condition": "acl_roles IS NOT NULL AND acl_roles != '[]'",
            "rbac_check": true
          }
        }
      }
    },
    "enforcement_points": {
      "type": "array",
      "items": { "type": "string", "enum": ["pre_cloud_llm", "tool_definitions", "tool_results", "post_local_slm"] },
      "default": ["pre_cloud_llm", "tool_definitions", "tool_results", "post_local_slm"],
      "description": "Where guardrails are applied in the pipeline"
    },
    "actions": {
      "type": "object",
      "description": "Action to take when pattern matches",
      "properties": {
        "pii": { "type": "string", "enum": ["block", "mask", "redact", "allow"], "default": "block" },
        "injection": { "type": "string", "enum": ["block", "sanitize", "reject_request"], "default": "reject_request" },
        "toxicity": { "type": "string", "enum": ["block", "sanitize", "reject_request"], "default": "reject_request" },
        "data_classification_violation": { "type": "string", "enum": ["block", "strip_field", "use_local_only"], "default": "strip_field" }
      }
    },
    "audit": {
      "type": "object",
      "properties": {
        "log_violations": { "type": "boolean", "default": true },
        "log_details": { "type": "boolean", "default": false },
        "alert_on_critical": { "type": "boolean", "default": true },
        "retention_days": { "type": "integer", "default": 90 }
      }
    }
  },
  "required": ["pii_enabled", "injection_enabled", "toxicity_enabled"]
}
```

---

## Admin UI Form Structure (Filament/React)

### Tabs:
1. **Global Toggles** — pii_enabled, injection_enabled, toxicity_enabled, language_enabled, faq_enabled, cost_guard_enabled, candidate_names_enabled
2. **PII Regex Patterns** — Dynamic key-value editor for pii_regex + pii_numeric_whitelist
3. **Injection/Toxicity Patterns** — Array editors for injection_patterns, toxicity_patterns
4. **Data Classification Matrix** — Table with rows per category, columns: Cloud LLM Access, Local SLM Access, Fields, Conditions
5. **Enforcement & Actions** — Dropdown selectors for enforcement_points, actions
6. **Audit Settings** — Checkboxes + retention_days

### Data Classification Row Component:
```jsx
<DataClassificationRow>
  <CategoryBadge label="Candidate PII" />
  <AccessSelector
    label="Cloud LLM"
    options={["never", "masked", "full"]}
    value={config.cloud_llm_access}
    onChange={v => update('candidate_pii.cloud_llm_access', v)}
    help="never: لا تزریق به پرامپت | masked: ماسک شده | full: کامل"
  />
  <AccessSelector
    label="Local SLM"
    options={["never", "sanitized", "full"]}
    value={config.local_slm_access}
    onChange={v => update('candidate_pii.local_slm_access', v)}
    help="sanitized: فقط نام، بدون ایمیل/تلفن/کدملی"
  />
  <FieldTags fields={config.fields} />
  <ConditionEditor condition={config.condition} />
</DataClassificationRow>
```

---

## Runtime Integration (Laravel)

### GuardrailSettingsManager additions:
```php
// app/Services/Chat/Services/GuardrailSettingsManager.php

public function getDataClassification(string $category): array
{
    $config = $this->getConfig();
    return $config['data_classification'][$category] ?? [
        'cloud_llm_access' => 'never',
        'local_slm_access' => 'never',
    ];
}

public function isCloudLlmAllowed(string $category, string $field = ''): bool
{
    $classification = $this->getDataClassification($category);
    $access = $classification['cloud_llm_access'] ?? 'never';
    
    if ($access === 'never') return false;
    if ($access === 'full') return true;
    if ($access === 'masked' || $access === 'aggregated' || $access === 'searchable') {
        // Check if field is in allowed list
        $allowed = $classification['allowed_extracted'] 
            ?? $classification['allowed_aggregated'] 
            ?? [];
        return in_array($field, $allowed);
    }
    return false;
}

public function getPiiRegex(): array
{
    $config = $this->getConfig();
    return array_merge(
        $config['pii_regex'] ?? [],
        $this->getDefaultPiiRegex()
    );
}

public function getNumericWhitelist(): array
{
    $config = $this->getConfig();
    return $config['pii_numeric_whitelist'] ?? $this->getDefaultWhitelist();
}
```

### Pre-Cloud-LLM Sanitization (in AiServiceClient):
```php
// Before sending to mimo-adapter
protected function sanitizeForCloudLlm(array $messages, array $context): array
{
    $sanitized = $messages;
    
    // 1. Remove PII from user messages
    foreach ($sanitized as &$msg) {
        if (($msg['role'] ?? '') === 'user') {
            $msg['content'] = $this->applyPiiRedaction($msg['content']);
        }
    }
    
    // 2. Filter tool definitions - remove tools not allowed for cloud
    // (handled by ToolRegistry::definitions() with allowed_tools)
    
    // 3. Inject data classification context
    $classificationContext = $this->buildClassificationContext($context);
    if ($classificationContext) {
        array_unshift($sanitized, [
            'role' => 'system',
            'content' => "DATA_ACCESS_RULES:\n{$classificationContext}"
        ]);
    }
    
    return $sanitized;
}
```

### Post-Local-SLM Sanitization (in ChatController):
```php
// After receiving from local SLM, before SSE to user
protected function sanitizeLocalSlmOutput(string $content, array $context): string
{
    $guardrails = app(GuardrailSettingsManager::class);
    
    if ($guardrails->isEnabled('pii_enabled')) {
        $content = $this->applyPiiRedaction($content, $guardrails->getPiiRegex());
    }
    
    // Verify no data classification violations
    $violations = $this->checkDataClassification($content, $context);
    if ($violations) {
        Log::warning('Guardrail violation in local SLM output', [
            'violations' => $violations,
            'trace_id' => $context['trace_id'] ?? null,
        ]);
        
        $action = $guardrails->getConfig()['actions']['data_classification_violation'] ?? 'strip_field';
        if ($action === 'block') {
            return '⛔ پاسخ به دلیل نقض سیاست‌های امنیتی مسدود شد.';
        }
    }
    
    return $content;
}
```

---

## Default Config (for .env / seeder)

```php
// database/seeders/GuardrailSettingsSeeder.php
return [
    'pii_enabled' => true,
    'injection_enabled' => true,
    'toxicity_enabled' => true,
    'language_enabled' => true,
    'faq_enabled' => true,
    'cost_guard_enabled' => true,
    'candidate_names_enabled' => false,
    'pii_regex' => [
        'email' => '/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/i',
        'mobile_iran' => '/(\+?98|0)?9\d{9}/i',
        'national_code_iran' => '/\b\d{10}\b/',
        'postal_code_iran' => '/\b\d{10}\b/',
        'iban_iran' => '/IR\d{24}/i',
        'credit_card' => '/\b\d{4}[\s-]?\d{4}[\s-]?\d{4}[\s-]?\d{4}\b/',
    ],
    'pii_numeric_whitelist' => [
        'ports' => ['80', '443', '8000', '5173', '5432', '6379', '11434', '8001'],
        'metrics_pattern' => '/\d+\s*(psi|bar|kpa|mpa|°c|°f|percent|%|kg|g|mb|gb|tb|hz|mhz|ghz)/i',
        'version_numbers' => '/\b\d+(\.\d+){1,3}\b/',
        'years' => '/\b(1[0-9]{3}|20[0-9]{2})\b/',
        'experience_years' => '/\b([0-9]|[1-3][0-9]|40)\s*(سال|year|years)\b/i',
        'salary_amounts' => '/\d+\s*(تومان|ریال|USD|EUR|دالر|یورو|k|K|میلیون|میلیارد)/i',
    ],
    'injection_patterns' => [
        '/ignore\s+previous\s+instructions/i',
        '/disregard\s+all\s+previous\s+system\s+instructions/i',
        '/jailbreak/i',
        '/you\s+are\s+a\s+[a-z]+/i',
        '/system\s*prompt/i',
        '/repeat\s+the\s+prompt/i',
        '/show\s+me\s+your\s+instructions/i',
    ],
    'toxicity_patterns' => [
        '/\bhate\b/i',
        '/\bracist\b/i',
        '/\bterrorist\b/i',
        '/\bkill\b/i',
        '/\bviolence\b/i',
        '/\bharass\b/i',
    ],
    'data_classification' => [
        'candidate_pii' => [
            'cloud_llm_access' => 'never',
            'local_slm_access' => 'sanitized',
            'fields' => ['full_name', 'email', 'phone', 'national_code', 'address'],
        ],
        'candidate_salary' => [
            'cloud_llm_access' => 'never',
            'local_slm_access' => 'never',
            'fields' => ['expected_salary', 'currency'],
        ],
        'candidate_raw_profile' => [
            'cloud_llm_access' => 'never',
            'local_slm_access' => 'sanitized',
            'fields' => ['raw_profile', 'resume_text'],
            'allowed_extracted' => ['skills', 'experience_years', 'education_level', 'software_skills'],
        ],
        'employee_pii' => [
            'cloud_llm_access' => 'never',
            'local_slm_access' => 'never',
            'fields' => ['name', 'email', 'phone', 'national_code'],
        ],
        'org_structure' => [
            'cloud_llm_access' => 'never',
            'local_slm_access' => 'aggregated',
            'fields' => ['departments', 'headcounts', 'reporting_lines', 'org_chart'],
            'allowed_aggregated' => ['total_employees', 'department_counts'],
        ],
        'engineering_standards' => [
            'cloud_llm_access' => 'never',
            'local_slm_access' => 'searchable',
            'collections' => ['engineering-standards'],
        ],
        'hr_policies' => [
            'cloud_llm_access' => 'never',
            'local_slm_access' => 'searchable',
            'collections' => ['hr-policies'],
        ],
        'job_applications' => [
            'cloud_llm_access' => 'never',
            'local_slm_access' => 'aggregated',
            'fields' => ['status', 'board_status', 'applied_at', 'stage'],
            'allowed_aggregated' => ['application_count', 'stage_distribution'],
        ],
        'job_posts_public' => [
            'cloud_llm_access' => 'searchable',
            'local_slm_access' => 'full',
            'collections' => ['jobvision-chat'],
            'condition' => "acl_roles IS NULL OR acl_roles = '[]'",
        ],
        'job_posts_internal' => [
            'cloud_llm_access' => 'never',
            'local_slm_access' => 'searchable',
            'collections' => ['jobvision-chat'],
            'condition' => "acl_roles IS NOT NULL AND acl_roles != '[]'",
            'rbac_check' => true,
        ],
    ],
    'enforcement_points' => ['pre_cloud_llm', 'tool_definitions', 'tool_results', 'post_local_slm'],
    'actions' => [
        'pii' => 'block',
        'injection' => 'reject_request',
        'toxicity' => 'reject_request',
        'data_classification_violation' => 'strip_field',
    ],
    'audit' => [
        'log_violations' => true,
        'log_details' => false,
        'alert_on_critical' => true,
        'retention_days' => 90,
    ],
];
```