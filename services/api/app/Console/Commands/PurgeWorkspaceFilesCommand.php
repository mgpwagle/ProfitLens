<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class PurgeWorkspaceFilesCommand extends Command
{
    protected $signature = 'profitlens:files-purge {--quarantine-days=7} {--deleted-days=30}';

    protected $description = 'Purge quarantined and deletion-pending private file objects after their retention windows.';

    public function handle(): int
    {
        $quarantineDays = max(1, (int) $this->option('quarantine-days'));
        $deletedDays = max(1, (int) $this->option('deleted-days'));
        $quarantined = DB::table('workspace_files')->where('status', 'QUARANTINED')
            ->where('created_at', '<', now()->subDays($quarantineDays));
        $deleted = DB::table('workspace_files')->where('status', 'DELETION_PENDING')
            ->whereNotNull('deleted_at')->where('deleted_at', '<', now()->subDays($deletedDays));
        $records = $quarantined->unionAll($deleted)->get();
        $purged = 0;
        $failed = 0;

        foreach ($records as $record) {
            try {
                if (! in_array($record->storage_disk, ['private', 's3'], true)) {
                    throw new \RuntimeException('Stored file disk is not allowlisted for lifecycle deletion.');
                }
                if (! Storage::disk($record->storage_disk)->delete($record->storage_path)) {
                    throw new \RuntimeException('Storage provider did not confirm object deletion.');
                }
                DB::table('workspace_files')->where('id', $record->id)->update([
                    'status' => 'PURGED',
                    'deleted_at' => $record->deleted_at ?? now(),
                ]);
                $purged++;
            } catch (Throwable $exception) {
                $failed++;
                Log::error('Workspace file retention purge failed.', [
                    'file_id' => $record->id,
                    'workspace_id' => $record->workspace_id,
                    'exception_class' => $exception::class,
                ]);
            }
        }

        $this->line(json_encode(['purged' => $purged, 'failed' => $failed], JSON_THROW_ON_ERROR));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
