<?php

/*
 * El disco `receipts` debe poder apuntar a un bucket S3-compatible en los
 * despliegues de Laravel Cloud y Dokploy sin perder las garantías de privacidad:
 * ni `url` ni `serve`, y visibilidad privada.
 */

test('receipts use a private local disk by default', function () {
    $config = require config_path('filesystems.php');
    $disk = $config['disks']['receipts'];

    expect($disk['driver'])->toBe('local')
        ->and($disk['root'])->toBe(storage_path('app/private'))
        ->and($disk['visibility'])->toBe('private')
        ->and($disk)->not->toHaveKey('url')
        ->and($disk)->not->toHaveKey('serve');
});

test('receipts can use an s3-compatible bucket', function () {
    $keys = [
        'RECEIPTS_DISK_DRIVER',
        'AWS_ACCESS_KEY_ID',
        'AWS_SECRET_ACCESS_KEY',
        'AWS_DEFAULT_REGION',
        'AWS_BUCKET',
        'AWS_ENDPOINT',
        'AWS_ENDPOINT_URL',
        'RECEIPTS_S3_ROOT',
        'AWS_USE_PATH_STYLE_ENDPOINT',
    ];

    $previous = [];

    foreach ($keys as $key) {
        $previous[$key] = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null, getenv($key)];
    }

    try {
        $_ENV['RECEIPTS_DISK_DRIVER'] = $_SERVER['RECEIPTS_DISK_DRIVER'] = 's3';
        $_ENV['AWS_ACCESS_KEY_ID'] = $_SERVER['AWS_ACCESS_KEY_ID'] = 'minio-user';
        $_ENV['AWS_SECRET_ACCESS_KEY'] = $_SERVER['AWS_SECRET_ACCESS_KEY'] = 'minio-secret';
        $_ENV['AWS_DEFAULT_REGION'] = $_SERVER['AWS_DEFAULT_REGION'] = 'us-east-1';
        $_ENV['AWS_BUCKET'] = $_SERVER['AWS_BUCKET'] = 'spenttrackr-receipts';
        $_ENV['AWS_ENDPOINT'] = $_SERVER['AWS_ENDPOINT'] = 'http://minio:9000';
        $_ENV['AWS_USE_PATH_STYLE_ENDPOINT'] = $_SERVER['AWS_USE_PATH_STYLE_ENDPOINT'] = 'true';
        $_ENV['RECEIPTS_S3_ROOT'] = $_SERVER['RECEIPTS_S3_ROOT'] = '';

        $config = require config_path('filesystems.php');
        $disk = $config['disks']['receipts'];

        expect($disk['driver'])->toBe('s3')
            ->and($disk['key'])->toBe('minio-user')
            ->and($disk['secret'])->toBe('minio-secret')
            ->and($disk['bucket'])->toBe('spenttrackr-receipts')
            ->and($disk['endpoint'])->toBe('http://minio:9000')
            ->and($disk['region'])->toBe('us-east-1')
            ->and($disk['use_path_style_endpoint'])->toBeTrue()
            ->and($disk['visibility'])->toBe('private')
            ->and($disk)->not->toHaveKey('url')
            ->and($disk)->not->toHaveKey('serve');
    } finally {
        foreach ($keys as $key) {
            [$env, $server, $process] = $previous[$key];

            if ($env === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $env;
            }

            if ($server === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $server;
            }

            $process === false || $process === null
                ? putenv($key)
                : putenv($key.'='.$process);
        }
    }
});
