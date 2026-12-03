<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\ProcurementService;
use App\Domain\Organisation\Inventory\Services\SupplierBillPaymentService;
use App\Domain\Organisation\Inventory\Services\SupplierInvoiceService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\KPOneReferenceSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Support\VerifiedReceivingFixture;
use Tests\TestCase;

/**
 * STK-49 races on a disposable PostgreSQL database: (1) two Finance Officers ticking the same bill paid at once give
 * one live record and a clear refusal; (2) a tick waiting on an undo of the same bill goes through after it, so the
 * bill has one live record and the undone one is kept.
 */
final class PostgresSupplierBillPaymentTest extends TestCase
{
    private ?Process $worker = null;

    private string $database = '';

    /** @var array<string,mixed> */
    private array $config = [];

    public function test_two_finance_officers_ticking_one_bill_give_one_live_record(): void
    {
        $this->withRaceDatabase(function (Branch $branch): void {
            $bill = $this->matchedBill($branch);
            [$first, $second] = [$this->actor($branch, 'finance_officer'), $this->actor($branch, 'finance_officer')];
            DB::beginTransaction();
            app(SupplierBillPaymentService::class)->markPaid($first, $bill, $this->payload($branch));
            $output = $this->raceWorker($branch, $second, ['action' => 'pay', 'bill' => $bill, 'payload' => $this->payload($branch)]);
            $this->assertStringContainsString('REFUSED This bill is already marked paid', $output);
            $this->assertSame(1, DB::table('inventory_supplier_invoice_payments')->count());
        });
    }

    public function test_a_tick_waiting_on_an_undo_goes_through_after_it(): void
    {
        $this->withRaceDatabase(function (Branch $branch): void {
            $bill = $this->matchedBill($branch);
            $finance = $this->actor($branch, 'finance_officer');
            $payment = app(SupplierBillPaymentService::class)->markPaid($finance, $bill, $this->payload($branch));
            $other = $this->actor($branch, 'finance_officer');
            DB::beginTransaction();
            app(SupplierBillPaymentService::class)->undo($finance, $payment, ['expected_branch_id' => $branch->id, 'idempotency_key' => (string) Str::uuid(), 'lock_version' => 1, 'reason' => 'ticked_by_mistake']);
            $output = $this->raceWorker($branch, $other, ['action' => 'pay', 'bill' => $bill, 'payload' => $this->payload($branch)]);
            $this->assertStringContainsString('PAID ', $output);
            $this->assertSame([2, 1], [DB::table('inventory_supplier_invoice_payments')->count(), DB::table('inventory_supplier_invoice_payments')->whereNull('undone_at')->count()]);
        });
    }

    private function actor(Branch $branch, string $role): User
    {
        $actor = (new VerifiedReceivingFixture($branch))->actor($role);
        app(BranchAccessService::class)->select($actor, $branch);

        return $actor;
    }

    private function matchedBill(Branch $branch): string
    {
        $f = (new VerifiedReceivingFixture($branch))->build('2.000');
        app(BranchAccessService::class)->select($f['receiver'], $branch);
        app(ProcurementService::class)->receive($f['receiver'], $f['order'], $f['payload']);
        $line = $f['order']->lines()->orderBy('id')->firstOrFail();

        return app(SupplierInvoiceService::class)->record($this->actor($branch, 'account_assistant'), ['expected_branch_id' => $branch->id, 'idempotency_key' => (string) Str::uuid(),
            'purchase_order_public_id' => $f['order']->public_id, 'invoice_number' => 'INV-'.Str::upper(Str::random(6)),
            'invoice_date' => CarbonImmutable::now($branch->timezone)->toDateString(), 'lines' => [['line_public_id' => $line->public_id, 'quantity' => '2', 'total' => '2.50']]]);
    }

    /** @return array<string,mixed> */
    private function payload(Branch $branch): array
    {
        return ['expected_branch_id' => $branch->id, 'idempotency_key' => (string) Str::uuid(), 'paid_on' => CarbonImmutable::now($branch->timezone)->toDateString()];
    }

    /** Start the worker while this test holds its transaction, prove it waits on a lock, then commit and let it finish. */
    private function raceWorker(Branch $branch, User $actor, array $payload): string
    {
        $data = ['branch_id' => $branch->id, 'actor_id' => $actor->id, 'payload' => $payload];
        $input = new InputStream;
        $c = $this->config;
        $this->worker = new Process([PHP_BINARY, base_path('tests/Support/PostgresSupplierBillPaymentWorker.php'), $this->database, base64_encode(json_encode($data, JSON_THROW_ON_ERROR))], base_path(), ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_HOST' => $c['host'], 'DB_PORT' => (string) $c['port'], 'DB_DATABASE' => $this->database, 'DB_USERNAME' => $c['username'], 'DB_PASSWORD' => $c['password'] ?? '', 'DB_URL' => '']);
        $this->worker->setInput($input)->setTimeout(60)->start();
        $deadline = microtime(true) + 30;
        while (! str_contains($this->worker->getOutput(), 'READY ') && $this->worker->isRunning() && microtime(true) < $deadline) {
            usleep(20000);
        }
        $this->assertMatchesRegularExpression('/READY (\d+)/', $this->worker->getOutput(), $this->worker->getErrorOutput());
        preg_match('/READY (\d+)/', $this->worker->getOutput(), $pid);
        $input->write("GO\n");
        $waiting = false;
        $deadline = microtime(true) + 30;
        do {
            $waiting = DB::selectOne('SELECT wait_event_type FROM pg_stat_activity WHERE pid=?', [(int) $pid[1]])?->wait_event_type === 'Lock';
            if ($waiting) {
                break;
            }
            usleep(20000);
        } while ($this->worker->isRunning() && microtime(true) < $deadline);
        $this->assertTrue($waiting, $this->worker->getOutput().$this->worker->getErrorOutput());
        DB::commit();
        $input->close();
        $this->worker->wait();
        $this->assertSame(0, $this->worker->getExitCode(), $this->worker->getErrorOutput().$this->worker->getOutput());

        return $this->worker->getOutput();
    }

    private function withRaceDatabase(callable $test): void
    {
        $original = config('database.default');
        $this->config = DB::connection()->getConfig();
        $this->assertSame('pgsql', $this->config['driver']);
        $this->assertSame(0, DB::transactionLevel());
        $this->assertTrue(app()->environment('testing'));
        $this->assertMatchesRegularExpression('/test/i', $this->config['database']);
        $this->database = 'kpone_stk49_race_'.strtolower(Str::random(10)).'_testing';
        DB::statement('CREATE DATABASE "'.$this->database.'" ENCODING \'UTF8\' TEMPLATE template0');
        config(['database.connections.bill_payment_race' => [...$this->config, 'database' => $this->database, 'url' => null, 'name' => 'bill_payment_race']]);
        try {
            DB::setDefaultConnection('bill_payment_race');
            Schema::clearResolvedInstance('db.schema');
            app()->forgetInstance('db.schema');
            $this->assertSame($this->database, DB::selectOne('SELECT current_database() as database')->database);
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'bill_payment_race', '--force' => true]));
            $this->seed(KPOneReferenceSeeder::class);
            $test(Branch::query()->where('code', 'CHERAS')->whereHas('organisation', fn ($q) => $q->where('code', 'KLINIK_PUTRIJAYA'))->sole());
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            if ($this->worker?->isRunning()) {
                $this->worker->stop(1);
            }
            DB::setDefaultConnection($original);
            Schema::clearResolvedInstance('db.schema');
            app()->forgetInstance('db.schema');
            DB::purge('bill_payment_race');
            DB::statement('DROP DATABASE "'.$this->database.'" WITH (FORCE)');
        }
    }
}
