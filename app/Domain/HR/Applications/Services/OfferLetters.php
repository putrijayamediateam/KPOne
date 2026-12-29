<?php

namespace App\Domain\HR\Applications\Services;

use App\Domain\HR\Applications\ApplicationPermissions;
use App\Domain\HR\Letters\Services\LetterService;
use App\Domain\HR\Records\Services\RecordSupport;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Offer letters (owner, 28 Dec 2026, prototype idea 19): HR issues an offer to a candidate who passed, prints and signs it
 * by hand, and records the reply. Same number series, letterhead and frozen encrypted snapshot as LetterService. The
 * clinic's own template of the type "offer" is used when there is one, else the sample wording below, which the clinic
 * must check before real use. Nothing is sent to the candidate, and audit holds ids and codes only, never the pay or name.
 */
final class OfferLetters
{
    public const PROBATION = ['3' => ['3 months', '3 bulan'], '6' => ['6 months', '6 bulan'], 'none' => ['None', 'Tiada']];

    public const PAY_UNITS = ['month' => ['a month', 'sebulan'], 'hour' => ['an hour', 'sejam']];

    private const SAMPLE = [
        'en' => ['Offer of employment', "Dear {name},\n\nWe are pleased to offer you the position of {position} at Klinik Putrijaya, {branch}.\n\nStart date: {start_date}\nPay: {salary}\nProbation: {probation}\n\nPlease sign and return this letter by {reply_by} to accept."],
        'bm' => ['Tawaran pekerjaan', "Kepada {name},\n\nKami dengan sukacitanya menawarkan anda jawatan {position} di Klinik Putrijaya, {branch}.\n\nTarikh mula: {start_date}\nGaji: {salary}\nTempoh percubaan: {probation}\n\nSila tandatangan dan pulangkan surat ini sebelum atau pada {reply_by} untuk menerima."],
    ];

    public function __construct(private RecordSupport $support, private LetterService $letters) {}

    /**
     * The filled letter before it is issued. Nothing is stored or numbered.
     *
     * @param  array<string, mixed>  $input
     * @return array{title:string, body:string, templateVersionId:int, sample:bool}
     */
    public function preview(User $actor, string $applicationId, array $input): array
    {
        return DB::transaction(function () use ($actor, $applicationId, $input): array {
            $actor = $this->support->authority->lock($actor, ApplicationPermissions::MANAGE);
            $application = $this->application($actor, $applicationId, false);
            $terms = $this->terms($actor, $input);
            $template = $this->template($actor, $terms['language']);
            $today = CarbonImmutable::now($this->letters->zone((int) $actor->organisation_id));

            return ['title' => $template['title'], 'body' => $this->fill($template['body'], $this->name($application), $terms, 'HRL/'.$today->year.'/……', $today),
                'templateVersionId' => $template['id'], 'sample' => $template['id'] === 0];
        });
    }

    /**
     * Issues the offer. An unanswered earlier offer is replaced; an accepted one stays.
     *
     * @param  array<string, mixed>  $input  the terms, expected_template_version_id, expected_offer (the latest offer shown, or empty), idempotency_key
     */
    public function issue(User $actor, string $applicationId, array $input): string
    {
        $key = $this->support->key($input['idempotency_key'] ?? null);

        return DB::transaction(function () use ($actor, $applicationId, $input, $key): string {
            $actor = $this->support->lock($actor, ApplicationPermissions::MANAGE);
            $hash = $this->support->hash([$actor->id, 'job_offer_issue', $applicationId, ...array_map(fn (string $f): mixed => $input[$f] ?? null,
                ['job_title', 'branch_id', 'start_date', 'pay', 'pay_unit', 'probation', 'reply_by', 'language'])]);
            if (($replay = $this->support->replay($actor, $key, 'job_offer_issue', $hash)) !== null) {
                return $replay;
            }
            $application = $this->application($actor, $applicationId, true);
            $terms = $this->terms($actor, $input);
            $template = $this->template($actor, $terms['language'], true);
            if (filter_var($input['expected_template_version_id'] ?? null, FILTER_VALIDATE_INT) !== $template['id']) {
                throw ValidationException::withMessages(['offer' => 'The letter template was changed since you opened the preview. Check the preview again.']);
            }
            $last = DB::table('hr_job_offers')->where('application_id', $application->id)->orderByDesc('id')->lockForUpdate()->first();
            if ((string) ($input['expected_offer'] ?? '') !== (string) $last?->public_id) {
                throw ValidationException::withMessages(['offer' => 'Another offer was issued for this candidate. Reload the page.']);
            }
            if ($last?->reply === 'accepted') {
                throw ValidationException::withMessages(['offer' => 'This candidate already accepted an offer.']);
            }
            $now = CarbonImmutable::now($this->letters->zone((int) $actor->organisation_id));
            $utc = $now->utc();
            $letterhead = $this->letters->letterhead($terms['branch']);
            $number = $this->letters->nextNumber((int) $actor->organisation_id, (int) $now->year);
            $reference = sprintf('HRL/%d/%06d', $now->year, $number);
            $replaces = $last !== null && $last->reply === null ? $last : null;
            $json = json_encode(['version' => 1, 'reference' => $reference, 'type' => 'offer', 'language' => $terms['language'], 'title' => $template['title'],
                'recipient' => $this->name($application), 'date' => $this->letters->date($now, $terms['language']),
                'body' => $this->fill($template['body'], $this->name($application), $terms, $reference, $now),
                'letterhead' => $letterhead, 'replaces' => $replaces?->reference], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            if ($replaces !== null) {
                DB::table('hr_job_offers')->where('id', $replaces->id)->update(['replaced_at' => $utc, 'lock_version' => (int) $replaces->lock_version + 1, 'updated_at' => $utc]);
            }
            $publicId = (string) Str::uuid();
            $id = DB::table('hr_job_offers')->insertGetId(['public_id' => $publicId, 'organisation_id' => $actor->organisation_id, 'application_id' => $application->id,
                'template_version_id' => $template['id'] ?: null, 'language' => $terms['language'], 'year' => (int) $now->year, 'number' => $number, 'reference' => $reference,
                'snapshot_encrypted' => Crypt::encryptString($json), 'snapshot_hash' => hash('sha256', $json), 'reply_by' => $terms['reply_by']->toDateString(),
                'issued_by_user_id' => $actor->id, 'issued_at' => $utc, 'lock_version' => 1, 'created_at' => $utc, 'updated_at' => $utc]);
            $this->support->remember($actor, $key, 'job_offer_issue', $hash, $publicId);
            $this->support->audit->record('hr.applications.offer_issued', null, ['application_id' => (int) $application->id, 'offer_id' => $id,
                'replaces_offer_id' => $replaces?->id], $actor, null, $actor->organisation_id);

            return $publicId;
        }, 3);
    }

    /**
     * Records the candidate's reply, or clears one recorded by mistake.
     *
     * @param  array<string, mixed>  $input  reply (accepted, declined or empty), expected_lock_version, idempotency_key
     */
    public function reply(User $actor, string $applicationId, string $offerId, array $input): void
    {
        $key = $this->support->key($input['idempotency_key'] ?? null);
        $reply = ($input['reply'] ?? '') === '' ? null : $input['reply'];
        if (! in_array($reply, [null, 'accepted', 'declined'], true)) {
            throw ValidationException::withMessages(['offer' => 'Choose accepted or declined.']);
        }
        DB::transaction(function () use ($actor, $applicationId, $offerId, $input, $key, $reply): void {
            $actor = $this->support->lock($actor, ApplicationPermissions::MANAGE);
            $hash = $this->support->hash([$actor->id, 'job_offer_reply', $offerId, $reply]);
            if ($this->support->replay($actor, $key, 'job_offer_reply', $hash) !== null) {
                return;
            }
            $application = $this->application($actor, $applicationId, true);
            $offer = $this->offer((int) $application->id, $offerId, true);
            $this->support->assertLock($offer, $input);
            $newest = (int) DB::table('hr_job_offers')->where('application_id', $application->id)->max('id');
            if ($offer->replaced_at !== null || (int) $offer->id !== $newest) {
                throw ValidationException::withMessages(['offer' => 'A newer offer was issued. Record the reply on that one.']);
            }
            if ($reply === null && (DB::table('hr_locum_hires')->where('application_id', $application->id)->exists()
                || DB::table('hr_staff_account_requests')->where('application_id', $application->id)->whereIn('status', ['open', 'done'])->exists())) {
                throw ValidationException::withMessages(['offer' => 'An account was already asked for this candidate, so the reply stays.']);
            }
            $now = now()->utc();
            DB::table('hr_job_offers')->where('id', $offer->id)->update(['reply' => $reply, 'replied_at' => $reply === null ? null : $now,
                'reply_recorded_by_user_id' => $reply === null ? null : $actor->id, 'lock_version' => (int) $offer->lock_version + 1, 'updated_at' => $now]);
            $this->support->remember($actor, $key, 'job_offer_reply', $hash, $offerId);
            $this->support->audit->record('hr.applications.offer_reply_recorded', null, ['application_id' => (int) $application->id, 'offer_id' => (int) $offer->id,
                'reply' => $reply ?? 'cleared'], $actor, null, $actor->organisation_id);
        }, 3);
    }

    /**
     * Records the open, then returns the letter as issued.
     *
     * @return array<string, mixed>
     */
    public function open(User $actor, string $applicationId, string $offerId): array
    {
        return DB::transaction(function () use ($actor, $applicationId, $offerId): array {
            $actor = $this->support->authority->lock($actor, ApplicationPermissions::MANAGE);
            $application = DB::table('hr_job_applications')->where('organisation_id', $actor->organisation_id)->where('public_id', $applicationId)->first(['id']);
            abort_if($application === null, 404);
            $offer = $this->offer((int) $application->id, $offerId, false);
            abort_if($offer->snapshot_encrypted === null, 404);
            $this->support->audit->record('hr.applications.offer_opened', null, ['offer_id' => (int) $offer->id], $actor, null, $actor->organisation_id);
            try {
                $json = Crypt::decryptString((string) $offer->snapshot_encrypted);
            } catch (DecryptException) {
                abort(409);
            }
            abort_if(! hash_equals((string) $offer->snapshot_hash, hash('sha256', $json)), 409);

            return ['id' => (string) $offer->public_id, 'own' => false, ...(array) json_decode($json, true, 16, JSON_THROW_ON_ERROR),
                'status' => $offer->replaced_at === null ? 'current' : 'replaced'];
        });
    }

    /**
     * The newest offer of each application, for HR's list and pop-up. No name, pay or letter text.
     *
     * @param  list<int>  $applicationIds
     * @return array<int, array{id:string, reference:string, issuedOn:string, replyBy:string, late:bool, reply:?string, repliedOn:?string, lockVersion:int}>
     */
    public static function latest(array $applicationIds, string $zone): array
    {
        $today = CarbonImmutable::now($zone)->toDateString();
        $day = fn (mixed $at): string => CarbonImmutable::parse((string) $at, 'UTC')->setTimezone($zone)->format('j M Y');

        return DB::table('hr_job_offers')->whereIn('application_id', $applicationIds)->whereNull('replaced_at')->whereNull('purged_at')->orderBy('id')->get()
            ->mapWithKeys(fn (\stdClass $o): array => [(int) $o->application_id => ['id' => (string) $o->public_id, 'reference' => (string) $o->reference,
                'issuedOn' => $day($o->issued_at), 'replyBy' => CarbonImmutable::parse((string) $o->reply_by)->format('j M Y'),
                'late' => $o->reply === null && (string) $o->reply_by < $today, 'reply' => $o->reply === null ? null : (string) $o->reply,
                'repliedOn' => $o->replied_at === null ? null : $day($o->replied_at), 'lockVersion' => (int) $o->lock_version]])->all();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{position:string, branch:Branch, start:CarbonImmutable, pay:string, unit:string, probation:string, reply_by:CarbonImmutable, language:string}
     */
    private function terms(User $actor, array $input): array
    {
        $errors = [];
        $text = fn (string $field): string => is_string($input[$field] ?? null) ? trim($input[$field]) : '';
        $position = (string) preg_replace('/\s+/u', ' ', $text('job_title'));
        if (mb_strlen($position) < 3 || mb_strlen($position) > 80 || preg_match('/[<>{}]/', $position) === 1) {
            $errors['job_title'] = 'Enter the position: 3 to 80 characters, without < > { }.';
        }
        $branch = ctype_digit((string) ($input['branch_id'] ?? '')) ? Branch::query()->where('organisation_id', $actor->organisation_id)->where('is_active', true)
            ->whereKey((int) $input['branch_id'])->first() : null;
        if ($branch === null) {
            $errors['branch_id'] = 'Choose the branch.';
        }
        // Whole ringgit or two decimals, with or without thousands commas; kept in sen.
        $pay = preg_match('/\A(?:\d{1,6}|\d{1,3}(?:,\d{3})+)(?:\.\d{1,2})?\z/', $text('pay')) === 1 ? (int) round((float) str_replace(',', '', $text('pay')) * 100) : 0;
        if ($pay < 1 || $pay > 99_999_999) {
            $errors['pay'] = 'Enter the pay in RM, for example 2,500.00.';
        }
        foreach (['pay_unit' => self::PAY_UNITS, 'probation' => self::PROBATION, 'language' => self::SAMPLE] as $field => $choices) {
            if (! isset($choices[$text($field)])) {
                $errors[$field] = 'Choose one.';
            }
        }
        $zone = $this->letters->zone((int) $actor->organisation_id);
        $today = CarbonImmutable::now($zone)->startOfDay();
        $date = function (string $value) use ($zone): ?CarbonImmutable {
            $day = preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $value, $zone) : null;

            return $day instanceof CarbonImmutable && $day->format('Y-m-d') === $value ? $day : null;
        };
        $start = $date($text('start_date'));
        $replyBy = $date($text('reply_by'));
        if ($start === null || $start->lt($today) || $start->gt($today->addYear())) {
            $errors['start_date'] = 'Enter a start date from today, within a year.';
        }
        if ($replyBy === null || $replyBy->lt($today) || ($start !== null && $replyBy->gt($start))) {
            $errors['reply_by'] = 'Enter a date from today, no later than the start date.';
        }
        if ($errors !== [] || $branch === null || $start === null || $replyBy === null) {
            throw ValidationException::withMessages($errors);
        }

        return ['position' => $position, 'branch' => $branch, 'start' => $start, 'pay' => 'RM '.number_format(intdiv($pay, 100)).'.'.str_pad((string) ($pay % 100), 2, '0', STR_PAD_LEFT),
            'unit' => $text('pay_unit'), 'probation' => $text('probation'), 'reply_by' => $replyBy, 'language' => $text('language')];
    }

    /** @return array{id:int, title:string, body:string} the clinic's own offer template, else the sample (id 0) */
    private function template(User $actor, string $language, bool $lock = false): array
    {
        $template = DB::table('hr_letter_templates')->where('organisation_id', $actor->organisation_id)->where('type', 'offer')->whereNull('retired_at')
            ->orderByDesc('id')->when($lock, fn ($q) => $q->sharedLock())->first();
        $version = $template === null ? null : DB::table('hr_letter_template_versions')->where('template_id', $template->id)->where('version', $template->current_version)->first();

        return $version === null
            ? ['id' => 0, 'title' => self::SAMPLE[$language][0], 'body' => self::SAMPLE[$language][1]]
            : ['id' => (int) $version->id, 'title' => LetterService::title($version, $language), 'body' => (string) ($language === 'bm' ? $version->body_bm : $version->body_en)];
    }

    /** @param array{position:string, branch:Branch, start:CarbonImmutable, pay:string, unit:string, probation:string, reply_by:CarbonImmutable, language:string} $terms */
    private function fill(string $body, string $name, array $terms, string $reference, CarbonImmutable $today): string
    {
        $language = $terms['language'];
        $word = $language === 'bm' ? 1 : 0;

        return strtr($body, ['{name}' => $name, '{position}' => $terms['position'], '{branch}' => (string) $terms['branch']->name,
            '{date}' => $this->letters->date($today, $language), '{reference}' => $reference, '{start_date}' => $this->letters->date($terms['start'], $language),
            '{salary}' => $terms['pay'].' '.self::PAY_UNITS[$terms['unit']][$word], '{probation}' => self::PROBATION[$terms['probation']][$word],
            '{reply_by}' => $this->letters->date($terms['reply_by'], $language)]);
    }

    private function application(User $actor, string $applicationId, bool $lock): \stdClass
    {
        abort_if(! Str::isUuid($applicationId), 404);
        $row = DB::table('hr_job_applications')->where('organisation_id', $actor->organisation_id)->where('public_id', $applicationId)
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
        abort_if(! $row instanceof \stdClass, 404);
        if ($row->status !== 'passed' || $row->purged_at !== null) {
            throw ValidationException::withMessages(['offer' => 'An offer can be made only to a candidate who passed.']);
        }

        return $row;
    }

    private function offer(int $applicationId, string $offerId, bool $lock): \stdClass
    {
        abort_if(! Str::isUuid($offerId), 404);
        $row = DB::table('hr_job_offers')->where('application_id', $applicationId)->where('public_id', $offerId)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        abort_if(! $row instanceof \stdClass, 404);

        return $row;
    }

    private function name(\stdClass $application): string
    {
        try {
            return Crypt::decryptString((string) $application->name_encrypted);
        } catch (DecryptException) {
            throw ValidationException::withMessages(['offer' => "The candidate's name cannot be read."]);
        }
    }
}
