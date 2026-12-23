<?php

namespace BoardDocsScraper\Support;

use Composer\InstalledVersions;

final class RequestIdentity
{
    /**
     * @param  array<string, mixed>  $config
     * @return array<string, string>
     */
    public static function headers(array $config): array
    {
        $agent = trim((string) ($config['user_agent'] ?? ''));
        if ($agent === '' || preg_match('/[\x00-\x1F\x7F]/', $agent)) {
            $agent = self::defaultAgent();
        }

        $headers = ['User-Agent' => $agent];
        $email = trim((string) ($config['contact_email'] ?? ''));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $headers['From'] = $email;
        }

        return $headers;
    }

    private static function defaultAgent(): string
    {
        $product = 'Laravel-BoardDocs-Scraper';
        $repository = strtolower($product);
        $package = 'wiserwebsolutions/'.$repository;
        $version = class_exists(InstalledVersions::class) && InstalledVersions::isInstalled($package)
            ? InstalledVersions::getPrettyVersion($package)
            : null;
        $release = preg_match('/^v?(\d+\.\d+\.\d+(?:-[a-zA-Z0-9.-]+)?)$/D', (string) $version, $matches)
            ? $matches[1]
            : 'dev';

        return $product.'/'.$release.' (+https://github.com/WiserWebSolutions/'.$repository.')';
    }
}
