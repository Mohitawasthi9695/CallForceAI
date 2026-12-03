<?php

namespace App\Actions\Campaigns;

use App\Actions\Audit\LogAuditEventAction;
use App\Models\Agent;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use ZipArchive;

class CreateCampaignAction
{
    private const MAX_CONTACTS = 5000;

    public function __construct(private LogAuditEventAction $audit) {}

    public function execute(string $name, Agent $agent, string $outboundNumber, UploadedFile $file): Campaign
    {
        $contacts = $this->parse($file->getRealPath(), strtolower($file->getClientOriginalExtension()));

        if ($contacts === []) {
            throw ValidationException::withMessages(['file' => 'The contact list has no valid contacts. Add a phone column and at least one contact.']);
        }

        if (count($contacts) > self::MAX_CONTACTS) {
            throw ValidationException::withMessages(['file' => 'A campaign can contain no more than 5,000 unique contacts.']);
        }

        return DB::transaction(function () use ($name, $agent, $outboundNumber, $contacts): Campaign {
            Organization::query()->lockForUpdate()->findOrFail($agent->organization_id);
            $phones = array_column($contacts, 'phone');
            $numberIsAlreadyActive = CampaignContact::query()
                ->whereIn('phone', $phones)
                ->whereHas('campaign', fn ($query) => $query
                    ->where('organization_id', $agent->organization_id)
                    ->where('status', 'running'))
                ->exists();

            if ($numberIsAlreadyActive) {
                throw ValidationException::withMessages([
                    'file' => 'This list includes phone numbers that are already in an active campaign for this organization.',
                ]);
            }

            $campaign = Campaign::create([
                'name' => $name,
                'agent_id' => $agent->id,
                'organization_id' => $agent->organization_id,
                'outbound_number' => $outboundNumber,
            ]);

            foreach (array_chunk($contacts, 500) as $chunk) {
                $campaign->contacts()->createMany($chunk);
            }

            $campaign->refresh()->loadCount('contacts');
            $this->audit->execute('campaign.created', $campaign, newValues: [
                'name' => $campaign->name,
                'organization_id' => $campaign->organization_id,
                'agent_id' => $campaign->agent_id,
                'outbound_number' => $outboundNumber,
                'contacts_count' => $campaign->contacts_count,
            ]);

            return $campaign;
        });
    }

    /** @return array<int, array{name: ?string, phone: string, context: ?string, custom_fields: array<string, string>}> */
    private function parse(string|false $path, string $extension): array
    {
        if ($path === false || ! is_readable($path)) {
            throw ValidationException::withMessages(['file' => 'The uploaded contact list could not be read.']);
        }

        $rows = $extension === 'xlsx' ? $this->readExcelRows($path) : $this->readCsvRows($path);

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'The contact list is empty.']);
        }

        $headers = array_map(fn (mixed $header): string => Str::snake(mb_strtolower(trim((string) $header))), array_shift($rows));
        $phoneIndex = array_search('phone', $headers, true);

        if ($phoneIndex === false) {
            throw ValidationException::withMessages(['file' => 'The contact list must include a phone column.']);
        }

        $nameIndex = array_search('name', $headers, true);
        $contextIndex = array_search('context', $headers, true);
        $contacts = [];

        foreach ($rows as $rowIndex => $row) {
            $phone = trim((string) ($row[$phoneIndex] ?? ''));

            if ($phone === '' && count(array_filter($row, fn (mixed $value): bool => trim((string) $value) !== '')) === 0) {
                continue;
            }

            if (! preg_match('/^\+[1-9]\d{7,14}$/', $phone)) {
                throw ValidationException::withMessages([
                    'file' => 'Row '.($rowIndex + 2).' has an invalid phone number. Use E.164 format, such as +14155552671.',
                ]);
            }

            if (array_key_exists($phone, $contacts)) {
                continue;
            }

            $customFields = [];

            foreach ($headers as $index => $header) {
                if (in_array($header, ['name', 'phone', 'context', ''], true)) {
                    continue;
                }

                $customFields[$header] = trim((string) ($row[$index] ?? ''));
            }

            $contacts[$phone] = [
                'name' => $nameIndex === false ? null : (trim((string) ($row[$nameIndex] ?? '')) ?: null),
                'phone' => $phone,
                'context' => $contextIndex === false ? null : (trim((string) ($row[$contextIndex] ?? '')) ?: null),
                'custom_fields' => $customFields === [] ? null : $customFields,
            ];

            if (count($contacts) > self::MAX_CONTACTS) {
                throw ValidationException::withMessages(['file' => 'A campaign can contain no more than 5,000 unique contacts.']);
            }
        }

        return array_values($contacts);
    }

    /** @return array<int, array<int, string>> */
    private function readCsvRows(string $path): array
    {
        $stream = fopen($path, 'r');

        if ($stream === false) {
            throw ValidationException::withMessages(['file' => 'The uploaded CSV could not be read.']);
        }

        $rows = [];

        while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $rows[] = array_map(fn (mixed $value): string => (string) $value, $row);
        }

        fclose($stream);

        return $rows;
    }

    /** @return array<int, array<int, string>> */
    private function readExcelRows(string $path): array
    {
        $archive = new ZipArchive;

        if ($archive->open($path) !== true) {
            throw ValidationException::withMessages(['file' => 'The uploaded Excel workbook is invalid.']);
        }

        $sharedStrings = [];
        $sharedContent = $archive->getFromName('xl/sharedStrings.xml');

        if ($sharedContent !== false) {
            $sharedXml = simplexml_load_string($sharedContent);

            if ($sharedXml instanceof SimpleXMLElement) {
                $sharedXml->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

                foreach ($sharedXml->xpath('//x:si') ?: [] as $stringItem) {
                    $stringItem->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                    $parts = $stringItem->xpath('.//x:t') ?: [];
                    $sharedStrings[] = implode('', array_map('strval', $parts));
                }
            }
        }

        $sheetContent = $archive->getFromName('xl/worksheets/sheet1.xml');
        $archive->close();

        if ($sheetContent === false) {
            throw ValidationException::withMessages(['file' => 'The Excel workbook must contain a first worksheet.']);
        }

        $sheet = simplexml_load_string($sheetContent);

        if (! $sheet instanceof SimpleXMLElement) {
            throw ValidationException::withMessages(['file' => 'The first Excel worksheet could not be read.']);
        }

        $sheet->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $rows = [];

        foreach ($sheet->xpath('//x:sheetData/x:row') ?: [] as $excelRow) {
            $excelRow->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $values = [];

            foreach ($excelRow->xpath('./x:c') ?: [] as $cell) {
                $cell->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                $attributes = $cell->attributes();
                $reference = (string) ($attributes['r'] ?? '');
                preg_match('/^[A-Z]+/', strtoupper($reference), $columnMatch);
                $column = $this->columnIndex($columnMatch[0] ?? 'A');
                $type = (string) ($attributes['t'] ?? '');
                $rawValue = (string) ($cell->xpath('./x:v')[0] ?? '');

                if ($type === 's') {
                    $rawValue = $sharedStrings[(int) $rawValue] ?? '';
                } elseif ($type === 'inlineStr') {
                    $inlineParts = $cell->xpath('.//x:t') ?: [];
                    $rawValue = implode('', array_map('strval', $inlineParts));
                }

                $values[$column] = $rawValue;
            }

            if ($values !== []) {
                ksort($values);
                $lastColumn = max(array_keys($values));
                $rows[] = array_map(fn (int $column): string => $values[$column] ?? '', range(0, $lastColumn));
            }
        }

        return $rows;
    }

    private function columnIndex(string $letters): int
    {
        $index = 0;

        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + ord($letter) - ord('A') + 1;
        }

        return $index - 1;
    }
}
