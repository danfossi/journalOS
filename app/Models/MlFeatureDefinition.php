<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $feature_key
 * @property string $name
 * @property string $domain
 * @property string $description
 * @property string $data_type
 * @property array<int, string> $source_fields
 * @property array<string, mixed>|null $transformation_spec
 * @property string $version
 * @property string $missing_policy
 * @property string $sensitivity
 * @property string $temporal_semantics
 * @property bool $is_active
 */
final class MlFeatureDefinition extends Model
{
    protected $table = 'ml_feature_definitions';

    protected $fillable = [
        'feature_key',
        'name',
        'domain',
        'description',
        'data_type',
        'source_fields',
        'transformation_spec',
        'version',
        'missing_policy',
        'sensitivity',
        'temporal_semantics',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_fields' => 'array',
            'transformation_spec' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
