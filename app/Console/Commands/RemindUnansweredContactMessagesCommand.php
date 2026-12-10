<?php

namespace App\Console\Commands;

use App\Actions\Contact\RemindAboutUnansweredMessages;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('contact:remind-unanswered')]
#[Description('Remind the contact recipients about messages still waiting for a reply')]
class RemindUnansweredContactMessagesCommand extends Command
{
    public function handle(RemindAboutUnansweredMessages $remind): int
    {
        try {
            $reminded = $remind->handle();
        } catch (Throwable $exception) {
            // The class only: a mailer message may echo the recipient addresses.
            Log::error('Contact reminder could not be sent.', ['exception' => $exception::class]);
            $this->components->error('The reminder could not be sent; it will be tried again.');

            return self::FAILURE;
        }

        $this->components->info(sprintf('Reminded about %d contact message(s).', $reminded));

        return self::SUCCESS;
    }
}
