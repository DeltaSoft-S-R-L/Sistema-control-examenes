<?php

namespace App\Mail;

use App\Models\Usuario;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ConfirmacionRegistroMail extends Mailable
{
    public function __construct(
        public Usuario $usuario,
        public ?string $enlaceConfiguracion,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Bienvenido al Sistema de Control de Exámenes - DeltaSoft S.R.L.');
    }

    public function content(): Content
    {
        return new Content(view: $this->usuario->rolCanonico() === 'ESTUDIANTE'
            ? 'emails.bienvenida-estudiante'
            : 'emails.bienvenida-usuario');
    }
}
