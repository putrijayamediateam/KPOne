<?php

namespace App\Domain\Visit\Billing\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Access\TransactionalActorAuthority;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Visit\Billing\Models\PanelRemittance;
use App\Domain\Visit\Billing\Models\PanelRemittanceAdvice;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Billing and Panel rebuild, page 8 (owner, 28 Dec 2026): keep the Panel's remittance advice with a Panel payment.
 * One file per payment, attached when the payment is recorded or later; never changed or deleted.
 */
final class PanelRemittanceAdviceService
{
    public const DISK = 'local';

    public const MAX_BYTES = 5 * 1024 * 1024;

    private const TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    public function __construct(
        private BranchAccessService $branches,
        private TransactionalActorAuthority $authority,
        private AuditRecorder $audit,
    ) {}

    /** Checked before a payment is recorded, so a wrong file never leaves a payment without its advice. */
    public function check(UploadedFile $file, string $field = 'advice'): string
    {
        $path = $file->getRealPath();
        $mime = $path === false ? '' : (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (! $file->isValid() || ! isset(self::TYPES[$mime]) || $file->getSize() < 1 || $file->getSize() > self::MAX_BYTES) {
            throw ValidationException::withMessages([$field => 'Upload a PDF, JPG or PNG of at most 5 MB.']);
        }

        return $mime;
    }

    /** @param array<string, mixed> $a */
    public function attach(User $actor, string $remittancePublicId, array $a, UploadedFile $file): PanelRemittanceAdvice
    {
        Validator::make($a, ['expected_branch_id' => ['required', 'integer', 'min:1']])->validate();
        $mime = $this->check($file);
        $paths = [];

        try {
            $advice = DB::transaction(function () use ($actor, $remittancePublicId, $a, $file, $mime, &$paths): PanelRemittanceAdvice {
                $branch = $this->authority->branch($actor, $a['expected_branch_id']);
                $actor = $this->authority->lock($actor, $branch, PanelRemittanceService::PERMISSION);
                $remittance = PanelRemittance::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
                    ->where('public_id', strtolower($remittancePublicId))->lockForUpdate()->first();
                if ($remittance === null) {
                    throw ValidationException::withMessages(['advice' => 'This Panel payment is not recorded at this branch. Reload the page.']);
                }
                $hash = hash_file('sha256', (string) $file->getRealPath()) ?: str_repeat('0', 64);
                $existing = PanelRemittanceAdvice::query()->where('panel_remittance_id', $remittance->id)->first();
                if ($existing !== null) {
                    // A retry with the same file is the same attachment; another file is refused.
                    if ($existing->sha256 === $hash) {
                        return $existing;
                    }
                    throw ValidationException::withMessages(['advice' => 'This payment already has its remittance advice.']);
                }
                if (DB::table('panel_claim_payment_reversals')->where('organisation_id', $actor->organisation_id)
                    ->where('panel_remittance_id', $remittance->id)->exists()) {
                    throw ValidationException::withMessages(['advice' => 'This payment was reversed. Attach the advice to the correct payment.']);
                }
                $publicId = (string) Str::uuid();
                $path = "panel-remittances/{$actor->organisation_id}/{$branch->id}/{$remittance->public_id}/{$publicId}.".self::TYPES[$mime];
                $paths[] = $path;
                if (Storage::disk(self::DISK)->putFileAs(dirname($path), $file, basename($path)) === false) {
                    throw new \RuntimeException('Remittance advice storage failed.');
                }
                $advice = new PanelRemittanceAdvice;
                $advice->forceFill([
                    'public_id' => $publicId,
                    'organisation_id' => $actor->organisation_id,
                    'branch_id' => $branch->id,
                    'panel_remittance_id' => $remittance->id,
                    'original_name' => Str::limit(preg_replace('/[^\p{L}\p{N} ._()-]+/u', '_', (string) $file->getClientOriginalName()) ?: 'advice', 200, ''),
                    'mime_type' => $mime,
                    'size_bytes' => (int) $file->getSize(),
                    'sha256' => $hash,
                    'storage_path' => $path,
                    'uploaded_by_user_id' => $actor->id,
                ])->save();
                $this->audit->record('panel_remittance.advice_attached', $remittance, ['mime_type' => $mime, 'size_bytes' => $advice->size_bytes], $actor, $branch);

                return $advice;
            }, 3);
        } catch (\Throwable $e) {
            foreach ($paths as $path) {
                Storage::disk(self::DISK)->delete($path);
            }

            throw $e;
        }
        // A retried transaction may have written an earlier file before it rolled back.
        foreach ($paths as $path) {
            if ($path !== $advice->storage_path) {
                Storage::disk(self::DISK)->delete($path);
            }
        }

        return $advice;
    }

    /** The advice of a payment at the person's active branch, for those who record or reverse Panel payments. */
    public function find(User $actor, string $remittancePublicId): PanelRemittanceAdvice
    {
        $branch = $this->branches->activeBranch($actor);
        abort_unless($branch && $branch->organisation_id === $actor->organisation_id, 404);
        abort_unless($actor->can(PanelRemittanceService::PERMISSION) || $actor->can(PanelPaymentCorrectionService::PERMISSION), 403);
        $remittance = PanelRemittance::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
            ->where('public_id', strtolower($remittancePublicId))->first();
        abort_if($remittance === null, 404);
        $advice = PanelRemittanceAdvice::query()->where('panel_remittance_id', $remittance->id)->first();
        abort_if($advice === null, 404);

        return $advice;
    }
}
