<?php

namespace Tests\Feature\HR;

use App\Domain\HR\Records\Models\Document;
use App\Domain\HR\Records\Models\Worker;
use App\Domain\HR\Records\Services\DocumentService;
use App\Domain\HR\Training\Training;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Visit\VisitTestCase;

/** Training records (owner, 28 Dec 2026, HR prototype idea 18). Synthetic data only. */
class TrainingTest extends VisitTestCase
{
    private const PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\nSYNTHETIC-CERTIFICATE\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(DocumentService::DISK);
        $this->travelTo(CarbonImmutable::parse('2027-03-08 09:00', $this->branch->timezone));
    }

    public function test_a_training_is_planned_attended_and_certified_and_the_person_sees_it(): void
    {
        [$hr, $ca, $doctor] = [$this->actor('hr_manager'), $this->actor('ca'), $this->actor('resident_doctor')];
        [$caFile, $doctorFile] = [$this->worker($ca), $this->worker($doctor)];
        $this->selectBranch($hr);
        $this->send('store', [], ['title' => 'Basic life support refresher', 'held_on' => '2027-03-20', 'cost' => '450.50', 'workers' => [$caFile->public_id]])->assertSessionHasNoErrors();
        $training = Training::query()->firstOrFail();
        $this->assertSame([45050, 1], [$training->cost_sen, $training->lock_version]);
        $this->send('participants.store', [$training], ['workers' => [$doctorFile->public_id]])->assertSessionHasNoErrors();
        $this->send('participants.store', [$training], ['workers' => [$doctorFile->public_id]])->assertSessionHasErrors('workers');

        [$one, $two] = $training->participants()->pluck('public_id')->all();
        $marks = ['marks' => [$one => 'attended', $two => 'absent']];
        $this->send('attendance', [$training], $marks)->assertSessionHasErrors(['marks' => 'Attendance opens on the training date.']);
        $this->send('certificate', [$training, $one], ['file' => $this->pdf()])->assertSessionHasErrors('file');
        $this->travelTo(CarbonImmutable::parse('2027-03-21 09:00', $this->branch->timezone));
        $this->send('attendance', [$training], $marks)->assertSessionHasNoErrors();

        // The certificate is a document of the staff file; replacing it removes the first one and its file.
        $this->send('certificate', [$training, $two], ['file' => $this->pdf()])->assertSessionHasErrors('file');
        $this->send('certificate', [$training, $one], ['file' => $this->pdf()])->assertSessionHasNoErrors();
        $this->send('certificate', [$training, $one], ['file' => $this->pdf('X')])->assertSessionHasNoErrors();
        $this->assertSame(['removed', 'active'], Document::query()->where('worker_id', $caFile->id)->orderBy('id')->pluck('status')->all());
        $this->assertCount(1, Storage::disk(DocumentService::DISK)->allFiles());
        $this->send('attendance', [$training], ['marks' => [$one => 'absent']])->assertSessionHasErrors('marks');
        $this->send('cancel', [$training])->assertSessionHasErrors('training');
        $this->send('update', [$training], ['held_on' => '2027-04-20'])->assertSessionHasErrors('held_on');

        $this->get(route('hr.training.index', ['tab' => 'hours']))->assertInertia(fn (Assert $page) => $page
            ->where('training.hours.rows.0.name', $ca->name)->where('training.hours.rows.0.hours', 3)->where('training.hours.rows.1.hours', 0));
        $this->get(route('hr.records.show', ['worker' => $caFile->public_id, 'tab' => 'training']))->assertInertia(fn (Assert $page) => $page
            ->where('file.more.rows.0.title', 'Basic life support refresher')->where('file.more.rows.0.status', 'attended'));

        // The person sees their own, without the cost, and changes nothing.
        $this->selectBranch($ca);
        $this->get(route('hr.training.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('training.tab', 'my')
            ->has('training.my.rows', 1)->missing('training.my.rows.0.costSen')->missing('training.trainings')->missing('training.people'));
        $this->send('store', [], ['workers' => [$caFile->public_id]])->assertForbidden();
        $this->selectBranch($this->actor('queue_display'));
        $this->get(route('hr.training.index'))->assertForbidden();
    }

    public function test_nobody_records_their_own_attendance_and_a_director_records_a_directors(): void
    {
        [$hr, $director] = [$this->actor('hr_manager'), $this->actor('director')];
        $files = [$this->worker($hr), $this->worker($director)];
        $this->selectBranch($hr);
        $this->send('store', [], ['held_on' => '2027-03-08', 'workers' => array_map(fn (Worker $w): string => $w->public_id, $files)])->assertSessionHasNoErrors();
        $training = Training::query()->firstOrFail();
        [$own, $theirs] = [$training->participants()->where('worker_id', $files[0]->id)->value('public_id'), $training->participants()->where('worker_id', $files[1]->id)->value('public_id')];
        foreach ([$own, $theirs] as $id) {
            $this->send('attendance', [$training], ['marks' => [$id => 'attended']])->assertSessionHasErrors();
        }
        $this->selectBranch($director);
        $this->send('attendance', [$training], ['marks' => [$own => 'attended']])->assertSessionHasNoErrors();
        $this->assertSame(['attended', 'registered'], $training->participants()->orderByDesc('status')->orderBy('id')->pluck('status')->sort()->values()->all());
        $this->expectException(QueryException::class);
        DB::table('hr_training_participants')->where('public_id', $theirs)->update(['status' => 'attended', 'marked_by_user_id' => $director->id, 'marked_at' => now()]);
    }

    public function test_people_are_removed_or_a_training_is_cancelled_before_attendance_and_stale_or_repeated_sends_are_safe(): void
    {
        $hr = $this->actor('hr_manager');
        $files = [$this->worker($this->actor('ca')), $this->worker($this->actor('ca'))];
        $this->selectBranch($hr);
        $input = ['workers' => array_map(fn (Worker $w): string => $w->public_id, $files), 'idempotency_key' => (string) Str::uuid()];
        $this->send('store', [], ['workers' => []])->assertSessionHasErrors('workers');
        $this->send('store', [], ['workers' => [$files[0]->public_id], 'hours' => '0', 'title' => ''])->assertSessionHasErrors(['hours', 'title']);
        $this->send('store', [], $input)->assertSessionHasNoErrors();
        $this->send('store', [], $input)->assertSessionHasNoErrors();
        $training = Training::query()->sole();
        $ids = $training->participants()->pluck('public_id')->all();
        $this->send('participants.remove', [$training, $ids[0]], ['expected_lock_version' => 9])->assertSessionHasErrors();
        $this->send('participants.remove', [$training, $ids[0]])->assertSessionHasNoErrors();
        $this->send('participants.remove', [$training, $ids[1]])->assertSessionHasErrors('training');
        $this->send('participants.store', [$training], ['workers' => [$files[0]->public_id]])->assertSessionHasNoErrors();
        $this->send('cancel', [$training])->assertSessionHasNoErrors();
        $this->send('update', [$training])->assertSessionHasErrors('training');
        $this->assertDatabaseHas('audit_logs', ['event' => 'hr.training.cancelled']);
        $this->selectBranch($files[0]->user);
        $this->get(route('hr.training.index'))->assertInertia(fn (Assert $page) => $page->has('training.my.rows', 0));
    }

    /**
     * @param  list<Training|string>  $to
     * @param  array<string, mixed>  $input
     */
    private function send(string $action, array $to, array $input = []): TestResponse
    {
        $training = $to[0] ?? null;
        $parameters = array_combine(array_slice(['training', 'participant'], 0, count($to)), array_map(fn ($t) => $t instanceof Training ? $t->public_id : $t, $to));

        return $this->call($action === 'update' ? 'PUT' : 'POST', route("hr.training.{$action}", $parameters), [...['title' => 'Infection control', 'type' => 'in_house', 'provider' => 'Synthetic Trainer',
            'held_on' => '2027-03-20', 'hours' => '3', 'cost' => '', 'hrd_claimable' => false, 'idempotency_key' => (string) Str::uuid(),
            'expected_lock_version' => $training instanceof Training ? $training->refresh()->lock_version : null], ...array_diff_key($input, ['file' => 1])], [], array_intersect_key($input, ['file' => 1]));
    }

    private function pdf(string $extra = ''): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('certificate.pdf', self::PDF.$extra);
    }

    private function worker(User $user): Worker
    {
        $worker = new Worker;
        $worker->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $user->organisation_id, 'user_id' => $user->id, 'kind' => 'staff', 'created_by_user_id' => $user->id])->save();

        return $worker;
    }
}
