<?php

namespace App\Models;

use App\Enums\SectionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One block of the generated website (hero, about, contact...).
 *
 * @property int $id
 * @property int $site_id
 * @property string $key
 * @property string $title
 * @property int $position
 * @property array<string, mixed>|null $content
 * @property array<int, array{field: string, text: string, reason: string}>|null $guard_notes
 * @property SectionStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['key', 'title', 'position', 'content', 'guard_notes', 'status'])]
class Section extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'content' => 'array',
            'guard_notes' => 'array',
            'status' => SectionStatus::class,
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Site, $this>
     */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /**
     * @return HasMany<SectionVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(SectionVersion::class);
    }
}
