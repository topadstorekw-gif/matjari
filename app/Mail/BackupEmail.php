<?php

namespace App\Mail;

use Illuminate\Mail\Mailables\Attachment;

/** رسالة النسخة الاحتياطية اليومية (بتصميم المتجر) مع ملف النسخة المشفّر مرفقاً */
class BackupEmail extends StoreEmail
{
    public function __construct(public string $file, public string $fileName, mixed ...$args)
    {
        parent::__construct(...$args);
    }

    public function attachments(): array
    {
        return [Attachment::fromPath($this->file)->as($this->fileName)->withMime('application/zip')];
    }
}
