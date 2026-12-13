<?php

declare(strict_types=1);

namespace App\Core\Mail;

/** Tests: keeps the messages in memory. */
final class ArrayMailer implements Mailer
{
    /** @var list<Message> */
    public array $sent = [];

    public function send(Message $message): void
    {
        $this->sent[] = $message;
    }
}
