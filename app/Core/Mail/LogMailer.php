<?php

declare(strict_types=1);

namespace App\Core\Mail;

use App\Core\Support\Clock;

/** Local development: messages go to storage/logs/mail.log instead of a mail server. */
final class LogMailer implements Mailer
{
    public function __construct(private string $file, private Clock $clock)
    {
    }

    public function send(Message $message): void
    {
        $entry = sprintf(
            "[%s] To: %s\nSubject: %s\n\n%s\n%s\n",
            $this->clock->now()->format('Y-m-d H:i:s'),
            $message->to,
            $message->subject,
            $message->text,
            str_repeat('-', 60),
        );
        if (@file_put_contents($this->file, $entry, FILE_APPEND | LOCK_EX) === false) {
            throw new MailException('Cannot write ' . $this->file);
        }
    }
}
