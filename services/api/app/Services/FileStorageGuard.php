<?php

namespace App\Services;

use RuntimeException;

class FileStorageGuard
{
    public function assertReady(string $disk): void
    {
        if (! in_array($disk, ['private', 's3'], true)) {
            throw new RuntimeException('The configured file storage disk is not allowlisted.');
        }

        if ($disk === 'private') {
            return;
        }

        if (! class_exists(\League\Flysystem\AwsS3V3\AwsS3V3Adapter::class)) {
            throw new RuntimeException('The Flysystem AWS S3 adapter is not installed; S3 storage cannot be enabled.');
        }

        $config = config('filesystems.disks.s3', []);
        if (
            empty($config['region'])
            || empty($config['bucket'])
            || empty($config['options']['ServerSideEncryption'])
            || $config['options']['ServerSideEncryption'] !== 'aws:kms'
            || empty($config['options']['SSEKMSKeyId'])
        ) {
            throw new RuntimeException('S3 storage requires a region, bucket and customer-managed AWS KMS key.');
        }
    }
}
