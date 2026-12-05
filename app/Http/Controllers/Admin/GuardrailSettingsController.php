<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RBAC\AuditLog;
use App\Modules\Chat\Services\GuardrailSettingsManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

class GuardrailSettingsController extends Controller
{
    /**
     * Human-readable labels for the admin-exposed guardrail keys.
     *
     * @var array<string, string>
     */
    protected const LABELS = [
        'pii_enabled' => 'PII Detection',
        'injection_enabled' => 'Prompt Injection Detection',
        'toxicity_enabled' => 'Toxicity Detection',
        'language_enabled' => 'Language Filter',
        'faq_enabled' => 'FAQ Interception',
        'cost_guard_enabled' => 'Cost Budget Guard',
        'candidate_names_enabled' => 'Candidate Names Detection',
        'candidate_name_searchable' => 'Candidate Name Searchable',
        'candidate_name_sendable_to_llm' => 'Candidate Name Sendable to LLM',
        'candidate_name_displayable' => 'Candidate Name Displayable',
    ];

    protected GuardrailSettingsManager $settings;

    public function __construct(GuardrailSettingsManager $settings)
    {
        $this->settings = $settings;
    }

    /**
     * Display the guardrails management page.
     */
    public function index(): View
    {
        $settings = [];

        foreach (GuardrailSettingsManager::ADMIN_KEYS as $key) {
            $resolved = $this->settings->get($key);
            $settings[] = [
                'key' => $key,
                'label' => self::LABELS[$key] ?? $key,
                'is_enabled' => $resolved['is_enabled'],
                'rules_json' => $resolved['rules_json'],
                'updated_by' => $resolved['updated_by'],
                'updated_at' => $resolved['updated_at'],
            ];
        }

        // Recent audit log for guardrail changes.
        $auditLogs = AuditLog::where('target_type', 'chat_guardrail_setting')
            ->with('user')
            ->latest()
            ->limit(20)
            ->get();

        return view('admin.guardrails', [
            'settings' => $settings,
            'auditLogs' => $auditLogs,
        ]);
    }

    /**
     * Update a single guardrail setting.
     *
     * Request body: { is_enabled: bool, rules_json?: array }
     */
    public function update(Request $request, string $key): JsonResponse
    {
        if (! in_array($key, GuardrailSettingsManager::ADMIN_KEYS, true)) {
            throw new HttpException(404, 'Unknown guardrail setting.');
        }

        $validated = $request->validate([
            'is_enabled' => 'required|boolean',
            'rules_json' => 'sometimes|array',
        ]);

        $previous = $this->settings->get($key);

        $this->settings->set(
            key: $key,
            isEnabled: (bool) $validated['is_enabled'],
            rulesJson: $validated['rules_json'] ?? $previous['rules_json'],
            updatedBy: $request->user()?->getAuthIdentifier(),
        );

        // Audit log entry for the change.
        AuditLog::create([
            'user_id' => $request->user()?->getAuthIdentifier(),
            'action' => 'guardrail_setting_updated',
            'target_type' => 'chat_guardrail_setting',
            'target_id' => $key,
            'changes' => [
                'key' => $key,
                'previous' => [
                    'is_enabled' => $previous['is_enabled'],
                    'rules_json' => $previous['rules_json'],
                ],
                'current' => [
                    'is_enabled' => (bool) $validated['is_enabled'],
                    'rules_json' => $validated['rules_json'] ?? $previous['rules_json'],
                ],
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Guardrail setting updated.',
            'setting' => $this->settings->get($key),
        ]);
    }
}
