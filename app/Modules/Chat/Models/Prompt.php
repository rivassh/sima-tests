<?php

namespace App\Modules\Chat\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A stored prompt template used to assemble the system prompt at runtime.
 *
 * Templates support `{{variable}}` placeholders that are rendered by
 * PromptBuilder before being sent to the LLM. Blade directives are never
 * evaluated on DB-stored content (injection risk).
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $type base | topic | classifier
 * @property string|null $intent populated for topic prompts
 * @property string $content
 * @property array|null $variables
 * @property array|null $config
 * @property int $version
 * @property bool $is_active
 * @property bool $is_default
 * @property string|null $description
 */
class Prompt extends Model
{
    use SoftDeletes;

    public $timestamps = true;

    protected $table = 'prompts';

    protected $fillable = [
        'slug',
        'name',
        'type',
        'intent',
        'content',
        'variables',
        'config',
        'version',
        'is_active',
        'is_default',
        'description',
    ];

    protected $casts = [
        'variables' => 'array',
        'config' => 'array',
        'version' => 'integer',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
    ];

    /**
     * Scope to active rows of a given type.
     */
    public function scopeActive($query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Scope to a given type.
     */
    public function scopeOfType($query, string $type): void
    {
        $query->where('type', $type);
    }

    /**
     * Scope to a given intent (topic prompts).
     */
    public function scopeForIntent($query, ?string $intent): void
    {
        $query->where('intent', $intent);
    }
}
