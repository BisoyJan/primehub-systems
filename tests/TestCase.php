<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\ParallelTesting;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->isolateStoragePathForParallelWorker();
    }

    /**
     * Give each parallel worker its own storage path so tests writing to
     * storage_path('app/temp') do not delete each other's files.
     */
    protected function isolateStoragePathForParallelWorker(): void
    {
        $token = ParallelTesting::token();

        if (! $token) {
            return;
        }

        $workerStoragePath = base_path("storage/framework/testing/parallel/worker_{$token}");
        File::ensureDirectoryExists("{$workerStoragePath}/app");

        $this->app->useStoragePath($workerStoragePath);
    }
}
