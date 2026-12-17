<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Env;
use RuntimeException;

/**
 * Google Sign-In (OAuth 2.0 Authorization Code flow + PKCE + OpenID Connect).
 *
 * The ID token is received directly from Google's token endpoint over TLS
 * with our client secret, so per Google's OpenID Connect guide its signature
 * check can be skipped; we still validate iss, aud, exp, nonce and email.
 */
final class GoogleOAuthService
{
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const ISSUERS = ['https://accounts.google.com', 'accounts.google.com'];

    public static function enabled(): bool
    {
        return self::clientId() !== '' && self::clientSecret() !== '';
    }

    public static function clientId(): string
    {
        return trim((string) (Env::get('GOOGLE_CLIENT_ID') ?? ''));
    }

    private static function clientSecret(): string
    {
        return trim((string) (Env::get('GOOGLE_CLIENT_SECRET') ?? ''));
    }

    public static function redirectUri(): string
    {
        $configured = trim((string) (Env::get('GOOGLE_REDIRECT_URI') ?? ''));
        return $configured !== '' ? $configured : url('/auth/google/callback');
    }

    /** Builds the Google consent URL and stores state/nonce/PKCE verifier in the session. */
    public static function authorizationUrl(string $next): string
    {
        $state = self::random();
        $nonce = self::random();
        $verifier = self::random(48);
        $_SESSION['google_oauth'] = [
            'state' => $state,
            'nonce' => $nonce,
            'verifier' => $verifier,
            'next' => $next,
            'created' => time(),
        ];

        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        return self::AUTH_URL . '?' . http_build_query([
            'client_id' => self::clientId(),
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Validates the callback and returns the Google profile
     * ['sub', 'email', 'name', 'next'].
     */
    public static function handleCallback(array $query): array
    {
        $pending = $_SESSION['google_oauth'] ?? null;
        unset($_SESSION['google_oauth']);

        if (isset($query['error'])) {
            throw new RuntimeException($query['error'] === 'access_denied'
                ? 'Bạn đã huỷ đăng nhập bằng Google.'
                : 'Google từ chối yêu cầu đăng nhập.');
        }
        if (!is_array($pending) || (time() - (int) ($pending['created'] ?? 0)) > 600) {
            throw new RuntimeException('Phiên đăng nhập Google đã hết hạn, vui lòng thử lại.');
        }
        $state = (string) ($query['state'] ?? '');
        if ($state === '' || !hash_equals((string) $pending['state'], $state)) {
            throw new RuntimeException('Yêu cầu đăng nhập Google không hợp lệ (state).');
        }
        $code = (string) ($query['code'] ?? '');
        if ($code === '') {
            throw new RuntimeException('Google không trả về mã xác thực.');
        }

        $tokens = self::exchangeCode($code, (string) $pending['verifier']);
        $claims = self::decodeIdToken((string) ($tokens['id_token'] ?? ''));

        if (!in_array($claims['iss'] ?? '', self::ISSUERS, true)
            || ($claims['aud'] ?? '') !== self::clientId()
            || (int) ($claims['exp'] ?? 0) < time() - 60
            || !hash_equals((string) $pending['nonce'], (string) ($claims['nonce'] ?? ''))) {
            throw new RuntimeException('Mã định danh Google không hợp lệ.');
        }
        $verified = $claims['email_verified'] ?? false;
        if (empty($claims['email']) || !($verified === true || $verified === 'true')) {
            throw new RuntimeException('Email Google của bạn chưa được xác minh.');
        }

        return [
            'sub' => (string) ($claims['sub'] ?? ''),
            'email' => strtolower(trim((string) $claims['email'])),
            'name' => trim((string) ($claims['name'] ?? '')),
            'next' => (string) ($pending['next'] ?? '/'),
        ];
    }

    private static function exchangeCode(string $code, string $verifier): array
    {
        $ch = curl_init(self::TOKEN_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'code' => $code,
                'client_id' => self::clientId(),
                'client_secret' => self::clientSecret(),
                'redirect_uri' => self::redirectUri(),
                'grant_type' => 'authorization_code',
                'code_verifier' => $verifier,
            ]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        $data = is_string($body) ? json_decode($body, true) : null;
        if ($status !== 200 || !is_array($data)) {
            error_log('Google token exchange failed: HTTP ' . $status . ' ' . $err . ' ' . (is_string($body) ? substr($body, 0, 300) : ''));
            throw new RuntimeException('Không thể xác thực với Google, vui lòng thử lại.');
        }
        return $data;
    }

    private static function decodeIdToken(string $jwt): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            throw new RuntimeException('Google không trả về mã định danh hợp lệ.');
        }
        $payload = base64_decode(strtr($parts[1], '-_', '+/') . str_repeat('=', (4 - strlen($parts[1]) % 4) % 4), true);
        $claims = $payload !== false ? json_decode($payload, true) : null;
        if (!is_array($claims)) {
            throw new RuntimeException('Google không trả về mã định danh hợp lệ.');
        }
        return $claims;
    }

    private static function random(int $bytes = 24): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }
}
