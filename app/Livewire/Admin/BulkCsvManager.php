<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\RoleName;
use App\Models\User;
use App\Services\BulkCsvService;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.app')]
class BulkCsvManager extends Component
{
    use WithFileUploads;

    #[Url]
    public string $activeEntity = 'students';

    /** @var TemporaryUploadedFile|null */
    public $csvFile = null;

    public bool $skipInvalidRows = true;

    public string $exportSearch = '';

    public string $exportStatus = 'all';

    /**
     * @var array{
     *     entity: string,
     *     headings: list<string>,
     *     missing_columns: list<string>,
     *     rows: list<array{
     *         row_number: int,
     *         values: array<string, string>,
     *         valid: bool,
     *         errors: list<string>
     *     }>,
     *     summary: array{total: int, valid: int, invalid: int}
     * }|null
     */
    public ?array $preview = null;

    /**
     * @var array{
     *     imported: int,
     *     skipped: int,
     *     failed_rows: list<array{row_number: int, values: array<string, string>, errors: list<string>}>
     * }|null
     */
    public ?array $lastImportResult = null;

    public function mount(): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || ! $user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            abort(403, __('Bulk CSV import and export tools are restricted to administrators.'));
        }

        if (! in_array($this->activeEntity, BulkCsvService::ENTITIES, true)) {
            $this->activeEntity = 'students';
        }
    }

    public function setActiveEntity(string $entity): void
    {
        if (in_array($entity, BulkCsvService::ENTITIES, true)) {
            $this->activeEntity = $entity;
            $this->csvFile = null;
            $this->preview = null;
            $this->lastImportResult = null;
            $this->exportSearch = '';
            $this->exportStatus = 'all';
            $this->resetValidation();
        }
    }

    public function downloadTemplate(BulkCsvService $bulkCsv): StreamedResponse
    {
        return $bulkCsv->downloadTemplateCsv($this->activeEntity);
    }

    public function exportCsv(BulkCsvService $bulkCsv): StreamedResponse
    {
        return $bulkCsv->exportEntityCsv(
            entity: $this->activeEntity,
            institutionId: $this->resolveInstitutionId(),
            search: $this->exportSearch !== '' ? $this->exportSearch : null,
            statusFilter: $this->exportStatus,
        );
    }

    public function validatePreview(BulkCsvService $bulkCsv): void
    {
        $this->validate([
            'csvFile' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);

        if (! $this->csvFile instanceof TemporaryUploadedFile) {
            return;
        }

        $path = $this->csvFile->getRealPath();
        if ($path === '' || ! is_file($path)) {
            $this->addError('csvFile', __('Unable to access uploaded temporary file.'));

            return;
        }

        try {
            $this->preview = $bulkCsv->buildValidationPreview(
                entity: $this->activeEntity,
                filePath: $path,
                institutionId: $this->resolveInstitutionId(),
            );
            $this->lastImportResult = null;
        } catch (InvalidArgumentException $e) {
            $this->preview = null;
            $this->addError('csvFile', $e->getMessage());
        }
    }

    public function commitImport(BulkCsvService $bulkCsv): void
    {
        if ($this->preview === null || $this->preview['rows'] === []) {
            $this->addError('csvFile', __('Validate a non-empty CSV file before committing the import.'));

            return;
        }

        /** @var User $actor */
        $actor = auth()->user();

        try {
            $result = $bulkCsv->commitImport(
                entity: $this->activeEntity,
                previewRows: $this->preview['rows'],
                institutionId: $this->resolveInstitutionId(),
                actor: $actor,
                skipInvalidRows: $this->skipInvalidRows,
            );
        } catch (InvalidArgumentException $e) {
            $this->addError('csvFile', $e->getMessage());

            return;
        }

        $this->lastImportResult = $result;
        $this->preview = null;
        $this->csvFile = null;

        session()->flash('success', __(
            'Import finished: :imported row(s) created, :skipped row(s) skipped.',
            ['imported' => $result['imported'], 'skipped' => $result['skipped']],
        ));
    }

    public function downloadErrorRowsCsv(BulkCsvService $bulkCsv): ?StreamedResponse
    {
        $failed = [];
        if ($this->lastImportResult !== null && $this->lastImportResult['failed_rows'] !== []) {
            $failed = $this->lastImportResult['failed_rows'];
        } elseif ($this->preview !== null) {
            foreach ($this->preview['rows'] as $row) {
                if (! $row['valid']) {
                    $failed[] = [
                        'row_number' => $row['row_number'],
                        'values' => $row['values'],
                        'errors' => $row['errors'],
                    ];
                }
            }
        }

        if ($failed === []) {
            return null;
        }

        return $bulkCsv->downloadErrorRowsCsv($this->activeEntity, $failed);
    }

    public function clearPreview(): void
    {
        $this->csvFile = null;
        $this->preview = null;
        $this->lastImportResult = null;
        $this->resetValidation();
    }

    public function render(BulkCsvService $bulkCsv): View
    {
        return view('livewire.admin.bulk-csv-manager', [
            'schema' => $bulkCsv->getSchema($this->activeEntity),
        ]);
    }

    private function resolveInstitutionId(): int
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user !== null && $user->institution_id !== null) {
            return (int) $user->institution_id;
        }

        return (int) (current_institution_id() ?? 1);
    }
}
