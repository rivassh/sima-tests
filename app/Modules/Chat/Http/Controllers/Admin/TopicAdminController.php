<?php

namespace App\Modules\Chat\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RBAC\AuditLog;
use App\Models\Topic;
use App\Services\Chat\TopicPluginManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class TopicAdminController extends Controller
{
    public function index()
    {
        $topics = Topic::orderBy('sort_order')->get();
        $auditLogs = AuditLog::where('target_type', 'chat_topic')
            ->with('user')
            ->latest()
            ->take(20)
            ->get();

        return view('admin.chat.topics', compact('topics', 'auditLogs'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'slug' => 'required|string|max:64|regex:/^[a-z0-9_-]+$/',
            'label' => 'required|string|max:128',
            'default_collection' => 'nullable|string',
            'enabled' => 'sometimes|boolean',
            'collections' => 'nullable|json',
            'allowed_tools' => 'nullable|json',
            'examples' => 'nullable|json',
            'prompt_base_slug' => 'nullable|string',
            'prompt_classifier_slug' => 'nullable|string',
            'guardrail_config' => 'nullable|json',
            'guardrail_rules' => 'nullable|json',
            'chat_actions_config' => 'nullable|json',
            'sort_order' => 'nullable|integer',
            'source' => 'nullable|string',
            'package_name' => 'nullable|string',
        ]);

        $data = $this->prepareTopicData($validated, $request);

        $topic = Topic::create($data);
        Cache::tags('topics')->flush();

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'chat_topic_created',
            'target_type' => 'chat_topic',
            'target_id' => $topic->slug,
            'changes' => ['created' => $data],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()->route('admin.chat.topics.index')->with('status', 'Topic created');
    }

    public function update(Request $request, Topic $topic)
    {
        $previous = $topic->only([
            'slug', 'label', 'description', 'icon', 'enabled', 'sort_order',
            'default_collection', 'collections', 'allowed_tools', 'examples',
            'prompt_base_slug', 'prompt_classifier_slug',
            'guardrail_config', 'guardrail_rules', 'chat_actions_config',
            'source', 'package_name',
        ]);

        $validated = $request->validate([
            'label' => 'required|string|max:128',
            'default_collection' => 'nullable|string',
            'enabled' => 'sometimes|boolean',
            'collections' => 'nullable|json',
            'allowed_tools' => 'nullable|json',
            'examples' => 'nullable|json',
            'prompt_base_slug' => 'nullable|string',
            'prompt_classifier_slug' => 'nullable|string',
            'guardrail_config' => 'nullable|json',
            'guardrail_rules' => 'nullable|json',
            'chat_actions_config' => 'nullable|json',
            'sort_order' => 'nullable|integer',
            'source' => 'nullable|string',
            'package_name' => 'nullable|string',
        ]);

        $data = $this->prepareTopicData($validated, $request);

        $topic->update($data);
        Cache::tags('topics')->flush();

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'chat_topic_updated',
            'target_type' => 'chat_topic',
            'target_id' => $topic->slug,
            'changes' => [
                'previous' => $previous,
                'current' => $data,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()->route('admin.chat.topics.index')->with('status', 'Topic updated');
    }

    public function destroy(Request $request, Topic $topic)
    {
        $slug = $topic->slug;
        $topic->delete();
        Cache::tags('topics')->flush();

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'chat_topic_deleted',
            'target_type' => 'chat_topic',
            'target_id' => $slug,
            'changes' => ['deleted' => $slug],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()->route('admin.chat.topics.index')->with('status', 'Topic deleted');
    }

    public function sync(Request $request)
    {
        app(TopicPluginManager::class)->syncFromComposer();

        return redirect()->route('admin.chat.topics.index')
            ->with('status', 'Synced from composer packages.');
    }

    protected function prepareTopicData(array $validated, Request $request): array
    {
        $jsonFields = [
            'collections', 'allowed_tools', 'examples',
            'guardrail_config', 'guardrail_rules', 'chat_actions_config',
        ];

        foreach ($jsonFields as $field) {
            if (isset($validated[$field]) && $validated[$field] !== null && $validated[$field] !== '') {
                $decoded = json_decode($validated[$field], true);
                $validated[$field] = is_array($decoded) ? $decoded : [];
            } else {
                $validated[$field] = null;
            }
        }

        $validated['enabled'] = $request->boolean('enabled');

        return $validated;
    }
}
