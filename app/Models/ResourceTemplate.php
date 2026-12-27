<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ResourceTemplate extends Model
{
    protected $fillable = [
        'name', 'type', 'description', 'content', 'files', 'variables', 'is_active',
    ];

    protected $casts = [
        'variables' => 'array',
        'files' => 'array',
        'is_active' => 'boolean',
    ];

    /**
     * Replaces {{placeholder}} tokens in the template content with the given values.
     */
    public function render(array $values): string
    {
        $content = $this->content;

        foreach ($values as $key => $value) {
            $content = str_replace('{{'.$key.'}}', $value, $content);
        }

        return $content;
    }

    /**
     * Replaces {{placeholder}} tokens across every file in a multi-file
     * template (e.g. terraform: main.tf/variables.tf/outputs.tf).
     */
    public function renderFiles(array $values): array
    {
        $rendered = [];

        foreach ($this->files ?? [] as $filename => $fileContent) {
            foreach ($values as $key => $value) {
                $fileContent = str_replace('{{'.$key.'}}', $value, $fileContent);
            }
            $rendered[$filename] = $fileContent;
        }

        return $rendered;
    }

    public function isMultiFile(): bool
    {
        return ! empty($this->files);
    }

    public function isSupportedType(): bool
    {
        return in_array($this->type, [
            'docker',
            'compose',
            'k8s-deployment',
            'dockerfile',
            'docker-command',
            'k8s-command',
        ], true);
    }
}
