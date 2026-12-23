<?php

namespace App\Mail;

use App\Models\BackupExecution;
use App\Models\BackupProject;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DatabaseBackupMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public BackupProject $project,
        public BackupExecution $execution,
        public ?string $attachmentPath = null,
        public ?string $attachmentName = null,
        public bool $attachmentSkippedForSize = false,
    ) {}

    public function envelope(): Envelope
    {
        $date = ($this->execution->started_at ?? now())->format('d/m/Y H:i');

        return new Envelope(
            subject: "[Respaldo BD] {$this->project->name} ({$this->project->db_name}) — {$date}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.database-backup',
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        if (!$this->attachmentPath || !file_exists($this->attachmentPath)) {
            return [];
        }

        $name = $this->attachmentName ?: basename($this->attachmentPath);
        $mime = str_ends_with(strtolower($name), '.gz') ? 'application/gzip' : 'application/sql';

        return [
            Attachment::fromPath($this->attachmentPath)
                ->as($name)
                ->withMime($mime),
        ];
    }
}
