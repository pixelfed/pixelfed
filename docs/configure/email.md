---
title: Email
description: Send email with SMTP, Mailgun, Amazon SES or Resend.
---

Pixelfed sends emails to verify accounts, reset passwords, send invites, answer applications and tell people about suspensions. Until you set up a mailer, they are written to `storage/logs/laravel.log` and never sent.

Email is set up in `.env`. **Admin › Settings › Email** shows what is in use and can send a test.

Set the sender for every mailer:

```ini [.env]
MAIL_FROM_ADDRESS="pixelfed@pixelfed.example"
MAIL_FROM_NAME="Pixelfed"
```

Use a domain your mail provider can send for, and add the SPF and DKIM records they give you. Without them, most of your email ends up in spam.

::callout{type="tip" title="MAIL_DRIVER is now MAIL_MAILER"}
The old name still works in existing `.env` files.
::

## SMTP

This works with almost any mail provider, or your own mail server.

```ini [.env]
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=you@example.com
MAIL_PASSWORD=your-password
MAIL_ENCRYPTION=tls
```

Port 587 uses STARTTLS and port 465 uses TLS from the start. Leave :env[MAIL_SMTP_VERIFY_PEER] on, unless you send through your own server with a self-signed certificate.

## Mailgun

```ini [.env]
MAIL_MAILER=mailgun
MAILGUN_DOMAIN=mg.pixelfed.example
MAILGUN_SECRET=key-xxxxxxxx
MAILGUN_ENDPOINT=api.mailgun.net
```

If your Mailgun domain is in the EU, use `api.eu.mailgun.net`.

## Amazon SES

```ini [.env]
MAIL_MAILER=ses
SES_KEY=AKIA...
SES_SECRET=...
SES_REGION=us-east-1
```

## Resend

```ini [.env]
MAIL_MAILER=resend
RESEND_KEY=re_...
```

## Postmark

Use Postmark's SMTP details with the SMTP settings above. The Postmark option in `config/mail.php` needs a package that Pixelfed doesn't install.

## sendmail

```ini [.env]
MAIL_MAILER=sendmail
MAIL_SENDMAIL_PATH="/usr/sbin/sendmail -bs -i"
```

## Testing

Run `php artisan config:cache`, then press **Send a test email** under **Admin › Settings › Email**. If nothing arrives:

- Look for a mail error in `storage/logs/laravel.log`.
- Check that Horizon is running, because some emails are sent from a queue.
- Check the spam folder, and your SPF and DKIM records.

`php artisan status:user name` shows someone's recent password resets, which helps when they say an email never came.

## Emails about reports

To get an email for each new report, turn on :env[INSTANCE_REPORTS_EMAIL_ENABLED] and list the addresses in :env[INSTANCE_REPORTS_EMAIL_ADDRESSES].
