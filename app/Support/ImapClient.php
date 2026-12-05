<?php
namespace App\Support;

use RuntimeException;

/**
 * A minimal IMAP client over a plain socket: just enough to log in, list folders and
 * APPEND a message. Written by hand so it works on shared hosting without PHP's imap extension.
 */
class ImapClient
{
    /** @var resource|null */
    private $socket = null;
    private int $tag = 0;
    private array $capabilities = [];

    public function __construct(
        private string $host,
        private int $port = 993,
        private ?string $encryption = 'ssl', // ssl | tls (STARTTLS) | null
        private int $timeout = 15,
    ) {}

    public function connect(): static
    {
        $context = stream_context_create(['ssl' => ['SNI_enabled' => true, 'peer_name' => $this->host]]);
        $scheme = $this->encryption === 'ssl' ? 'ssl' : 'tcp';
        $socket = @stream_socket_client("$scheme://{$this->host}:{$this->port}", $errno, $error, $this->timeout, STREAM_CLIENT_CONNECT, $context);
        if (!$socket) {
            throw new RuntimeException("Could not connect to {$this->host}:{$this->port} — " . ($error ?: 'connection refused') . '.');
        }
        stream_set_timeout($socket, $this->timeout);
        $this->socket = $socket;

        $greeting = $this->readLine();
        if (!str_starts_with($greeting, '* OK') && !str_starts_with($greeting, '* PREAUTH')) {
            throw new RuntimeException('Unexpected server greeting: ' . trim($greeting));
        }

        if ($this->encryption === 'tls') {
            $this->command('STARTTLS');
            if (!@stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('STARTTLS failed.');
            }
        }

        return $this;
    }

    public function login(string $username, string $password): static
    {
        try {
            $this->command(['LOGIN ', self::astring($username), ' ', self::astring($password)]);
        } catch (RuntimeException $e) {
            throw new RuntimeException('Login failed for ' . $username . ' — check the username and password. (' . $e->getMessage() . ')');
        }
        return $this;
    }

    /** Folders as [name => [flags]]. Names stay in IMAP's own encoding so they can be passed back as they are. */
    public function folders(): array
    {
        $folders = [];
        foreach ($this->command('LIST "" "*"') as $line) {
            if (preg_match('/^\* LIST \(([^)]*)\) (?:"(?:[^"\\\\]|\\\\.)*"|NIL) (.+)$/is', $line, $m)) {
                $name = trim($m[2]);
                if (str_starts_with($name, '"')) {
                    $name = stripcslashes(substr($name, 1, -1));
                }
                $folders[$name] = preg_split('/\s+/', strtolower(trim($m[1])), -1, PREG_SPLIT_NO_EMPTY);
            }
        }
        return $folders;
    }

    /** Store a raw RFC 822 message in $folder, marked as read. */
    public function append(string $folder, string $raw, ?\DateTimeInterface $date = null): void
    {
        $raw = preg_replace("/\r?\n/", "\r\n", $raw); // IMAP wants CRLF line endings
        $date = ($date ?? new \DateTimeImmutable())->format('d-M-Y H:i:s O');
        $this->command(['APPEND ', self::quote($folder), ' (\\Seen) "' . $date . '" ', ['literal' => $raw]]);
    }

    public function logout(): void
    {
        if ($this->socket) {
            try {
                $this->command('LOGOUT');
            } catch (\Throwable) {
            }
            fclose($this->socket);
            $this->socket = null;
        }
    }

    public function __destruct()
    {
        if ($this->socket) {
            @fclose($this->socket);
        }
    }

    /**
     * Send a tagged command and return its untagged response lines. Parts are strings, or
     * ['literal' => data] for an IMAP literal (sent after the server's "+" go-ahead).
     */
    private function command(string|array $parts): array
    {
        $tag = 'A' . str_pad((string) ++$this->tag, 3, '0', STR_PAD_LEFT);
        $parts = (array) $parts;
        $buffer = $tag . ' ';
        $untagged = [];

        foreach ($parts as $part) {
            if (is_array($part)) {
                $this->write($buffer . '{' . strlen($part['literal']) . "}\r\n");
                $buffer = '';
                while (true) {
                    $line = $this->readLine();
                    if (str_starts_with($line, '+')) {
                        break;
                    }
                    if (str_starts_with($line, $tag . ' ')) {
                        throw new RuntimeException(trim(substr($line, strlen($tag) + 1)));
                    }
                    $untagged[] = $line;
                }
                $this->write($part['literal']);
            } else {
                $buffer .= $part;
            }
        }
        $this->write($buffer . "\r\n");

        while (true) {
            $line = $this->readLine();
            if (str_starts_with($line, $tag . ' ')) {
                $status = substr($line, strlen($tag) + 1);
                if (!str_starts_with(strtoupper($status), 'OK')) {
                    throw new RuntimeException(trim($status));
                }
                return $untagged;
            }
            $untagged[] = rtrim($line, "\r\n");
        }
    }

    /** One response line; a trailing literal ({n}) is read in and folded into the line as a quoted string. */
    private function readLine(): string
    {
        $line = $this->readRaw();
        while (preg_match('/\{(\d+)\}\r\n$/', $line, $m)) {
            $data = '';
            $need = (int) $m[1];
            while (strlen($data) < $need) {
                $chunk = fread($this->socket, $need - strlen($data));
                if ($chunk === false || $chunk === '') {
                    throw new RuntimeException('Connection closed by the mail server.');
                }
                $data .= $chunk;
            }
            $line = substr($line, 0, -strlen($m[0])) . self::quote($data) . $this->readRaw();
        }
        return $line;
    }

    private function readRaw(): string
    {
        $line = fgets($this->socket);
        if ($line === false) {
            $meta = stream_get_meta_data($this->socket);
            throw new RuntimeException($meta['timed_out'] ?? false ? 'The mail server did not answer in time.' : 'Connection closed by the mail server.');
        }
        return $line;
    }

    private function write(string $data): void
    {
        for ($written = 0; $written < strlen($data); $written += $n) {
            $n = fwrite($this->socket, substr($data, $written));
            if ($n === false || $n === 0) {
                throw new RuntimeException('Could not write to the mail server.');
            }
        }
    }

    /** "quoted" string, or a literal for values a quoted string can't carry (line breaks, 8-bit). */
    private static function astring(string $value): string|array
    {
        return preg_match('/[\r\n\x80-\xff]/', $value) ? ['literal' => $value] : self::quote($value);
    }

    private static function quote(string $value): string
    {
        return '"' . addcslashes($value, '"\\') . '"';
    }
}
