<?php

declare(strict_types=1);

namespace App\Service\OnlyOffice;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * OnlyOffice's command service (design/validated/collaborative-office-documents.md §4.1), by the
 * local address, signed: `forcesave`, `drop`, `info`, `version`.
 *
 * Answers OnlyOffice's own error code: 0 done, 1 the key is open nowhere, 4 nothing changed since the
 * last save (a forced save then has nothing to do) - the others are failures. Throws only when the
 * server cannot be reached or answers something unreadable.
 */
final class OnlyOfficeCommandClient
{
    public const int OK = 0;
    public const int KEY_NOT_FOUND = 1;
    public const int NO_CHANGES = 4;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly OnlyOfficeSettings $settings,
        private readonly OnlyOfficeJwt $jwt,
    ) {
    }

    public function forceSave(string $key): int
    {
        return $this->send(['c' => 'forcesave', 'key' => $key])['error'];
    }

    /** @param list<int> $userIds who to disconnect; all of them when empty */
    public function drop(string $key, array $userIds = []): int
    {
        $command = ['c' => 'drop', 'key' => $key];
        if ([] !== $userIds) {
            $command['users'] = array_map('strval', $userIds);
        }

        return $this->send($command)['error'];
    }

    public function info(string $key): int
    {
        return $this->send(['c' => 'info', 'key' => $key])['error'];
    }

    /** The server's version, which is also the proof that it accepts our signature. */
    public function version(): string
    {
        $answer = $this->send(['c' => 'version']);
        if (self::OK !== $answer['error']) {
            throw new OnlyOfficeUnavailable(\sprintf('OnlyOffice refused the version command (error %d).', $answer['error']));
        }

        return $answer['version'];
    }

    /**
     * @param array<string, mixed> $command
     *
     * @return array{error: int, version: string}
     */
    private function send(array $command): array
    {
        if (!$this->settings->isConfigured()) {
            throw new OnlyOfficeUnavailable('OnlyOffice is not configured.');
        }

        $token = $this->jwt->sign($command);

        try {
            $response = $this->httpClient->request('POST', $this->settings->internalUrl().'/command', [
                'json' => $command + ['token' => $token],
                'headers' => ['Authorization' => 'Bearer '.$this->jwt->sign(['payload' => $command])],
                'timeout' => 15,
            ]);
            $data = $response->toArray(false);
        } catch (\Throwable $exception) {
            throw new OnlyOfficeUnavailable('OnlyOffice did not answer its command service.', 0, $exception);
        }

        $error = $data['error'] ?? null;
        if (!\is_int($error)) {
            throw new OnlyOfficeUnavailable('OnlyOffice answered its command service without an error code.');
        }

        $version = $data['version'] ?? '';

        return ['error' => $error, 'version' => \is_string($version) ? $version : ''];
    }
}
