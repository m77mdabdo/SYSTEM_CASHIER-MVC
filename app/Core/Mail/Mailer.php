<?php

declare(strict_types=1);

namespace App\Core\Mail;

interface Mailer
{
    /** @throws MailException when the message could not be handed to the mail server */
    public function send(Message $message): void;
}
