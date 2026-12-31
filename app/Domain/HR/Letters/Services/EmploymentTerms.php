<?php

namespace App\Domain\HR\Letters\Services;

use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The terms HR types for an offer letter (a candidate) or an appointment letter (a staff file): position, branch, start
 * date, pay and probation. They are printed in the letter only; no staff file or pay setting is changed by them.
 *
 * @phpstan-type Terms array{position:string, branch:Branch, start:CarbonImmutable, pay:string, unit:string, probation:string, reply_by:?CarbonImmutable, language:string}
 */
final class EmploymentTerms
{
    public const FIELDS = ['job_title', 'branch_id', 'start_date', 'pay', 'pay_unit', 'probation', 'language'];

    private const PROBATION = ['3' => ['3 months', '3 bulan'], '6' => ['6 months', '6 bulan'], 'none' => ['None', 'Tiada']];

    private const PAY_UNITS = ['month' => ['a month', 'sebulan'], 'hour' => ['an hour', 'sejam']];

    private const MONTHS_BM = [1 => 'Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];

    /**
     * @param  array<string, mixed>  $input
     * @return Terms
     */
    public function offer(User $actor, array $input): array
    {
        return $this->check($actor, $input, true);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return Terms
     */
    public function appointment(User $actor, array $input): array
    {
        return $this->check($actor, $input, false);
    }

    /** @param Terms $terms */
    public function fill(string $body, string $name, array $terms, string $reference, CarbonImmutable $today): string
    {
        $language = $terms['language'];
        $word = $language === 'bm' ? 1 : 0;

        return strtr($body, ['{name}' => $name, '{position}' => $terms['position'], '{branch}' => (string) $terms['branch']->name,
            '{date}' => self::date($today, $language), '{reference}' => $reference, '{start_date}' => self::date($terms['start'], $language),
            '{salary}' => $terms['pay'].' '.self::PAY_UNITS[$terms['unit']][$word], '{probation}' => self::PROBATION[$terms['probation']][$word],
            ...($terms['reply_by'] === null ? [] : ['{reply_by}' => self::date($terms['reply_by'], $language)])]);
    }

    public static function date(CarbonImmutable $day, string $language): string
    {
        return $language === 'en' ? $day->format('j F Y') : $day->day.' '.self::MONTHS_BM[(int) $day->month].' '.$day->year;
    }

    public static function zone(int $organisationId): string
    {
        $zone = DB::table('branches')->where('organisation_id', $organisationId)->where('is_active', true)->orderBy('id')->value('timezone');

        return is_string($zone) ? $zone : 'UTC';
    }

    /**
     * @param  array<string, mixed>  $input
     * @return Terms
     */
    private function check(User $actor, array $input, bool $offer): array
    {
        $errors = [];
        $text = fn (string $field): string => is_string($input[$field] ?? null) ? trim($input[$field]) : '';
        $position = (string) preg_replace('/\s+/u', ' ', $text('job_title'));
        if (mb_strlen($position) < ($offer ? 3 : 2) || mb_strlen($position) > 80 || preg_match('/[<>{}]/', $position) === 1) {
            $errors['job_title'] = 'Enter the position: '.($offer ? 3 : 2).' to 80 characters, without < > { }.';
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
        foreach (['pay_unit' => self::PAY_UNITS, 'probation' => self::PROBATION, 'language' => ['en' => 1, 'bm' => 1]] as $field => $choices) {
            if (! isset($choices[$text($field)])) {
                $errors[$field] = 'Choose one.';
            }
        }
        $zone = self::zone((int) $actor->organisation_id);
        $today = CarbonImmutable::now($zone)->startOfDay();
        $date = function (string $value) use ($zone): ?CarbonImmutable {
            $day = preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $value, $zone) : null;

            return $day instanceof CarbonImmutable && $day->format('Y-m-d') === $value ? $day : null;
        };
        $start = $date($text('start_date'));
        $replyBy = $offer ? $date($text('reply_by')) : null;
        // A candidate starts from today on; someone on the staff may have started already.
        if ($start === null || ($offer ? $start->lt($today) : $start->year < 2000) || $start->gt($today->addYear())) {
            $errors['start_date'] = $offer ? 'Enter a start date from today, within a year.' : 'Enter the start date, no later than a year from today.';
        }
        if ($offer && ($replyBy === null || $replyBy->lt($today) || ($start !== null && $replyBy->gt($start)))) {
            $errors['reply_by'] = 'Enter a date from today, no later than the start date.';
        }
        if ($errors !== [] || $branch === null || $start === null) {
            throw ValidationException::withMessages($errors);
        }

        return ['position' => $position, 'branch' => $branch, 'start' => $start, 'pay' => 'RM '.number_format(intdiv($pay, 100)).'.'.str_pad((string) ($pay % 100), 2, '0', STR_PAD_LEFT),
            'unit' => $text('pay_unit'), 'probation' => $text('probation'), 'reply_by' => $replyBy, 'language' => $text('language')];
    }
}
