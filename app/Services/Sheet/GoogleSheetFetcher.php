<?php

namespace App\Services\Sheet;

use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Downloads the client's Google Sheet as an .xlsx file, signing in as a service account (read-only Drive scope).
 * The key file is read from the path in config('sheet.google_credentials'); it is never copied, logged or shown.
 */
class GoogleSheetFetcher
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const FILES_URL = 'https://www.googleapis.com/drive/v3/files/';
    public const SCOPE_DRIVE = 'https://www.googleapis.com/auth/drive.readonly';
    public const SCOPE_SHEETS = 'https://www.googleapis.com/auth/spreadsheets';
    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /** The id out of a Google Sheets address (or the id itself). */
    public static function sheetId(?string $input): ?string
    {
        $input = trim((string) $input);
        if ($input === '') {
            return null;
        }
        if (preg_match('~/spreadsheets/d/([A-Za-z0-9_-]{20,})~', $input, $m)) {
            return $m[1];
        }

        return preg_match('/^[A-Za-z0-9_-]{20,}$/', $input) ? $input : null;
    }

    /** @return array{client_email: string, private_key: string}|null */
    private function key(): ?array
    {
        $path = (string) config('sheet.google_credentials');
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return null;
        }
        $json = json_decode((string) file_get_contents($path), true);

        return is_array($json) && !empty($json['client_email']) && !empty($json['private_key']) ? $json : null;
    }

    /** Some shared hosts stall command-line PHP on IPv6 or HTTP/2 while the website is fine: use plain IPv4 + HTTP/1.1. */
    private const NET = ['force_ip_resolve' => 'v4', 'version' => 1.1];

    /** Is the sync allowed to talk to Google on this machine? False on a local computer unless SHEET_SYNC_ENABLED=true. */
    public static function enabled(): bool
    {
        return (bool) config('sheet.enabled');
    }

    public const DISABLED = 'Google Sheet sync is switched off in the local environment, so nothing is read from or sent to the sheet here. Set SHEET_SYNC_ENABLED=true in .env to turn it on on this computer.';

    public function configured(): bool
    {
        return $this->key() !== null;
    }

    /** Why the key file can't be used, in words for staff (null when it is fine). */
    public function keyProblem(): ?string
    {
        $path = (string) config('sheet.google_credentials');
        if ($path === '') {
            return 'GOOGLE_SHEETS_CREDENTIALS is not set in .env. Put the path of the service account\'s JSON key file there.';
        }
        if (!is_file($path)) {
            return 'The key file was not found at the path in GOOGLE_SHEETS_CREDENTIALS. Check the path (and run php artisan config:clear if the setting was just added).';
        }
        if (!is_readable($path)) {
            return 'The key file exists but the web server is not allowed to read it. Fix the file permissions.';
        }

        return $this->key() ? null : 'The key file is not a Google service account key (it should contain client_email and private_key). Download a new JSON key from Google Cloud.';
    }

    /** Sign in again (ignoring any saved token), to prove the key works. */
    public function checkSignIn(): void
    {
        $key = $this->key();
        $key && Cache::forget('sheet-sync-google-token:' . sha1($key['client_email']));
        $this->token();
    }

    /** The address the sheet has to be shared with (not a secret). */
    public function serviceEmail(): ?string
    {
        return $this->key()['client_email'] ?? null;
    }

    /**
     * Download the sheet; returns the path of a temporary .xlsx file the caller must delete.
     *
     * @param int|null $limit seconds to wait at most, with no second try (the scheduled sync passes 30 so a slow Google never holds up
     *                        the next scheduled check); null = patient: up to 4 minutes and one retry (Sync now, the terminal)
     */
    public function fetch(string $sheetId, ?int $limit = null): string
    {
        $token = $this->token();
        // Google builds the .xlsx on the spot, which can take a while for a big workbook.
        $get = fn (string $query) => $limit
            ? Http::withToken($token)->withOptions(self::NET)->connectTimeout(min(10, $limit))->timeout($limit)->get(self::FILES_URL . $sheetId . $query)
            : Http::withToken($token)->withOptions(self::NET)->connectTimeout(20)->timeout(240)->retry(2, 3000, fn ($e) => $e instanceof ConnectionException, throw: false)->get(self::FILES_URL . $sheetId . $query);

        try {
            return $this->download($get);
        } catch (ConnectionException $e) {
            $waited = $limit ? "{$limit} seconds" : '4 minutes';

            throw SyncException::transient('Google did not answer in time (' . (str_contains($e->getMessage(), 'timed out') ? "the download took longer than {$waited}" : 'the connection was lost') . '). The next scheduled sync will try again. If it keeps happening, ask the host whether the server can reach www.googleapis.com.');
        }
    }

    /**
     * Who last edited the sheet, as Google names them for the file (name only; Google hides the e-mail of people outside the
     * service account's organisation). Never throws: a missing name must not stop a sync.
     *
     * @return array{name: ?string, at: ?string}|null
     */
    public function lastEditor(string $sheetId): ?array
    {
        try {
            $res = Http::withToken($this->token())->withOptions(self::NET)->connectTimeout(10)->timeout(20)
                ->get(self::FILES_URL . $sheetId, ['fields' => 'modifiedTime,lastModifyingUser(displayName)', 'supportsAllDrives' => 'true']);
            if (!$res->successful()) {
                return null;
            }
            $name = trim((string) $res->json('lastModifyingUser.displayName'));

            return ['name' => $name !== '' ? mb_substr($name, 0, 120) : null, 'at' => $res->json('modifiedTime')];
        } catch (\Throwable) {
            return null;
        }
    }

    private function download(callable $get): string
    {

        $res = $get('/export?mimeType=' . urlencode(self::XLSX));
        if ($res->status() === 403 && (str_contains((string) $res->body(), 'ExportNotSupported') || str_contains((string) $res->body(), 'fileNotExportable'))) {
            $res = $get('?alt=media&supportsAllDrives=true'); // an uploaded .xlsx file, not a native Google Sheet
        }
        if (!$res->successful()) {
            throw new SyncException($this->explain($res->status(), (string) $res->json('error.message')));
        }
        $body = $res->body();
        if (strncmp($body, 'PK', 2) !== 0) {
            throw new SyncException('Google did not return an Excel file for this sheet.');
        }

        $dir = storage_path('app/sheet-sync');
        is_dir($dir) || mkdir($dir, 0775, true);
        $path = $dir . '/' . bin2hex(random_bytes(8)) . '.xlsx';
        file_put_contents($path, $body);

        return $path;
    }

    private function explain(int $status, string $google): string
    {
        $email = $this->serviceEmail();

        return match (true) {
            $status === 404, $status === 403 && stripos($google, 'not found') !== false => 'Google cannot find this sheet for the service account. Share the sheet with ' . ($email ?: 'the service account') . ' as Viewer and check the address.',
            $status === 403 => 'Google refused access. Share the sheet with ' . ($email ?: 'the service account') . ' as Viewer, and make sure the Google Drive API is switched on for the project.' . ($google ? ' (' . mb_substr($google, 0, 160) . ')' : ''),
            $status === 401 => 'Google did not accept the service account sign-in.',
            default => "Google answered with an error ({$status})." . ($google ? ' ' . mb_substr($google, 0, 160) : ''),
        };
    }

    /** An access token for the service account (cached for ~50 minutes). The Drive read-only scope is the default; writing uses the Sheets scope. */
    public function token(string $scope = self::SCOPE_DRIVE): string
    {
        if (!self::enabled()) {   // the last line of defence: no path to Google without this
            throw new SyncException(self::DISABLED);
        }
        $key = $this->key();
        if (!$key) {
            throw new SyncException('The Google service account key is not set up. Put the path of its JSON file in GOOGLE_SHEETS_CREDENTIALS in .env.');
        }

        return Cache::remember('sheet-sync-google-token:' . sha1($key['client_email']) . ($scope === self::SCOPE_DRIVE ? '' : ':' . sha1($scope)), 3000, function () use ($key, $scope) {
            $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
            $now = time();
            $input = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $b64(json_encode([
                'iss' => $key['client_email'], 'scope' => $scope,
                'aud' => self::TOKEN_URL, 'iat' => $now, 'exp' => $now + 3600,
            ]));
            if (!@openssl_sign($input, $sig, $key['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new SyncException('The service account key could not be used to sign in (is the JSON file complete?).');
            }
            $res = Http::asForm()->withOptions(self::NET)->connectTimeout(20)->timeout(30)->post(self::TOKEN_URL, ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $input . '.' . $b64($sig)]);
            if (!$res->successful() || !$res->json('access_token')) {
                throw new SyncException('Google did not accept the service account sign-in' . ($res->json('error_description') ? ': ' . mb_substr((string) $res->json('error_description'), 0, 160) : '.'));
            }

            return (string) $res->json('access_token');
        });
    }
}
