<?php

namespace App\Services\Sheet;

use App\Models\Setting;
use Throwable;

/**
 * "Test connection": walks the whole path the sync uses (key file → sheet address → Google sign-in → download → read the tabs)
 * and reports each step. It writes nothing and changes nothing; the downloaded copy is deleted straight away.
 */
class SyncConnectionTest
{
    public function __construct(private XlsxReader $reader, private WorkbookParser $parser)
    {
    }

    /** @return array{ok: bool, steps: array<int, array{ok: bool, label: string, detail: string}>} */
    public function run(?string $address = null): array
    {
        $steps = [];
        $t0 = $last = microtime(true);
        $step = function (bool $ok, string $label, string $detail = '') use (&$steps, &$last) {
            $now = microtime(true);
            $steps[] = ['ok' => $ok, 'label' => $label, 'detail' => $detail, 'seconds' => round($now - $last, 2)];
            $last = $now;

            return $ok;
        };
        $done = function () use (&$steps) {
            return ['ok' => collect($steps)->every(fn ($s) => $s['ok']), 'steps' => $steps];
        };
        $google = app(GoogleSheetFetcher::class);

        if (!GoogleSheetFetcher::enabled()) {
            $step(false, 'Google Sheet sync', GoogleSheetFetcher::DISABLED);

            return $done();
        }
        if ($problem = $google->keyProblem()) {
            $step(false, 'Service account key', $problem);

            return $done();
        }
        $step(true, 'Service account key found', 'Share the Google Sheet with ' . $google->serviceEmail() . ' as Viewer.');

        $input = trim((string) ($address ?? '')) !== '' ? $address : Setting::get('sheet_google_id', '');
        $id = GoogleSheetFetcher::sheetId($input);
        if (!$id) {
            $step(false, 'Google Sheet address', trim((string) $input) === '' ? 'No Google Sheet address has been entered yet.' : 'That is not a Google Sheets address. Paste the link from the browser.');

            return $done();
        }
        $step(true, 'Google Sheet address', 'Sheet id ' . substr($id, 0, 8) . '…' . substr($id, -4));

        try {
            $google->checkSignIn();
        } catch (SyncException $e) {
            $step(false, 'Sign in to Google', $e->getMessage());

            return $done();
        }
        $step(true, 'Signed in to Google as the service account');

        $path = null;
        try {
            $path = $google->fetch($id);
            $step(true, 'The sheet was downloaded', round(filesize($path) / 1024) . ' KB');
            $parsed = $this->parser->parse($this->reader->read($path));
        } catch (SyncException $e) {
            $step(false, 'Download the sheet', $e->getMessage());

            return $done();
        } catch (Throwable $e) {
            $step(false, 'Read the sheet', 'The file was downloaded but could not be read: ' . mb_substr($e->getMessage(), 0, 160));

            return $done();
        } finally {
            $path && is_file($path) && @unlink($path);
        }

        if (!$parsed['buildings']) {
            $step(false, 'Find the rooms', 'No tab with the room table (R.NO. … ROOMS OCCUPIED) was found. Is this the right sheet?');

            return $done();
        }
        $rooms = 0;
        $guests = 0;
        $tabs = [];
        foreach ($parsed['buildings'] as $b) {
            $g = collect($b['rooms'])->filter(fn ($r) => $r['stay'])->count();
            $rooms += count($b['rooms']);
            $guests += $g;
            $tabs[] = "{$b['name']}: " . count($b['rooms']) . " rooms, {$g} guests";
        }
        $step(true, count($parsed['buildings']) . ' ' . (count($parsed['buildings']) === 1 ? 'tab' : 'tabs') . ", {$rooms} rooms, {$guests} guests understood", implode(' · ', $tabs));
        foreach (array_slice($parsed['warnings'], 0, 5) as $w) {
            $step(true, 'Note', $w);
        }

        return $done();
    }
}
