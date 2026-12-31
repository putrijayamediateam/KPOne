<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\HR\Claims\Services\ClaimsPageService;
use App\Domain\Organisation\Inventory\Services\InventoryStaffNames;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The small parts every Approvals request is made of: names under the staff-visibility rule, amounts, quantities and what a
 * decision sends to its own route.
 *
 * @phpstan-import-type Field from \App\Domain\Approvals\ApprovalRequest
 * @phpstan-import-type Act from \App\Domain\Approvals\ApprovalRequest
 */
trait BuildsRequests
{
    /**
     * @param  iterable<mixed>  $ids
     * @return Closure(mixed): string
     */
    protected static function people(User $actor, iterable $ids): Closure
    {
        $name = app(InventoryStaffNames::class)->resolver($actor, $ids);

        return static fn (mixed $id): string => $name($id) ?? 'Staff member';
    }

    protected static function rm(int $sen): string
    {
        return ClaimsPageService::myr($sen);
    }

    protected static function quantity(mixed $value, ?string $unit = null): string
    {
        $number = rtrim(rtrim(number_format((float) $value, 3, '.', ','), '0'), '.');

        return $unit === null ? $number : $number.' '.((float) $value === 1.0 || strlen($unit) < 4 ? $unit : Str::plural($unit));
    }

    protected static function day(mixed $date, ?string $zone = null): string
    {
        $at = CarbonImmutable::parse((string) $date, 'UTC');

        return ($zone === null ? $at : $at->setTimezone($zone))->format('j M Y');
    }

    protected static function counted(int $n, string $noun): string
    {
        return $n.' '.($n === 1 ? $noun : Str::plural($noun));
    }

    protected static function at(mixed $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value instanceof \DateTimeInterface ? $value : (string) $value, 'UTC');
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  list<Field>  $fields
     * @return Act
     */
    protected static function send(string $word, string $url, array $body, array $fields = [], ?string $key = 'idempotency_key', string $method = 'post'): array
    {
        return ['word' => $word, 'url' => $url, 'method' => $method === 'patch' ? 'patch' : 'post', 'body' => $body, 'key' => $key, 'fields' => $fields];
    }

    /** @return Act the decision is made on the owning page */
    protected static function open(string $word, string $href): array
    {
        return ['word' => $word, 'href' => $href];
    }

    /**
     * @param  array<string, string>  $options
     * @return Field
     */
    protected static function choice(array $options, string $label = 'Reason', string $name = 'reason'): array
    {
        return ['name' => $name, 'label' => $label, 'type' => 'select', 'required' => true,
            'options' => array_map(fn (string $value, string $text): array => ['value' => $value, 'label' => $text], array_keys($options), array_values($options))];
    }

    /** @return Field a note that is asked only when "Other" is chosen */
    protected static function otherNote(string $name = 'note', string $of = 'reason', int $max = 200): array
    {
        return ['name' => $name, 'label' => 'Note', 'type' => 'text', 'required' => true, 'max' => $max, 'only' => ['name' => $of, 'value' => 'other']];
    }

    /** @return Field */
    protected static function text(string $label, string $name = 'reason', int $max = 200, bool $required = true): array
    {
        return ['name' => $name, 'label' => $label, 'type' => 'text', 'required' => $required, 'max' => $max];
    }

    /** The owning page. */
    protected function href(): string
    {
        return route($this->route(), $this->routeParameters(), absolute: false);
    }

    /** What a member of staff calls the item: its name and strength. Needs inventory_items as i. */
    protected static function itemName(): Expression
    {
        return DB::raw("trim(concat(i.generic_name, ' ', i.strength)) as item");
    }
}
