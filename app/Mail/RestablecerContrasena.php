<?php

namespace App\Mail;

use App\Models\Usuario;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Correo con el enlace para restablecer la contraseña de acceso (vigente 60 minutos, un solo uso). */
class RestablecerContrasena extends Mailable
{
    public function __construct(public Usuario $usuario, public string $token) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Restablecer tu contraseña · Sistema de Gestión Psicopedagógica');
    }

    public function content(): Content
    {
        return new Content(view: 'correos.restablecer-contrasena', with: [
            'nombre' => $this->usuario->perfil?->nombre ?? $this->usuario->correo,
            'enlace' => route('password.reset', ['token' => $this->token, 'correo' => $this->usuario->correo]),
            'minutos' => (int) config('auth.passwords.users.expire', 60),
        ]);
    }
}