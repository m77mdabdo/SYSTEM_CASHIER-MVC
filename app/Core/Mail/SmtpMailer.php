<?php

declare(strict_types=1);

namespace App\Core\Mail;

use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;

/** Sends through an SMTP server (Hostinger: smtp.hostinger.com, port 465, ssl). */
final class SmtpMailer implements Mailer
{
    /** @param array{host: string, port: int, encryption: string, username: string, password: string, from_address: string, from_name: string, timeout?: int} $config */
    public function __construct(private array $config)
    {
    }

    public function send(Message $message): void
    {
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = $this->config['host'];
            $mail->Port = $this->config['port'];
            $mail->SMTPAuth = $this->config['username'] !== '';
            $mail->Username = $this->config['username'];
            $mail->Password = $this->config['password'];
            $mail->SMTPSecure = match ($this->config['encryption']) {
                'ssl' => PHPMailer::ENCRYPTION_SMTPS,
                'tls' => PHPMailer::ENCRYPTION_STARTTLS,
                default => '',
            };
            $mail->SMTPAutoTLS = $this->config['encryption'] !== 'none';
            $mail->Timeout = $this->config['timeout'] ?? 15;
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            $mail->setFrom($this->config['from_address'], $this->config['from_name']);
            $mail->addAddress($message->to);
            $mail->Subject = $message->subject;
            if ($message->html !== null) {
                $mail->isHTML(true);
                $mail->Body = $message->html;
                $mail->AltBody = $message->text;
            } else {
                $mail->Body = $message->text;
            }
            $mail->send();
        } catch (PHPMailerException $e) {
            // PHPMailer's message never includes the password.
            throw new MailException('SMTP: ' . $e->getMessage(), 0, $e);
        }
    }
}
