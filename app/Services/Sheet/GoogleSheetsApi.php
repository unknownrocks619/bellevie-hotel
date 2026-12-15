<?php

namespace App\Services\Sheet;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The Google Sheets API, used to write the system's changes back into the client's sheet (and to read the exact cell contents,
 * formulas included, that decide what may be written). Signs in with the same service account as the pull, but with the Sheets scope.
 * Writes are typed cell updates, never parsed text.
 */
class GoogleSheetsApi
{
    private const BASE = 'https://sheets.googleapis.com/v4/spreadsheets/';
    private const DRIVE = 'https://www.googleapis.com/drive/v3/files/';
    private const NET = ['force_ip_resolve' => 'v4', 'version' => 1.1];
    /** The table never goes past column R or this many rows. */
    public const MAX_ROW = 800;

    public function __construct(private GoogleSheetFetcher $auth)
    {
    }

    /** The spreadsheet's tabs: [['title' => 'BV2', 'id' => 123], …]. Cached briefly; $fresh asks Google again. */
    public function tabs(string $sheetId, bool $fresh = false): array
    {
        $key = 'sheet-push-tabs:' . $sheetId;
        $fresh && Cache::forget($key);

        return Cache::remember($key, 300, function () use ($sheetId) {
            $res = $this->send(fn ($h) => $h->get(self::BASE . $sheetId, ['fields' => 'sheets.properties(sheetId,title)']));
            $tabs = [];
            foreach ((array) $res->json('sheets') as $s) {
                $tabs[] = ['title' => (string) ($s['properties']['title'] ?? ''), 'id' => (int) ($s['properties']['sheetId'] ?? 0)];
            }

            return $tabs;
        });
    }

    /**
     * One tab as it is typed: cell contents with formulas as text (`=…`), columns A–R. Rows are 0-indexed, shorter rows are not padded.
     *
     * @return array<int, array<int, mixed>>
     */
    public function read(string $sheetId, string $title): array
    {
        $range = "'" . str_replace("'", "''", $title) . "'!A1:R" . self::MAX_ROW;
        $res = $this->send(fn ($h) => $h->get(self::BASE . $sheetId . '/values/' . rawurlencode($range), ['valueRenderOption' => 'FORMULA', 'majorDimension' => 'ROWS']));

        return array_values((array) $res->json('values', []));
    }

    /**
     * Write cells in one request. Each cell: ['sheet' => tab id, 'row' => 0-based, 'col' => 0-based, 'type' => string|number|formula|blank, 'value' => …].
     * Only the cell's value is touched (`fields: userEnteredValue`): number formats, colours and dropdowns stay as they are.
     */
    public function write(string $sheetId, array $cells): void
    {
        if (!$cells) {
            return;
        }
        $requests = [];
        foreach ($cells as $c) {
            $value = match ($c['type']) {
                'string'  => ['userEnteredValue' => ['stringValue' => (string) $c['value']]],
                'number'  => ['userEnteredValue' => ['numberValue' => (float) $c['value']]],
                'formula' => ['userEnteredValue' => ['formulaValue' => (string) $c['value']]],
                default   => (object) [],
            };
            $requests[] = ['updateCells' => [
                'rows'   => [['values' => [$value]]],
                'fields' => 'userEnteredValue',
                'start'  => ['sheetId' => $c['sheet'], 'rowIndex' => $c['row'], 'columnIndex' => $c['col']],
            ]];
        }
        $this->send(fn ($h) => $h->asJson()->post(self::BASE . $sheetId . ':batchUpdate', ['requests' => $requests]));
    }

    /** Whether Google says the service account may edit the file (null when it could not be asked). */
    public function canEdit(string $sheetId): ?bool
    {
        try {
            $res = Http::withToken($this->auth->token(GoogleSheetFetcher::SCOPE_DRIVE))->withOptions(self::NET)->connectTimeout(10)->timeout(20)
                ->get(self::DRIVE . $sheetId, ['fields' => 'capabilities(canEdit)', 'supportsAllDrives' => 'true']);

            return $res->successful() ? (bool) $res->json('capabilities.canEdit') : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param callable(\Illuminate\Http\Client\PendingRequest): Response $call */
    private function send(callable $call): Response
    {
        $http = Http::withToken($this->auth->token(GoogleSheetFetcher::SCOPE_SHEETS))->withOptions(self::NET)->connectTimeout(10)->timeout(25);
        try {
            $res = $call($http);
        } catch (ConnectionException $e) {
            throw SyncException::transient('Google did not answer in time while updating the sheet. It will be tried again.');
        }
        if (!$res->successful()) {
            $this->fail($res);
        }

        return $res;
    }

    private function fail(Response $res): never
    {
        $status = $res->status();
        $google = (string) $res->json('error.message');
        $email = $this->auth->serviceEmail() ?: 'the service account';
        $why = (string) $res->json('error.status');

        if ($status === 429 || $status >= 500) {
            throw SyncException::transient("Google is busy ({$status}). The change will be sent again in a moment.");
        }
        if ($status === 403 && (stripos($google, 'has not been used') !== false || stripos($google, 'is disabled') !== false || $why === 'SERVICE_DISABLED')) {
            throw new SyncException('The Google Sheets API is not switched on for the Google Cloud project. Enable "Google Sheets API" there (the same project as the Drive API), then try again.');
        }
        if ($status === 403) {
            throw new SyncException("Google will not let {$email} change this sheet. Share it with that address as Editor (it is only a Viewer now).");
        }
        if ($status === 400 && stripos($google, 'not supported for this document') !== false) {
            throw new SyncException('This file is an Excel file stored in Google Drive, not a Google Sheet, so it cannot be updated. Open it in Google Sheets and use File → Save as Google Sheets, then paste the new address here.');
        }
        if ($status === 404) {
            throw new SyncException("Google cannot find this sheet for {$email}. Check the address and that it is shared with that account.");
        }
        throw new SyncException("Google answered with an error ({$status})." . ($google ? ' ' . mb_substr($google, 0, 160) : ''));
    }
}
