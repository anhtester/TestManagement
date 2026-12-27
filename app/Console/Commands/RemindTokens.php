<?php

namespace App\Console\Commands;

use App\Notifications\TokenExpiryNotification;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('tokens:remind')]
#[Description('Báo chủ token API, token cá nhân, runner khi token sắp hết hạn hoặc vừa hết hạn')]
class RemindTokens extends Command
{
    public function handle(): int
    {
        $this->info('Đã báo: '.TokenExpiryNotification::sendDue());

        return self::SUCCESS;
    }
}
