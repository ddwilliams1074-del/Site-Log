<?php
declare(strict_types=1);

final class HttpError extends Exception
{
    public string $codeName;

    public function __construct(int $status, string $codeName, string $message)
    {
        parent::__construct($message, $status);
        $this->codeName = $codeName;
    }
}

function json_out($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

function fail(int $status, string $code, string $message): never
{
    throw new HttpError($status, $code, $message);
}

function json_in(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === '' || $raw === false) {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        fail(400, 'bad_json', 'The request body is not valid JSON.');
    }
    return $data;
}

function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}
