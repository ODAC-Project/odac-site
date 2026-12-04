<?php

// SPDX-License-Identifier: Apache-2.0

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected string $storage = '';

    protected function setUp(): void
    {
        parent::setUp();

        // Artifacts land in a throwaway storage directory, never in the real one.
        $this->storage = $storage = sys_get_temp_dir().'/odac-site-tests-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($storage.'/app');
        File::ensureDirectoryExists($storage.'/framework/testing');
        File::ensureDirectoryExists($storage.'/framework/views');
        File::ensureDirectoryExists($storage.'/logs');
        $this->app->useStoragePath($storage);

        $this->withoutVite();
        // Never reach the real source (raw.githubusercontent.com) from a test.
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        if ($this->storage !== '') {
            File::deleteDirectory($this->storage);
        }

        parent::tearDown();
    }
}
