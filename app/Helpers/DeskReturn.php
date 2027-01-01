<?php

namespace App\Helpers;

use Illuminate\Http\Request;
use LaravelWebauthn\Facades\Webauthn;
use PragmaRX\Google2FALaravel\Facade as Google2FA;

class DeskReturn
{
    /**
     * Keep a desk return URL for the rest of the login.
     */
    public static function remember(Request $request): void
    {
        $url = self::allowed($request->query('next'));
        if ($url) {
            $request->session()->put('url.intended', $url);
        }
    }

    /**
     * The desk URL stored for this login, if it is still allowed.
     */
    public static function intended(Request $request): ?string
    {
        return self::allowed($request->session()->get('url.intended'));
    }

    /**
     * Only the hosted desk and apps dashboard may be a return address.
     */
    public static function allowed(?string $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        $parts = parse_url($url);
        if (! is_array($parts)) {
            return null;
        }
        if (($parts['scheme'] ?? '') !== 'https') {
            return null;
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || isset($parts['port'])) {
            return null;
        }

        $host = $parts['host'] ?? '';
        $path = $parts['path'] ?? '/';

        if ($host === 'desk.hohorizons.com') {
            if ($path === '' || $path === '/') {
                return 'https://desk.hohorizons.com/';
            }
            if ($path === '/jobs' || $path === '/jobs/') {
                return 'https://desk.hohorizons.com/jobs';
            }

            return null;
        }

        if ($host === 'apps.hohorizons.com') {
            if ($path === '' || $path === '/') {
                return 'https://apps.hohorizons.com/';
            }
            if ($path === '/desk' || $path === '/desk/') {
                return 'https://apps.hohorizons.com/desk';
            }
            if ($path === '/desk/jobs' || $path === '/desk/jobs/') {
                return 'https://apps.hohorizons.com/desk/jobs';
            }

            return null;
        }

        return null;
    }

    /**
     * Keep the visitor on Monica until a required second factor is done.
     */
    public static function pendingMfa($user): bool
    {
        if (! $user) {
            return false;
        }
        if (config('google2fa.enabled') && ! empty($user->google2fa_secret) && ! Google2FA::isAuthenticated()) {
            return true;
        }
        if (Webauthn::enabled($user) && ! Webauthn::check()) {
            return true;
        }

        return false;
    }
}
