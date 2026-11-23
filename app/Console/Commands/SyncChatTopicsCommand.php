<?php

namespace App\Console\Commands;

use App\Services\Chat\TopicPluginManager;
use Illuminate\Console\Command;

class SyncChatTopicsCommand extends Command
{
    protected $signature = 'chat-topic:sync-composer';
    protected $description = 'Sync chat topics from installed composer packages';

    public function handle(TopicPluginManager $manager): int
    {
        $manager->syncFromComposer();
        $this->info('Chat topics synced.');
        return 0;
    }
}
