<?php

namespace Tests\Feature\Queue;

use App\Domain\Queue\Display\DoctorRoomService;
use App\Domain\Queue\Display\QueueDisplayAdministrationService;
use App\Domain\Queue\Models\QueueEntry;
use App\Domain\Queue\Services\QueueEntryService;
use App\Domain\Visit\Services\VisitDirectoryService;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Registration board = demo: a waiting consultation row carries the doctor's room today (callRoom), so the action reads
 * "Call in to Room N". It is the room Call In itself resolves; read-only.
 */
class BoardCallRoomTest extends QueueTestCase
{
    private function rowOf(User $actor, string $visitNumber): array
    {
        $this->selectBranch($actor);

        return app(VisitDirectoryService::class)->search($actor, [])['data']
            ->firstWhere('visitNumber', $visitNumber);
    }

    public function test_a_waiting_row_carries_the_doctors_room_and_a_doctor_without_a_room_gets_null(): void
    {
        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($supervisor);
        $room = app(QueueDisplayAdministrationService::class)->createRoom($supervisor, $this->branch, [
            'kind' => 'consultation', 'name' => 'Room 2', 'sort_order' => 1,
        ]);
        $ca = $this->actor('ca');
        $withRoom = $this->doctor();
        $withoutRoom = $this->doctor();
        app(DoctorRoomService::class)->select($withRoom, $room->id, $this->branch->id);

        $a = $this->consultationVisit($ca, $withRoom);
        $b = $this->consultationVisit($ca, $withoutRoom);
        $this->send($ca, $a);
        $this->send($ca, $b);

        $this->assertSame('Room 2', $this->rowOf($ca, $a->visit_number)['callRoom']);
        $this->assertNull($this->rowOf($ca, $b->visit_number)['callRoom']);
    }

    public function test_only_a_waiting_consultation_row_carries_a_room(): void
    {
        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($supervisor);
        $room = app(QueueDisplayAdministrationService::class)->createRoom($supervisor, $this->branch, [
            'kind' => 'consultation', 'name' => 'Room 1', 'sort_order' => 1,
        ]);
        $ca = $this->actor('ca');
        $doctor = $this->doctor();
        app(DoctorRoomService::class)->select($doctor, $room->id, $this->branch->id);

        $registeredOnly = $this->consultationVisit($ca, $doctor);
        $serving = $this->consultationVisit($ca, $doctor);
        $entry = $this->send($ca, $serving);
        $this->selectBranch($supervisor);
        app(QueueEntryService::class)->call($supervisor, $serving->refresh(), [
            'expected_branch_id' => $this->branch->id,
            'visit_lock_version' => $serving->lock_version,
            'queue_lock_version' => $entry->lock_version,
        ]);

        $this->assertSame(QueueEntry::STATUS_SERVING, $serving->refresh()->queueEntry->status);
        $this->assertNull($this->rowOf($ca, $registeredOnly->visit_number)['callRoom']);
        $this->assertNull($this->rowOf($ca, $serving->visit_number)['callRoom']);
    }

    public function test_the_room_is_looked_up_once_per_doctor_not_per_row(): void
    {
        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($supervisor);
        $room = app(QueueDisplayAdministrationService::class)->createRoom($supervisor, $this->branch, [
            'kind' => 'consultation', 'name' => 'Room 3', 'sort_order' => 1,
        ]);
        $ca = $this->actor('ca');
        $doctor = $this->doctor();
        app(DoctorRoomService::class)->select($doctor, $room->id, $this->branch->id);
        for ($i = 0; $i < 4; $i++) {
            $this->send($ca, $this->consultationVisit($ca, $doctor));
        }

        $this->selectBranch($ca);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $rows = app(VisitDirectoryService::class)->search($ca, [])['data'];
        $assignmentQueries = collect(DB::getQueryLog())
            ->filter(fn (array $q): bool => str_contains($q['query'], 'doctor_room_assignments'))->count();

        $this->assertCount(4, $rows->where('callRoom', 'Room 3'));
        $this->assertSame(1, $assignmentQueries);
    }

    public function test_the_batch_lookup_equals_the_single_lookup_and_costs_the_same_for_one_doctor_or_many(): void
    {
        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($supervisor);
        $room = app(QueueDisplayAdministrationService::class)->createRoom($supervisor, $this->branch, [
            'kind' => 'consultation', 'name' => 'Room 4', 'sort_order' => 1,
        ]);
        $doctors = [$this->doctor(), $this->doctor(), $this->doctor(), $this->doctor()];
        app(DoctorRoomService::class)->select($doctors[0], $room->id, $this->branch->id);
        app(DoctorRoomService::class)->select($doctors[2], $room->id, $this->branch->id);
        $service = app(DoctorRoomService::class);
        $date = $service->operationalDate($this->branch);
        $ids = array_map(fn ($doctor): int => $doctor->id, $doctors);

        // Call In asks one doctor; the board asks everyone at once: the answers must be identical.
        $many = $service->roomsFor($ids, $this->branch, $date);
        foreach ($ids as $id) {
            $this->assertSame($service->roomFor($id, $this->branch, $date)?->id, $many[$id]?->id);
        }
        $this->assertSame($room->id, $many[$ids[0]]->id);
        $this->assertNull($many[$ids[1]]);
        $this->assertSame($room->id, $many[$ids[2]]->id);

        $count = function (array $who) use ($service, $date): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $service->roomsFor($who, $this->branch, $date);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $service->roomsFor($ids, $this->branch, $date); // warm
        $this->assertSame($count([$ids[0]]), $count($ids));
    }
}
