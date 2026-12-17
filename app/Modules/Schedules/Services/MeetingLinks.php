<?php

namespace App\Modules\Schedules\Services;

use App\Modules\Shared\Settings\Setting;

/**
 * Which addresses a Masuk button may open: https, on a domain Superadmin allows. Checked when an address is saved and
 * again each time it is shown, so taking a domain off the list at once switches off every button that uses it.
 *
 * The list is its own row in `settings`, outside config('owlorix.settings'), because those all go to the desktop app.
 */
class MeetingLinks
{
    public const MAX_DOMAINS = 20;

    public const MAX_LENGTH = 500;

    private const SETTING = 'meetings.domains';

    private const DOMAIN = '(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}';

    private const SERVICES = ['discord.com' => 'Discord', 'discord.gg' => 'Discord', 'meet.google.com' => 'Google Meet'];

    /** @var list<string>|null */
    private ?array $domains = null;

    /** @return list<string> */
    public function domains(): array
    {
        $saved = fn () => Setting::query()->find(self::SETTING)?->value;

        return $this->domains ??= array_values(array_filter((array) ($saved() ?? config('owlorix.meetings.domains')), is_string(...)));
    }

    /** @param  list<string>  $domains */
    public function setDomains(array $domains, int $actorId): void
    {
        Setting::query()->updateOrCreate(['key' => self::SETTING], ['value' => $domains, 'updated_by' => $actorId]);
        $this->domains = null;
    }

    public function allows(string $url): bool
    {
        return $this->domainOf($url) !== null;
    }

    /** What the person sees it called: the service, or the site itself when it is not a known one. */
    public function service(string $url): ?string
    {
        $domain = $this->domainOf($url);

        return $domain === null ? null : self::SERVICES[$domain] ?? $domain;
    }

    /** A domain as typed or pasted, also from a whole address: "https://Zoom.us/j/1" is zoom.us. Null when it is none. */
    public static function domain(string $typed): ?string
    {
        $domain = preg_replace('~^https?://|[/?#].*$~s', '', mb_strtolower(trim($typed)));

        return preg_match('~^'.self::DOMAIN.'$~D', (string) $domain) === 1 ? $domain : null;
    }

    /** The allowed domain an address is on, itself or as a subdomain. */
    private function domainOf(string $url): ?string
    {
        $host = self::host($url);

        if ($host === null) {
            return null;
        }

        foreach ($this->domains() as $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return $domain;
            }
        }

        return null;
    }

    /**
     * Stricter than parse_url() on purpose: no user name, port, backslash, space, or control character, because
     * browsers and PHP read those differently and "https://discord.com\@evil.com" must not pass as discord.com.
     */
    private static function host(string $url): ?string
    {
        return preg_match('~^https://('.self::DOMAIN.')(?:[/?#][\x21-\x5B\x5D-\x7E]*)?$~iD', $url, $match) === 1
            ? strtolower($match[1])
            : null;
    }
}
