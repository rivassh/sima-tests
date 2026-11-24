<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Topic extends Model
{
    protected $table = 'topics';

    protected $fillable = [
        'slug', 'label', 'description', 'icon', 'enabled', 'sort_order',
        'default_collection', 'collections', 'allowed_tools', 'examples',
        'prompt_base_slug', 'prompt_classifier_slug',
        'guardrail_config', 'guardrail_rules', 'chat_actions_config',
        'source', 'package_name',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'sort_order' => 'integer',
        'collections' => 'array',
        'allowed_tools' => 'array',
        'examples' => 'array',
        'guardrail_config' => 'array',
        'guardrail_rules' => 'array',
        'chat_actions_config' => 'array',
    ];
}