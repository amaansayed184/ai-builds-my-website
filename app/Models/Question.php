<?php

namespace App\Models;

use App\Enums\QuestionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A question we ask the owner when a fact is missing or two sources disagree.
 *
 * @property int $id
 * @property int $site_id
 * @property string|null $field
 * @property string $question
 * @property QuestionStatus $status
 * @property string|null $answer
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['field', 'question', 'status', 'answer'])]
class Question extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => QuestionStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Site, $this>
     */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
