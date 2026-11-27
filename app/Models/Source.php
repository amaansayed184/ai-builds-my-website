<?php

namespace App\Models;

use App\Enums\FetchStatus;
use App\Enums\SourceType;
use Database\Factories\SourceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One thing we read the business details from: an uploaded file, a link, a
 * search result or a note typed by the owner.
 *
 * @property int $id
 * @property int $site_id
 * @property SourceType $type
 * @property string|null $label
 * @property string|null $url
 * @property string|null $path
 * @property string|null $original_name
 * @property string|null $mime_type
 * @property int|null $size
 * @property string|null $raw_text
 * @property FetchStatus|null $fetch_status
 * @property string|null $fail_reason
 * @property Carbon|null $fetched_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'type',
    'label',
    'url',
    'path',
    'original_name',
    'mime_type',
    'size',
    'raw_text',
    'fetch_status',
    'fail_reason',
    'fetched_at',
])]
class Source extends Model
{
    /** @use HasFactory<SourceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => SourceType::class,
            'fetch_status' => FetchStatus::class,
            'fetched_at' => 'datetime',
            'size' => 'integer',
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
     * @return HasMany<Fact, $this>
     */
    public function facts(): HasMany
    {
        return $this->hasMany(Fact::class);
    }
}
