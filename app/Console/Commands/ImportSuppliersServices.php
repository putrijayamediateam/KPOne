<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Organisation\Inventory\Services\CatalogueImportRefused;
use App\Domain\Organisation\Inventory\Services\SupplierServiceImportService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * IMP-2 (owner, 10 Dec 2026): one-off import of suppliers, their price list per SKU, and clinical services with
 * Self-pay prices. Everything goes through the existing domain services as the named actor; all or nothing;
 * --dry-run writes nothing. Run inventory:import-catalogue first, so the SKUs the price list names exist.
 */
class ImportSuppliersServices extends Command
{
    protected $signature = 'inventory:import-suppliers-services
        {--services= : Path to services.csv (optional)}
        {--suppliers= : Path to suppliers.csv (optional)}
        {--actor= : Email of the named account the import acts as (a Director holds every permission it needs)}
        {--branch= : Code of a branch the actor is assigned to, for example PUCHONG}
        {--dry-run : Check and do everything, then roll it all back}';

    protected $description = 'Import suppliers, supplier price lists and clinical services from CSV, through the existing services (all or nothing).';

    public function handle(SupplierServiceImportService $import): int
    {
        $actor = User::query()->where('email', (string) $this->option('actor'))->first();
        if ($actor === null) {
            $this->error('No account has that --actor email.');

            return self::FAILURE;
        }
        $branch = Branch::query()->where('organisation_id', $actor->organisation_id)->where('code', strtoupper((string) $this->option('branch')))->first();
        if ($branch === null) {
            $this->error('No branch has that --branch code.');

            return self::FAILURE;
        }
        $dryRun = (bool) $this->option('dry-run');
        try {
            $report = $import->run($actor, $branch, $this->option('services') !== null ? (string) $this->option('services') : null, $this->option('suppliers') !== null ? (string) $this->option('suppliers') : null, $dryRun);
        } catch (CatalogueImportRefused $refused) {
            $this->error($refused->getMessage());
            foreach ($refused->problems as $problem) {
                $this->line('  - '.$problem);
            }

            return self::FAILURE;
        } catch (ValidationException $invalid) {
            $this->error('A service refused the import. Nothing was saved.');
            foreach ($invalid->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->line('  - '.$message);
                }
            }

            return self::FAILURE;
        } catch (HttpException $refused) {
            $this->error('The import was refused ('.$refused->getStatusCode().'): '.$refused->getMessage().' Nothing was saved.');

            return self::FAILURE;
        }
        $this->table(['Services', 'Service Self-pay prices', 'Suppliers', 'Supplier price list rows'], [[$report['services'], $report['servicePrices'], $report['suppliers'], $report['supplierPrices']]]);
        $this->components->info($dryRun ? 'Dry run: everything was checked and rolled back. Nothing was saved.' : 'Imported.');

        return self::SUCCESS;
    }
}
