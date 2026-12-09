<?php

namespace App\Mail;

use App\Models\ConsultaSoporte;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ConsultaSoporteMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly ConsultaSoporte $consulta
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: '[Riplat Soporte] '.$this->consulta->asunto,
            replyTo: [new Address($this->consulta->email)],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.consulta-soporte',
        );
    }
}
