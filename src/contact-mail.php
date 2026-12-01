<?php

declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

function sendContactMail(string $name, string $email, string $message): bool
{
    $host = getenv('CONTACT_SMTP_HOST');
    $port = filter_var(getenv('CONTACT_SMTP_PORT') ?: '587', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 65535],
    ]);
    $encryption = getenv('CONTACT_SMTP_ENCRYPTION') ?: 'starttls';
    $username = getenv('CONTACT_SMTP_USER');
    $password = getenv('CONTACT_SMTP_PASSWORD');
    $from = getenv('CONTACT_MAIL_FROM');
    $to = getenv('CONTACT_MAIL_TO');

    if (!is_string($host) || preg_match('/\A[a-z0-9.-]+\z/i', $host) !== 1
        || $port === false || !in_array($encryption, ['starttls', 'smtps'], true)
        || $username === false || $username === '' || $password === false || $password === ''
        || filter_var($from, FILTER_VALIDATE_EMAIL) === false
        || filter_var($to, FILTER_VALIDATE_EMAIL) === false
    ) {
        return false;
    }

    require_once dirname(__DIR__) . '/vendor/autoload.php';
    $mailer = new PHPMailer(true);
    $mailer->isSMTP();
    $mailer->Host = $host;
    $mailer->Port = $port;
    $mailer->SMTPSecure = $encryption === 'smtps' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
    $mailer->SMTPAuth = true;
    $mailer->Username = $username;
    $mailer->Password = $password;
    $mailer->Timeout = 8;
    $mailer->getSMTPInstance()->Timelimit = 8;
    $mailer->CharSet = PHPMailer::CHARSET_UTF8;
    $mailer->setFrom($from, 'Sproutsite');
    $mailer->addAddress($to);
    $mailer->addReplyTo($email);
    $mailer->Subject = 'Sproutsite contact form';
    $mailer->Body = "Name: $name\nEmail: $email\n\n$message";
    return $mailer->send();
}
