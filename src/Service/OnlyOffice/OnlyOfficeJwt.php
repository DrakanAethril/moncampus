<?php

declare(strict_types=1);

namespace App\Service\OnlyOffice;

use Symfony\Component\HttpFoundation\Request;

/**
 * The signature both sides speak (design/validated/collaborative-office-documents.md §3): an HS256
 * JWT over ONLYOFFICE_JWT_SECRET, OnlyOffice's `JWT_ENABLED=true`. A configuration Formatool did not
 * sign is refused by OnlyOffice; a callback OnlyOffice did not sign is refused here.
 *
 * Written by hand rather than through a library: HS256 is a dozen lines, and what matters is held
 * here - the algorithm is fixed (a token announcing another one is refused, `none` above all) and the
 * comparison is constant-time.
 */
final class OnlyOfficeJwt
{
    public function __construct(
        private readonly OnlyOfficeSettings $settings,
    ) {
    }

    /** @param array<string, mixed> $payload */
    public function sign(array $payload): string
    {
        $header = self::encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], \JSON_THROW_ON_ERROR));
        $body = self::encode(json_encode($payload, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE));

        return $header.'.'.$body.'.'.self::encode($this->mac($header.'.'.$body));
    }

    /**
     * The payload of a token signed with the shared secret.
     *
     * @return array<string, mixed>
     *
     * @throws InvalidOnlyOfficeToken
     */
    public function decode(string $token): array
    {
        $parts = explode('.', trim($token));
        if (3 !== \count($parts) || '' === trim($this->settings->jwtSecret())) {
            throw new InvalidOnlyOfficeToken('Malformed token, or no secret to check it with.');
        }

        [$header, $body, $signature] = $parts;
        $headerData = json_decode(self::decodePart($header), true);
        if (!\is_array($headerData) || 'HS256' !== ($headerData['alg'] ?? null)) {
            throw new InvalidOnlyOfficeToken('Unexpected token algorithm.');
        }

        if (!hash_equals($this->mac($header.'.'.$body), self::decodePart($signature))) {
            throw new InvalidOnlyOfficeToken('Bad token signature.');
        }

        $payload = json_decode(self::decodePart($body), true);
        if (!\is_array($payload)) {
            throw new InvalidOnlyOfficeToken('Token payload is not an object.');
        }

        $expires = $payload['exp'] ?? null;
        if (\is_int($expires) && $expires < time() - 60) {
            throw new InvalidOnlyOfficeToken('Expired token.');
        }

        /* @var array<string, mixed> $payload */
        return $payload;
    }

    /**
     * The verified body of a request OnlyOffice sends: the token in the body (`token`, which *is* the
     * whole message), or in the Authorization header (where the message sits under `payload`).
     *
     * @return array<string, mixed>
     *
     * @throws InvalidOnlyOfficeToken
     */
    public function verifiedBody(Request $request): array
    {
        $body = json_decode($request->getContent(), true);
        $body = \is_array($body) ? $body : [];

        $token = $body['token'] ?? null;
        if (\is_string($token) && '' !== $token) {
            return $this->decode($token);
        }

        $header = (string) $request->headers->get('Authorization', '');
        if (str_starts_with($header, 'Bearer ')) {
            $payload = $this->decode(substr($header, 7));
            $inner = $payload['payload'] ?? $payload;

            if (\is_array($inner)) {
                /* @var array<string, mixed> $inner */
                return $inner;
            }
        }

        throw new InvalidOnlyOfficeToken('Unsigned request.');
    }

    private function mac(string $data): string
    {
        return hash_hmac('sha256', $data, $this->settings->jwtSecret(), true);
    }

    private static function encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function decodePart(string $part): string
    {
        $decoded = base64_decode(strtr($part, '-_', '+/'), true);

        return false === $decoded ? '' : $decoded;
    }
}
