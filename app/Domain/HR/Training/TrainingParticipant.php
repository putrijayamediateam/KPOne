<?php

namespace App\Domain\HR\Training;

use App\Domain\HR\Records\Models\Document;
use App\Domain\HR\Records\Models\Worker;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person on one course.
 *
 * @property int $id
 * @property string $public_id
 * @property int $training_id
 * @property int $worker_id
 * @property string $status registered, attended, absent or removed
 * @property int|null $document_id
 * @property-read Worker $worker
 * @property-read Training $training
 * @property-read Document|null $document
 */
#[Guarded(['*'])]
class TrainingParticipant extends Model
{
    protected $table = 'hr_training_participants';

    /** @return BelongsTo<Worker, $this> */
    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class, 'worker_id');
    }

    /** @return BelongsTo<Training, $this> */
    public function training(): BelongsTo
    {
        return $this->belongsTo(Training::class, 'training_id');
    }

    /** @return BelongsTo<Document, $this> the certificate, while it is still in the staff file */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id')->where('status', 'active');
    }
}
