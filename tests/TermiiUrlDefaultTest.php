<?php

namespace Tekkenking\Swissecho\Tests;

use Orchestra\Testbench\TestCase;
use Tekkenking\Swissecho\SwissechoServiceProvider;

/**
 * Termii is the sms route's default gateway, but its URL had no default,
 * so a live send without TERMII_URL failed with cURL's "URL rejected".
 */
class TermiiUrlDefaultTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [SwissechoServiceProvider::class];
    }

    public function test_termii_has_a_default_url(): void
    {
        $this->assertSame(
            'https://api.ng.termii.com/api/sms/send',
            config('swissecho.routes_options.sms.gateway_options.termii.url')
        );
    }

    public function test_termii_url_reads_the_environment_first(): void
    {
        $config = require __DIR__.'/../config/swissecho.php';
        $this->assertSame('https://api.ng.termii.com/api/sms/send', $config['routes_options']['sms']['gateway_options']['termii']['url']);

        putenv('TERMII_URL=https://v3.api.termii.com/api/sms/send');
        try {
            $config = require __DIR__.'/../config/swissecho.php';
            $this->assertSame('https://v3.api.termii.com/api/sms/send', $config['routes_options']['sms']['gateway_options']['termii']['url']);
        } finally {
            putenv('TERMII_URL');
        }
    }
}
